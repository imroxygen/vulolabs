<?php
/**
 * Webhook sender.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles webhook event dispatching and HTTP requests.
 */
class Sender {

	/**
	 * Webhooks package instance.
	 *
	 * @var Webhooks
	 */
	private $webhooks;

	/**
	 * Shared logger instance.
	 *
	 * @var object
	 */
	private $logger;

	/**
	 * Registered webhook topics.
	 *
	 * @var array
	 */
	private $topics = array();

	/**
	 * Constructor.
	 *
	 * @param Webhooks $webhooks Webhooks package instance.
	 */
	public function __construct( $webhooks ) {
		$this->webhooks = $webhooks;
		$this->logger   = $this->webhooks->get_service( 'logger' );

		$plugin_slug = $this->webhooks->get_service( 'plugin_slug' );

		$this->topics = apply_filters( $plugin_slug . '_webhooks_topics', array() );

		add_action( $plugin_slug . '_webhooks_trigger', array( $this, 'handle_event' ), 10, 2 );
	}

	/**
	 * Validate and dispatch a triggered webhook event.
	 *
	 * @param string $topic    Event topic.
	 * @param mixed  $resource Event resource or data.
	 * @return void
	 */
	public function handle_event( $topic, $resource = null ) {

		if ( ! is_string( $topic ) || ! array_key_exists( $topic, $this->topics ) ) {
			return;
		}

		$repository = $this->webhooks->get_service( 'repository' );

		if ( ! $repository ) {
			return;
		}

		$webhooks = $repository->get_webhooks( array( 'topic' => $topic, 'status' => 'active' ) );

		if ( empty( $webhooks ) || ! is_array( $webhooks ) ) {
			return;
		}

		$payload = array(
			'id'         => wp_generate_uuid4(),
			'event'      => $topic,
			'created_at' => gmdate( 'c' ),
			'data'       => $resource,
		);

		foreach ( $webhooks as $webhook ) {
			$this->send( $webhook, $payload );
		}
	}

	/**
	 * Send a webhook request.
	 *
	 * @param array $webhook Webhook configuration.
	 * @param array $payload Webhook payload.
	 * @return array Delivery result.
	 */
	public function send( $webhook, $payload ) {

		if ( ! is_array( $webhook ) || empty( $webhook['delivery_url'] ) || empty( $webhook['secret'] ) || ! is_string( $webhook['delivery_url'] ) || ! is_string( $webhook['secret'] ) ) {
			$this->logger->log( 'Invalid webhook configuration.', 'ERROR' );

			return array(
				'success' => false,
				'error'   => 'Invalid webhook configuration.',
			);
		}

		$body = wp_json_encode( $payload );

		if ( false === $body ) {
			$this->logger->log( 'Unable to encode webhook payload.', 'ERROR' );

			return array(
				'success' => false,
				'error'   => 'Unable to encode webhook payload.',
			);
		}

		$signature = hash_hmac( 'sha256', $body, $webhook['secret'] );

		$response = wp_safe_remote_post(
			$webhook['delivery_url'],
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'         => 'application/json',
					'X-VuloLabs-Signature' => 'sha256=' . $signature,
					'X-VuloLabs-Event'     => isset( $payload['event'] ) ? $payload['event'] : '',
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();

			$this->logger->log( $error, 'ERROR' );

			return array(
				'success' => false,
				'error'   => $error,
			);
		}

		$status_code   = wp_remote_retrieve_response_code( $response );
		$success       = $status_code >= 200 && $status_code < 300;
		$response_body = wp_remote_retrieve_body( $response );

		$this->logger->log(
			$success ? 'Webhook delivered successfully.' : 'Webhook delivery failed.',
			$success ? 'INFO' : 'ERROR',
			array(
				'type'             => 'webhook',
				'event'            => isset( $payload['event'] ) ? $payload['event'] : '',
				'delivery_url'     => $webhook['delivery_url'],
				'status_code'      => $status_code,
				'request_payload'  => $payload,
				'response_payload' => $response_body,
			)
		);

		return array(
			'success'     => $success,
			'status_code' => $status_code,
			'response'    => $response_body,
		);
	}
}
