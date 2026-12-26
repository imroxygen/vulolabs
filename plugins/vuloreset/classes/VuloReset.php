<?php
/**
 * VuloReset class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstraps the plugin and holds its shared services.
 */
final class VuloReset {

	/**
	 * Single instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Shared class instances and values.
	 *
	 * @var array
	 */
	private $container = array();

	/**
	 * Constructor.
	 *
	 * @param string $file Main plugin file path.
	 */
	public function __construct( $file ) {
		require_once trailingslashit( dirname( $file ) ) . 'config.php';

		$this->container['plugin_url']     = trailingslashit( plugins_url( '', $file ) );
		$this->container['plugin_path']    = trailingslashit( dirname( $file ) );
		$this->container['plugin_base']    = plugin_basename( $file );
		$this->container['version']        = VULORESET_PLUGIN_VERSION;
		$this->container['rest_namespace'] = 'vuloreset/v1';

		register_activation_hook( $file, array( Install::class, 'activate' ) );
		register_deactivation_hook( $file, array( Install::class, 'deactivate' ) );
		register_uninstall_hook( $file, array( Install::class, 'uninstall' ) );

		add_filter( 'cron_schedules', array( Schedule\Scheduler::class, 'intervals' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- five minutes, to notice a due reset.
		add_action( 'plugins_loaded', array( $this, 'init_plugin' ) );
	}

	/**
	 * Boots once every active plugin has loaded.
	 *
	 * @return void
	 */
	public function init_plugin() {
		add_action( 'init', array( $this, 'init_classes' ), 0 );
	}

	/**
	 * Instantiates the core classes.
	 *
	 * @return void
	 */
	public function init_classes() {
		// One reset replaces the whole database, which on a network is every site at once.
		if ( is_multisite() ) {
			return;
		}

		$this->container['store']     = new Snapshot\Store( VULORESET_DATA_DIR );
		$this->container['settings']  = new Settings\Settings();
		$this->container['access']    = new Security\Access();
		$this->container['runner']    = new Jobs\Runner();
		$this->container['scheduler'] = new Schedule\Scheduler();
		$this->container['admin']     = new Admin();
		$this->container['rest']      = new Rest();

		do_action( 'vuloreset_loaded' );
	}

	/**
	 * Magic getter for the container.
	 *
	 * @param string $key Container key.
	 * @return mixed
	 * @throws \Exception If the key does not exist.
	 */
	public function __get( $key ) {
		if ( array_key_exists( $key, $this->container ) ) {
			return $this->container[ $key ];
		}

		throw new \Exception( sprintf( 'Call to unknown class %s.', esc_html( $key ) ) );
	}

	/**
	 * Magic isset for the container.
	 *
	 * @param string $key Container key.
	 * @return bool
	 */
	public function __isset( $key ) {
		return array_key_exists( $key, $this->container );
	}

	/**
	 * Returns the single instance.
	 *
	 * @param string $file Main plugin file path.
	 * @return self
	 */
	public static function init( $file ) {
		if ( null === self::$instance ) {
			self::$instance = new self( $file );
		}

		return self::$instance;
	}
}
