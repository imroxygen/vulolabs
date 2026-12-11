<?php
/**
 * Dispatcher class file.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates delivery of an event to one webhook.
 */
class Dispatcher {

	/**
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
	}
}
