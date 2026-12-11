<?php
/**
<<<<<<< HEAD
 * Webhooks REST controller.
=======
 * RESTController class file.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

<<<<<<< HEAD
/**
 * Handles webhook REST API endpoints.
=======
defined( 'ABSPATH' ) || exit;

/**
 * REST API for managing webhook subscriptions.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 */
class RESTController {

	/**
<<<<<<< HEAD
=======
	 * Webhook repository.
	 *
	 * @var Repository
	 */
	private $repository;

	/**
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	 * REST namespace.
	 *
	 * @var string
	 */
	private $namespace;

	/**
<<<<<<< HEAD
	 * REST base.
	 *
	 * @var string
	 */
	private $rest_base = 'webhooks';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = Webhooks::get_service( 'rest_namespace' );

=======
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
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
<<<<<<< HEAD
	 * Register REST routes.
=======
	 * Register webhook routes.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
<<<<<<< HEAD
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
=======
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
<<<<<<< HEAD
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
=======
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_item' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
				),
			)
		);
	}

	/**
<<<<<<< HEAD
	 * Check REST API permissions.
	 *
	 * @return bool|\WP_Error
	 */
	public function check_permission() {
		return apply_filters( 'vulolabs_webhooks_rest_permission', current_user_can( 'manage_options' ) );
	}

	/**
	 * Get current user's webhooks.
=======
	 * Check REST permissions.
	 *
	 * @return bool
	 */
	public function permissions_check() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * List webhook subscriptions.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items() {
<<<<<<< HEAD
		$repository = Webhooks::get_service( 'repository' );
		$webhooks   = $repository->get_by_user( get_current_user_id() );

		foreach ( $webhooks as &$webhook ) {
			unset( $webhook['secret'] );
		}

		unset( $webhook );

		return rest_ensure_response( $webhooks );
	}

	/**
	 * Create a webhook.
=======
		global $wpdb;

		$items = $wpdb->get_results( 'SELECT * FROM ' . $this->repository_table_name(), ARRAY_A );

		return rest_ensure_response( $items );
	}

	/**
	 * Create a webhook subscription.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
<<<<<<< HEAD
	public function create_item( $request ) {
		$data = $request->get_json_params();

		if ( ! is_array( $data ) || empty( $data['name'] ) || empty( $data['delivery_url'] ) || empty( $data['topics'] ) ) {
			return new \WP_Error(
				'rest_invalid_webhook',
				__( 'Name, delivery URL, and topics are required.', 'vulolabs-webhooks' ),
				array( 'status' => 400 )
			);
		}

		if ( ! is_array( $data['topics'] ) ) {
			return new \WP_Error(
				'rest_invalid_topics',
				__( 'Topics must be an array.', 'vulolabs-webhooks' ),
				array( 'status' => 400 )
			);
		}

		$topics = ( new EventManager() )->get_topics();

		foreach ( $data['topics'] as $topic ) {
			if ( ! is_string( $topic ) || ! array_key_exists( $topic, $topics ) ) {
				return new \WP_Error(
					'rest_invalid_topic',
					__( 'One or more selected topics are invalid.', 'vulolabs-webhooks' ),
					array( 'status' => 400 )
				);
			}
		}

		if ( ! wp_http_validate_url( $data['delivery_url'] ) ) {
			return new \WP_Error(
				'rest_invalid_delivery_url',
				__( 'Please provide a valid delivery URL.', 'vulolabs-webhooks' ),
				array( 'status' => 400 )
			);
		}

		$secret = wp_generate_password( 32, false );

		$id = Webhooks::get_service( 'repository' )->create(
			array(
				'user_id'      => get_current_user_id(),
				'name'         => sanitize_text_field( $data['name'] ),
				'delivery_url' => esc_url_raw( $data['delivery_url'] ),
				'secret'       => $secret,
				'topics'       => $data['topics'],
				'status'       => 'active',
			)
		);

		if ( false === $id ) {
			return new \WP_Error(
				'rest_webhook_create_failed',
				__( 'Unable to create webhook.', 'vulolabs-webhooks' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'id'     => $id,
				'secret' => $secret,
			)
		);
	}

	/**
	 * Update a webhook.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		$id         = absint( $request['id'] );
		$repository = Webhooks::get_service( 'repository' );
		$webhook    = $repository->get( $id );

		if ( empty( $webhook ) || (int) $webhook['user_id'] !== get_current_user_id() ) {
			return new \WP_Error(
				'rest_webhook_not_found',
				__( 'Webhook not found.', 'vulolabs-webhooks' ),
				array( 'status' => 404 )
			);
		}

		$data = $request->get_json_params();

		if ( ! is_array( $data ) ) {
			return new \WP_Error(
				'rest_invalid_webhook',
				__( 'Invalid webhook data.', 'vulolabs-webhooks' ),
				array( 'status' => 400 )
			);
		}

		if ( isset( $data['topics'] ) ) {
			if ( ! is_array( $data['topics'] ) ) {
				return new \WP_Error(
					'rest_invalid_topics',
					__( 'Topics must be an array.', 'vulolabs-webhooks' ),
					array( 'status' => 400 )
				);
			}

			$topics = ( new EventManager() )->get_topics();

			foreach ( $data['topics'] as $topic ) {
				if ( ! is_string( $topic ) || ! array_key_exists( $topic, $topics ) ) {
					return new \WP_Error(
						'rest_invalid_topic',
						__( 'One or more selected topics are invalid.', 'vulolabs-webhooks' ),
						array( 'status' => 400 )
					);
				}
			}
		}

		if ( isset( $data['delivery_url'] ) ) {
			if ( ! wp_http_validate_url( $data['delivery_url'] ) ) {
				return new \WP_Error(
					'rest_invalid_delivery_url',
					__( 'Please provide a valid delivery URL.', 'vulolabs-webhooks' ),
					array( 'status' => 400 )
				);
			}

			$data['delivery_url'] = esc_url_raw( $data['delivery_url'] );
		}

		if ( isset( $data['name'] ) ) {
			$data['name'] = sanitize_text_field( $data['name'] );
		}

		$updated = $repository->update( $id, $data );

		if ( false === $updated ) {
			return new \WP_Error(
				'rest_webhook_update_failed',
				__( 'Unable to update webhook.', 'vulolabs-webhooks' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'updated' => true,
			)
		);
	}

	/**
	 * Delete a webhook.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( $request ) {
		$id         = absint( $request['id'] );
		$repository = Webhooks::get_service( 'repository' );
		$webhook    = $repository->get( $id );

		if ( empty( $webhook ) || (int) $webhook['user_id'] !== get_current_user_id() ) {
			return new \WP_Error(
				'rest_webhook_not_found',
				__( 'Webhook not found.', 'vulolabs-webhooks' ),
				array( 'status' => 404 )
			);
		}

		$deleted = $repository->delete( $id );

		if ( false === $deleted ) {
			return new \WP_Error(
				'rest_webhook_delete_failed',
				__( 'Unable to delete webhook.', 'vulolabs-webhooks' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'deleted' => true,
			)
		);
=======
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
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	}
}
