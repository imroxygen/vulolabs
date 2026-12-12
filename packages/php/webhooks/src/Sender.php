<?php
/**
 * Webhook sender.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles webhook HTTP requests.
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
	 * Constructor.
	 *
	 * @param Webhooks $webhooks Webhooks package instance.
	 */
	public function __construct( $webhooks ) {
		$this->webhooks = $webhooks;
		$this->logger   = $this->webhooks->get_service( 'logger' );
	}

	/**
	 * Send a webhook request.
	 *
	 * @param array $webhook Webhook configuration.
	 * @param array $payload Webhook payload.
	 * @return array Delivery result.
	 */
	public function send( $webhook, $payload ) {

		if ( empty( $webhook['delivery_url'] ) || empty( $webhook['secret'] ) ) {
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

		$response = wp_remote_post(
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

		$status_code = wp_remote_retrieve_response_code( $response );
		$success     = $status_code >= 200 && $status_code < 300;

		$this->logger->log(
			$success ? 'Webhook delivered successfully.' : 'Webhook delivery failed.',
			$success ? 'INFO' : 'ERROR',
			array(
				'event'       => isset( $payload['event'] ) ? $payload['event'] : '',
				'status_code' => $status_code,
			)
		);

		return array(
			'success'     => $success,
			'status_code' => $status_code,
			'response'    => wp_remote_retrieve_body( $response ),
		);
	}
}
