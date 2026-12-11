<?php
/**
 * Webhooks installer.
 *
 * @package VuloLabs\Webhooks
 */

namespace VuloLabs\Webhooks;

/**
 * Handles Webhooks database installation.
 */
class Installer {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'install' ) );
	}

	/**
	 * Create or update the webhooks table.
	 *
	 * @return void
	 */
	public function install() {
		global $wpdb;

		$table_name      = Webhooks::get_service( 'table_name' );
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			name varchar(200) NOT NULL,
			delivery_url text NOT NULL,
			secret varchar(255) NOT NULL,
			topics longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}
}