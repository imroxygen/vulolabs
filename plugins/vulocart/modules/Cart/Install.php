<?php
/**
 * Install class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Cart;

use VuloCart\Infrastructure\Database\Schema;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Cart module Install class.
 *
 * Owns `vulocart_carts`/`vulocart_cart_items` - module-owned data, so
 * these tables are created here rather than in the plugin-level
 * `VuloCart\Install` (which only owns `vulocart_products`, the plugin's
 * always-on core entity). Same version-gated activation-hook pattern
 * `vulocart-pro`'s `Passport\Util` already establishes.
 *
 * @class       Install class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Install {

    /**
     * Option that stores the schema version, so the dbDelta() calls only run on first activation or after a schema
     * change. `vulocart_activated_module_cart` fires on every request while the module is active, so an unguarded
     * dbDelta() would run on every request.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION_OPTION = 'vulocart_cart_table_version';

    /**
     * Current schema version - bump this alongside a new dbDelta() call in
     * maybe_create_tables() when the tables need an additive change.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION = '1.0.0';

    /**
     * Install constructor.
     */
    public function __construct() {
        add_action( 'vulocart_activated_module_cart', array( $this, 'maybe_create_tables' ) );
    }

    /**
     * Creates `vulocart_carts`/`vulocart_cart_items` - only when
     * TABLE_SCHEMA_VERSION_OPTION is behind TABLE_SCHEMA_VERSION, so this
     * is a no-op on every request after the first successful run.
     *
     * @return void
     */
    public function maybe_create_tables(): void {
        if ( ! Schema::is_behind( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION ) ) {
            return;
        }

        global $wpdb;

        $collate = $wpdb->get_charset_collate();

        // Vision: independent Cart Engine, own tables - not WooCommerce's
        // cart/session. `token` is the cart's client-held identity
        // (Domain\Cart's own docblock explains why); items are a separate
        // table rather than a JSON column on the cart row so quantity
        // updates/deletes on one line item don't require rewriting the
        // whole cart.
        $sql_carts = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['carts'] . "` (
            `id`         bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `token`      varchar(64) NOT NULL,
            `currency`   varchar(10) DEFAULT NULL,
            `meta`       longtext DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_token` (`token`)
        ) $collate;";

        dbDelta( $sql_carts );

        $sql_cart_items = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['cart_items'] . "` (
            `id`         bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `cart_id`    bigint(20) unsigned NOT NULL,
            `product_id`   bigint(20) unsigned NOT NULL,
            `quantity`   int(10) unsigned NOT NULL DEFAULT 1,
            `unit_price` decimal(19,4) DEFAULT NULL,
            `currency`   varchar(10) DEFAULT NULL,
            `meta`       longtext DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cart_id` (`cart_id`),
            KEY `idx_product_id` (`product_id`)
        ) $collate;";

        dbDelta( $sql_cart_items );

        update_option( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION );
    }
}
