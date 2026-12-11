<?php
/**
 * EventManager class file.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Connects registered topics to the generic webhook trigger action.
 */
class EventManager {

	/**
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
		}
	}
}
