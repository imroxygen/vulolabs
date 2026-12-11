<?php
/**
<<<<<<< HEAD
 * Webhooks package.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Main Webhooks package class.
=======
 * Webhooks class file.
 *
 * @package VuloLabs\\Webhooks
 */

namespace VuloLabs\\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Main entry point for the reusable Webhooks package.
 *
 * A consuming plugin supplies its own table name and REST namespace. Optional
 * integrations, such as logging, are provided by callbacks so this package does
 * not require a particular logging implementation.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 */
class Webhooks {

	/**
	 * Package configuration.
	 *
	 * @var array
	 */
	private $config = array();

	/**
<<<<<<< HEAD
	 * Registered package services.
	 *
	 * @var array
	 */
	private static $services = array();
=======
	 * Webhook repository.
	 *
	 * @var Repository|null
	 */
	private $repository = null;
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216

	/**
	 * Constructor.
	 *
	 * @param array $config Package configuration.
	 */
<<<<<<< HEAD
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
=======
	public function __construct( array $config = array() ) {
		$this->config = wp_parse_args(
			$config,
			array(
				'table_name'     => '',
				'rest_namespace' => '',
				'rest_base'      => 'webhooks',
				'rest_enabled'   => true,
				'logging'        => null,
			)
		);
	}

	/**
	 * Initialize the package.
	 *
	 * @return void
	 */
	public function init() {
		if ( empty( $this->config['table_name'] ) ) {
			return;
		}

		$this->repository = new Repository( $this->config['table_name'] );

		add_action( 'init', array( $this, 'install' ) );

		$events = new EventManager(
			$this->repository,
			$this->config['logging']
		);
		$events->init();

		if ( ! empty( $this->config['rest_enabled'] ) && ! empty( $this->config['rest_namespace'] ) ) {
			$rest = new RESTController(
				$this->repository,
				$this->config['rest_namespace'],
				$this->config['rest_base']
			);
			$rest->init();
		}
	}

	/**
	 * Install or upgrade the package table.
	 *
	 * @return void
	 */
	public function install() {
		$installer = new Installer( $this->config['table_name'] );
		$installer->install();
	}

	/**
	 * Get the repository instance.
	 *
	 * @return Repository|null
	 */
	public function repository() {
		return $this->repository;
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	}
}
