<?php
/**
 * Upgrade class file.
 *
 * @package VuloLabs\PluginLifecycle
 */

namespace VuloLabs\PluginLifecycle;

defined( 'ABSPATH' ) || exit;

/**
 * Fires a callback once when a consuming plugin's stored version differs from its current one.
 * Scoped per plugin, like Deactivation - its own option, not shared with any other plugin.
 */
class Upgrade {

	/** Option holding this plugin's last-seen version. */
	private $option;

	/**
	 * @param string $prefix Consuming plugin's own slug, e.g. 'multivendorx'.
	 */
	public function __construct( $prefix ) {
		$this->option = sanitize_key( $prefix ) . '_plugin_lifecycle_version';
	}

	/**
	 * @param string   $current_version Plugin's current version.
	 * @param callable $callback        Called as $callback( $previous_version, $current_version )
	 *                                  when they differ. $previous_version is '' on first run.
	 */
	public function check( $current_version, callable $callback ) {
		$previous_version = (string) get_option( $this->option, '' );

		if ( $previous_version === $current_version ) {
			return;
		}

		$callback( $previous_version, $current_version );

		update_option( $this->option, $current_version, false );
	}
}
