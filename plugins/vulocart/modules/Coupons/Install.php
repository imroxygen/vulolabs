<?php
/**
 * Install class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Coupons;

defined( 'ABSPATH' ) || exit;

/**
 * Owns `vulocart_coupons`: one row per discount code. Created when the module is switched on and upgraded on the first
 * request after an update (version-gated, like the other modules' Install classes).
 *
 * Coupons were a vulocart-pro module until 2026-12-23, with their own table (`vulocart_pro_coupons`). A store that used
 * it gets its codes copied over once, with their ids and usage counts, the first time this table is created.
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
    const TABLE_SCHEMA_VERSION_OPTION = 'vulocart_coupons_table_version';

    /**
     * Current schema version.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION = '1.2.0';

    /**
     * Install constructor.
     */
    public function __construct() {
        add_action( 'vulocart_activated_module_coupons', array( $this, 'maybe_create_table' ) );
    }

    /**
     * The table's full name.
     *
     * @return string
     */
    public static function table(): string {
        global $wpdb;

        return $wpdb->prefix . 'vulocart_coupons';
    }

    /**
     * Creates or upgrades the table when its schema version is behind.
     *
     * @return void
     */
    public function maybe_create_table(): void {
        if ( get_option( self::TABLE_SCHEMA_VERSION_OPTION ) === self::TABLE_SCHEMA_VERSION ) {
            return;
        }

        global $wpdb;

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $table   = self::table();
        $collate = $wpdb->get_charset_collate();

        // `code` is stored upper-case. `min_subtotal` and `usage_limit` are optional (NULL = no limit). `product_ids` and
        // `categories` (category slugs) are JSON lists limiting what the coupon applies to (NULL = everything).
        // `individual_use` codes cannot be combined with another code. `payments` is how many payments of a subscription
        // the coupon lowers, the first included (0 = every one).
        dbDelta(
            "CREATE TABLE `{$table}` (
            `id`           bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `code`         varchar(50) NOT NULL,
            `amount_type`  varchar(20) NOT NULL DEFAULT 'percentage',
            `amount`       decimal(10,2) NOT NULL DEFAULT 0.00,
            `min_subtotal` decimal(10,2) DEFAULT NULL,
            `usage_limit`  int(11) DEFAULT NULL,
            `times_used`   int(11) NOT NULL DEFAULT 0,
            `expires_at`   datetime DEFAULT NULL,
            `is_active`    tinyint(1) NOT NULL DEFAULT 1,
            `product_ids`  text DEFAULT NULL,
            `categories`   text DEFAULT NULL,
            `individual_use` tinyint(1) NOT NULL DEFAULT 0,
            `payments`     int(11) unsigned NOT NULL DEFAULT 1,
            `created_at`   timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`   timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (`id`),
            UNIQUE KEY `idx_code` (`code`)
        ) $collate;"
        );

        $this->adopt_pro_coupons();

        update_option( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION );
    }

    /**
     * Copies the codes of vulocart-pro's old Coupons module, once, into an empty table.
     *
     * @return void
     */
    private function adopt_pro_coupons(): void {
        global $wpdb;

        $old = $wpdb->prefix . 'vulocart_pro_coupons';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time copy between two of this plugin's own tables.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) {
            return;
        }

        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ) > 0 ) {
            return;
        }

        $wpdb->query(
            $wpdb->prepare(
                'INSERT IGNORE INTO %i (id, code, amount_type, amount, usage_limit, times_used, expires_at, is_active, created_at, updated_at)
                SELECT id, UPPER(code), amount_type, amount, usage_limit, times_used, expires_at, is_active, created_at, updated_at FROM %i',
                self::table(),
                $old
            )
        );
        // phpcs:enable
    }
}
