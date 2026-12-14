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
	 * Get webhooks based on query arguments.
	 *
	 * Supported arguments:
	 * - id:      Webhook ID.
	 * - user_id: WordPress user ID.
	 * - topic:   Webhook topic.
	 * - status:  Webhook status.
	 * - limit:   Number of records.
	 * - offset:  Records offset.
	 * - count:   Return total record count.
	 *
	 * @param array $args Query arguments.
	 * @return array|int|null Webhook records, count, or null.
	 */
	public function get_webhooks( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'id'      => 0,
			'user_id' => 0,
			'topic'   => '',
			'status'  => '',
			'limit'   => null,
			'offset'  => 0,
			'count'   => false,
		);

		$args = wp_parse_args( $args, $defaults );

		$sql    = "SELECT * FROM {$this->table_name}";
		$where  = array();
		$params = array();

		if ( ! empty( $args['id'] ) ) {
			$where[]  = 'id = %d';
			$params[] = absint( $args['id'] );
		}

		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$params[] = absint( $args['user_id'] );
		}

		if ( ! empty( $args['topic'] ) ) {
			$where[]  = 'topic = %s';
			$params[] = sanitize_text_field( $args['topic'] );
		}

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_text_field( $args['status'] );
		}

		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where );
		}

		if ( $args['count'] ) {
			$sql = str_replace( 'SELECT *', 'SELECT COUNT(*)', $sql );

			return (int) $wpdb->get_var(
				$params ? $wpdb->prepare( $sql, $params ) : $sql
			);
		}

		if ( ! empty( $args['id'] ) ) {
			$sql .= ' LIMIT 1';

			$result = $wpdb->get_row(
				$params ? $wpdb->prepare( $sql, $params ) : $sql,
				ARRAY_A
			);

			return $result ? $result : null;
		}

		$sql .= ' ORDER BY id DESC';

		if ( null !== $args['limit'] ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = absint( $args['limit'] );
			$params[] = absint( $args['offset'] );
		}

		return $wpdb->get_results(
			$params ? $wpdb->prepare( $sql, $params ) : $sql,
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

		$sanitizers = array(
			'name'         => 'sanitize_text_field',
			'delivery_url' => 'esc_url_raw',
			'secret'       => 'sanitize_text_field',
			'topic'        => 'sanitize_text_field',
			'status'       => 'sanitize_key',
		);

		$fields = array(
			'updated_at' => current_time( 'mysql' ),
		);

		foreach ( $sanitizers as $field => $sanitize ) {
			if ( isset( $data[ $field ] ) ) {
				$fields[ $field ] = $sanitize( $data[ $field ] );
			}
		}

		$updated = $wpdb->update(
			$this->table_name,
			$fields,
			array( 'id' => absint( $id ) ),
			array_fill( 0, count( $fields ), '%s' ),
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
