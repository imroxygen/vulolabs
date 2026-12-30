<?php
/**
 * Install class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the plugin's core database tables with dbDelta().
 *
 * Owns `vulocart_products` plus the catalog tables used by the Products menu: `vulocart_terms` (categories, brands,
 * collections, tags), `vulocart_attributes`, `vulocart_attribute_values`, `vulocart_reviews` and
 * `vulocart_checkout_sessions`. Tables that belong to a module (cart, orders, customers, payments, taxes, AI) are
 * created by that module's own Install.php when the module is activated.
 *
 * @class       Install class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Install {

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
        global $wpdb;

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        self::create_product_table();
        self::create_catalog_taxonomy_tables();
        self::create_checkout_sessions_table();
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
     * Option holding the version of the reviews table, and that version. Bump it with a change to the table.
     *
     * @var string
     */
    const REVIEWS_TABLE_VERSION_OPTION = 'vulocart_review_table_version';

    /**
     * See REVIEWS_TABLE_VERSION_OPTION.
     *
     * @var string
     */
    const REVIEWS_TABLE_VERSION = '1.1.0';

    /**
     * Creates or updates `vulocart_reviews` when its version is behind (also from the ProductReviews module on each
     * load, so a site that already had the table gets `user_id` and `media`).
     *
     * @return void
     */
    public static function create_reviews_table() {
        global $wpdb;

        if ( ! \VuloCart\Database\Schema::is_behind( self::REVIEWS_TABLE_VERSION_OPTION, self::REVIEWS_TABLE_VERSION ) ) {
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

        update_option( self::REVIEWS_TABLE_VERSION_OPTION, self::REVIEWS_TABLE_VERSION );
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
