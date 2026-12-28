<?php
/**
 * File copy class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Snapshot;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are sent as JSON and escaped by React.

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- bulk copy and atomic renames, which WP_Filesystem cannot do.

/**
 * Copies and removes folders. Symbolic links are copied as links and never followed.
 */
class Files {

	/**
	 * The real uploads folder, checked to be safe to replace.
	 *
	 * @return string
	 * @throws \RuntimeException If it is not safe.
	 */
	public static function uploads() {
		$uploads = wp_get_upload_dir();

		return self::replaceable( $uploads['basedir'] );
	}

	/**
	 * A folder that a restore may replace, and delete the old contents of. The uploads path is a
	 * database option, so it is not trusted: it must lie inside WordPress and hold nothing else.
	 *
	 * @param string $path Folder.
	 * @return string The real path.
	 * @throws \RuntimeException If it is not safe.
	 */
	public static function replaceable( $path ) {
		$unusual    = __( 'The uploads folder is in an unusual place, so VuloReset will not replace it.', 'vuloreset' );
		$configured = untrailingslashit( wp_normalize_path( (string) $path ) );
		$roots      = array( untrailingslashit( wp_normalize_path( ABSPATH ) ), untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ), self::real( ABSPATH ), self::real( WP_CONTENT_DIR ) );

		if ( false !== strpos( $configured . '/', '/../' ) || ! self::inside( $configured, $roots ) ) {
			throw new \RuntimeException( $unusual );
		}

		wp_mkdir_p( $configured );

		$real = realpath( $configured ) ? self::real( $configured ) : '';
		$code = array( self::real( WP_PLUGIN_DIR ), self::real( get_theme_root() ), self::real( WPMU_PLUGIN_DIR ), self::real( VULORESET_DATA_DIR ) );

		if ( '' === $real || self::inside( $real, array_merge( $code, array( self::real( ABSPATH . 'wp-admin' ), self::real( ABSPATH . WPINC ) ) ) ) ) {
			throw new \RuntimeException( $unusual );
		}

		// Nor may it contain WordPress, wp-content or any code.
		foreach ( array_merge( $code, array( self::real( ABSPATH ), self::real( WP_CONTENT_DIR ) ) ) as $folder ) {
			if ( self::inside( $folder, array( $real ) ) ) {
				throw new \RuntimeException( $unusual );
			}
		}

		return $real;
	}

	/**
	 * A path with links resolved, or as given when it does not exist.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function real( $path ) {
		$real = realpath( $path );

		return untrailingslashit( wp_normalize_path( $real ? $real : $path ) );
	}

	/**
	 * Whether a path is one of the folders, or lies inside one.
	 *
	 * @param string   $path    Path.
	 * @param string[] $folders Folders.
	 * @return bool
	 */
	private static function inside( $path, array $folders ) {
		foreach ( $folders as $folder ) {
			if ( 0 === strpos( $path . '/', $folder . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether two files or folders are the same, by name, size and modification time.
	 *
	 * @param string $first  File or folder.
	 * @param string $second File or folder.
	 * @return bool
	 */
	public static function same( $first, $second ) {
		if ( is_link( $first ) || is_link( $second ) ) {
			return is_link( $first ) && is_link( $second ) && readlink( $first ) === readlink( $second );
		}

		if ( ! is_dir( $first ) && ! is_dir( $second ) ) {
			return is_file( $first ) && is_file( $second ) && filesize( $first ) === filesize( $second ) && filemtime( $first ) === filemtime( $second );
		}

		$entries = is_dir( $first ) && is_dir( $second ) ? @scandir( $first ) : false;

		if ( false === $entries || @scandir( $second ) !== $entries ) {
			return false;
		}

		foreach ( $entries as $entry ) {
			if ( '.' !== $entry && '..' !== $entry && ! self::same( $first . '/' . $entry, $second . '/' . $entry ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Copies a file, link or folder. Modification times are kept, for same().
	 *
	 * @param string $source Source.
	 * @param string $target Target.
	 * @return void
	 * @throws \RuntimeException If something cannot be copied.
	 */
	public static function copy( $source, $target ) {
		if ( is_link( $source ) ) {
			if ( ! @symlink( readlink( $source ), $target ) ) {
				throw new \RuntimeException( self::error( $source ) );
			}

			return;
		}

		if ( ! is_dir( $source ) ) {
			if ( ! @copy( $source, $target ) || ! touch( $target, filemtime( $source ) ) ) {
				throw new \RuntimeException( self::error( $source ) );
			}

			return;
		}

		if ( ! is_dir( $target ) && ! wp_mkdir_p( $target ) ) {
			throw new \RuntimeException( self::error( $target ) );
		}

		$entries = @scandir( $source );

		if ( false === $entries ) {
			throw new \RuntimeException( self::error( $source ) );
		}

		foreach ( $entries as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				self::copy( $source . '/' . $entry, $target . '/' . $entry );
			}
		}
	}

	/**
	 * Counts the files and bytes of a file or folder. Links are not counted.
	 *
	 * @param string $path File or folder.
	 * @return array{count: int, bytes: int}
	 */
	public static function measure( $path ) {
		$total = array(
			'count' => 0,
			'bytes' => 0,
		);

		if ( is_link( $path ) ) {
			return $total;
		}

		if ( is_file( $path ) ) {
			return array(
				'count' => 1,
				'bytes' => (int) filesize( $path ),
			);
		}

		foreach ( is_dir( $path ) ? (array) scandir( $path ) : array() as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				$inner           = self::measure( $path . '/' . $entry );
				$total['count'] += $inner['count'];
				$total['bytes'] += $inner['bytes'];
			}
		}

		return $total;
	}

	/**
	 * Deletes a folder and everything in it.
	 *
	 * @param string $path Path.
	 * @return void
	 */
	public static function delete( $path ) {
		if ( is_link( $path ) || is_file( $path ) ) {
			@unlink( $path );
			return;
		}

		if ( ! is_dir( $path ) ) {
			return;
		}

		foreach ( (array) scandir( $path ) as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				self::delete( $path . '/' . $entry );
			}
		}

		@rmdir( $path );
	}

	/**
	 * Message for a file that cannot be handled.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function error( $path ) {
		/* translators: %s: file name. */
		return sprintf( __( 'Could not copy %s. Check the disk space and file permissions.', 'vuloreset' ), basename( $path ) );
	}
}
