<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Ai;

use VuloCart\AI\AiClient;
use VuloCart\AI\VuloCloudConnection;
use VuloCart\RestAPI\AdminOnly;
use VuloCart\RestAPI\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Ai module Rest class - the VuloCloud connection (status, connect
 * URL, disconnect) and the usage log, all `manage_options`-gated.
 *
 * @class       Rest class
 * @version     2.0.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

	use AdminOnly;
	use Routes;

	/**
	 * @var string
	 */
	protected $rest_base = 'vulocloud-ai-connection';

	/**
	 * @var VuloCloudConnection
	 */
	private $connection;

	/**
	 * @var AiClient
	 */
	private $ai_client;

	/**
	 * Receives the VuloCloud connection and the AI client that owns the usage log, and registers the AI routes on
	 * rest_api_init.
	 */
	public function __construct( VuloCloudConnection $connection, AiClient $ai_client ) {
		$this->connection = $connection;
		$this->ai_client  = $ai_client;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the AI routes: connection status, authorize URL, disconnect and usage.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$this->add_routes(
			array(
				array( \WP_REST_Server::READABLE, '/' . $this->rest_base, 'get_status' ),
				array( \WP_REST_Server::READABLE, '/' . $this->rest_base . '/broker-authorize-url', 'get_authorize_url' ),
				array( \WP_REST_Server::CREATABLE, '/' . $this->rest_base . '/disconnect', 'disconnect' ),
				array( \WP_REST_Server::READABLE, '/ai/usage', 'get_usage' ),
			)
		);
	}

	/**
	 * Returns whether this site is connected to VuloCloud and how many credits remain.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_status() {
		return rest_ensure_response( array( 'vulocloud_status' => $this->connection->get_status() ) );
	}

	/**
	 * Returns the VuloCloud URL the admin should visit to connect this site, or an error when the build has no
	 * VuloCloud URL.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_authorize_url() {
		$url = $this->connection->get_authorize_url();

		if ( ! $url ) {
			return new \WP_Error( 'vulocart_vulocloud_not_configured', __( 'VuloCloud isn’t configured for this build yet.', 'vulocart' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'url' => $url ) );
	}

	/**
	 * Removes the VuloCloud connection from this site.
	 *
	 * @return \WP_REST_Response
	 */
	public function disconnect() {
		$this->connection->disconnect();

		return rest_ensure_response( array( 'disconnected' => true ) );
	}

	/**
	 * Returns the AI usage totals and the 50 most recent AI requests.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_usage() {
		return rest_ensure_response(
			array(
				'summary' => $this->ai_client->get_summary(),
				'recent'  => $this->ai_client->list_recent( 50 ),
			)
		);
	}
}
