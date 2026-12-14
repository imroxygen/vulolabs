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
	 * Create webhook subscriptions.
	 *
	 * Creates one database row for each selected topic.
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

		$event_manager = $this->webhooks->get_service( 'event_manager' );
		$repository    = $this->webhooks->get_service( 'repository' );
		$topics        = $event_manager->get_topics();

		$selected_topics = array_unique( $data['topics'] );

		foreach ( $selected_topics as $topic ) {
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

		$secret = ! empty( $data['secret'] ) ? sanitize_text_field( $data['secret'] ) : wp_generate_password( 32, false );

		$created_ids = array();

		foreach ( $selected_topics as $topic ) {
			$id = $repository->create(
				array(
					'user_id'      => get_current_user_id(),
					'name'         => sanitize_text_field( $data['name'] ),
					'delivery_url' => esc_url_raw( $data['delivery_url'] ),
					'secret'       => $secret,
					'topic'        => sanitize_text_field( $topic ),
					'status'       => 'active',
				)
			);

			if ( false === $id ) {
				foreach ( $created_ids as $created_id ) {
					$repository->delete( $created_id );
				}

				return new \WP_Error(
					'rest_webhook_create_failed',
					__( 'Unable to create webhook subscriptions.', 'vulolabs-webhooks' ),
					array( 'status' => 500 )
				);
			}

			$created_ids[] = $id;
		}

		return rest_ensure_response(
			array(
				'ids'    => $created_ids,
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
		$webhook = $repository->get_webhooks( array( 'id' => $id ) );

		if ( empty( $webhook ) || (int) $webhook['user_id'] !== get_current_user_id() ) {
			return new \WP_Error(
				'rest_webhook_not_found',
				__( 'Webhook not found.', 'vulolabs-webhooks' ),
				array( 'status' => 404 )
			);
		}

		$data = $request->get_json_params();

		if ( ! is_array( $data ) || empty( $data ) ) {
			return new \WP_Error(
				'rest_invalid_webhook',
				__( 'Invalid webhook data.', 'vulolabs-webhooks' ),
				array( 'status' => 400 )
			);
		}

		if ( isset( $data['topic'] ) ) {
			$event_manager = $this->webhooks->get_service( 'event_manager' );
			$topics        = $event_manager->get_topics();

			if ( ! is_string( $data['topic'] ) || ! array_key_exists( $data['topic'], $topics ) ) {
				return new \WP_Error(
					'rest_invalid_topic',
					__( 'The selected topic is invalid.', 'vulolabs-webhooks' ),
					array( 'status' => 400 )
				);
			}

			$data['topic'] = sanitize_text_field( $data['topic'] );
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

		if ( isset( $data['secret'] ) && '' !== $data['secret'] ) {
			$data['secret'] = sanitize_text_field( $data['secret'] );
		} else {
			unset( $data['secret'] );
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
