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
		self::$services = array(
			'table_name'     => $this->config['table_name'],
			'rest_namespace' => $this->config['rest_namespace'],
			'plugin_name'    => $this->config['plugin_name'],
			'logger'         => $this->config['logger'],
		);

		add_action( 'init', array( $this, 'initialize' ), 5 );
	}

	/**
	 * Initialize the webhook package.
	 *
	 * @return void
	 */
	public function initialize() {

		// Prevent duplicate initialization.
		if ( isset( self::$services['initialized'] ) ) {
			return;
		}

		// First create or upgrade the database table.
		$installer = new Installer();
		$installer->install();

		self::$services['installer'] = $installer;

		// Initialize remaining services.
		self::$services['repository']      = new Repository();
		self::$services['sender']          = new Sender();
		self::$services['dispatcher']      = new Dispatcher();
		self::$services['event_manager']   = new EventManager();
		self::$services['rest_controller'] = new RESTController();

		self::$services['initialized'] = true;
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
