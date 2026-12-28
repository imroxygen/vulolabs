<?php
/**
 * Full site download class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

use VuloReset\Snapshot\Database;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- streams large files; table names come from the server's own list.

/**
 * Packs the whole site, as it is now, into one zip: WordPress, wp-content, the database and an
 * installer (install.php) that sets it up on another server.
 */
class Export {

	const ACTION = 'vuloreset_download';

	// Already compressed: deflating them again costs time and saves next to nothing.
	const STORED = '/\.(jpe?g|png|gif|webp|avif|mp3|mp4|m4a|mov|webm|ogg|zip|gz|tgz|bz2|xz|7z|rar|woff2?|pdf)$/i';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'download' ) );
	}

	/**
	 * Sends the zip to the owner.
	 *
	 * @return void
	 */
	public function download() {
		if ( ! VuloReset()->access->can_manage() ) {
			wp_die( esc_html__( 'Only the owner of VuloReset can do this.', 'vuloreset' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$store = VuloReset()->store;

		if ( ! $store->lock() ) {
			wp_die( esc_html__( 'A save or restore is already running.', 'vuloreset' ), '', array( 'back_link' => true ) );
		}

		Runner::allow_long_run();

		// Left by a download the server stopped. The lock means none is running now.
		foreach ( (array) glob( $store->directory() . '/export-*' ) as $left ) {
			unlink( $left );
		}

		$zip   = $store->directory() . '/export-' . bin2hex( random_bytes( 16 ) ) . '.zip';
		$error = '';

		try {
			$this->build( $zip );

			while ( ob_get_level() ) {
				ob_end_clean();
			}

			$name = sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) . '-full-' . wp_date( 'Y-m-d' ) . '.zip' );

			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
			header( 'Content-Length: ' . filesize( $zip ) );

			// A browser that stops the download must still reach the clean-up below.
			readfile( $zip );
		} catch ( \Throwable $failure ) {
			$error = $failure->getMessage();
		}

		if ( file_exists( $zip ) ) {
			unlink( $zip );
		}

		$store->unlock();

		if ( $error ) {
			wp_die( esc_html( $error ), '', array( 'back_link' => true ) );
		}

		exit;
	}

	/**
	 * Writes the zip.
	 *
	 * @param string $target Zip file.
	 * @return void
	 * @throws \RuntimeException On failure.
	 */
	public function build( $target ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			throw new \RuntimeException( esc_html__( 'PHP\'s zip extension is needed for the download.', 'vuloreset' ) );
		}

		$zip = new \ZipArchive();

		if ( true !== $zip->open( $target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			throw new \RuntimeException( esc_html__( 'The zip could not be created. Check the permissions of wp-content.', 'vuloreset' ) );
		}

		// Unguessable, as it holds the whole database until the installer removes it.
		$folder = 'vuloreset-install-' . bin2hex( random_bytes( 16 ) );
		$dump   = $target . '.data';

		try {
			$this->dump( $dump );
			$this->add_core( $zip );
			$this->add_folder( $zip, untrailingslashit( WP_CONTENT_DIR ), 'wp-content', array() );

			$zip->addFile( $dump, $folder . '/database.jsonl' );
			$zip->addFromString( $folder . '/.htaccess', Snapshot\Store::DENY );
			$zip->addFile( __DIR__ . '/installer.tpl', 'install.php' );

			if ( ! $zip->close() ) {
				throw new \RuntimeException( esc_html__( 'The zip could not be written. Check the disk space.', 'vuloreset' ) );
			}
		} finally {
			if ( file_exists( $dump ) ) {
				unlink( $dump );
			}
		}
	}

	/**
	 * Adds WordPress itself. Only its own files, and never wp-config.php with its passwords.
	 *
	 * @param \ZipArchive $zip Zip.
	 * @return void
	 */
	private function add_core( \ZipArchive $zip ) {
		$root = untrailingslashit( ABSPATH );

		foreach ( array( 'wp-admin', WPINC ) as $folder ) {
			$this->add_folder( $zip, $root . '/' . $folder, $folder, array() );
		}

		// Not GLOB_BRACE, which some systems (Alpine) lack.
		foreach ( array_merge( (array) glob( $root . '/wp-*.php' ), array( $root . '/xmlrpc.php' ) ) as $file ) {
			if ( 'wp-config.php' !== basename( $file ) && is_file( $file ) ) {
				$zip->addFile( $file, basename( $file ) );
			}
		}

		// WordPress's index.php, which first sends a visitor of a new copy to the installer.
		$zip->addFile( __DIR__ . '/index.tpl', 'index.php' );
	}

	/**
	 * Adds a folder. Links are followed, so the copy has the real files.
	 *
	 * @param \ZipArchive $zip     Zip.
	 * @param string      $folder  Folder.
	 * @param string      $name    Its name in the zip.
	 * @param array       $parents Real paths above, to stop a link that loops.
	 * @return void
	 * @throws \RuntimeException If it cannot be read.
	 */
	private function add_folder( \ZipArchive $zip, $folder, $name, array $parents ) {
		$real    = realpath( $folder );
		$entries = $real ? scandir( $folder ) : false;

		if ( false === $entries ) {
			/* translators: %s: folder name. */
			throw new \RuntimeException( esc_html( sprintf( __( 'Could not read %s. Check the file permissions.', 'vuloreset' ), $name ) ) );
		}

		if ( isset( $parents[ $real ] ) ) {
			return;
		}

		$parents[ $real ] = true;
		$zip->addEmptyDir( $name );

		// Not part of the demo, or tied to this server.
		$skip = array( '.', '..', '.git', 'node_modules' );

		if ( 'wp-content' === $name ) {
			$skip = array_merge( $skip, array( basename( VULORESET_DATA_DIR ), 'cache', 'upgrade', 'upgrade-temp-backup', 'object-cache.php', 'advanced-cache.php', 'db.php' ) );
		}

		foreach ( array_diff( $entries, $skip ) as $entry ) {
			$path = $folder . '/' . $entry;

			if ( '.log' === substr( $entry, -4 ) || realpath( $path ) === realpath( VULORESET_DATA_DIR ) ) {
				continue;
			}

			if ( is_dir( $path ) ) {
				$this->add_folder( $zip, $path, $name . '/' . $entry, $parents );
			} elseif ( is_file( $path ) ) {
				$this->add_file( $zip, $path, $name . '/' . $entry );
			}
		}
	}

	/**
	 * Adds one file, compressing it only when that helps.
	 *
	 * @param \ZipArchive $zip  Zip.
	 * @param string      $path File.
	 * @param string      $name Its name in the zip.
	 * @return void
	 */
	private function add_file( \ZipArchive $zip, $path, $name ) {
		$zip->addFile( $path, $name );

		if ( preg_match( self::STORED, $name ) ) {
			$zip->setCompressionName( $name, \ZipArchive::CM_STORE );
		}
	}

	/**
	 * Writes the database, one JSON value per line. Text is base64, so any bytes survive.
	 *
	 * @param string $file File.
	 * @return void
	 * @throws \RuntimeException On failure.
	 */
	private function dump( $file ) {
		global $wpdb;

		$handle = fopen( $file, 'w' );
		$write  = function ( array $line ) use ( $handle ) {
			if ( ! $handle || false === fwrite( $handle, wp_json_encode( $line ) . "\n" ) ) {
				throw new \RuntimeException( esc_html__( 'The database could not be written. Check the disk space.', 'vuloreset' ) );
			}
		};

		$write(
			array(
				'site' => array(
					'prefix'  => $wpdb->base_prefix,
					'siteurl' => get_option( 'siteurl' ),
					'home'    => get_option( 'home' ),
					'path'    => untrailingslashit( wp_normalize_path( ABSPATH ) ),
					// The installer asks for this user's password.
					'owner'   => VuloReset()->access->owner(),
				),
			)
		);

		foreach ( Database::site_tables() as $table ) {
			$create  = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
			$columns = array();

			foreach ( $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`" ) as $column ) {
				if ( ! preg_match( '/\b(VIRTUAL|STORED) GENERATED\b/i', $column->Extra ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					$columns[] = $column->Field; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				}
			}

			$write(
				array(
					'table'   => $table,
					'create'  => $create[1],
					'columns' => $columns,
				)
			);

			$this->dump_rows( $table, $columns, $write );
		}

		fclose( $handle );
	}

	/**
	 * Writes a table's rows, read one at a time so a big table needs no more memory than a small one.
	 *
	 * @param string   $table   Table.
	 * @param string[] $columns Columns.
	 * @param callable $write   Writes one line.
	 * @return void
	 * @throws \RuntimeException If the table cannot be read.
	 */
	private function dump_rows( $table, array $columns, callable $write ) {
		global $wpdb;

		// wpdb keeps a whole result in memory, so this one query goes to the connection itself.
		// phpcs:disable WordPress.DB.RestrictedFunctions
		$list   = '`' . implode( '`, `', $columns ) . '`';
		$result = mysqli_query( $wpdb->dbh, "SELECT {$list} FROM `{$table}`", MYSQLI_USE_RESULT );

		if ( ! $result ) {
			throw new \RuntimeException( esc_html( mysqli_error( $wpdb->dbh ) ) );
		}

		try {
			while ( $row = mysqli_fetch_row( $result ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				$write(
					array(
						'row' => array_map(
							function ( $value ) {
								return null === $value ? null : base64_encode( (string) $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
							},
							$row
						),
					)
				);
			}

			if ( mysqli_errno( $wpdb->dbh ) ) {
				throw new \RuntimeException( esc_html( mysqli_error( $wpdb->dbh ) ) );
			}
		} finally {
			mysqli_free_result( $result );
		}
		// phpcs:enable WordPress.DB.RestrictedFunctions
	}
}
