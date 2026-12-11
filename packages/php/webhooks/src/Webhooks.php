<?php
/**
 * Webhooks package.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Main Webhooks package class.
 */
class Webhooks {

	/**
	 * Package configuration.
	 *
	 * @var array
	 */
	private $config = array();

	/**
	 * Registered package services.
	 *
	 * @var array
	 */
	private static $services = array();

	/**
	 * Constructor.
	 *
	 * @param array $config Package configuration.
	 */
	public function __construct( $config = array() ) {
		$this->config = $config;

		if ( empty( $this->config['table_name'] ) || empty( $this->config['rest_namespace'] ) || empty( $this->config['plugin_name'] ) || empty( $this->config['logger'] ) ) {
			return;
		}

		// Register package configuration.
		$this->services = array(
			'table_name'     => $this->config['table_name'],
			'rest_namespace' => $this->config['rest_namespace'],
			'plugin_name'    => $this->config['plugin_name'],
			'logger'         => $this->config['logger'],
		);

		// Load package services after plugins are loaded.
		add_action( 'plugins_loaded', array( $this, 'load_services' ) );
	}

	/**
	 * Load package services.
	 *
	 * @return void
	 */
	public function load_services() {
		$this->services['installer']        = new Installer();
		$this->services['repository']       = new Repository();
		$this->services['sender']           = new Sender();
		$this->services['dispatcher']       = new Dispatcher();
		$this->services['event_manager']    = new EventManager();
        $this->services['rest_controller']  = new RESTController();
	}

	/**
	 * Get a registered service.
	 *
	 * @param string $service Service key.
	 * @return mixed|null
	 */
	public static function get_service( $service ) {
		return isset( self::$services[ $service ] ) ? self::$services[ $service ] : null;
	}
}
