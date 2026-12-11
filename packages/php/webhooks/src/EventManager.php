<?php
/**
<<<<<<< HEAD
 * Webhook event manager.
=======
 * EventManager class file.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

<<<<<<< HEAD
/**
 * Handles webhook topic registration and event triggers.
=======
defined( 'ABSPATH' ) || exit;

/**
 * Connects registered topics to the generic webhook trigger action.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 */
class EventManager {

	/**
<<<<<<< HEAD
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
=======
	 * Webhook repository.
	 *
	 * @var Repository
	 */
	private $repository;

	/**
	 * Optional logging callback.
	 *
	 * @var callable|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Repository   $repository Webhook repository.
	 * @param callable|null $logger    Optional callback receiving a log entry array.
	 */
	public function __construct( Repository $repository, $logger = null ) {
		$this->repository = $repository;
		$this->logger     = is_callable( $logger ) ? $logger : null;
	}

	/**
	 * Register package hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'vulolabs_webhooks_trigger', array( $this, 'dispatch' ), 10, 2 );
	}

	/**
	 * Dispatch an event to every active webhook subscribed to its topic.
	 *
	 * @param string $topic Event topic.
	 * @param mixed  $resource Event resource.
	 * @return void
	 */
	public function dispatch( $topic, $resource = null ) {
		$topics = apply_filters( 'vulolabs_webhooks_topics', array() );

		if ( ! is_array( $topics ) || ! isset( $topics[ $topic ] ) ) {
			return;
		}

		$payload = apply_filters(
			'vulolabs_webhooks_payload',
			array(
				'id'         => wp_generate_uuid4(),
				'event'      => sanitize_text_field( $topic ),
				'created_at' => gmdate( 'c' ),
				'data'       => $resource,
			),
			$topic,
			$resource
		);

		$dispatcher = new Dispatcher( $this->logger );

		foreach ( $this->repository->get_active_by_topic( $topic ) as $webhook ) {
			$dispatcher->deliver( $webhook, $payload );
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
		}
	}
}
