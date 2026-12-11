<?php
/**
 * RESTController class file.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * REST API for managing webhook subscriptions.
 */
class RESTController {

	/**
	 * Webhook repository.
	 *
	 * @var Repository
	 */
	private $repository;

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	private $namespace;

	/**
	 * REST route base.
	 *
	 * @var string
	 */
	private $rest_base;

	/**
	 * Constructor.
	 *
	 * @param Repository $repository Webhook repository.
	 * @param string     $namespace REST namespace.
	 * @param string     $rest_base REST route base.
	 */
	public function __construct( Repository $repository, $namespace, $rest_base = 'webhooks' ) {
		$this->repository = $repository;
		$this->namespace  = trim( $namespace, '/' );
		$this->rest_base  = trim( $rest_base, '/' );
	}

	/**
	 * Register REST hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register webhook routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_item' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Check REST permissions.
	 *
	 * @return bool
	 */
	public function permissions_check() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * List webhook subscriptions.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items() {
		global $wpdb;

		$items = $wpdb->get_results( 'SELECT * FROM ' . $this->repository_table_name(), ARRAY_A );

		return rest_ensure_response( $items );
	}

	/**
	 * Create a webhook subscription.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$data = $request->get_json_params();

		if ( empty( $data['url'] ) || empty( $data['topic'] ) || ! wp_http_validate_url( esc_url_raw( $data['url'] ) ) ) {
			return new \WP_Error( 'webhooks_invalid_data', 'A valid URL and topic are required.', array( 'status' => 400 ) );
		}

		$id = $this->repository->create( $data );

		if ( false === $id ) {
			return new \WP_Error( 'webhooks_create_failed', 'The webhook could not be created.', array( 'status' => 500 ) );
		}

		return rest_ensure_response( $this->repository->get( $id ) );
	}

	/**
	 * Delete a webhook subscription.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public function delete_item( \WP_REST_Request $request ) {
		$deleted = $this->repository->delete( $request->get_param( 'id' ) );

		return rest_ensure_response( array( 'success' => $deleted ) );
	}

	/**
	 * Get the repository table name.
	 *
	 * @return string
	 */
	private function repository_table_name() {
		return $this->repository->table_name();
	}
}
