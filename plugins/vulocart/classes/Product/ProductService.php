<?php
/**
 * ProductService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Product;

use VuloCart\VuloCartException;
use VuloCart\Currency;
use VuloCart\EventDispatcher;

defined( 'ABSPATH' ) || exit;

/**
 * Where product business logic lives. RestAPI\Controllers\Products calls only this class, and this class is the only
 * one that talks to ProductRepositoryInterface. Anything else that creates or lists products (an MCP tool, a future
 * GraphQL resolver) should use this service too, instead of the repository.
 *
 * @class       ProductService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ProductService {

    /**
     * The bound repository implementation.
     *
     * @var ProductRepositoryInterface Resolved via ServiceContainer, not `new`d directly.
     */
    private $repository;

    /**
     * Broadcasts what happened after each mutation.
     *
     * @var EventDispatcher Broadcasts what happened; never decides what should happen.
     */
    private $events;

    /**
     * ProductService constructor.
     *
     * @param ProductRepositoryInterface $repository Resolved via ServiceContainer, not `new`d directly.
     * @param EventDispatcher            $events     Broadcasts what happened; never decides what should happen.
     */
    public function __construct( ProductRepositoryInterface $repository, EventDispatcher $events ) {
        $this->repository = $repository;
        $this->events     = $events;
    }

    /**
     * Fetches one product by id.
     *
     * @param int $id Product id.
     * @return Product|null
     */
    public function get_product( $id ) {
        return Currency::localize( $this->repository->find( $id ) );
    }

    /**
     * Returns a page of products, optionally filtered.
     *
     * @param array{page?: int, per_page?: int, type?: string, types?: string[], status?: string, search?: string, category?: string, exclude?: int} $args Pagination/filter args, already sanitized by the caller. At most 100 per page; all_products() goes through every product.
     * @return array{data: Product[], total: int}
     */
    public function list_products( $args = array() ) {
        $result = $this->repository->paginate( $args );

        $result['data'] = array_map( array( Currency::class, 'localize' ), $result['data'] );

        return $result;
    }

    /**
     * Goes through every product, newest first, for a figure about the whole catalog. Amounts are as stored, not in a
     * shopper's currency.
     *
     * @return \Generator<int, Product>
     */
    public function all_products(): \Generator {
        return $this->repository->all();
    }

    /**
     * Counts products in each ProductType bucket.
     *
     * @return array<string, int>
     */
    public function count_products_by_type() {
        return $this->repository->count_by_type();
    }

    /**
     * Creates a new product and broadcasts `product_created`.
     *
     * @param array{type: string, title: string, slug?: string, sku?: string, status?: string, price?: float, currency?: string, meta?: array<string, mixed>} $data Already-sanitized input. `slug` defaults to one made from the title; either way a taken slug gets `-2`, `-3`...
     * @return Product
     * @throws VuloCartException If the product would get a subtype whose module is off.
     */
    public function create_product( $data ) {
        $meta = isset( $data['meta'] ) && is_array( $data['meta'] ) ? $data['meta'] : array();

        // An import or an API client may not name a kind. Without one, the editor would open the product as Variable.
        if ( 'physical' === $data['type'] && empty( $meta['subtype'] ) ) {
            $meta['subtype'] = 'standard';
        }

        $this->guard_subtype( (string) $data['type'], $meta, null );

        $product = new Product(
            null,
            $data['type'],
            $data['title'],
            $this->unique_slug( sanitize_title( ! empty( $data['slug'] ) ? $data['slug'] : $data['title'] ) ),
            isset( $data['sku'] ) ? $data['sku'] : null,
            isset( $data['status'] ) ? $data['status'] : 'draft',
            isset( $data['price'] ) ? (float) $data['price'] : null,
            isset( $data['currency'] ) ? $data['currency'] : null,
            $meta
        );

        $product = $this->repository->insert( $product );
        $product = $this->ensure_sku( $product );

        $this->events->dispatch( 'product_created', array( 'product' => $product ) );

        return $product;
    }

    /**
     * Refuses a write that would give a product a subtype whose module is off (ProductTypes::SUBTYPE_MODULES). A
     * product that already has that subtype may still be edited, so switching the module off never strands it, and
     * nothing is converted behind the merchant's back.
     *
     * @param string               $type    Type after the write.
     * @param array<string, mixed> $meta    Meta after the write.
     * @param Product|null         $current The stored product, null when creating.
     * @return void
     * @throws VuloCartException When the write is refused.
     */
    private function guard_subtype( string $type, $meta, $current ): void {
        $subtype = is_array( $meta ) && isset( $meta['subtype'] ) ? (string) $meta['subtype'] : '';

        if ( ! \VuloCart\RestAPI\Controllers\ProductTypes::is_subtype_locked( $type, $subtype ) ) {
            return;
        }

        $had = $current && $current->type === $type && is_array( $current->meta ) && ( $current->meta['subtype'] ?? '' ) === $subtype;

        if ( ! $had ) {
            $module = (string) \VuloCart\RestAPI\Controllers\ProductTypes::subtype_module( $type, $subtype );

            if ( 'pro' === $module ) {
                throw new VuloCartException( esc_html__( 'This kind of product needs VuloCart Pro.', 'vulocart' ) );
            }

            throw new VuloCartException(
                esc_html(
                    sprintf(
                        /* translators: %s: module name, e.g. Product Variants. */
                        __( 'This kind of product needs the %s module. Turn it on under Modules first.', 'vulocart' ),
                        \VuloCart\RestAPI\Controllers\ProductTypes::module_label( $module )
                    )
                )
            );
        }
    }

    /**
     * Gives a product saved without a SKU the one suggest_sku() makes from its name. Return false from
     * `vulocart_generate_sku` to keep SKUs empty.
     *
     * @param Product $product Saved product.
     * @return Product
     */
    private function ensure_sku( Product $product ): Product {
        if ( ( null !== $product->sku && '' !== $product->sku ) || ! $product->id || ! apply_filters( 'vulocart_generate_sku', true, $product ) ) {
            return $product;
        }

        $product->sku = (string) apply_filters( 'vulocart_generated_sku', $this->suggest_sku( (string) $product->title, (int) $product->id ), $product );

        return $this->repository->update( $product );
    }

    /**
     * The SKU a product with this name gets when it is saved without one: the name in capitals with dashes
     * (`BLUE-BOTTLE`), then `BLUE-BOTTLE-2`... when another product or variant has it. The editor shows it before saving.
     *
     * @param string $title      Product name.
     * @param int    $product_id The product it is for, 0 for a new one.
     * @return string
     */
    public function suggest_sku( string $title, int $product_id = 0 ): string {
        $base = strtoupper( substr( trim( sanitize_title( $title ), '-' ), 0, 90 ) );
        $base = '' !== $base ? $base : 'P' . ( $product_id ? $product_id : wp_rand( 1000, 9999 ) );
        $sku  = $base;
        $n    = 1;

        while ( $n < 500 && $this->sku_taken( $sku, $product_id ) ) {
            ++$n;
            $sku = $base . '-' . $n;
        }

        return $sku;
    }

    /**
     * Whether another product, or a variant of another product, already uses a SKU.
     *
     * @param string $sku        SKU.
     * @param int    $product_id The product that would get it.
     * @return bool
     */
    private function sku_taken( string $sku, int $product_id ): bool {
        global $wpdb;

        $products = $wpdb->prefix . \VuloCart\Utill::TABLES['products'];
        $variants = $wpdb->prefix . \VuloCart\Utill::TABLES['product_variants'];

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin tables.
        if ( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$products} WHERE sku = %s AND id <> %d", $sku, $product_id ) ) ) {
            return true;
        }

        $has_variants = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $variants ) ) );

        $taken = $has_variants && $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$variants} WHERE sku = %s AND product_id <> %d", $sku, $product_id ) );
        // phpcs:enable

        return (bool) $taken;
    }

    /**
     * A slug no other product has: `blue-bottle`, then `blue-bottle-2`, `blue-bottle-3`...
     *
     * @param string $slug Wanted slug.
     * @return string
     */
    private function unique_slug( $slug ) {
        global $wpdb;

        $slug  = '' !== $slug ? $slug : 'product';
        $table = $wpdb->prefix . \VuloCart\Utill::TABLES['products'];
        $try   = $slug;

        for ( $n = 2; $n < 500; $n++ ) {
            $taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE slug = %s", $try ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.

            if ( ! (int) $taken ) {
                break;
            }

            $try = $slug . '-' . $n;
        }

        return $try;
    }

    /**
     * Updates an existing product and broadcasts `product_updated`.
     *
     * @param int                                                                                                                  $id   Product id.
     * @param array{type?: string, title?: string, status?: string, price?: float, currency?: string, meta?: array<string, mixed>} $data Already-sanitized partial update.
     * @return Product|null Null if no product with this id exists.
     * @throws VuloCartException If the product would newly get a subtype whose module is off.
     */
    public function update_product( $id, $data ) {
        $product = $this->repository->find( $id );

        if ( ! $product ) {
            return null;
        }

        if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
            $data['meta'] = Currency::own_amounts( $data['meta'], $product );
        }

        $this->guard_subtype( isset( $data['type'] ) ? (string) $data['type'] : (string) $product->type, isset( $data['meta'] ) ? $data['meta'] : (array) $product->meta, $product );

        $product->type     = isset( $data['type'] ) ? $data['type'] : $product->type;
        $product->title    = isset( $data['title'] ) ? $data['title'] : $product->title;
        $product->sku      = array_key_exists( 'sku', $data ) ? ( '' === $data['sku'] ? null : $data['sku'] ) : $product->sku;
        $product->status   = isset( $data['status'] ) ? $data['status'] : $product->status;
        $product->price    = array_key_exists( 'price', $data ) ? (float) $data['price'] : $product->price;
        $product->currency = isset( $data['currency'] ) ? $data['currency'] : $product->currency;
        $product->meta     = isset( $data['meta'] ) ? $data['meta'] : $product->meta;

        // A writer that sent only a new price (no meta): keep the stored default price in step with it.
        if ( array_key_exists( 'price', $data ) && ! isset( $data['meta'] ) ) {
            $product->set_default_price( (float) $data['price'] );
        }

        $product = $this->repository->update( $product );
        $product = $this->ensure_sku( $product );

        $this->events->dispatch( 'product_updated', array( 'product' => $product ) );

        return $product;
    }

    /**
     * Deletes a product and broadcasts `product_deleted`. Does not touch
     * any order line item that already references this product's id -
     * same "additive, never silently rewrite other records" posture
     * Catalog\TermService::delete_term()'s own docblock documents for
     * a deleted category/brand/collection/tag.
     *
     * @param int $id Product id.
     * @return bool True if a product was found and deleted.
     */
    public function delete_product( $id ) {
        $product = $this->repository->find( $id );

        if ( ! $product ) {
            return false;
        }

        $deleted = $this->repository->delete( $id );

        if ( $deleted ) {
            $this->events->dispatch( 'product_deleted', array( 'product' => $product ) );
        }

        return $deleted;
    }

    /**
     * Bulk-updates status across several products - the Products list
     * screen's bulk-actions dropdown. Reuses update_product() per id
     * rather than a dedicated bulk SQL statement: this is an occasional
     * admin action on at most a page of selected rows, not a hot path, and
     * reusing update_product() keeps `product_updated` firing once per
     * product exactly like a normal single-item edit would.
     *
     * @param int[]  $ids    Product ids.
     * @param string $status New status.
     * @return int Count of products actually updated.
     */
    public function bulk_update_status( array $ids, $status ) {
        $updated = 0;

        foreach ( $ids as $id ) {
            if ( $this->update_product( $id, array( 'status' => $status ) ) ) {
                ++$updated;
            }
        }

        return $updated;
    }

    /**
     * Bulk-sets price and/or sale price across several products -
     * "Bulk Price Update". `$price` writes Product::$price directly (a
     * real column); `$sale_price` merges into the existing `meta` bag
     * (Products.php's own `sanitize_product_meta()` already stores it
     * there) rather than replacing `meta` wholesale the way
     * update_product()'s own `$data['meta']` handling does - a bulk price
     * pass must never clobber a product's other meta (categories,
     * stock, description, ...).
     *
     * @param int[]      $ids        Product ids.
     * @param float|null $price      New price, or null to leave price untouched.
     * @param float|null $sale_price New sale price, or null to leave it untouched.
     * @return int Count of products actually updated.
     */
    public function bulk_update_price( array $ids, $price, $sale_price ) {
        $updated = 0;

        foreach ( $ids as $id ) {
            $product = $this->repository->find( $id );

            if ( ! $product ) {
                continue;
            }

            if ( null !== $price ) {
                $product->price = $price;
                $product->set_default_price( (float) $price );
            }

            if ( null !== $sale_price ) {
                $product->meta['sale_price'] = $sale_price;
                $product->set_default_price( null, true, (float) $sale_price );
            }

            $product = $this->repository->update( $product );

            $this->events->dispatch( 'product_updated', array( 'product' => $product ) );

            ++$updated;
        }

        return $updated;
    }

    /**
     * Bulk-sets stock status and/or stock quantity across several
     * products - "Bulk Inventory Update". Same meta-merge reasoning as
     * bulk_update_price() above: both fields already live in `meta`
     * (`stock_status`/`stock_quantity`, per sanitize_product_meta()), so
     * this merges into the existing bag rather than replacing it.
     *
     * @param int[]       $ids            Product ids.
     * @param string|null $stock_status   New stock status, or null to leave it untouched.
     * @param int|null    $stock_quantity New stock quantity, or null to leave it untouched.
     * @return int Count of products actually updated.
     */
    public function bulk_update_stock( array $ids, $stock_status, $stock_quantity ) {
        $updated = 0;

        foreach ( $ids as $id ) {
            $product = $this->repository->find( $id );

            if ( ! $product ) {
                continue;
            }

            if ( null !== $stock_status ) {
                $product->meta['stock_status'] = $stock_status;
            }

            if ( null !== $stock_quantity ) {
                $product->meta['stock_quantity'] = $stock_quantity;
            }

            $product = $this->repository->update( $product );

            $this->events->dispatch( 'product_updated', array( 'product' => $product ) );

            ++$updated;
        }

        return $updated;
    }

    /**
     * Takes sold units off a product's own stock, down to 0. The last unit also marks it out of stock, unless it may be
     * bought on backorder. Does nothing when its stock is not counted (ProductStock::is_tracked()).
     *
     * @param int $id    Product id.
     * @param int $units Units sold.
     * @return bool Whether the stock changed.
     */
    public function reduce_stock( int $id, int $units ): bool {
        return $this->change_stock( $id, -$units );
    }

    /**
     * Puts units back into a product's own stock. A product that was sold out can be bought again. Does nothing when its
     * stock is not counted.
     *
     * @param int $id    Product id.
     * @param int $units Units that came back.
     * @return bool Whether the stock changed.
     */
    public function add_stock( int $id, int $units ): bool {
        return $units > 0 && $this->change_stock( $id, $units );
    }

    /**
     * Changes a product's own stock count, never below 0, and the status that follows from it.
     *
     * @param int $id    Product id.
     * @param int $delta Units added, or taken when negative.
     * @return bool Whether the stock is counted.
     */
    private function change_stock( int $id, int $delta ): bool {
        global $wpdb;

        // Stock is part of the product's JSON meta, so two orders paid at the same moment take turns here; otherwise
        // both could read the same count.
        $lock = $wpdb->prefix . 'vulocart_stock_' . $id;
        $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        try {
            $product  = $this->repository->refresh( $id );
            $quantity = $product && ProductStock::is_tracked( $product ) ? ( $product->meta['stock_quantity'] ?? null ) : null;

            if ( ! is_numeric( $quantity ) ) {
                return false;
            }

            $left                            = max( 0, (int) $quantity + $delta );
            $product->meta['stock_quantity'] = $left;
            $status                          = $product->meta['stock_status'] ?? '';

            if ( 0 === $left && 'backorder' !== $status ) {
                $product->meta['stock_status'] = 'out_of_stock';
            } elseif ( $delta > 0 && (int) $quantity <= 0 && 'out_of_stock' === $status ) {
                // Not when units were left: then the store itself took it out of sale.
                $product->meta['stock_status'] = 'in_stock';
            }

            $product = $this->repository->update( $product );
        } finally {
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        $this->events->dispatch( 'product_updated', array( 'product' => $product ) );

        /**
         * `vulocart_product_stock_changed` - a product's own stock count went up or down (an order was paid, units
         * came back). Notifications\StoreEmails tells the store when it runs low or out.
         *
         * @param \VuloCart\Product\Product $product The product, as saved.
         * @param int                        $before  Units before.
         * @param int                        $after   Units now.
         */
        do_action( 'vulocart_product_stock_changed', $product, (int) $quantity, $left );

        return true;
    }

    /**
     * Bulk-deletes products.
     *
     * @param int[] $ids Product ids.
     * @return int Count of products actually deleted.
     */
    public function bulk_delete( array $ids ) {
        $deleted = 0;

        foreach ( $ids as $id ) {
            if ( $this->delete_product( $id ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
