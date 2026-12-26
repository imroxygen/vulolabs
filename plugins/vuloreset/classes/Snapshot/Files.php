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
	 * @throws \RuntimeException If replacing it would take other things with it.
	 */
	public static function uploads() {
		$uploads = wp_get_upload_dir();

		wp_mkdir_p( $uploads['basedir'] );

		$real = realpath( $uploads['basedir'] );
		$real = $real ? untrailingslashit( wp_normalize_path( $real ) ) : '';

		$protected = array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR, get_theme_root(), VULORESET_DATA_DIR );

		foreach ( $protected as $path ) {
			$path = realpath( $path ) ? realpath( $path ) : $path;
			$path = untrailingslashit( wp_normalize_path( $path ) );

			// Unsafe when uploads is, or contains, one of these.
			if ( '' === $real || 0 === strpos( $path . '/', $real . '/' ) ) {
				throw new \RuntimeException( __( 'The uploads folder is in an unusual place, so VuloReset will not replace it.', 'vuloreset' ) );
			}
		}

		return $real;
	}

	/**
	 * Copies a folder, skipping files already copied, until done or out of time.
	 *
	 * @param string $source   Source folder.
	 * @param string $target   Target folder.
	 * @param float  $deadline Stop when microtime(true) passes this.
	 * @param int    $copied   Counts files copied by this call.
	 * @return bool Whether the whole folder is copied.
	 * @throws \RuntimeException If something cannot be copied.
	 */
	public static function copy( $source, $target, $deadline, &$copied = 0 ) {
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
				if ( ! is_link( $to ) && ! @symlink( readlink( $from ), $to ) ) {
					throw new \RuntimeException( self::error( $from ) );
				}
			} elseif ( is_dir( $from ) ) {
				if ( ! self::copy( $from, $to, $deadline, $copied ) ) {
					return false;
				}
			} elseif ( ! is_file( $to ) || filesize( $to ) !== filesize( $from ) || filemtime( $to ) !== filemtime( $from ) ) {
				if ( ! @copy( $from, $to ) ) {
					throw new \RuntimeException( self::error( $from ) );
				}

				touch( $to, filemtime( $from ) );
				clearstatcache( true, $to );

				// Checked after a copy, so every call moves forward.
				++$copied;

				if ( microtime( true ) > $deadline ) {
					return false;
				}
			}
		}

		return true;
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
