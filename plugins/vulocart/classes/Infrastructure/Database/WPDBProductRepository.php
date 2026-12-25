<?php
/**
 * WPDBProductRepository class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Infrastructure\Database;

use VuloCart\Domain\Product\Product;
use VuloCart\Domain\Product\ProductRepositoryInterface;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart WPDBProductRepository.
 *
 * The only class in this codebase that runs SQL against
 * `vulocart_products` - implements Domain\Product\ProductRepositoryInterface,
 * bound in VuloCart::init_classes(). Every query goes through
 * `$wpdb->prepare()` (database.md); a static in-request cache-by-id
 * follows the same pattern `database.md` already documents (Store.php's
 * cache), so repeated find() calls for the same id within one request
 * don't re-query.
 *
 * @class       WPDBProductRepository class
 * @version     1.0.0
 * @author      VuloLabs
 */
class WPDBProductRepository implements ProductRepositoryInterface {

    /**
     * In-request cache of resolved products, keyed by id.
     *
     * @var array<int, Product|null>
     */
    private $cache = array();

    /**
     * Resolves the fully-prefixed `vulocart_products` table name.
     *
     * @return string
     */
    private function get_table() {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['products'];
    }

    /**
     * Converts a raw `$wpdb` row into a domain Product object.
     *
     * @param array<string, mixed> $row A raw `vulocart_products` row.
     * @return Product
     */
    private function hydrate( $row ) {
        return new Product(
            (int) $row['id'],
            $row['type'],
            $row['title'],
            $row['slug'],
            $row['sku'],
            $row['status'],
            null === $row['price'] ? null : (float) $row['price'],
            $row['currency'],
            $row['meta'] ? (array) json_decode( $row['meta'], true ) : array(),
            $row['created_at'],
            $row['updated_at'],
            isset( $row['published_at'] ) ? $row['published_at'] : null
        );
    }

    /**
     * Converts a domain Product object into a `$wpdb`-ready row.
     *
     * @param Product $product Product to convert to a `$wpdb`-ready row.
     * @return array<string, mixed>
     */
    private function to_row( Product $product ) {
        // The first time a product is published stamps its published date; it is kept if the product is
        // later moved back to draft.
        if ( 'published' === $product->status && empty( $product->published_at ) ) {
            $product->published_at = gmdate( 'Y-m-d H:i:s' );
        }

        return array(
            'published_at' => $product->published_at,
            'type'     => $product->type,
            'title'    => $product->title,
            'slug'     => $product->slug,
            'sku'      => $product->sku,
            'status'   => $product->status,
            'price'    => $product->price,
            'currency' => $product->currency,
            'meta'     => wp_json_encode( $product->meta ),
        );
    }

    /**
     * Finds one product by id.
     *
     * @param int $id Product id.
     * @return Product|null Null if no product with this id exists.
     */
    public function find( int $id ): ?Product {
        if ( array_key_exists( $id, $this->cache ) ) {
            return $this->cache[ $id ];
        }

        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->get_table()} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        $this->cache[ $id ] = $row ? $this->hydrate( $row ) : null;

        return $this->cache[ $id ];
    }

    /**
     * Finds one product by id, reading the database even when this request already loaded it.
     *
     * @param int $id Product id.
     * @return Product|null
     */
    public function refresh( int $id ): ?Product {
        unset( $this->cache[ $id ] );

        return $this->find( $id );
    }

    /**
     * Returns a page of products, optionally filtered.
     *
     * @param array{page?: int, per_page?: int, type?: string, types?: string[], status?: string, search?: string, category?: string} $args Pagination/filter args. At most 100 per page; all() goes through every product.
     * @return array{data: Product[], total: int}
     */
    public function paginate( array $args = array() ): array {
        global $wpdb;

        $table    = $this->get_table();
        $page     = max( 1, (int) ( isset( $args['page'] ) ? $args['page'] : 1 ) );
        $per_page = max( 1, min( 100, (int) ( isset( $args['per_page'] ) ? $args['per_page'] : 20 ) ) );
        $offset   = ( $page - 1 ) * $per_page;

        $where_clauses = array();
        $where_values  = array();

        if ( ! empty( $args['type'] ) ) {
            $where_clauses[] = 'type = %s';
            $where_values[]  = (string) $args['type'];
        }

        if ( ! empty( $args['types'] ) ) {
            $types           = array_map( 'strval', array_values( (array) $args['types'] ) );
            $where_clauses[] = 'type IN ( ' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ' )';
            $where_values    = array_merge( $where_values, $types );
        }

        if ( ! empty( $args['status'] ) ) {
            $where_clauses[] = 'status = %s';
            $where_values[]  = (string) $args['status'];
        }

        if ( ! empty( $args['exclude'] ) ) {
            $where_clauses[] = 'id <> %d';
            $where_values[]  = (int) $args['exclude'];
        }

        if ( ! empty( $args['search'] ) ) {
            $where_clauses[] = '(title LIKE %s OR sku LIKE %s)';
            $like            = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
            $where_values[]  = $like;
            $where_values[]  = $like;
        }

        // Product<->category is a slug reference inside the `meta` JSON
        // bag, not a join table (WPDBTermRepository::
        // count_products_for_term()'s own docblock explains the
        // tradeoff), so filtering by category is a LIKE over that JSON
        // text rather than a real join/index. Good enough for the
        // "filter this list" use case at admin-catalog scale; a slug
        // that happens to be a substring of another slug (e.g.
        // "electronics" inside "electronics-2") can over-match - a known,
        // documented limitation, not a silent bug.
        if ( ! empty( $args['category'] ) ) {
            $where_clauses[] = 'meta LIKE %s';
            $where_values[]  = '%"' . $wpdb->esc_like( (string) $args['category'] ) . '"%';
        }

        // Built-in list views (the admin's "Views" row): fixed fragments over the `meta` JSON text / price column.
        $views = array(
            'featured'     => array( 'meta LIKE %s', '%"featured":true%' ),
            'out_of_stock' => array( 'meta LIKE %s', '%"stock_status":"out_of_stock"%' ),
            'hidden'       => array( 'meta LIKE %s', '%"catalog_visibility":"hidden"%' ),
            // The column is only a cache: a product whose prices live in `meta.prices` can leave it NULL and still
            // sell, so "no price" also means no stored amount there.
            'no_price'     => array( '( price IS NULL AND meta NOT REGEXP %s )', '"amount":[0-9]' ),
        );

        if ( ! empty( $args['view'] ) && isset( $views[ $args['view'] ] ) ) {
            $where_clauses[] = $views[ $args['view'] ][0];

            if ( null !== $views[ $args['view'] ][1] ) {
                $where_values[] = $views[ $args['view'] ][1];
            }
        }

        // The public shop: leave out products whose catalog visibility hides them from listings.
        if ( ! empty( $args['listing'] ) ) {
            $where_clauses[] = 'meta NOT LIKE %s';
            $where_values[]  = '%"catalog_visibility":"hidden"%';
            $where_clauses[] = 'meta NOT LIKE %s';
            $where_values[]  = '%"catalog_visibility":"search_only"%';
        }

        $where_sql = $where_clauses ? ( 'WHERE ' . implode( ' AND ', $where_clauses ) ) : '';

        // Whitelisted sort (never interpolates caller input): the storefront's sort control; the admin list keeps newest first.
        $order_by = array(
            'newest'     => 'id DESC',
            'oldest'     => 'id ASC',
            'title'      => 'title ASC',
            'title_desc' => 'title DESC',
            'price_asc'  => 'price IS NULL, price ASC, id DESC',
            'price_desc' => 'price IS NULL, price DESC, id DESC',
        );
        $order_sql = isset( $args['orderby'], $order_by[ $args['orderby'] ] ) ? $order_by[ $args['orderby'] ] : 'id DESC';

        if ( $where_values ) {
            $count_sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$table} {$where_sql}", ...$where_values ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where_sql's %s count matches $where_values' size at runtime; the sniff can't see that statically.
            $rows_sql  = $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- same runtime-sized-array case as above.
                "SELECT * FROM {$table} {$where_sql} ORDER BY {$order_sql} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                ...array_merge( $where_values, array( $per_page, $offset ) )
            );
        } else {
            $count_sql = "SELECT COUNT(*) FROM {$table}"; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows_sql  = $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY {$order_sql} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $per_page,
                $offset
            );
        }

        $total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows  = $wpdb->get_results( $rows_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return array(
            'data'  => array_map( array( $this, 'hydrate' ), $rows ? $rows : array() ),
            'total' => $total,
        );
    }

    /**
     * Goes through every product, newest first, reading them in batches so that a large catalog fits in memory.
     *
     * @return \Generator<int, Product>
     */
    public function all(): \Generator {
        global $wpdb;

        $batch = 200;
        $below = PHP_INT_MAX;

        do {
            $rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare( 'SELECT * FROM %i WHERE id < %d ORDER BY id DESC LIMIT %d', $this->get_table(), $below, $batch ),
                ARRAY_A
            );
            $read = count( $rows );

            foreach ( $rows as $row ) {
                $below = (int) $row['id'];

                yield $this->hydrate( $row );
            }
        } while ( $read === $batch );
    }

    /**
     * Persists a new product.
     *
     * @param Product $product A product with $id === null.
     * @return Product The same product, with $id (and timestamps) populated.
     */
    public function insert( Product $product ): Product {
        global $wpdb;

        $wpdb->insert( $this->get_table(), $this->to_row( $product ) );

        return $this->find( (int) $wpdb->insert_id );
    }

    /**
     * Persists changes to an existing product.
     *
     * @param Product $product A product with a non-null $id.
     * @return Product The same product, with $updated_at refreshed.
     */
    public function update( Product $product ): Product {
        global $wpdb;

        $wpdb->update( $this->get_table(), $this->to_row( $product ), array( 'id' => $product->id ) );

        unset( $this->cache[ $product->id ] );

        return $this->find( $product->id );
    }

    /**
     * Deletes one product by id.
     *
     * @param int $id Product id.
     * @return bool True if a row was deleted.
     */
    public function delete( int $id ): bool {
        global $wpdb;

        unset( $this->cache[ $id ] );

        return false !== $wpdb->delete( $this->get_table(), array( 'id' => $id ) );
    }

    /**
     * Counts products in each ProductType bucket, in one query.
     *
     * @return array<string, int> Type value => count.
     */
    public function count_by_type(): array {
        global $wpdb;

        $rows = $wpdb->get_results( "SELECT type, COUNT(*) as total FROM {$this->get_table()} GROUP BY type", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static SQL, no user input.

        $counts = array();

        foreach ( $rows ? $rows : array() as $row ) {
            $counts[ $row['type'] ] = (int) $row['total'];
        }

        return $counts;
    }
}
