<?php
/**
 * Install class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the shipping zone tables: `vulocart_shipping_zones` (where you ship) and `vulocart_shipping_rates` (what each
 * zone costs, by weight band). Created when the Shipping module is on and upgraded on the first request after an
 * update (version-gated).
 *
 * Zones and rates were part of vulocart-pro's Fulfillment module until 2026-12-23 (`vulocart_pro_ship_zones`,
 * `vulocart_pro_ship_rates`). A store that used them gets them copied over once, with their ids, so a method id a
 * shopper already chose (`zone-rate-{id}`) still means the same rate.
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
    const TABLE_SCHEMA_VERSION_OPTION = 'vulocart_shipping_zones_table_version';

    /**
     * Current schema version.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION = '1.0.0';

    /**
     * Install constructor.
     */
    public function __construct() {
        add_action( 'vulocart_activated_module_shipping', array( $this, 'maybe_create_tables' ) );
    }

    /**
     * The zones table's full name.
     *
     * @return string
     */
    public static function zones_table(): string {
        global $wpdb;

        return $wpdb->prefix . 'vulocart_shipping_zones';
    }

    /**
     * The rates table's full name.
     *
     * @return string
     */
    public static function rates_table(): string {
        global $wpdb;

        return $wpdb->prefix . 'vulocart_shipping_rates';
    }

    /**
     * Creates or upgrades both tables when their schema version is behind.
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

        $zones   = self::zones_table();
        $rates   = self::rates_table();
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

        $this->adopt( $wpdb->prefix . 'vulocart_pro_ship_zones', $zones, 'id, name, countries, regions, priority, created_at, updated_at' );
        $this->adopt( $wpdb->prefix . 'vulocart_pro_ship_rates', $rates, 'id, zone_id, label, base_cost, min_weight, max_weight, cost_per_weight_unit, free_shipping_threshold, created_at, updated_at' );

        update_option( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION );
    }

    /**
     * Copies the rows of one of vulocart-pro's old tables, once, into an empty table of this module.
     *
     * @param string $old     The old table.
     * @param string $target  This module's table.
     * @param string $columns The columns both have (a fixed list written above, never input).
     * @return void
     */
    private function adopt( string $old, string $target, string $columns ): void {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time copy between two of this plugin's own tables.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) {
            return;
        }

        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $target ) ) > 0 ) {
            return;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $columns is one of the two fixed lists above.
        $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i ({$columns}) SELECT {$columns} FROM %i", $target, $old ) );
        // phpcs:enable
    }
}
