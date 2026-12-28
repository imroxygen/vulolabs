<?php
/**
 * Install class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order;

use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Order module Install class.
 *
 * Owns `vulocart_orders`/`vulocart_order_items` - same module-owned-table,
 * version-gated activation-hook pattern VuloCart\Cart\Install and
 * `vulocart-pro`'s `Passport\Util` already establish.
 *
 * @class       Install class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Install {

    /**
     * Version-gate option - see VuloCart\Cart\Install's own docblock for
     * why this is necessary (`vulocart_activated_module_order` fires on
     * every active-module pass, not only the first).
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION_OPTION = 'vulocart_order_table_version';

    /**
     * Current schema version. Bump it together with a new dbDelta() call in maybe_create_tables() when the tables
     * need an additive change.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION = '1.2.0';

    /**
     * Install constructor.
     */
    public function __construct() {
        add_action( 'vulocart_activated_module_order', array( $this, 'maybe_create_tables' ) );
    }

    /**
     * Creates `vulocart_orders`/`vulocart_order_items` - only when
     * TABLE_SCHEMA_VERSION_OPTION is behind TABLE_SCHEMA_VERSION.
     *
     * @return void
     */
    public function maybe_create_tables(): void {
        $installed = (string) get_option( self::TABLE_SCHEMA_VERSION_OPTION, '' );

        if ( self::TABLE_SCHEMA_VERSION === $installed ) {
            return;
        }

        global $wpdb;

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $collate = $wpdb->get_charset_collate();

        // `order_number` is set after the insert (see Infrastructure\WPDBOrderRepository::insert()); `access_token`
        // is the guest order-tracking credential, the order's equivalent of a cart's `token`. `order_items` has no
        // `updated_at`: line items are an immutable record once the order is placed.
        //
        // `status` is kept next to `payment_status` and `fulfillment_status` (see Order.php) for older code that
        // reads it, but nothing in this plugin reads it.
        $sql_orders = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['orders'] . "` (
            `id`                 bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `order_number`       varchar(32) NOT NULL,
            `access_token`       varchar(64) NOT NULL,
            `cart_token`         varchar(64) DEFAULT NULL,
            `customer_email`     varchar(200) DEFAULT NULL,
            `customer_name`      varchar(200) DEFAULT NULL,
            `customer_phone`     varchar(30) DEFAULT NULL,
            `customer_user_id`   bigint(20) unsigned DEFAULT NULL,
            `status`             varchar(20) NOT NULL DEFAULT 'pending',
            `payment_status`     varchar(20) NOT NULL DEFAULT 'pending',
            `fulfillment_status` varchar(20) NOT NULL DEFAULT 'pending',
            `refunded_amount`    decimal(19,4) DEFAULT NULL,
            `currency`           varchar(10) DEFAULT NULL,
            `exchange_rate`      decimal(20,10) NOT NULL DEFAULT 1.0000000000,
            `subtotal`           decimal(19,4) NOT NULL DEFAULT 0.0000,
            `shipping_method`    varchar(50) DEFAULT NULL,
            `shipping_cost`      decimal(19,4) NOT NULL DEFAULT 0.0000,
            `tax_amount`         decimal(19,4) NOT NULL DEFAULT 0.0000,
            `payment_method`     varchar(50) DEFAULT NULL,
            `gateway_transaction_id` varchar(191) DEFAULT NULL,
            `authorized_amount`  decimal(19,4) NOT NULL DEFAULT 0.0000,
            `captured_amount`    decimal(19,4) NOT NULL DEFAULT 0.0000,
            `total`              decimal(19,4) NOT NULL DEFAULT 0.0000,
            `billing_address`    longtext DEFAULT NULL,
            `shipping_address`   longtext DEFAULT NULL,
            `meta`               longtext DEFAULT NULL,
            `stock_taken`        tinyint(1) NOT NULL DEFAULT 0,
            `created_at`         timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`         timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_order_number` (`order_number`),
            KEY `idx_status` (`status`),
            KEY `idx_payment_status` (`payment_status`),
            KEY `idx_fulfillment_status` (`fulfillment_status`),
            KEY `idx_customer_email` (`customer_email`),
            KEY `idx_customer_user_id` (`customer_user_id`),
            KEY `idx_gateway_transaction_id` (`gateway_transaction_id`)
        ) $collate;";

        dbDelta( $sql_orders );

        // 1.1.0 added `stock_taken`. Orders paid before it are settled: a later payment event must not take their units.
        if ( '' !== $installed && version_compare( $installed, '1.1.0', '<' ) ) {
            $wpdb->query( $wpdb->prepare( "UPDATE %i SET stock_taken = 1 WHERE payment_status IN ( 'paid', 'refunded' )", $wpdb->prefix . Utill::TABLES['orders'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        $sql_order_items = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['order_items'] . "` (
            `id`         bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `order_id`   bigint(20) unsigned NOT NULL,
            `product_id`   bigint(20) unsigned NOT NULL,
            `title`      varchar(255) NOT NULL,
            `quantity`   int(10) unsigned NOT NULL DEFAULT 1,
            `unit_price` decimal(19,4) DEFAULT NULL,
            `currency`   varchar(10) DEFAULT NULL,
            `meta`       longtext DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_order_id` (`order_id`),
            KEY `idx_product_id` (`product_id`)
        ) $collate;";

        dbDelta( $sql_order_items );

        update_option( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION );
    }
}
