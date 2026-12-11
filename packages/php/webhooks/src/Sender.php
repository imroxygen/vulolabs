<?php
/**
<<<<<<< HEAD
 * Webhook sender.
=======
 * Sender class file.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

<<<<<<< HEAD
/**
 * Handles webhook HTTP requests.
=======
defined( 'ABSPATH' ) || exit;

/**
 * Sends signed webhook requests using the WordPress HTTP API.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 */
class Sender {

	/**
	 * Send a webhook request.
	 *
	 * @param array $webhook Webhook configuration.
<<<<<<< HEAD
	 * @param array $payload Webhook payload.
	 * @return array Delivery result.
	 */
	public function send( $webhook, $payload ) {

		$logger = Webhooks::get_service( 'logger' );

		if ( empty( $webhook['delivery_url'] ) || empty( $webhook['secret'] ) ) {
			$logger->log( 'Invalid webhook configuration.', 'ERROR' );

			return array(
				'success' => false,
				'error'   => 'Invalid webhook configuration.',
			);
		}

		$body = wp_json_encode( $payload );

		if ( false === $body ) {
			$logger->log( 'Unable to encode webhook payload.', 'ERROR' );

			return array(
				'success' => false,
				'error'   => 'Unable to encode webhook payload.',
			);
		}

		$signature = hash_hmac( 'sha256', $body, $webhook['secret'] );

		$response = wp_remote_post(
			$webhook['delivery_url'],
=======
	 * @param array $payload Event payload.
	 * @return array|\WP_Error
	 */
	public function send( array $webhook, array $payload ) {
		$url = esc_url_raw( $webhook['url'] );

		if ( ! wp_http_validate_url( $url ) ) {
			return new \WP_Error( 'webhooks_invalid_url', 'The webhook URL is invalid.' );
		}

		$body      = wp_json_encode( $payload );
		$signature = hash_hmac( 'sha256', $body, (string) $webhook['secret'] );
		$response  = wp_safe_remote_post(
			$url,
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
<<<<<<< HEAD
					'Content-Type'         => 'application/json',
					'X-VuloLabs-Signature' => 'sha256=' . $signature,
					'X-VuloLabs-Event'     => isset( $payload['event'] ) ? $payload['event'] : '',
=======
					'Content-Type'       => 'application/json',
					'X-VuloLabs-Event'   => sanitize_text_field( $webhook['topic'] ),
					'X-VuloLabs-Signature' => 'sha256=' . $signature,
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
<<<<<<< HEAD
			$error = $response->get_error_message();

			$logger->log( $error, 'ERROR' );

			return array(
				'success' => false,
				'error'   => $error,
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$success     = $status_code >= 200 && $status_code < 300;

		$logger->log(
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
=======
			return $response;
		}

		return array(
			'status_code' => (int) wp_remote_retrieve_response_code( $response ),
			'body'        => wp_remote_retrieve_body( $response ),
			'headers'     => wp_remote_retrieve_headers( $response )->getAll(),
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
		);
	}
}
