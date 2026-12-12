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
	 * Webhooks package instance.
	 *
	 * @var Webhooks
	 */
	private $webhooks;

	/**
	 * Constructor.
	 *
	 * @param Webhooks $webhooks Webhooks package instance.
	 */
	public function __construct( $webhooks ) {
		$this->webhooks = $webhooks;
	}

	/**
	 * Dispatch an event to subscribed webhooks.
	 *
	 * @param string $topic    Event topic.
	 * @param mixed  $resource Event resource or data.
	 * @return void
	 */
	public function dispatch( $topic, $resource = null ) {
		$repository = $this->webhooks->get_service( 'repository' );
		$sender     = $this->webhooks->get_service( 'sender' );

		if ( ! $repository || ! $sender ) {
			return;
		}

		$webhooks = $repository->get_by_topic( $topic );

		if ( empty( $webhooks ) ) {
			return;
		}

		$payload = $this->get_payload( $topic, $resource );

		foreach ( $webhooks as $webhook ) {
			$sender->send( $webhook, $payload );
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
		$plugin_slug = $this->webhooks->get_service( 'plugin_slug' );

		$data = apply_filters(
			$plugin_slug . '_webhooks_payload_' . $topic,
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
