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
	 * Whether two folders hold the same files, by name, size and modification time.
	 *
	 * @param string $first  Folder.
	 * @param string $second Folder.
	 * @return bool
	 */
	public static function same( $first, $second ) {
		$entries = @scandir( $first );

		if ( false === $entries || @scandir( $second ) !== $entries ) {
			return false;
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$a = $first . '/' . $entry;
			$b = $second . '/' . $entry;

			if ( is_link( $a ) || is_link( $b ) ) {
				$same = is_link( $a ) && is_link( $b ) && readlink( $a ) === readlink( $b );
			} elseif ( is_dir( $a ) || is_dir( $b ) ) {
				$same = is_dir( $a ) && is_dir( $b ) && self::same( $a, $b );
			} else {
				$same = filesize( $a ) === filesize( $b ) && filemtime( $a ) === filemtime( $b );
			}

			if ( ! $same ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Copies a folder. Modification times are kept, for same().
	 *
	 * @param string $source Source folder.
	 * @param string $target Target folder.
	 * @return void
	 * @throws \RuntimeException If something cannot be copied.
	 */
	public static function copy( $source, $target ) {
		if ( ! is_dir( $target ) && ! wp_mkdir_p( $target ) ) {
			throw new \RuntimeException( self::error( $target ) );
		}

		$entries = @scandir( $source );

		if ( false === $entries ) {
			throw new \RuntimeException( self::error( $source ) );
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$from = $source . '/' . $entry;
			$to   = $target . '/' . $entry;

			if ( is_link( $from ) ) {
				if ( ! @symlink( readlink( $from ), $to ) ) {
					throw new \RuntimeException( self::error( $from ) );
				}
			} elseif ( is_dir( $from ) ) {
				self::copy( $from, $to );
			} elseif ( ! @copy( $from, $to ) || ! touch( $to, filemtime( $from ) ) ) {
				throw new \RuntimeException( self::error( $from ) );
			}
		}
	}

	/**
	 * Counts the files in a folder and their bytes.
	 *
	 * @param string $directory Folder.
	 * @return array{count: int, bytes: int}
	 */
	public static function measure( $directory ) {
		$total = array(
			'count' => 0,
			'bytes' => 0,
		);

		foreach ( is_dir( $directory ) ? (array) scandir( $directory ) : array() as $entry ) {
			$path = $directory . '/' . $entry;

			if ( '.' === $entry || '..' === $entry || is_link( $path ) ) {
				continue;
			}

			if ( is_dir( $path ) ) {
				$inner           = self::measure( $path );
				$total['count'] += $inner['count'];
				$total['bytes'] += $inner['bytes'];
			} else {
				++$total['count'];
				$total['bytes'] += (int) filesize( $path );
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
