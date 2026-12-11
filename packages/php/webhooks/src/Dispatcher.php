<?php
/**
 * Webhook dispatcher.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Dispatches webhook events to subscribed endpoints.
 */
class Dispatcher {

	/**
	 * Constructor.
	 */
	public function __construct() {}

	/**
	 * Dispatch an event to subscribed webhooks.
	 *
	 * @param string $topic    Event topic.
	 * @param mixed  $resource Event resource or data.
	 * @return void
	 */
	public function dispatch( $topic, $resource = null ) {
		$repository = Webhooks::get_service( 'repository' );
		$sender     = Webhooks::get_service( 'sender' );
		$logger     = Webhooks::get_service( 'logger' );

		if ( ! $repository || ! $sender ) {
			return;
		}

		$webhooks = $repository->get_by_topic( $topic );

		if ( empty( $webhooks ) ) {
			return;
		}

		$payload = $this->get_payload( $topic, $resource );

		foreach ( $webhooks as $webhook ) {
			$result = $sender->send( $webhook, $payload );

			if ( empty( $result['success'] ) && $logger ) {
				$logger->log(
					'Webhook delivery failed.',
					'ERROR',
					array(
						'topic'      => $topic,
						'webhook_id' => isset( $webhook['id'] ) ? $webhook['id'] : 0,
						'error'      => isset( $result['error'] ) ? $result['error'] : 'Unknown delivery error.',
					)
				);
			}
		}
	}

	/**
	 * Build the webhook payload.
	 *
	 * @param string $topic    Event topic.
	 * @param mixed  $resource Event resource or data.
	 * @return array Webhook payload.
	 */
	private function get_payload( $topic, $resource ) {
		$data = apply_filters(
			'vulolabs_webhooks_payload_' . $topic,
			$resource,
			$resource
		);

		return array(
			'id'         => wp_generate_uuid4(),
			'event'      => $topic,
			'created_at' => gmdate( 'c' ),
			'data'       => $data,
		);
	}
}
