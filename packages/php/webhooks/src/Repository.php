<?php
/**
 * Repository class file.
 *
 * @package VuloLabs\\Webhooks
 */

namespace VuloLabs\\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes webhook configuration records.
 */
class Repository {

	/**
	 * Database table name.
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Constructor.
	 *
	 * @param string $table_name Database table name.
	 */
	public function __construct( $table_name ) {
		$this->table_name = $table_name;
	}

	/**
	 * Get active webhooks subscribed to a topic.
	 *
	 * @param string $topic Event topic.
	 * @return array
	 */
	public function get_active_by_topic( $topic ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE topic = %s AND status = %s",
				$topic,
				'active'
			),
			ARRAY_A
		);
	}

	/**
	 * Get one webhook by ID.
	 *
	 * @param int $id Webhook ID.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE id = %d",
				absint( $id )
			),
			ARRAY_A
		);
	}

	/**
	 * Insert a webhook.
	 *
	 * @param array $data Webhook data.
	 * @return int|false Inserted ID or false on failure.
	 */
	public function create( array $data ) {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$inserted = $wpdb->insert(
			$this->table_name,
			array(
				'name'       => sanitize_text_field( $data['name'] ?? '' ),
				'url'        => esc_url_raw( $data['url'] ?? '' ),
				'secret'     => sanitize_text_field( $data['secret'] ?? wp_generate_password( 32, false ) ),
				'topic'      => sanitize_text_field( $data['topic'] ?? '' ),
				'status'     => in_array( $data['status'] ?? 'active', array( 'active', 'disabled' ), true ) ? $data['status'] : 'active',
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false === $inserted ? false : (int) $wpdb->insert_id;
	}

	/**
	 * Get the configured table name.
	 *
	 * @return string
	 */
	public function table_name() {
		return $this->table_name;
	}

	/**
	 * Delete a webhook.
	 *
	 * @param int $id Webhook ID.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;

		return false !== $wpdb->delete(
			$this->table_name,
			array( 'id' => absint( $id ) ),
			array( '%d' )
		);
	}
}
