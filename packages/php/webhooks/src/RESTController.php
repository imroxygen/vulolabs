<?php
/**
 * Webhooks REST controller.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles webhook REST API endpoints.
 */
class RESTController {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	private $namespace;

	/**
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

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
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
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Check REST API permissions.
	 *
	 * @return bool|\WP_Error
	 */
	public function check_permission() {
		return apply_filters(
			'vulolabs_webhooks_rest_permission',
			current_user_can( 'manage_options' )
		);
	}

	/**
	 * Get current user's webhooks.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items() {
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
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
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
	}
}
