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
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'vulolabs_webhooks_trigger', array( $this, 'handle_event' ), 10, 2 );
	}

	/**
	 * Get registered webhook topics.
	 *
	 * @return array Registered topics.
	 */
	public function get_topics() {
		$topics = apply_filters( 'vulolabs_webhooks_topics', array() );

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

		$dispatcher = Webhooks::get_service( 'dispatcher' );

		if ( $dispatcher ) {
			$dispatcher->dispatch( $topic, $resource );
		}
	}
}
