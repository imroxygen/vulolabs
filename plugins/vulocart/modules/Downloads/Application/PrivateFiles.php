<?php
/**
 * PrivateFiles class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Downloads\Application;

defined( 'ABSPATH' ) || exit;

/**
 * Where digital products' files live and how a stored file reference becomes something to send.
 *
 * Files uploaded from the product editor go to `wp-content/uploads/vulocart-downloads/{random}/`, which is closed to
 * direct requests (`.htaccess` for Apache and LiteSpeed, `web.config` for IIS, an empty `index.php` against listing).
 * On Nginx the folder must be denied in the server config; the random folder name keeps the file unguessable either
 * way. The product stores `vulocart-private://{random}/{file}`.
 *
 * A product can instead hold a URL: a file in the media library is read from disk and sent the same way (its URL is
 * never shown to the buyer, though it stays public); any other URL is redirected to, so the buyer's link still
 * counts downloads and expires, but the file itself is only as private as that URL.
 *
 * @class       PrivateFiles class
 * @version     1.0.0
 * @author      VuloLabs
 */
class PrivateFiles {

    /**
     * Scheme of a reference to a file in the private folder.
     *
     * @var string
     */
    const SCHEME = 'vulocart-private://';

    /**
     * Folder name under the uploads directory.
     *
     * @var string
     */
    const FOLDER = 'vulocart-downloads';

    /**
     * Absolute path of the private folder, with a trailing slash.
     *
     * @return string
     */
    public static function base_path(): string {
        $uploads = wp_upload_dir( null, false );

        return trailingslashit( $uploads['basedir'] ) . self::FOLDER . '/';
    }

    /**
     * Deletes the private folder and everything in it (uninstall with "Delete everything").
     *
     * @return void
     */
    public static function delete_all(): void {
        $base = self::base_path();

        if ( ! is_dir( $base ) || is_link( untrailingslashit( $base ) ) ) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ( $items as $item ) {
            if ( $item->isDir() && ! $item->isLink() ) {
                @rmdir( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder; one that will not go is only left behind.
            } else {
                wp_delete_file( $item->getPathname() );
            }
        }

        @rmdir( $base ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- same as above.
    }

    /**
     * Creates the private folder and the files that close it to direct requests.
     *
     * @return bool Whether the folder exists afterwards.
     */
    public static function ensure_folder(): bool {
        return self::close_folder( self::base_path() );
    }

    /**
     * Creates a folder, if needed, and closes it to direct requests.
     *
     * @param string $base Absolute path, with a trailing slash.
     * @return bool Whether the folder exists afterwards.
     */
    public static function close_folder( string $base ): bool {
        if ( ! wp_mkdir_p( $base ) ) {
            return false;
        }

        $guards = array(
            '.htaccess'  => "# VuloCart: files here are sent only to people who may have them.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
            'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t</system.webServer>\n</configuration>\n",
            'index.php'  => "<?php\n// Silence is golden.\n",
        );

        foreach ( $guards as $name => $contents ) {
            if ( ! file_exists( $base . $name ) ) {
                file_put_contents( $base . $name, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a tiny guard file in our own folder; WP_Filesystem may need credentials here.
            }
        }

        return is_dir( $base );
    }

    /**
     * Moves an uploaded file (one `$_FILES` entry) into the private folder.
     *
     * @param array<string, mixed> $file One `$_FILES` entry, from the REST request.
     * @return array{ref: string, name: string, size: int}|\WP_Error
     */
    public static function store_upload( array $file ) {
        return self::store( $file, true );
    }

    /**
     * Moves a file this site downloaded itself (a migration) into the private folder. The same types are allowed as
     * for an upload.
     *
     * @param string $path Temporary file.
     * @param string $name What it is called.
     * @return array{ref: string, name: string, size: int}|\WP_Error The temporary file is still there after an error.
     */
    public static function store_file( string $path, string $name ) {
        return self::store(
            array(
                'name'     => $name,
                'tmp_name' => $path,
                'error'    => 0,
                'size'     => (int) filesize( $path ),
            ),
            false
        );
    }

    /**
     * Checks a file and moves it into the private folder.
     *
     * @param array<string, mixed> $file     Shaped like a `$_FILES` entry.
     * @param bool                 $uploaded Whether it must have come with the request.
     * @return array{ref: string, name: string, size: int}|\WP_Error
     */
    private static function store( array $file, bool $uploaded ) {
        if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
            return new \WP_Error( 'vulocart_upload_failed', __( 'The file could not be uploaded.', 'vulocart' ), array( 'status' => 400 ) );
        }

        if ( ! self::ensure_folder() ) {
            return new \WP_Error( 'vulocart_upload_folder', __( 'The private downloads folder could not be created. Check that the uploads folder is writable.', 'vulocart' ), array( 'status' => 500 ) );
        }

        $name = sanitize_file_name( wp_basename( (string) $file['name'] ) );

        // Same type check WordPress applies to media uploads: the file's real type must be one the site allows.
        $check = wp_check_filetype_and_ext( (string) $file['tmp_name'], $name );

        if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
            return new \WP_Error( 'vulocart_upload_type', __( 'This type of file is not allowed on this site.', 'vulocart' ), array( 'status' => 400 ) );
        }

        if ( '' === $name || preg_match( '/\.(php\d?|phtml|phar|htaccess)$/i', $name ) ) {
            return new \WP_Error( 'vulocart_upload_type', __( 'This type of file is not allowed on this site.', 'vulocart' ), array( 'status' => 400 ) );
        }

        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        // WordPress's own upload handling (it checks the file really was uploaded, and its type), pointed at a new
        // random folder inside the private one for this upload only. A REST upload is not a form post: no test_form.
        $folder     = wp_generate_password( 24, false );
        $subdir     = '/' . self::FOLDER . '/' . $folder;
        $dir_filter = static function ( $dirs ) use ( $subdir ) {
            $dirs['subdir'] = $subdir;
            $dirs['path']   = $dirs['basedir'] . $subdir;
            $dirs['url']    = $dirs['baseurl'] . $subdir;

            return $dirs;
        };

        $file['name'] = $name;

        add_filter( 'upload_dir', $dir_filter );
        $moved = $uploaded ? wp_handle_upload( $file, array( 'test_form' => false ) ) : wp_handle_sideload( $file, array( 'test_form' => false ) );
        remove_filter( 'upload_dir', $dir_filter );

        if ( is_array( $moved ) && ! empty( $moved['error'] ) ) {
            return new \WP_Error( 'vulocart_upload_failed', wp_strip_all_tags( (string) $moved['error'] ), array( 'status' => 400 ) );
        }

        if ( ! is_array( $moved ) || empty( $moved['file'] ) ) {
            return new \WP_Error( 'vulocart_upload_failed', __( 'The file could not be uploaded.', 'vulocart' ), array( 'status' => 500 ) );
        }

        $stored = wp_basename( (string) $moved['file'] );

        return array(
            'ref'  => self::SCHEME . $folder . '/' . $stored,
            'name' => $stored,
            'size' => (int) filesize( (string) $moved['file'] ),
        );
    }

    /**
     * What a stored reference points at: a local file to send, a URL to redirect to, or nothing.
     *
     * @param string $ref A `vulocart-private://` reference or a URL.
     * @return array{type: 'file', path: string, name: string}|array{type: 'url', url: string}|null
     */
    public static function resolve( string $ref ) {
        $ref = trim( $ref );

        if ( '' === $ref ) {
            return null;
        }

        if ( 0 === strpos( $ref, self::SCHEME ) ) {
            return self::local_file( self::base_path(), substr( $ref, strlen( self::SCHEME ) ) );
        }

        /**
         * `vulocart_resolve_download_file` - where a reference that is neither a private file nor a URL leads (a file
         * storage). Answer `{ type: 'url', url }` or `{ type: 'file', path, name }`.
         *
         * @param array<string, string>|null $target The answer so far.
         * @param string                     $ref    The reference.
         */
        $target = apply_filters( 'vulocart_resolve_download_file', null, $ref );

        if ( $target ) {
            return $target;
        }

        if ( ! wp_http_validate_url( $ref ) ) {
            return null;
        }

        // A file in this site's uploads (the media library): send it from disk rather than revealing its URL.
        $uploads = wp_upload_dir( null, false );
        $baseurl = set_url_scheme( trailingslashit( $uploads['baseurl'] ) );
        $url     = set_url_scheme( $ref );

        if ( 0 === strpos( $url, $baseurl ) ) {
            $local = self::local_file( trailingslashit( $uploads['basedir'] ), rawurldecode( (string) wp_parse_url( substr( $url, strlen( $baseurl ) ), PHP_URL_PATH ) ) );

            if ( $local ) {
                return $local;
            }
        }

        return array(
            'type' => 'url',
            'url'  => $ref,
        );
    }

    /**
     * A file under a base folder, refusing anything that resolves outside it (`..`, links).
     *
     * @param string $base     Base folder, with a trailing slash.
     * @param string $relative Path below it.
     * @return array{type: 'file', path: string, name: string}|null
     */
    private static function local_file( string $base, string $relative ) {
        $real_base = realpath( $base );
        $real_path = realpath( $base . ltrim( $relative, '/' ) );

        if ( ! $real_base || ! $real_path || ! is_file( $real_path ) ) {
            return null;
        }

        if ( 0 !== strpos( $real_path, trailingslashit( $real_base ) ) ) {
            return null;
        }

        return array(
            'type' => 'file',
            'path' => $real_path,
            'name' => wp_basename( $real_path ),
        );
    }

    /**
     * A short, buyer-facing name for a stored reference (the file name).
     *
     * @param string $ref A `vulocart-private://` reference or a URL.
     * @return string
     */
    public static function display_name( string $ref ): string {
        $path = 0 === strpos( $ref, self::SCHEME ) ? substr( $ref, strlen( self::SCHEME ) ) : (string) wp_parse_url( $ref, PHP_URL_PATH );

        return sanitize_file_name( rawurldecode( wp_basename( $path ) ) );
    }
}
