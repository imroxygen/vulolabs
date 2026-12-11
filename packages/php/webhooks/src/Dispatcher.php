<?php
/**
<<<<<<< HEAD
 * Webhook dispatcher.
=======
 * Dispatcher class file.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

<<<<<<< HEAD
/**
 * Dispatches webhook events to subscribed endpoints.
=======
defined( 'ABSPATH' ) || exit;

/**
 * Coordinates delivery of an event to one webhook.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 */
class Dispatcher {

	/**
<<<<<<< HEAD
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
=======
	 * Optional logging callback.
	 *
	 * @var callable|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param callable|null $logger Optional logging callback.
	 */
	public function __construct( $logger = null ) {
		$this->logger = is_callable( $logger ) ? $logger : null;
	}

	/**
	 * Deliver a payload to a webhook.
	 *
	 * @param array $webhook Webhook configuration.
	 * @param array $payload Event payload.
	 * @return array|WP_Error
	 */
	public function deliver( array $webhook, array $payload ) {
		$sender = new Sender();
		$result = $sender->send( $webhook, $payload );

		if ( null !== $this->logger ) {
			call_user_func(
				$this->logger,
				array(
					'event'      => $webhook['topic'],
					'webhook_id' => (int) $webhook['id'],
					'url'        => $webhook['url'],
					'request'    => $payload,
					'response'   => is_wp_error( $result ) ? $result->get_error_message() : $result,
					'status'     => is_wp_error( $result ) ? 'failed' : 'success',
					'attempt'    => 1,
				)
			);
		}

		return $result;
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	}
}
