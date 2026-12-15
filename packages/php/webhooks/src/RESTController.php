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
	 * Webhooks package instance.
	 *
	 * @var Webhooks
	 */
	private $webhooks;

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
	 *
	 * @param Webhooks $webhooks Webhooks package instance.
	 */
	public function __construct( $webhooks ) {
		$this->webhooks = $webhooks;
		$this->namespace = $this->webhooks->get_service( 'rest_namespace' );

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
		$plugin_slug = $this->webhooks->get_service( 'plugin_slug' );

		return apply_filters(
			$plugin_slug . '_webhooks_rest_permission',
			current_user_can( 'manage_options' )
		);
	}

	/**
	 * Get current user's webhooks.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public function get_items( $request ) {
		$repository = $this->webhooks->get_service( 'repository' );
		$user_id    = get_current_user_id();
		$limit      = $request->get_param( 'limit' );
		$offset     = absint( $request->get_param( 'offset' ) );

		if ( null !== $limit ) {
			$limit = min( 100, max( 1, absint( $limit ) ) );
		}

		$webhooks = $repository->get_webhooks( array( 'user_id' => $user_id, 'limit' => $limit, 'offset' => $offset ) );
		$total    = $repository->get_webhooks( array( 'user_id' => $user_id, 'count' => true ) );

		$response = rest_ensure_response( $webhooks );
		$response->header( 'X-WP-Total', $total );

		return $response;
	}

	/**
	 * Create a webhook subscription.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		$data = $request->get_json_params();

		if ( ! is_array( $data ) || empty( $data['name'] ) || empty( $data['delivery_url'] ) || empty( $data['topic'] ) ) {
			return new \WP_Error(
				'rest_invalid_webhook',
				'Name, delivery URL, and topic are required.',
				array( 'status' => 400 )
			);
		}

		$repository = $this->webhooks->get_service( 'repository' );

		if ( ! wp_http_validate_url( $data['delivery_url'] ) ) {
			return new \WP_Error(
				'rest_invalid_delivery_url',
				'Please provide a valid delivery URL.',
				array( 'status' => 400 )
			);
		}

		$status = isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'active';

		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return new \WP_Error(
				'rest_invalid_status',
				'The selected status is invalid.',
				array( 'status' => 400 )
			);
		}

		$secret = ! empty( $data['secret'] ) ? sanitize_text_field( $data['secret'] ) : wp_generate_password( 32, false );

		$id = $repository->create(
			array(
				'user_id'      => get_current_user_id(),
				'name'         => sanitize_text_field( $data['name'] ),
				'delivery_url' => esc_url_raw( $data['delivery_url'] ),
				'secret'       => $secret,
				'topic'        => sanitize_text_field( $data['topic'] ),
				'status'       => $status,
			)
		);

		if ( false === $id ) {
			return new \WP_Error(
				'rest_webhook_create_failed',
				'Unable to create webhook subscription.',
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
	 * Update a webhook subscription.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		$id         = absint( $request['id'] );
		$repository = $this->webhooks->get_service( 'repository' );
		$webhook    = $repository->get_webhooks( array( 'id' => $id ) );

		if ( empty( $webhook ) || (int) $webhook['user_id'] !== get_current_user_id() ) {
			return new \WP_Error(
				'rest_webhook_not_found',
				'Webhook not found.',
				array( 'status' => 404 )
			);
		}

		$data = $request->get_json_params();

		if ( ! is_array( $data ) || empty( $data ) ) {
			return new \WP_Error(
				'rest_invalid_webhook',
				'Invalid webhook data.',
				array( 'status' => 400 )
			);
		}

		if ( isset( $data['name'] ) ) {
			$data['name'] = sanitize_text_field( $data['name'] );
		}

		if ( isset( $data['delivery_url'] ) && ! wp_http_validate_url( $data['delivery_url'] ) ) {
			return new \WP_Error(
				'rest_invalid_delivery_url',
				'Please provide a valid delivery URL.',
				array( 'status' => 400 )
			);
		}

		if ( isset( $data['delivery_url'] ) ) {
			$data['delivery_url'] = esc_url_raw( $data['delivery_url'] );
		}

		if ( isset( $data['topic'] ) ) {
			$data['topic'] = sanitize_text_field( $data['topic'] );
		}

		if ( isset( $data['status'] ) ) {
			$data['status'] = sanitize_key( $data['status'] );

			if ( ! in_array( $data['status'], array( 'active', 'inactive' ), true ) ) {
				return new \WP_Error(
					'rest_invalid_status',
					'The selected status is invalid.',
					array( 'status' => 400 )
				);
			}
		}

		if ( isset( $data['secret'] ) && '' !== $data['secret'] ) {
			$data['secret'] = sanitize_text_field( $data['secret'] );
		} else {
			unset( $data['secret'] );
		}

		$updated = $repository->update( $id, $data );

		if ( false === $updated ) {
			return new \WP_Error(
				'rest_webhook_update_failed',
				'Unable to update webhook.',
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
	 * Delete a webhook subscription.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( $request ) {
		$id         = absint( $request['id'] );
		$repository = $this->webhooks->get_service( 'repository' );
		$webhook = $repository->get_webhooks( array( 'id' => $id ) );

		if ( empty( $webhook ) || (int) $webhook['user_id'] !== get_current_user_id() ) {
			return new \WP_Error(
				'rest_webhook_not_found',
				'Webhook not found.',
				array( 'status' => 404 )
			);
		}

		$deleted = $repository->delete( $id );

		if ( false === $deleted ) {
			return new \WP_Error(
				'rest_webhook_delete_failed',
				'Unable to delete webhook.',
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
