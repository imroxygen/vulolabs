<?php
/**
 * Install class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

use VuloCart\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Creates every table VuloCart Free owns, with dbDelta(). One installer for the whole plugin, core and modules alike,
 * the way the sibling plugins do it - a module does not install its own tables, so switching one on never has to
 * touch the schema.
 *
 * Runs from VuloCart::init_plugin() on activation and from VuloCart::init_classes() once the stored
 * `plugin_db_version` falls behind the code's, so a schema change has to ship with a plugin version bump. Each table
 * additionally keeps its own version in TABLE_VERSIONS, which is what makes an upgrade run only the dbDelta() calls
 * (and the one-time data migrations below them) that have something to do.
 *
 * Three tables are created elsewhere, because they are not part of an install: the ProductVariants module's own
 * (`modules/ProductVariants/Util.php`, which owns that data for as long as the module is on) and
 * `vulocart_migration_map` (`classes/Migration/AbstractMigrator.php`, created when an import first writes to it).
 *
 * @class       Install class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Install {

    /**
     * Each table group's schema version: `array( option that stores the installed version, the code's version )`.
     * Bump a version together with a change to that group's CREATE TABLE, and bump the plugin's version too.
     *
     * @var array<string, array<int, string>>
     */
    const TABLE_VERSIONS = array(
        'reviews'  => array( 'vulocart_review_table_version', '1.1.0' ),
        'cart'     => array( 'vulocart_cart_table_version', '1.0.0' ),
        'customer' => array( 'vulocart_customer_table_version', '1.0.0' ),
        'order'    => array( 'vulocart_order_table_version', '1.2.0' ),
        'payment'  => array( 'vulocart_payment_table_version', '1.0.0' ),
        'download' => array( 'vulocart_download_table_version', '1.2.0' ),
        'coupons'  => array( 'vulocart_coupons_table_version', '1.2.0' ),
        'shipping' => array( 'vulocart_shipping_zones_table_version', '1.0.0' ),
        'tax'      => array( 'vulocart_tax_table_version', '1.0.0' ),
        'ai'       => array( 'vulocart_ai_table_version', '1.0.0' ),
    );

    /**
     * Class constructor - runs the install immediately. It is only constructed from VuloCart::init_plugin() and
     * VuloCart::init_classes(), both at or after `init`, so running synchronously is safe.
     */
    public function __construct() {
        $this->run_migration();
    }

    /**
     * Runs the database install process.
     *
     * @return void
     */
    public function run_migration() {
        $this->create_database_tables();

        update_option( Utill::OTHER_SETTINGS['plugin_db_version'], VULOCART_PLUGIN_VERSION );
        do_action( 'vulocart_after_installed' );
    }

    /**
     * Creates every VuloCart custom table for a fresh install. Additive-only.
     *
     * @return void
     */
    private static function create_database_tables() {
        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        self::create_product_table();
        self::create_catalog_taxonomy_tables();
        self::create_checkout_sessions_table();
        self::create_cart_tables();
        self::create_customer_tables();
        self::create_order_tables();
        self::create_payment_table();
        self::create_download_table();
        self::create_coupons_table();
        self::create_shipping_tables();
        self::create_tax_table();
        self::create_ai_table();
    }

    /**
     * Whether a group in TABLE_VERSIONS is behind the code's version (and loads dbDelta() when it is).
     *
     * @param string $group Key of TABLE_VERSIONS.
     * @return bool
     */
    private static function is_behind( string $group ): bool {
        return Schema::is_behind( self::TABLE_VERSIONS[ $group ][0], self::TABLE_VERSIONS[ $group ][1] );
    }

    /**
     * Stores a group's version, once its tables are created.
     *
     * @param string $group Key of TABLE_VERSIONS.
     * @return void
     */
    private static function mark_installed( string $group ): void {
        update_option( self::TABLE_VERSIONS[ $group ][0], self::TABLE_VERSIONS[ $group ][1] );
    }

    /**
     * Creates `vulocart_products`.
     *
     * @return void
     */
    private static function create_product_table() {
        global $wpdb;

        $collate = $wpdb->get_charset_collate();

        // One table covers every product type in Product\ProductType: the `type` column tells physical,
        // digital, subscription and so on apart, and `meta` / `passport` are JSON columns rather than fixed columns
        // per type, because the list of types is expected to grow.
        $sql_products = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['products'] . "` (
            `id`         bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `type`       varchar(50) NOT NULL,
            `sku`        varchar(100) DEFAULT NULL,
            `title`      varchar(255) NOT NULL,
            `slug`       varchar(200) NOT NULL,
            `status`     varchar(20) NOT NULL DEFAULT 'draft',
            `price`      decimal(19,4) DEFAULT NULL,
            `currency`   varchar(10) DEFAULT NULL,
            `meta`       longtext DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `published_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_type` (`type`),
            KEY `idx_status` (`status`),
            KEY `idx_sku` (`sku`),
            KEY `idx_slug` (`slug`)
        ) $collate;";

        dbDelta( $sql_products );
    }

    /**
     * Creates `vulocart_terms` (Categories/Brands/Collections -
     * Catalog\Taxonomy's own docblock explains the shared-table
     * design), `vulocart_attributes`/`vulocart_attribute_values`, and
     * `vulocart_reviews`.
     *
     * @return void
     */
    private static function create_catalog_taxonomy_tables() {
        global $wpdb;

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $collate = $wpdb->get_charset_collate();

        $sql_terms = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['terms'] . "` (
            `id`          bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `taxonomy`    varchar(20) NOT NULL,
            `name`        varchar(200) NOT NULL,
            `slug`        varchar(200) NOT NULL,
            `parent_id`   bigint(20) unsigned DEFAULT NULL,
            `description` text DEFAULT NULL,
            `meta`        longtext DEFAULT NULL,
            `created_at`  timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`  timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_taxonomy_slug` (`taxonomy`, `slug`),
            KEY `idx_parent_id` (`parent_id`)
        ) $collate;";

        dbDelta( $sql_terms );

        $sql_attributes = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['attributes'] . "` (
            `id`         bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `name`       varchar(200) NOT NULL,
            `slug`       varchar(200) NOT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_slug` (`slug`)
        ) $collate;";

        dbDelta( $sql_attributes );

        $sql_attribute_values = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['attribute_values'] . "` (
            `id`           bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `attribute_id` bigint(20) unsigned NOT NULL,
            `value`        varchar(200) NOT NULL,
            `created_at`   timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_attribute_id` (`attribute_id`)
        ) $collate;";

        dbDelta( $sql_attribute_values );

        self::create_reviews_table();
    }

    /**
     * Creates or updates `vulocart_reviews` when its version is behind (also from the ProductReviews module on each
     * load, so a site that already had the table gets `user_id` and `media`).
     *
     * @return void
     */
    public static function create_reviews_table() {
        global $wpdb;

        if ( ! self::is_behind( 'reviews' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        $sql_reviews = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['reviews'] . "` (
            `id`             bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `product_id`       bigint(20) unsigned NOT NULL,
            `customer_name`  varchar(200) DEFAULT NULL,
            `customer_email` varchar(200) DEFAULT NULL,
            `rating`         tinyint(1) unsigned NOT NULL DEFAULT 5,
            `title`          varchar(200) DEFAULT NULL,
            `content`        text DEFAULT NULL,
            `status`         varchar(20) NOT NULL DEFAULT 'pending',
            `user_id`        bigint(20) unsigned DEFAULT NULL,
            `media`          longtext DEFAULT NULL,
            `created_at`     timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`     timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_product_id` (`product_id`),
            KEY `idx_status` (`status`),
            KEY `idx_user_id` (`user_id`)
        ) $collate;";

        dbDelta( $sql_reviews );

        self::mark_installed( 'reviews' );
    }

    /**
     * Creates `vulocart_checkout_sessions` - the Checkout Engine's own
     * session-tracking table (Checkout\CheckoutSession's own
     * docblock). `UNIQUE KEY idx_cart_token` since a session is always
     * one-per-cart (Checkout\CheckoutService::start_session()'s own
     * find-or-create semantics rely on that).
     *
     * @return void
     */
    private static function create_checkout_sessions_table() {
        global $wpdb;

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $collate = $wpdb->get_charset_collate();

        $sql_checkout_sessions = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['checkout_sessions'] . "` (
            `id`             bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `cart_token`     varchar(191) NOT NULL,
            `status`         varchar(20) NOT NULL DEFAULT 'active',
            `mode`           varchar(20) NOT NULL DEFAULT 'multi_step',
            `current_step`   varchar(50) DEFAULT NULL,
            `customer_email` varchar(200) DEFAULT NULL,
            `meta`           longtext DEFAULT NULL,
            `created_at`     timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`     timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_cart_token` (`cart_token`),
            KEY `idx_status_updated` (`status`, `updated_at`)
        ) $collate;";

        dbDelta( $sql_checkout_sessions );
    }

    /**
     * Creates `vulocart_carts`/`vulocart_cart_items`.
     *
     * @return void
     */
    public static function create_cart_tables() {
        global $wpdb;

        if ( ! self::is_behind( 'cart' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        // Vision: independent Cart Engine, own tables - not WooCommerce's
        // cart/session. `token` is the cart's client-held identity
        // (Cart's own docblock explains why); items are a separate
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

        self::mark_installed( 'cart' );
    }

    /**
     * Creates `vulocart_customers`/`vulocart_customer_addresses`/`vulocart_customer_notes` (Customer\Domain\Customer's
     * own docblock explains why a persistent entity is new here).
     *
     * @return void
     */
    public static function create_customer_tables() {
        global $wpdb;

        if ( ! self::is_behind( 'customer' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        $sql_customers = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['customers'] . "` (
            `id`             bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `email`          varchar(200) NOT NULL,
            `wp_user_id`     bigint(20) unsigned DEFAULT NULL,
            `name`           varchar(200) DEFAULT NULL,
            `phone`          varchar(30) DEFAULT NULL,
            `total_orders`   int(10) unsigned NOT NULL DEFAULT 0,
            `total_spent`    decimal(19,4) NOT NULL DEFAULT 0.0000,
            `last_order_at`  datetime DEFAULT NULL,
            `created_at`     timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`     timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `idx_email` (`email`),
            KEY `idx_wp_user_id` (`wp_user_id`)
        ) $collate;";

        dbDelta( $sql_customers );

        // Address book entries. `label` is the buyer's own name for the address ("Home", "Work").
        // `is_default_billing` and `is_default_shipping` are for offering a saved address in the checkout's Address
        // step; for now the checkout copies the typed fields onto the order and does not read from this table (see
        // AddressService).
        $sql_addresses = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['customer_addresses'] . "` (
            `id`                  bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `customer_id`         bigint(20) unsigned NOT NULL,
            `label`               varchar(100) DEFAULT NULL,
            `is_default_billing`  tinyint(1) NOT NULL DEFAULT 0,
            `is_default_shipping` tinyint(1) NOT NULL DEFAULT 0,
            `full_name`           varchar(200) DEFAULT NULL,
            `phone`               varchar(30) DEFAULT NULL,
            `address_1`           varchar(255) DEFAULT NULL,
            `address_2`           varchar(255) DEFAULT NULL,
            `city`                varchar(100) DEFAULT NULL,
            `state`               varchar(100) DEFAULT NULL,
            `postcode`            varchar(30) DEFAULT NULL,
            `country`             varchar(100) DEFAULT NULL,
            `created_at`          timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`          timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_customer_id` (`customer_id`)
        ) $collate;";

        dbDelta( $sql_addresses );

        // Admin-only, same "internal record about a customer" role
        // `Order`'s own admin-facing fields play - never shown to the
        // customer themselves.
        $sql_notes = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['customer_notes'] . "` (
            `id`             bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `customer_id`    bigint(20) unsigned NOT NULL,
            `author_user_id` bigint(20) unsigned DEFAULT NULL,
            `note`           longtext NOT NULL,
            `created_at`     timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_customer_id` (`customer_id`)
        ) $collate;";

        dbDelta( $sql_notes );

        self::mark_installed( 'customer' );
    }

    /**
     * Creates `vulocart_orders`/`vulocart_order_items`.
     *
     * @return void
     */
    public static function create_order_tables() {
        global $wpdb;

        $installed = (string) get_option( self::TABLE_VERSIONS['order'][0], '' );

        if ( ! self::is_behind( 'order' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        // `order_number` is set after the insert (see WPDBOrderRepository::insert()); `access_token`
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

        self::mark_installed( 'order' );
    }

    /**
     * Creates `vulocart_payment_transactions` - the Payment Framework's own audit ledger, one row per gateway call
     * (intent/authorize/capture/refund/cancel/webhook), independent of `vulocart_orders` (a row can exist before an
     * order does, while a payment intent is still cart-scoped - `order_id` is nullable and gets linked once one
     * exists).
     *
     * @return void
     */
    public static function create_payment_table() {
        global $wpdb;

        if ( ! self::is_behind( 'payment' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        // `type` is one of 'intent'/'authorize'/'capture'/'refund'/
        // 'cancel'/'webhook' - a log entry, not a state machine row (a
        // single payment naturally has several rows: authorize, capture,
        // a later partial refund). `gateway_transaction_id` is how
        // `handle_webhook()`'s own result gets reconciled back to the
        // right row/order without the gateway ever knowing this table
        // exists. `raw_response` is admin-visible-only audit data, never
        // returned to the storefront.
        $sql = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['payment_transactions'] . "` (
            `id`                     bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `order_id`               bigint(20) unsigned DEFAULT NULL,
            `cart_token`             varchar(64) DEFAULT NULL,
            `gateway`                varchar(50) NOT NULL,
            `type`                   varchar(20) NOT NULL,
            `gateway_transaction_id` varchar(191) DEFAULT NULL,
            `status`                 varchar(20) NOT NULL,
            `amount`                 decimal(19,4) NOT NULL DEFAULT 0.0000,
            `currency`               varchar(10) DEFAULT NULL,
            `raw_response`           longtext DEFAULT NULL,
            `created_at`             timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`             timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_order_id` (`order_id`),
            KEY `idx_gateway_transaction_id` (`gateway_transaction_id`),
            KEY `idx_cart_token` (`cart_token`)
        ) $collate;";

        dbDelta( $sql );

        self::mark_installed( 'payment' );
    }

    /**
     * Creates `vulocart_download_grants` - one row per file of each digital product of a paid order line (a bundle can
     * hold several products): the buyer's own link (its `token`), how many downloads it allows and until when. Also
     * creates the private files folder.
     *
     * @return void
     */
    public static function create_download_table() {
        global $wpdb;

        if ( ! self::is_behind( 'download' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        // `item_file` is unique: each file of a line's product is granted once, and granting again (a second "paid" event) is a no-op.
        // `file_ref` is the product's file at the time of purchase: a `vulocart-private://` reference or a URL.
        // `file_key` is '' for the product's own file, and the file's key for one a module added (`vulocart_digital_files`).
        $sql = "CREATE TABLE {$wpdb->prefix}" . Utill::TABLES['download_grants'] . " (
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
        $table = $wpdb->prefix . Utill::TABLES['download_grants'];

        foreach ( array( 'order_item_id', 'item_product' ) as $old_key ) {
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $old_key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $table, $old_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
        }

        Downloads\PrivateFiles::ensure_folder();

        self::mark_installed( 'download' );
    }

    /**
     * Creates `vulocart_coupons`: one row per discount code.
     *
     * Coupons were a vulocart-pro module until 2026-12-23, with their own table (`vulocart_pro_coupons`). A store that
     * used it gets its codes copied over once, with their ids and usage counts, the first time this table is created.
     *
     * @return void
     */
    public static function create_coupons_table() {
        global $wpdb;

        if ( ! self::is_behind( 'coupons' ) ) {
            return;
        }

        $table   = $wpdb->prefix . Utill::TABLES['coupons'];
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

        self::adopt(
            $wpdb->prefix . 'vulocart_pro_coupons',
            $table,
            'id, code, amount_type, amount, usage_limit, times_used, expires_at, is_active, created_at, updated_at',
            'id, UPPER(code), amount_type, amount, usage_limit, times_used, expires_at, is_active, created_at, updated_at'
        );

        self::mark_installed( 'coupons' );
    }

    /**
     * Creates the shipping zone tables: `vulocart_shipping_zones` (where you ship) and `vulocart_shipping_rates` (what
     * each zone costs, by weight band).
     *
     * Zones and rates were part of vulocart-pro's Fulfillment module until 2026-12-23 (`vulocart_pro_ship_zones`,
     * `vulocart_pro_ship_rates`). A store that used them gets them copied over once, with their ids, so a method id a
     * shopper already chose (`zone-rate-{id}`) still means the same rate.
     *
     * @return void
     */
    public static function create_shipping_tables() {
        global $wpdb;

        if ( ! self::is_behind( 'shipping' ) ) {
            return;
        }

        $zones   = $wpdb->prefix . Utill::TABLES['shipping_zones'];
        $rates   = $wpdb->prefix . Utill::TABLES['shipping_rates'];
        $collate = $wpdb->get_charset_collate();

        // `countries`: JSON array of ISO 3166-1 alpha-2 codes. `regions`: JSON array of "COUNTRY:STATE" codes that
        // narrow the zone to those states. When an address matches several zones, the highest `priority` wins.
        dbDelta(
            "CREATE TABLE `{$zones}` (
            `id`         bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `name`       varchar(191) NOT NULL,
            `countries`  longtext NOT NULL,
            `regions`    longtext DEFAULT NULL,
            `priority`   int(11) NOT NULL DEFAULT 0,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (`id`)
        ) $collate;"
        );

        // A rate applies to a cart weight from `min_weight` up to `max_weight` (NULL = no upper limit). It costs
        // `base_cost` plus `cost_per_weight_unit` for every unit over `min_weight`, and nothing once the subtotal
        // reaches `free_shipping_threshold` (NULL = never free).
        dbDelta(
            "CREATE TABLE `{$rates}` (
            `id`                      bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `zone_id`                 bigint(20) unsigned NOT NULL,
            `label`                   varchar(191) NOT NULL,
            `base_cost`               decimal(19,4) NOT NULL DEFAULT 0.0000,
            `min_weight`              decimal(10,3) NOT NULL DEFAULT 0.000,
            `max_weight`              decimal(10,3) DEFAULT NULL,
            `cost_per_weight_unit`    decimal(19,4) NOT NULL DEFAULT 0.0000,
            `free_shipping_threshold` decimal(19,4) DEFAULT NULL,
            `created_at`              timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`              timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (`id`),
            KEY `idx_zone_id` (`zone_id`)
        ) $collate;"
        );

        self::adopt( $wpdb->prefix . 'vulocart_pro_ship_zones', $zones, 'id, name, countries, regions, priority, created_at, updated_at' );
        self::adopt( $wpdb->prefix . 'vulocart_pro_ship_rates', $rates, 'id, zone_id, label, base_cost, min_weight, max_weight, cost_per_weight_unit, free_shipping_threshold, created_at, updated_at' );

        self::mark_installed( 'shipping' );
    }

    /**
     * Creates `vulocart_tax_rates`: one row per tax rate, matched against where an order is going (country, state,
     * postcode) and the product's tax class.
     *
     * @return void
     */
    public static function create_tax_table() {
        global $wpdb;

        if ( ! self::is_behind( 'tax' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        // An empty `country`/`state`/`postcode` means "any". `priority` stacks taxes: within one priority the most
        // specific match wins, and every priority that matches adds its rate (a federal and a regional tax).
        $sql = "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['tax_rates'] . "` (
            `id`         bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `tax_class`  varchar(64) NOT NULL DEFAULT 'standard',
            `country`    varchar(2) NOT NULL DEFAULT '',
            `state`      varchar(64) NOT NULL DEFAULT '',
            `postcode`   varchar(255) NOT NULL DEFAULT '',
            `rate`       decimal(8,4) NOT NULL DEFAULT 0.0000,
            `name`       varchar(100) NOT NULL DEFAULT '',
            `priority`   int(11) NOT NULL DEFAULT 1,
            `shipping`   tinyint(1) NOT NULL DEFAULT 1,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (`id`),
            KEY `idx_tax_class` (`tax_class`),
            KEY `idx_country` (`country`)
        ) $collate;";

        dbDelta( $sql );

        self::mark_installed( 'tax' );
    }

    /**
     * Creates `vulocart_ai_usage_log` - the insert-only log of AI calls (classes/AI/AiClient.php).
     *
     * @return void
     */
    public static function create_ai_table() {
        global $wpdb;

        if ( ! self::is_behind( 'ai' ) ) {
            return;
        }

        $collate = $wpdb->get_charset_collate();

        dbDelta(
            "CREATE TABLE `{$wpdb->prefix}" . Utill::TABLES['ai_usage_log'] . "` (
                `id`                 bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `provider`           varchar(50) NOT NULL,
                `model`              varchar(100) NOT NULL DEFAULT '',
                `feature`            varchar(100) NOT NULL,
                `prompt_tokens`      int(11) NOT NULL DEFAULT 0,
                `completion_tokens`  int(11) NOT NULL DEFAULT 0,
                `success`            tinyint(1) NOT NULL DEFAULT 1,
                `error_message`      text DEFAULT NULL,
                `created_at`         timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_feature` (`feature`)
            ) $collate;"
        );

        self::mark_installed( 'ai' );
    }

    /**
     * Copies the rows of one of vulocart-pro's old tables, once, into an empty table of this plugin.
     *
     * @param string      $old     The old table.
     * @param string      $target  This plugin's table.
     * @param string      $columns The target's columns (a fixed list written above, never input).
     * @param string|null $select  What to read them from, when it is not the same list (also fixed).
     * @return void
     */
    private static function adopt( string $old, string $target, string $columns, ?string $select = null ): void {
        global $wpdb;

        $select = $select ?? $columns;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time copy between two of this plugin's own tables.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) {
            return;
        }

        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $target ) ) > 0 ) {
            return;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- both lists are fixed, written by the callers above.
        $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i ({$columns}) SELECT {$select} FROM %i", $target, $old ) );
        // phpcs:enable
    }

    /**
     * Uninstall routine (register_uninstall_hook, wired in VuloCart::__construct). Keeps the store's own data unless
     * Settings → Advanced says "Delete everything", so deleting the plugin by accident never destroys a store.
     * VuloCart Pro's own tables and options, and the Shop, Cart, Checkout and My account pages, are left alone.
     *
     * Usage-tracking state is the exception: the VuloCloud connection, the verification token and the activation
     * flags the shared Engagement framework keeps under this plugin's id go whatever the setting says, because they
     * describe the install rather than the store, and keeping them would leave a deleted plugin reporting. This
     * matches what the sibling plugins do from their own uninstall.php.
     *
     * Note for anyone tempted to add an uninstall.php here to match them: WordPress runs uninstall.php *instead of*
     * a registered uninstall hook, so adding that file would silently disable everything below it.
     *
     * @return void
     */
    public static function uninstall() {
        if ( class_exists( \VuloLabs\Engagement\Engagement::class ) ) {
            \VuloLabs\Engagement\Engagement::uninstall_plugin_data( 'vulocart' );
        }

        $settings = get_option( Utill::SETTINGS_KEY, array() );

        if ( ! is_array( $settings ) || 'delete_everything' !== ( $settings['keep_data_uninstall'] ?? 'keep_data' ) ) {
            return;
        }

        global $wpdb;

        \VuloCart\Downloads\PrivateFiles::delete_all();

        foreach ( Utill::TABLES as $table ) {
            // Table identifiers can't be prepared placeholders; the names are constants (Utill::TABLES).
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}{$table}`" );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $options = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s ) AND option_name NOT LIKE %s",
                $wpdb->esc_like( 'vulocart_' ) . '%',
                $wpdb->esc_like( '_transient_vulocart_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_vulocart_' ) . '%',
                '%' . $wpdb->esc_like( 'vulocart_pro_' ) . '%'
            )
        );

        foreach ( $options as $option ) {
            delete_option( $option );
        }

        delete_metadata( 'user', 0, \VuloCart\Customer\CustomerService::PHONE_USER_META_KEY, '', true );

        foreach ( array( \VuloCart\Cart\CartCleanupScheduler::HOOK, \VuloCart\Payment\AbandonedPayments::CRON_HOOK ) as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }
    }
}
