<?php
/**
 * Compatibility class file.
 *
 * @package VuloLabs\PluginLifecycle
 */

namespace VuloLabs\PluginLifecycle;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless version-compatibility checks: WP core, PHP, and other plugins.
 */
class Compatibility {

	/**
	 * @param string $minimum Minimum required WP version, e.g. '6.4'.
	 * @return bool
	 */
	public static function meets_wp_version( $minimum ) {
		return version_compare( get_bloginfo( 'version' ), $minimum, '>=' );
	}

	/**
	 * @param string $minimum Minimum required PHP version, e.g. '7.4'.
	 * @return bool
	 */
	public static function meets_php_version( $minimum ) {
		return version_compare( PHP_VERSION, $minimum, '>=' );
	}

	/**
	 * @param string $basename Plugin basename, e.g. 'dokan-lite/dokan.php'.
	 * @param string $minimum  Minimum required version of that plugin.
	 * @return bool False when the plugin isn't installed at all.
	 */
	public static function meets_plugin_version( $basename, $minimum ) {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$path = WP_PLUGIN_DIR . '/' . $basename;

		if ( ! file_exists( $path ) ) {
			return false;
		}

		$data = get_plugin_data( $path, false, false );

		return ! empty( $data['Version'] ) && version_compare( $data['Version'], $minimum, '>=' );
	}
}
