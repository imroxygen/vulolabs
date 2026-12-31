<?php
/**
 * Util class file.
 *
 * @package VuloCart
 */

namespace VuloCart\ProductVariants;

use VuloCart\Database\Schema;
use VuloCart\Database\Table;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Variants Util class.
 *
 * Owns `vulocart_product_variants` - one row per attribute-value combination
 * (e.g. `{"Color":"Red","Size":"M"}`) a product is sold in, each with
 * its own optional SKU/price/stock override. Builds on top of the
 * existing Attribute *definitions* (Catalog\ProductAttribute,
 * `GET /attributes`) rather than duplicating them - this module only ever
 * reads that list (via the REST layer, same as any other client), never
 * writes to it.
 *
 * No `UNIQUE KEY` on `(product_id, attribute_values)` - MySOL can't
 * usefully unique-index a `longtext` column without a generated column
 * this table doesn't have - so duplicate-combination prevention happens
 * in `generate_matrix()` instead, checked in PHP against
 * `list_for_product()`'s already-fetched rows.
 *
 * Variants were part of vulocart-pro until 2026-12-23 (`vulocart_pro_product_variants`, `..._variant_options`,
 * `..._variant_stock_log`). A store that used them gets them copied over once, with their ids, so carts and orders
 * that name a variant id still mean the same variant (`adopt_pro_tables()`).
 *
 * @class       Util class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Util {

    use Table;

    /**
     * The table's name, without the site's prefix.
     *
     * @var string
     */
    const TABLE = Utill::TABLES['product_variants'];

    /**
     * Version-gate option: maybe_create_table() runs only while the stored
     * version is behind TABLE_SCHEMA_VERSION.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION_OPTION = 'vulocart_product_variants_table_version';

    /**
     * Current schema version.
     *
     * @var string
     */
    const TABLE_SCHEMA_VERSION = '1.2.0';

    /**
     * Most options (Size, Colour, Material) a product can have.
     */
    const MAX_OPTIONS = 3;

    /**
     * Most variants a product can have, so the editor and the storefront picker stay usable.
     */
    const MAX_VARIANTS = 250;

    /**
     * Util constructor. The tables are created on activation and upgraded on the first request after an update.
     */
    public function __construct() {
        add_action( 'vulocart_activated_module_product-variants', array( $this, 'maybe_create_table' ) );
        add_action( 'init', array( $this, 'maybe_create_table' ), 5 );
        add_filter( 'vulocart_return_variant_stock', array( $this, 'return_units' ), 10, 3 );
        add_filter( 'vulocart_take_variant_stock', array( $this, 'take_units' ), 10, 3 );
        add_action( 'vulocart_product_deleted', array( $this, 'forget_product' ) );
        add_action( 'vulocart_product_duplicated', array( $this, 'copy_product' ), 10, 2 );
    }

    /**
     * A deleted product's variants and options go with it, so their SKUs can be used again.
     *
     * @param array{product?: \VuloCart\Product\Product} $payload Event payload.
     * @return void
     */
    public function forget_product( $payload ): void {
        $product_id = (int) ( $payload['product']->id ?? 0 );

        if ( $product_id ) {
            global $wpdb;

            $wpdb->delete( $this->get_table(), array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->delete( $this->get_options_table(), array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * A copy of a Variable product gets its options and variants, without SKUs (a SKU belongs to one variant).
     *
     * @param \VuloCart\Product\Product $copy   The new draft.
     * @param \VuloCart\Product\Product $source The product it was copied from.
     * @return void
     */
    public function copy_product( $copy, $source ): void {
        if ( ! Checkout::is_variable( $source ) || ! $copy || ! $copy->id ) {
            return;
        }

        global $wpdb;

        foreach ( $this->list_for_product( (int) $source->id ) as $row ) {
            unset( $row['id'], $row['created_at'], $row['updated_at'] );
            $row['product_id'] = (int) $copy->id;
            $row['sku']        = null;
            $wpdb->insert( $this->get_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        $wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $this->get_options_table(),
            array(
                'product_id' => (int) $copy->id,
                'options'    => wp_json_encode( $this->get_config( (int) $source->id ) ),
            )
        );
    }

    /**
     * The table that keeps each product's option list in the merchant's order (`[{name, values[]}]`).
     *
     * @return string
     */
    public function get_options_table(): string {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['product_variant_options'];
    }

    /**
     * Orders whose variant stock has already been taken off, so a paid order is counted once.
     *
     * @return string
     */
    public function get_stock_log_table(): string {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['product_variant_stock_log'];
    }

    /**
     * Creates the table - only
     * when TABLE_SCHEMA_VERSION_OPTION is behind TABLE_SCHEMA_VERSION.
     *
     * @return void
     */
    public function maybe_create_table(): void {
        if ( ! Schema::is_behind( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION ) ) {
            return;
        }

        global $wpdb;

        $collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE `{$this->get_table()}` (
            `id`               bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            `product_id`      bigint(20) unsigned NOT NULL,
            `attribute_values` longtext DEFAULT NULL,
            `sku`              varchar(191) DEFAULT NULL,
            `price`            decimal(10,2) DEFAULT NULL,
            `stock_quantity`   int(11) DEFAULT NULL,
            `stock_status`     varchar(20) DEFAULT NULL,
            `variant_key`      varchar(191) DEFAULT NULL,
            `enabled`          tinyint(1) NOT NULL DEFAULT 1,
            `sale_price`       decimal(10,2) DEFAULT NULL,
            `image_id`         bigint(20) unsigned DEFAULT NULL,
            `weight`           decimal(10,3) DEFAULT NULL,
            `barcode`          varchar(191) DEFAULT NULL,
            `note`             text DEFAULT NULL,
            `created_at`       timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`       timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `product_id` (`product_id`),
            KEY `variant_key` (`product_id`, `variant_key`)
        ) $collate;";

        dbDelta( $sql );

        dbDelta(
            "CREATE TABLE `{$this->get_options_table()}` (
            `product_id` bigint(20) unsigned NOT NULL,
            `options`    longtext NOT NULL,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`product_id`)
        ) $collate;"
        );

        dbDelta(
            "CREATE TABLE `{$this->get_stock_log_table()}` (
            `order_id`   bigint(20) unsigned NOT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`order_id`)
        ) $collate;"
        );

        $this->adopt_pro_tables();
        $this->migrate_to_ids();

        update_option( self::TABLE_SCHEMA_VERSION_OPTION, self::TABLE_SCHEMA_VERSION );
    }

    /**
     * Copies vulocart-pro's old variant tables, once, into these empty ones, ids included.
     *
     * @return void
     */
    private function adopt_pro_tables(): void {
        global $wpdb;

        $pairs = array(
            array( $wpdb->prefix . 'vulocart_pro_product_variants', $this->get_table(), '`id`, `product_id`, `attribute_values`, `sku`, `price`, `stock_quantity`, `stock_status`, `variant_key`, `enabled`, `sale_price`, `image_id`, `weight`, `barcode`, `note`, `created_at`, `updated_at`' ),
            array( $wpdb->prefix . 'vulocart_pro_product_variant_options', $this->get_options_table(), '`product_id`, `options`, `updated_at`' ),
            array( $wpdb->prefix . 'vulocart_pro_product_variant_stock_log', $this->get_stock_log_table(), '`order_id`, `created_at`' ),
        );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time copy between this plugin's own tables.
        foreach ( $pairs as list( $old, $new, $columns ) ) {
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) {
                continue;
            }

            if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) > 0 ) {
                continue;
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $columns is one of the fixed lists above.
            $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i ({$columns}) SELECT {$columns} FROM %i", $new, $old ) );
        }
        // phpcs:enable
    }

    /**
     * Lists every variant of one product.
     *
     * @param int $product_id Product id.
     * @return array<int, array<string, mixed>>
     */
    public function list_for_product( int $product_id ): array {
        global $wpdb;

        return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare( "SELECT * FROM {$this->get_table()} WHERE product_id = %d ORDER BY id ASC", $product_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
    }

    /**
     * The empty setup of a product with no variants yet.
     *
     * @return array<string, mixed>
     */
    public static function empty_config(): array {
        return array(
			'swatch_shape'    => 'round',
			'default_variant' => null,
			'options'         => array(),
		);
    }

    /**
     * A product's variant setup: swatch shape, default variant and options (`{id, name, show_as, attribute_id,
     * values: [{id, label, color, image_id}]}`), in the merchant's order.
     *
     * @param int $product_id Product id.
     * @return array<string, mixed>
     */
    public function get_config( int $product_id ): array {
        global $wpdb;

        $raw    = $wpdb->get_var( $wpdb->prepare( "SELECT options FROM {$this->get_options_table()} WHERE product_id = %d", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
        $config = $raw ? json_decode( (string) $raw, true ) : null;

        return is_array( $config ) && isset( $config['options'] ) ? $config + self::empty_config() : self::empty_config();
    }

    /**
     * Option names with their value labels (`[{name, values: string[]}]`) - what the storefront picker shows.
     *
     * @param int $product_id Product id.
     * @return array<int, array{name: string, values: string[]}>
     */
    public function get_options( int $product_id ): array {
        return array_map(
            fn( $option ) => array(
				'name'   => (string) $option['name'],
				'values' => array_map( fn( $value ) => (string) $value['label'], (array) $option['values'] ),
            ),
            $this->active_options( $this->get_config( $product_id )['options'] )
        );
    }

    /**
     * Options that make variants: named, with at least one value.
     *
     * @param array<int, array<string, mixed>> $options Options.
     * @return array<int, array<string, mixed>>
     */
    public static function active_options( array $options ): array {
        return array_values( array_filter( $options, fn( $option ) => '' !== trim( (string) ( $option['name'] ?? '' ) ) && ! empty( $option['values'] ) ) );
    }

    /**
     * Every variant key of the options: value ids joined with `|`, in option and value order.
     *
     * @param array<int, array<string, mixed>> $options Options.
     * @return array<string, array<string, string>> Key => option name => value label.
     */
    public static function variant_keys( array $options ): array {
        $rows = array( '' => array() );

        foreach ( self::active_options( $options ) as $option ) {
            $next = array();

            foreach ( $rows as $key => $labels ) {
                foreach ( $option['values'] as $value ) {
                    $next[ ( '' === $key ? '' : $key . '|' ) . $value['id'] ] = $labels + array( (string) $option['name'] => (string) $value['label'] );
                }
            }

            $rows = $next;
        }

        return self::active_options( $options ) ? $rows : array();
    }

    /**
     * Replaces a product's whole setup. Rows whose key still exists keep their id (orders and carts refer to it).
     *
     * @param int                  $product_id Product id.
     * @param array<string, mixed> $config     Validated `{swatch_shape, default_variant, options}`.
     * @param array<string, array> $variants   Key => validated variant fields.
     * @return void
     */
    public function sync_config( int $product_id, array $config, array $variants ): void {
        global $wpdb;

        $existing = array();

        foreach ( $this->list_for_product( $product_id ) as $row ) {
            $existing[ (string) $row['variant_key'] ] = (int) $row['id'];
        }

        foreach ( self::variant_keys( $config['options'] ) as $key => $labels ) {
            $data = $variants[ $key ];
            $row  = array(
                'variant_key'      => $key,
                'attribute_values' => wp_json_encode( $labels ),
                'enabled'          => $data['enabled'] ? 1 : 0,
                'price'            => $data['price'],
                'sale_price'       => $data['sale_price'],
                'stock_quantity'   => $data['stock'],
                'stock_status'     => null !== $data['stock'] && $data['stock'] <= 0 ? 'out_of_stock' : 'in_stock',
                'sku'              => $data['sku'],
                'image_id'         => $data['image_id'],
                'weight'           => $data['weight'],
                'barcode'          => $data['barcode'],
                'note'             => $data['note'],
            );

            if ( isset( $existing[ $key ] ) ) {
                $wpdb->update( $this->get_table(), $row, array( 'id' => $existing[ $key ] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                unset( $existing[ $key ] );
            } else {
                $wpdb->insert( $this->get_table(), array( 'product_id' => $product_id ) + $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
        }

        foreach ( $existing as $id ) {
            $wpdb->delete( $this->get_table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        $wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $this->get_options_table(),
            array(
				'product_id' => $product_id,
				'options'    => wp_json_encode( $config ),
            )
        ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /**
     * What a variant row costs: its sale price when set and lower, otherwise its price.
     *
     * @param array<string, mixed> $row Variant row.
     * @return float|null
     */
    public static function effective_price( array $row ): ?float {
        if ( null === $row['price'] ) {
            return null;
        }

        $sale = isset( $row['sale_price'] ) && null !== $row['sale_price'] ? (float) $row['sale_price'] : null;

        return null !== $sale && $sale < (float) $row['price'] ? $sale : (float) $row['price'];
    }

    /**
     * What a variant costs in the currency this product object is in.
     *
     * @param array<string, mixed>      $row     Variant row.
     * @param \VuloCart\Product\Product $product Its product, converted or not.
     * @return float
     */
    public static function price_for( array $row, $product ): float {
        $price = \VuloCart\Currency::for_product( (float) self::effective_price( $row ), $product, true );

        /**
         * `vulocart_variant_price` - what a variant costs, for a module that keeps prices of the store's own for a
         * shopper's currency.
         *
         * @param float                            $price   Price in the product's currency.
         * @param array<string, mixed>             $row     Variant row.
         * @param \VuloCart\Product\Product $product Its product, converted or not.
         */
        return (float) apply_filters( 'vulocart_variant_price', $price, $row, $product );
    }

    /**
     * A variant as it can be sold now: its row, with in `stock_quantity` how many units can still be sold (null for no
     * limit) and in `stock_status` whether any can.
     *
     * @param array<string, mixed> $row Variant row.
     * @return array<string, mixed>
     */
    public static function for_sale( array $row ): array {
        /**
         * `vulocart_variant_for_sale` - how many units of a variant can be sold, for a module that sells more or fewer than
         * are in stock. vulocart-pro's Pre-orders answers with what is left of the pre-order limit, and keeps back units
         * already promised.
         *
         * @param array<string, mixed> $row Variant row; change only `stock_quantity` and `stock_status`.
         */
        return (array) apply_filters( 'vulocart_variant_for_sale', $row );
    }

    /**
     * Whether a shopper can buy a variant at all: on, priced, not sold out.
     *
     * @param array<string, mixed> $row Variant row.
     * @return bool
     */
    public static function is_sellable( array $row ): bool {
        $row = self::for_sale( $row );

        return ! empty( $row['enabled'] ) && null !== $row['price'] && 'out_of_stock' !== $row['stock_status'] && ( null === $row['stock_quantity'] || (int) $row['stock_quantity'] > 0 );
    }

    /**
     * Lowest and highest price customers pay across the product's variants that are on.
     *
     * @param int                            $product_id Product id.
     * @param \VuloCart\Product\Product|null $product    The product in a shopper's currency; null for the stored prices.
     * @return array{min: float, max: float}|null
     */
    public function price_range( int $product_id, $product = null ): ?array {
        $prices = array();

        foreach ( $this->list_for_product( $product_id ) as $row ) {
            if ( null !== $row['price'] && ! empty( $row['enabled'] ) ) {
                $prices[] = $product ? self::price_for( $row, $product ) : self::effective_price( $row );
            }
        }

        return $prices ? array(
			'min' => min( $prices ),
			'max' => max( $prices ),
		) : null;
    }

    /**
     * 1.2.0: variants are keyed by stable option/value ids instead of labels, so renaming a value keeps its variant.
     * Older setups (`[{name, values: string[]}]`, or none stored) get ids, and every row gets its key.
     *
     * @return void
     */
    private function migrate_to_ids(): void {
        global $wpdb;

        $product_ids = $wpdb->get_col( "SELECT DISTINCT product_id FROM {$this->get_table()} WHERE variant_key IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

        foreach ( array_map( 'intval', $product_ids ) as $product_id ) {
            $raw    = $wpdb->get_var( $wpdb->prepare( "SELECT options FROM {$this->get_options_table()} WHERE product_id = %d", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
            $legacy = $raw ? json_decode( (string) $raw, true ) : null;
            $rows   = $this->list_for_product( $product_id );

            // Options from the stored list, or rebuilt from the rows' labels in the order they first appear.
            $names = array();

            if ( is_array( $legacy ) && ! isset( $legacy['options'] ) ) {
                foreach ( $legacy as $option ) {
                    $names[ (string) $option['name'] ] = array_map( 'strval', (array) $option['values'] );
                }
            }

            foreach ( $rows as $row ) {
                foreach ( (array) json_decode( (string) $row['attribute_values'], true ) as $name => $label ) {
                    $names[ $name ] = $names[ $name ] ?? array();

                    if ( ! in_array( (string) $label, $names[ $name ], true ) ) {
                        $names[ $name ][] = (string) $label;
                    }
                }
            }

            $options = array();
            $ids     = array();
            $o       = 0;

            foreach ( $names as $name => $labels ) {
                $values = array();

                foreach ( array_values( $labels ) as $index => $label ) {
                    $id                     = 'v_' . ( $o + 1 ) . '_' . ( $index + 1 );
                    $ids[ $name ][ $label ] = $id;
                    $values[]               = array(
						'id'       => $id,
						'label'    => $label,
						'color'    => null,
						'image_id' => null,
					);
                }

                $options[] = array(
					'id'           => 'o_' . ( ++$o ),
					'name'         => (string) $name,
					'show_as'      => 'button',
					'attribute_id' => null,
					'values'       => $values,
				);
            }

            foreach ( $rows as $row ) {
                $labels = (array) json_decode( (string) $row['attribute_values'], true );
                $key    = array();

                foreach ( $options as $option ) {
                    $key[] = $ids[ $option['name'] ][ (string) ( $labels[ $option['name'] ] ?? '' ) ] ?? 'missing';
                }

                $wpdb->update( $this->get_table(), array( 'variant_key' => implode( '|', $key ) ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }

            $wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $this->get_options_table(),
                array(
					'product_id' => $product_id,
					'options'    => wp_json_encode(
                        array(
							'swatch_shape'    => 'round',
							'default_variant' => null,
							'options'         => $options,
                        )
					),
                )
            ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * Takes sold units off variant stock once per order. Returns false when this order was already counted.
     *
     * @param int             $order_id Order id.
     * @param array<int, int> $sold     Variant id => units sold.
     * @return bool
     */
    public function record_sale( int $order_id, array $sold ): bool {
        global $wpdb;

        // The log row is the lock: a second payment event for the same order inserts nothing and changes nothing.
        $logged = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$this->get_stock_log_table()} (order_id) VALUES (%d)", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

        if ( 1 !== (int) $logged ) {
            return false;
        }

        foreach ( $sold as $variant_id => $units ) {
            $this->take_units( false, $variant_id, $units );
        }

        return true;
    }

    /**
     * `vulocart_take_variant_stock`: takes units off variant stock, for a module that does so later than payment
     * (vulocart-pro's Pre-orders, on release). The caller makes sure it happens once.
     *
     * @param bool $taken      Whether something took them already.
     * @param int  $variant_id Variant id.
     * @param int  $units      Units sold.
     * @return bool Whether the stock changed; false when it is not counted.
     */
    public function take_units( $taken, $variant_id, $units ) {
        global $wpdb;

        if ( $taken || (int) $units <= 0 ) {
            return $taken;
        }

        $before = $wpdb->get_row( $wpdb->prepare( "SELECT id, product_id, sku, stock_quantity FROM {$this->get_table()} WHERE id = %d", (int) $variant_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

        $changed = (bool) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "UPDATE {$this->get_table()} SET stock_status = IF(GREATEST(stock_quantity - %d, 0) = 0, 'out_of_stock', stock_status), stock_quantity = GREATEST(stock_quantity - %d, 0) WHERE id = %d AND stock_quantity IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                (int) $units,
                (int) $units,
                (int) $variant_id
            )
        );

        if ( $changed && $before && null !== $before['stock_quantity'] ) {
            /**
             * `vulocart_variant_stock_changed` - a variant's stock count went down after a sale.
             *
             * @param array{id: string, product_id: string, sku: string|null} $variant The variant.
             * @param int                                                     $before  Units before.
             * @param int                                                     $after   Units now.
             */
            do_action( 'vulocart_variant_stock_changed', $before, (int) $before['stock_quantity'], max( 0, (int) $before['stock_quantity'] - (int) $units ) );
        }

        return $changed;
    }

    /**
     * `vulocart_return_variant_stock`: puts units that came back into variant stock. A variant that was sold out can be
     * bought again.
     *
     * @param bool $returned   Whether something put them back already.
     * @param int  $variant_id Variant id.
     * @param int  $units      Units that came back.
     * @return bool Whether the stock changed; false when it is not counted.
     */
    public function return_units( $returned, $variant_id, $units ) {
        global $wpdb;

        if ( $returned || (int) $units <= 0 ) {
            return $returned;
        }

        // MySQL sets the columns from left to right, so the status still sees the old quantity.
        return (bool) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "UPDATE {$this->get_table()} SET stock_status = IF(stock_quantity <= 0 AND stock_status = 'out_of_stock', 'in_stock', stock_status), stock_quantity = stock_quantity + %d WHERE id = %d AND stock_quantity IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                (int) $units,
                (int) $variant_id
            )
        );
    }
}
