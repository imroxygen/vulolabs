<?php
/**
 * Content copy class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * The rest of wp-content: plugins, themes, must-use plugins, languages, drop-ins and any other folder.
 *
 * Each plugin, theme or other entry is compared and replaced on its own, so what did not change is
 * never touched. Never saved or replaced: VuloReset itself, its saved copy, the uploads folder
 * (handled by the runner), caches and logs.
 */
class Content {

	/**
	 * The folders whose entries are saved. `content` comes last: the others usually lie inside it.
	 *
	 * @return array<string, string> Name in the copy => live folder.
	 */
	private static function roots() {
		return array_map(
			'untrailingslashit',
			array_map(
				'wp_normalize_path',
				array(
					'plugins'    => WP_PLUGIN_DIR,
					'themes'     => get_theme_root(),
					'mu-plugins' => WPMU_PLUGIN_DIR,
					'content'    => WP_CONTENT_DIR,
				)
			)
		);
	}

	/**
	 * The names in a live or saved folder that are saved and restored.
	 *
	 * @param string $folder Folder to list.
	 * @param string $live   The live folder it stands for.
	 * @return string[]
	 * @throws \RuntimeException If it cannot be read.
	 */
	private static function entries( $folder, $live ) {
		if ( ! is_dir( $folder ) ) {
			return array();
		}

		$entries = scandir( $folder );

		if ( false === $entries ) {
			/* translators: %s: folder name. */
			throw new \RuntimeException( esc_html( sprintf( __( 'Could not read %s. Check the file permissions.', 'vuloreset' ), basename( $folder ) ) ) );
		}

		$uploads = wp_get_upload_dir();
		$keep    = array_merge(
			array_values( self::roots() ),
			array(
				VULORESET_DATA_DIR,
				$uploads['basedir'],
				WP_PLUGIN_DIR . '/' . explode( '/', VuloReset()->plugin_base )[0],
				WP_CONTENT_DIR . '/cache',
				WP_CONTENT_DIR . '/upgrade',
				WP_CONTENT_DIR . '/upgrade-temp-backup',
			)
		);
		$keep    = array_map( 'untrailingslashit', array_map( 'wp_normalize_path', $keep ) );

		return array_values(
			array_filter(
				$entries,
				function ( $entry ) use ( $live, $keep ) {
					if ( '.' === $entry || '..' === $entry || false !== strpos( $entry, '.vuloreset-' ) || '.log' === substr( $entry, -4 ) ) {
						return false;
					}

					// Left alone when it is, or holds, something that must stay.
					foreach ( $keep as $path ) {
						if ( 0 === strpos( $path . '/', $live . '/' . $entry . '/' ) ) {
							return false;
						}
					}

					return true;
				}
			)
		);
	}

	/**
	 * Size of everything save() would copy.
	 *
	 * @return int Bytes.
	 */
	public static function bytes() {
		$bytes = 0;

		foreach ( self::roots() as $live ) {
			foreach ( self::entries( $live, $live ) as $entry ) {
				$path = $live . '/' . $entry;

				if ( is_dir( $path ) && ! is_link( $path ) ) {
					$bytes += Files::measure( $path )['bytes'];
				} elseif ( is_file( $path ) ) {
					$bytes += (int) filesize( $path );
				}
			}
		}

		return $bytes;
	}

	/**
	 * Saves the content into the copy.
	 *
	 * @param string $folder Folder of the copy.
	 * @return void
	 * @throws \RuntimeException If something cannot be copied.
	 */
	public static function save( $folder ) {
		foreach ( self::roots() as $name => $live ) {
			$target = $folder . '/' . $name;

			if ( ! wp_mkdir_p( $target ) ) {
				throw new \RuntimeException( esc_html__( 'The saved copy could not be written. Check the disk space and permissions.', 'vuloreset' ) );
			}

			foreach ( self::entries( $live, $live ) as $entry ) {
				Files::copy( $live . '/' . $entry, $target . '/' . $entry );
			}
		}
	}

	/**
	 * Removes what a killed restore left beside the live entries. Call it before preparing anything.
	 *
	 * @return void
	 */
	public static function clean() {
		foreach ( self::roots() as $live ) {
			foreach ( is_dir( $live ) ? (array) scandir( $live ) : array() as $entry ) {
				if ( preg_match( '/\.vuloreset-(new|old)$/', $entry ) ) {
					Files::delete( $live . '/' . $entry );
				}
			}
		}
	}

	/**
	 * Copies what differs beside the live entries, ready to be swapped in.
	 *
	 * @param string $folder  Folder of the copy.
	 * @param array  $changes Filled as it goes: live path => prepared path, empty to remove.
	 * @return void
	 * @throws \RuntimeException If something cannot be copied.
	 */
	public static function prepare( $folder, array &$changes ) {
		foreach ( self::roots() as $name => $live ) {
			$saved = self::entries( $folder . '/' . $name, $live );

			foreach ( $saved as $entry ) {
				$from = $folder . '/' . $name . '/' . $entry;
				$to   = $live . '/' . $entry;

				if ( Files::same( $from, $to ) ) {
					continue;
				}

				if ( ! wp_mkdir_p( $live ) ) {
					throw new \RuntimeException( esc_html__( 'A folder in wp-content could not be created. Check the permissions.', 'vuloreset' ) );
				}

				$changes[ $to ] = $to . '.vuloreset-new';
				Files::copy( $from, $changes[ $to ] );
			}

			// Added since the setup: a plugin, theme or file that has to go.
			foreach ( array_diff( self::entries( $live, $live ), $saved ) as $entry ) {
				$changes[ $live . '/' . $entry ] = '';
			}
		}
	}
}
