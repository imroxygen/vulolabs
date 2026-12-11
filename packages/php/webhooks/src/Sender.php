<?php
/**
 * Sender class file.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Sends signed webhook requests using the WordPress HTTP API.
 */
class Sender {

	/**
	 * Send a webhook request.
	 *
	 * @param array $webhook Webhook configuration.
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
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'       => 'application/json',
					'X-VuloLabs-Event'   => sanitize_text_field( $webhook['topic'] ),
					'X-VuloLabs-Signature' => 'sha256=' . $signature,
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'status_code' => (int) wp_remote_retrieve_response_code( $response ),
			'body'        => wp_remote_retrieve_body( $response ),
			'headers'     => wp_remote_retrieve_headers( $response )->getAll(),
		);
	}
}
