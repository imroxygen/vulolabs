<?php
/**
 * Webhooks repository.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles webhook database operations.
 */
class Repository {

	/**
	 * Webhooks package instance.
	 *
	 * @var Webhooks
	 */
	private $webhooks;

	/**
	 * Database table name.
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Shared logger instance.
	 *
	 * @var object
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Webhooks $webhooks Webhooks package instance.
	 */
	public function __construct( $webhooks ) {
		global $wpdb;

		$this->webhooks  = $webhooks;
		$this->table_name = $wpdb->prefix . $this->webhooks->get_service( 'table_name' );
		$this->logger    = $this->webhooks->get_service( 'logger' );
	}

	/**
	 * Create a webhook subscription.
	 *
	 * @param array $data Webhook data.
	 * @return int|false Inserted ID or false on failure.
	 */
	public function create( $data ) {
		global $wpdb;

		$now = current_time( 'mysql' );

		$inserted = $wpdb->insert(
			$this->table_name,
			array(
				'user_id'      => absint( $data['user_id'] ),
				'name'         => sanitize_text_field( $data['name'] ),
				'delivery_url' => esc_url_raw( $data['delivery_url'] ),
				'secret'       => sanitize_text_field( $data['secret'] ),
				'topic'        => sanitize_text_field( $data['topic'] ),
				'status'       => isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'active',
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			$this->logger->log( 'Webhook creation failed.', 'ERROR' );
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get a webhook by ID.
	 *
	 * @param int $id Webhook ID.
	 * @return array|null Webhook data or null.
	 */
	public function get( $id ) {
		global $wpdb;

		$webhook = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table_name} WHERE id = %d", absint( $id ) ),
			ARRAY_A
		);

		return $webhook ? $webhook : null;
	}

	/**
	 * Get webhooks belonging to a user.
	 *
	 * @param int      $user_id WordPress user ID.
	 * @param int|null $limit   Number of records.
	 * @param int      $offset  Records offset.
	 * @return array Webhook records.
	 */
	public function get_by_user( $user_id, $limit = null, $offset = 0 ) {
		global $wpdb;

		$sql    = "SELECT * FROM {$this->table_name} WHERE user_id = %d ORDER BY id DESC";
		$params = array( absint( $user_id ) );

		if ( null !== $limit ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = absint( $limit );
			$params[] = absint( $offset );
		}

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
	}

	/**
	 * Get total webhooks belonging to a user.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return int Total webhook count.
	 */
	public function get_user_webhook_count( $user_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table_name} WHERE user_id = %d", absint( $user_id ) )
		);
	}

	/**
	 * Get active webhooks subscribed to a topic.
	 *
	 * @param string $topic Webhook topic.
	 * @return array Matching webhook records.
	 */
	public function get_by_topic( $topic ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE topic = %s AND status = 'active'",
				sanitize_text_field( $topic )
			),
			ARRAY_A
		);
	}

	/**
	 * Update a webhook.
	 *
	 * @param int   $id   Webhook ID.
	 * @param array $data Webhook data.
	 * @return int|false Number of rows updated or false on failure.
	 */
	public function update( $id, $data ) {
		global $wpdb;

		$fields  = array();
		$formats = array();

		foreach ( $data as $field => $value ) {
			switch ( $field ) {
				case 'name':
					$fields[ $field ] = sanitize_text_field( $value );
					$formats[]        = '%s';
					break;

				case 'delivery_url':
					$fields[ $field ] = esc_url_raw( $value );
					$formats[]        = '%s';
					break;

				case 'secret':
					if ( '' !== (string) $value ) {
						$fields[ $field ] = sanitize_text_field( $value );
						$formats[]        = '%s';
					}
					break;

				case 'topic':
					$fields[ $field ] = sanitize_text_field( $value );
					$formats[]        = '%s';
					break;

				case 'status':
					$fields[ $field ] = sanitize_key( $value );
					$formats[]        = '%s';
					break;
			}
		}

		if ( empty( $fields ) ) {
			return false;
		}

		$fields['updated_at'] = current_time( 'mysql' );
		$formats[]            = '%s';

		$updated = $wpdb->update(
			$this->table_name,
			$fields,
			array( 'id' => absint( $id ) ),
			$formats,
			array( '%d' )
		);

		if ( false === $updated ) {
			$this->logger->log( 'Webhook update failed.', 'ERROR', array( 'webhook_id' => absint( $id ) ) );
		}

		return $updated;
	}

	/**
	 * Delete a webhook.
	 *
	 * @param int $id Webhook ID.
	 * @return int|false Number of rows deleted or false on failure.
	 */
	public function delete( $id ) {
		global $wpdb;

		$deleted = $wpdb->delete(
			$this->table_name,
			array( 'id' => absint( $id ) ),
			array( '%d' )
		);

		if ( false === $deleted ) {
			$this->logger->log( 'Webhook deletion failed.', 'ERROR', array( 'webhook_id' => absint( $id ) ) );
		}

		return $deleted;
	}
}
