<?php
/**
 * Install class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Downloads;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Downloads module Install class.
 *
 * Owns `vulocart_download_grants` - one row per file of each digital product of a paid order line (a bundle
 * can hold several products): the buyer's own link (its `token`), how many downloads it allows and until when. Same version-gated activation-hook pattern as
 * VuloCart\Order\Install.
 *
 * @class       Install class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Install {

    /**
     * Version-gate option.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION_OPTION = 'vulocart_download_table_version';

    /**
     * Current schema version. Bump it together with a change in maybe_create_tables().
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION = '1.2.0';

    /**
     * Install constructor.
     */
    public function __construct() {
        add_action( 'vulocart_activated_module_downloads', array( $this, 'maybe_create_tables' ) );
    }

    /**
     * Creates `vulocart_download_grants` when the stored schema version is behind, and the private files folder.
     *
     * @return void
     */
    public function maybe_create_tables(): void {
        if ( get_option( self::TABLE_SCHEMA_VERSION_OPTION ) === self::TABLE_SCHEMA_VERSION ) {
            return;
        }

        global $wpdb;

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $collate = $wpdb->get_charset_collate();

        // `item_file` is unique: each file of a line's product is granted once, and granting again (a second "paid" event) is a no-op.
        // `file_ref` is the product's file at the time of purchase: a `vulocart-private://` reference or a URL.
        // `file_key` is '' for the product's own file, and the file's key for one a module added (`vulocart_digital_files`).
        $sql = "CREATE TABLE {$wpdb->prefix}vulocart_download_grants (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            order_item_id bigint(20) unsigned NOT NULL,
            product_id bigint(20) unsigned NOT NULL,
            customer_email varchar(190) DEFAULT NULL,
            customer_user_id bigint(20) unsigned DEFAULT NULL,
            token char(40) NOT NULL,
            kind varchar(20) NOT NULL DEFAULT 'download',
            title varchar(255) NOT NULL DEFAULT '',
            file_key varchar(40) NOT NULL DEFAULT '',
            file_ref text NOT NULL,
            download_limit int(11) unsigned DEFAULT NULL,
            download_count int(11) unsigned NOT NULL DEFAULT 0,
            expires_at datetime DEFAULT NULL,
            revoked tinyint(1) NOT NULL DEFAULT 0,
            last_download_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY token (token),
            UNIQUE KEY item_file (order_item_id,product_id,file_key),
            KEY order_id (order_id),
            KEY customer_email (customer_email),
            KEY customer_user_id (customer_user_id)
        ) {$collate};";

        dbDelta( $sql );

        // Until 1.1.0 a line had one grant at most, and until 1.2.0 one for each product. dbDelta() adds keys but never
        // drops one.
        $table = $wpdb->prefix . 'vulocart_download_grants';

        foreach ( array( 'order_item_id', 'item_product' ) as $old_key ) {
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $old_key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $table, $old_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
        }

        Application\PrivateFiles::ensure_folder();

        update_option( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION );
    }
}
