<?php
/**
 * Webhook event manager.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles webhook topic registration and event triggers.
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
		$this->webhooks     = $webhooks;
		$plugin_slug        = $this->webhooks->get_service( 'plugin_slug' );
		$this->event_action = $plugin_slug . '_webhooks_trigger';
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
	 * Handle a triggered webhook event.
	 *
	 * @param string $topic    Webhook topic.
	 * @param mixed  $resource Event resource or data.
	 * @return void
	 */
	public function handle_event( $topic, $resource = null ) {
		if ( ! is_string( $topic ) || ! array_key_exists( $topic, $this->get_topics() ) ) {
			return;
		}

		$dispatcher = $this->webhooks->get_service( 'dispatcher' );

		if ( $dispatcher ) {
			$dispatcher->dispatch( $topic, $resource );
		}
	}
}
