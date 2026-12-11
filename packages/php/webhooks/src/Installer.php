<?php
/**
<<<<<<< HEAD
 * Webhooks installer.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles Webhooks database installation.
=======
 * Installer class file.
 *
 * @package VuloLabs\\Webhooks
 */

namespace VuloLabs\\Webhooks;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the webhook configuration table.
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
 */
class Installer {

	/**
<<<<<<< HEAD
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'install' ) );
	}

	/**
	 * Create or update the webhooks table.
=======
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
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
	 *
	 * @return void
	 */
	public function install() {
		global $wpdb;

<<<<<<< HEAD
		$table_name = Webhooks::get_service( 'table_name' );

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			name varchar(200) NOT NULL,
			delivery_url text NOT NULL,
			secret varchar(255) NOT NULL,
			topics longtext NOT NULL,
=======
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$table_name      = $this->table_name;

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(200) NOT NULL DEFAULT '',
			url text NOT NULL,
			secret varchar(255) NOT NULL DEFAULT '',
			topic varchar(200) NOT NULL,
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
<<<<<<< HEAD
			KEY user_id (user_id)
=======
			KEY topic_status (topic(100), status)
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
		) {$charset_collate};";

		dbDelta( $sql );
	}
<<<<<<< HEAD
}
=======
}
>>>>>>> ba0ca589a65db2fb307a9eea7fb1cfe6b682f216
