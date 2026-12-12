<?php
/**
 * Webhook event manager and dispatcher.
 *
 * @package VuloLabs\\Webhooks
 */

namespace VuloLabs\\Webhooks;

/**
 * Handles webhook topic registration, event triggers, and delivery dispatch.
 */
class EventManager {

	/**
	 * Webhooks package instance.
	 *
	 * @var Webhooks
	 */
	private $webhooks;

	/**
	 * Event action name.
	 *
	 * @var string
	 */
	private $event_action;

	/**
	 * Topics filter name.
	 *
	 * @var string
	 */
	private $topics_filter;

	/**
	 * Constructor.
	 *
	 * @param Webhooks $webhooks Webhooks package instance.
	 */
	public function __construct( $webhooks ) {
		$this->webhooks      = $webhooks;
		$plugin_slug         = $this->webhooks->get_service( 'plugin_slug' );
		$this->event_action  = $plugin_slug . '_webhooks_trigger';
		$this->topics_filter = $plugin_slug . '_webhooks_topics';

		add_action( $this->event_action, array( $this, 'handle_event' ), 10, 2 );
	}

	/**
	 * Get registered webhook topics.
	 *
	 * @return array Registered topics.
	 */
	public function get_topics() {
		$topics = apply_filters( $this->topics_filter, array() );

		return is_array( $topics ) ? $topics : array();
	}

	/**
	 * Validate and handle a triggered webhook event.
	 *
	 * @param string $topic    Webhook topic.
	 * @param mixed  $resource Event resource or data.
	 * @return void
	 */
	public function handle_event( $topic, $resource = null ) {
		if ( ! is_string( $topic ) || ! array_key_exists( $topic, $this->get_topics() ) ) {
			return;
		}

		$this->dispatch( $topic, $resource );
	}

	/**
	 * Dispatch an event to all active subscribed webhook endpoints.
	 *
	 * @param string $topic    Event topic.
	 * @param mixed  $resource Event resource or data.
	 * @return void
	 */
	private function dispatch( $topic, $resource = null ) {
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
