<?php
/**
<<<<<<< HEAD
 * Webhooks repository.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles webhook database operations.
=======
 * Repository class file.
 *
 * @package VuloLabs\\Webhooks
 */

namespace VuloLabs\\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes webhook configuration records.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 */
class Repository {

	/**
	 * Database table name.
	 *
	 * @var string
	 */
	private $table_name;

	/**
<<<<<<< HEAD
	 * Shared logger instance.
	 *
	 * @var object
	 */
	private $logger;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->table_name = Webhooks::get_service( 'table_name' );
		$this->logger     = Webhooks::get_service( 'logger' );
	}

	/**
	 * Create a webhook.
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
				'topics'       => wp_json_encode( array_values( (array) $data['topics'] ) ),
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

		$webhook_id = (int) $wpdb->insert_id;

		$this->logger->log(
			'Webhook created successfully.',
			'INFO',
			array( 'webhook_id' => $webhook_id )
		);

		return $webhook_id;
	}

	/**
	 * Get a webhook by ID.
	 *
	 * @param int $id Webhook ID.
	 * @return array|null Webhook data or null.
=======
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
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	 */
	public function get( $id ) {
		global $wpdb;

<<<<<<< HEAD
		$webhook = $wpdb->get_row(
=======
		return $wpdb->get_row(
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE id = %d",
				absint( $id )
			),
			ARRAY_A
		);
<<<<<<< HEAD

		return $this->prepare_webhook( $webhook );
	}

	/**
	 * Get webhooks belonging to a user.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array Webhook records.
	 */
	public function get_by_user( $user_id ) {
		global $wpdb;

		$webhooks = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE user_id = %d ORDER BY id DESC",
				absint( $user_id )
			),
			ARRAY_A
		);

		return array_map( array( $this, 'prepare_webhook' ), $webhooks );
	}

	/**
	 * Get active webhooks subscribed to a topic.
	 *
	 * @param string $topic Webhook topic.
	 * @return array Matching webhook records.
	 */
	public function get_by_topic( $topic ) {
		global $wpdb;

		$webhooks = $wpdb->get_results(
			"SELECT * FROM {$this->table_name} WHERE status = 'active'",
			ARRAY_A
		);

		$matching_webhooks = array();

		foreach ( $webhooks as $webhook ) {
			$webhook = $this->prepare_webhook( $webhook );

			if ( in_array( $topic, $webhook['topics'], true ) ) {
				$matching_webhooks[] = $webhook;
			}
		}

		return $matching_webhooks;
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
				case 'status':
					$fields[ $field ] = sanitize_text_field( $value );
					$formats[]        = '%s';
					break;

				case 'topics':
					$fields[ $field ] = wp_json_encode( array_values( (array) $value ) );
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

		$this->logger->log(
			false === $updated ? 'Webhook update failed.' : 'Webhook updated.',
			false === $updated ? 'ERROR' : 'INFO',
			array( 'webhook_id' => absint( $id ) )
		);

		return $updated;
=======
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
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	}

	/**
	 * Delete a webhook.
	 *
	 * @param int $id Webhook ID.
<<<<<<< HEAD
	 * @return int|false Number of rows deleted or false on failure.
=======
	 * @return bool
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	 */
	public function delete( $id ) {
		global $wpdb;

<<<<<<< HEAD
		$deleted = $wpdb->delete(
=======
		return false !== $wpdb->delete(
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
			$this->table_name,
			array( 'id' => absint( $id ) ),
			array( '%d' )
		);
<<<<<<< HEAD

		$this->logger->log(
			false === $deleted ? 'Webhook deletion failed.' : 'Webhook deleted.',
			false === $deleted ? 'ERROR' : 'INFO',
			array( 'webhook_id' => absint( $id ) )
		);

		return $deleted;
	}

	/**
	 * Decode and prepare a webhook record.
	 *
	 * @param array|null $webhook Raw database record.
	 * @return array|null Prepared webhook record.
	 */
	private function prepare_webhook( $webhook ) {
		if ( empty( $webhook ) ) {
			return null;
		}

		$topics = json_decode( $webhook['topics'], true );

		$webhook['topics'] = is_array( $topics ) ? $topics : array();

		return $webhook;
=======
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	}
}
