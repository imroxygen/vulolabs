<?php
/**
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
 */
class Webhooks {

	/**
	 * Package configuration.
	 *
	 * @var array
	 */
	private $config = array();

	/**
	 * Webhook repository.
	 *
	 * @var Repository|null
	 */
	private $repository = null;

	/**
	 * Constructor.
	 *
	 * @param array $config Package configuration.
	 */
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
	}
}
