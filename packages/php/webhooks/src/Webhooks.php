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
	private $services = array();

	/**
	 * Initialization status.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Constructor.
	 *
	 * @param array $config Package configuration.
	 */
	public function __construct( $config = array() ) {
		$this->config = $config;

		if ( empty( $this->config['table_name'] ) || empty( $this->config['rest_namespace'] ) || empty( $this->config['plugin_slug'] ) || empty( $this->config['logger'] ) ) {
			return;
		}

		// Register package configuration.
		$this->services = array(
			'table_name'     => $this->config['table_name'],
			'rest_namespace' => $this->config['rest_namespace'],
			'plugin_slug'    => sanitize_key( $this->config['plugin_slug'] ),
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
		if ( $this->initialized ) {
			return;
		}

		$this->initialized = true;

		// First create or upgrade the database table.
		$installer = new Installer( $this );
		$installer->install();

		$this->services['installer'] = $installer;

		// Initialize remaining services.
		$this->services['repository']      = new Repository( $this );
		$this->services['sender']          = new Sender( $this );
		$this->services['dispatcher']      = new Dispatcher( $this );
		$this->services['event_manager']   = new EventManager( $this );
		$this->services['rest_controller'] = new RESTController( $this );
	}

	/**
	 * Get a registered service.
	 *
	 * @param string $service Service key.
	 * @return mixed|null
	 */
	public function get_service( $service ) {
		return isset( $this->services[ $service ] ) ? $this->services[ $service ] : null;
	}
}
