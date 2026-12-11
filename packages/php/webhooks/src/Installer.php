<?php
/**
 * Installer class file.
 *
 * @package VuloLabs\\Webhooks
 */

namespace VuloLabs\\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the webhook configuration table.
 */
class Installer {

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
	 * Create or upgrade the webhook table.
	 *
	 * @return void
	 */
	public function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$table_name      = $this->table_name;

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(200) NOT NULL DEFAULT '',
			url text NOT NULL,
			secret varchar(255) NOT NULL DEFAULT '',
			topic varchar(200) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY topic_status (topic(100), status)
		) {$charset_collate};";

		dbDelta( $sql );
	}
}
