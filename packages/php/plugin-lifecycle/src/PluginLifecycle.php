<?php
/**
 * PluginLifecycle class file.
 *
 * @package VuloLabs\PluginLifecycle
 */

namespace VuloLabs\PluginLifecycle;

defined( 'ABSPATH' ) || exit;

/**
 * Main entry point for the shared Plugin Lifecycle package. One singleton per request, shared
 * by every consuming plugin - MultiVendorX, CatalogX, Notifima, VuloForm, or any other VuloLabs
 * plugin. Each consuming plugin gets its own `Deactivation` instance, scoped by its own slug, so
 * no plugin's pending requests, options or hooks are shared with another's:
 *
 *     PluginLifecycle::instance()->deactivation( 'multivendorx' )->request( 'dokan-lite/dokan.php', [
 *         'source'      => 'multivendorx',
 *         'title'       => 'Migration complete',
 *         'description' => 'Your marketplace data has been migrated. Deactivate Dokan now?',
 *     ] );
 *
 * @package VuloLabs\PluginLifecycle
 */
class PluginLifecycle {

	/** @var self|null */
	private static $instance = null;

	/** Deactivation instances, one per consuming plugin, keyed by its slug. @var array<string, Deactivation> */
	private $deactivations = array();

	/** Upgrade instances, one per consuming plugin, keyed by its slug. @var array<string, Upgrade> */
	private $upgrades = array();

	/** Private constructor - use instance(). */
	private function __construct() {}

	/** Get (and lazily create) the shared instance. */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Get (and lazily create) the Deactivation instance for a consuming plugin.
	 *
	 * @param string $prefix Consuming plugin's own slug, e.g. 'multivendorx'.
	 * @return Deactivation
	 */
	public function deactivation( $prefix ) {
		$prefix = sanitize_key( $prefix );

		if ( ! isset( $this->deactivations[ $prefix ] ) ) {
			$this->deactivations[ $prefix ] = new Deactivation( $prefix );
		}

		return $this->deactivations[ $prefix ];
	}

	/**
	 * Get (and lazily create) the Upgrade instance for a consuming plugin.
	 *
	 * @param string $prefix Consuming plugin's own slug, e.g. 'multivendorx'.
	 * @return Upgrade
	 */
	public function upgrade( $prefix ) {
		$prefix = sanitize_key( $prefix );

		if ( ! isset( $this->upgrades[ $prefix ] ) ) {
			$this->upgrades[ $prefix ] = new Upgrade( $prefix );
		}

		return $this->upgrades[ $prefix ];
	}
}
