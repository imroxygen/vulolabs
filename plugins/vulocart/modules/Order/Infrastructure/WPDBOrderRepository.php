<?php
/**
 * WPDBOrderRepository class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order\Infrastructure;

use VuloCart\Order\Domain\Order;
use VuloCart\Order\Domain\OrderItem;
use VuloCart\Order\Domain\OrderRepositoryInterface;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Order module WPDBOrderRepository.
 *
 * The only class in this codebase that runs SQL against `vulocart_orders`/
 * `vulocart_order_items` - implements Domain\OrderRepositoryInterface,
 * bound in Module::wire_services(). Table names are hardcoded here rather
 * than added to the free plugin's `Utill::TABLES` - same "module owns its
 * own table names" convention `vulocart-pro`'s Passport module already
 * establishes.
 *
 * @class       WPDBOrderRepository class
 * @version     1.0.0
 * @author      VuloLabs
 */
class WPDBOrderRepository implements OrderRepositoryInterface {

    /**
     * In-request cache of resolved orders, keyed by id - same pattern
     * VuloCart\Infrastructure\Database\WPDBProductRepository already uses.
     *
     * @var array<int, Order|null>
     */
    private $cache = array();

    /**
     * Resolves the fully-prefixed `vulocart_orders` table name.
     *
     * @return string
     */
    private function get_orders_table() {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['orders'];
    }

    /**
     * Resolves the fully-prefixed `vulocart_order_items` table name.
     *
     * @return string
     */
    private function get_order_items_table() {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['order_items'];
    }

    /**
     * Converts a raw `$wpdb` order row into a domain Order object.
     *
     * @param array<string, mixed> $row   A raw `vulocart_orders` row.
     * @param OrderItem[]          $items This order's already-loaded line items.
     * @return Order
     */
    private function hydrate_order( $row, $items ) {
        $order = new Order(
            (int) $row['id'],
            $row['order_number'],
            $row['access_token'],
            $row['cart_token'],
            $row['customer_email'],
            $row['customer_name'],
            $row['payment_status'],
            $row['fulfillment_status'],
            $row['currency'],
            (float) $row['subtotal'],
            (float) $row['total'],
            null === $row['refunded_amount'] ? null : (float) $row['refunded_amount'],
            $items,
            $row['meta'] ? (array) json_decode( $row['meta'], true ) : array(),
            $row['created_at'],
            $row['updated_at'],
            isset( $row['customer_phone'] ) ? $row['customer_phone'] : null,
            ! empty( $row['customer_user_id'] ) ? (int) $row['customer_user_id'] : null,
            ! empty( $row['billing_address'] ) ? (array) json_decode( $row['billing_address'], true ) : null,
            ! empty( $row['shipping_address'] ) ? (array) json_decode( $row['shipping_address'], true ) : null,
            isset( $row['shipping_method'] ) ? $row['shipping_method'] : null,
            isset( $row['shipping_cost'] ) ? (float) $row['shipping_cost'] : 0.0,
            isset( $row['tax_amount'] ) ? (float) $row['tax_amount'] : 0.0,
            isset( $row['payment_method'] ) ? $row['payment_method'] : null,
            isset( $row['gateway_transaction_id'] ) ? $row['gateway_transaction_id'] : null,
            isset( $row['authorized_amount'] ) ? (float) $row['authorized_amount'] : 0.0,
            isset( $row['captured_amount'] ) ? (float) $row['captured_amount'] : 0.0
        );

        $order->exchange_rate = isset( $row['exchange_rate'] ) && (float) $row['exchange_rate'] > 0 ? (float) $row['exchange_rate'] : 1.0;

        return $order;
    }

    /**
     * Converts a raw `$wpdb` order item row into a domain OrderItem object.
     *
     * @param array<string, mixed> $row A raw `vulocart_order_items` row.
     * @return OrderItem
     */
    private function hydrate_item( $row ) {
        return new OrderItem(
            (int) $row['id'],
            (int) $row['order_id'],
            (int) $row['product_id'],
            $row['title'],
            (int) $row['quantity'],
            (float) $row['unit_price'],
            $row['currency'],
            $row['meta'] ? (array) json_decode( $row['meta'], true ) : array(),
            $row['created_at']
        );
    }

    /**
     * Loads every line item belonging to an order, in insertion order.
     *
     * @param int $order_id Owning order id.
     * @return OrderItem[]
     */
    private function load_items( $order_id ) {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->get_order_items_table()} WHERE order_id = %d ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $order_id
            ),
            ARRAY_A
        );

        return array_map( array( $this, 'hydrate_item' ), $rows ? $rows : array() );
    }

    /**
     * Finds one order by id, with its items loaded.
     *
     * @param int $id Order id.
     * @return Order|null Null if no order with this id exists.
     */
    public function find( int $id ): ?Order {
        if ( array_key_exists( $id, $this->cache ) ) {
            return $this->cache[ $id ];
        }

        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->get_orders_table()} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        $this->cache[ $id ] = $row ? $this->hydrate_order( $row, $this->load_items( $id ) ) : null;

        return $this->cache[ $id ];
    }

    /**
     * Finds the most recent order placed with a given customer email.
     *
     * @param string $customer_email Customer email to match.
     * @return Order|null Null if no order has ever been placed with this email.
     */
    public function find_latest_by_customer_email( string $customer_email ): ?Order {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->get_orders_table()} WHERE customer_email = %s ORDER BY id DESC LIMIT 1", $customer_email ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        return $row ? $this->hydrate_order( $row, $this->load_items( (int) $row['id'] ) ) : null;
    }

    /**
     * Finds one order by its human-facing order number and access token.
     *
     * @param string $order_number Human-facing order identifier.
     * @param string $access_token Opaque buyer-held access token.
     * @return Order|null Null if no order matches both values.
     */
    public function find_by_number_and_token( string $order_number, string $access_token ): ?Order {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->get_orders_table()} WHERE order_number = %s AND access_token = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $order_number,
                $access_token
            ),
            ARRAY_A
        );

        if ( ! $row ) {
            return null;
        }

        return $this->hydrate_order( $row, $this->load_items( (int) $row['id'] ) );
    }

    /**
     * Returns a page of orders, optionally filtered.
     *
     * @param array{page?: int, per_page?: int, payment_status?: string, fulfillment_status?: string, search?: string, date_from?: string, date_to?: string} $args Pagination/filter args.
     * @return array{data: Order[], total: int}
     */
    public function paginate( array $args = array() ): array {
        global $wpdb;

        $table    = $this->get_orders_table();
        $page     = max( 1, (int) ( isset( $args['page'] ) ? $args['page'] : 1 ) );
        $per_page = max( 1, min( 100, (int) ( isset( $args['per_page'] ) ? $args['per_page'] : 20 ) ) );
        $offset   = ( $page - 1 ) * $per_page;

        $where_clauses = array();
        $where_values  = array();

        if ( ! empty( $args['payment_status'] ) ) {
            $where_clauses[] = 'payment_status = %s';
            $where_values[]  = (string) $args['payment_status'];
        }

        if ( ! empty( $args['fulfillment_status'] ) ) {
            $where_clauses[] = 'fulfillment_status = %s';
            $where_values[]  = (string) $args['fulfillment_status'];
        }

        if ( ! empty( $args['date_from'] ) ) {
            $where_clauses[] = 'created_at >= %s';
            $where_values[]  = gmdate( 'Y-m-d 00:00:00', strtotime( (string) $args['date_from'] ) );
        }

        if ( ! empty( $args['date_to'] ) ) {
            $where_clauses[] = 'created_at <= %s';
            $where_values[]  = gmdate( 'Y-m-d 23:59:59', strtotime( (string) $args['date_to'] ) );
        }

        // One customer's own orders (the customer account): theirs by account, or placed with their email as a guest.
        // Exact matches, unlike `search` below, so one customer never sees another's orders.
        if ( ! empty( $args['customer_user_id'] ) || ! empty( $args['customer_email'] ) ) {
            $where_clauses[] = '(customer_user_id = %d OR (customer_email = %s AND %s <> \'\'))';
            $where_values[]  = (int) ( $args['customer_user_id'] ?? 0 );
            $where_values[]  = (string) ( $args['customer_email'] ?? '' );
            $where_values[]  = (string) ( $args['customer_email'] ?? '' );
        }

        // Matches order number, customer email, and customer name - the
        // three fields the admin grid's search box is realistically used
        // to look someone/something up by (Orders.tsx's search prop).
        if ( ! empty( $args['search'] ) ) {
            $like            = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
            $where_clauses[] = '(order_number LIKE %s OR customer_email LIKE %s OR customer_name LIKE %s)';
            $where_values[]  = $like;
            $where_values[]  = $like;
            $where_values[]  = $like;
        }

        $where_sql = $where_clauses ? 'WHERE ' . implode( ' AND ', $where_clauses ) : '';

        if ( $where_values ) {
            $count_sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$table} {$where_sql}", ...$where_values ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where_sql's %s count matches $where_values' size at runtime; the sniff can't see that statically.
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where_sql's own %s/%d count varies (0 to 7 placeholders depending on which filters are active) and is included in $where_values' size at runtime; the sniff only sees the literal string's 2 placeholders statically.
            $rows_sql = $wpdb->prepare(
                "SELECT * FROM {$table} {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                ...array_merge( $where_values, array( $per_page, $offset ) )
            );
        } else {
            $count_sql = "SELECT COUNT(*) FROM {$table}"; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows_sql  = $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $per_page,
                $offset
            );
        }

        $total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows  = $wpdb->get_results( $rows_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        $orders = array();

        foreach ( $rows ? $rows : array() as $row ) {
            $orders[] = $this->hydrate_order( $row, $this->load_items( (int) $row['id'] ) );
        }

        return array(
            'data'  => $orders,
            'total' => $total,
        );
    }

    /**
     * Counts orders in each FulfillmentStatus bucket, in one query -
     * backs the admin grid's "saved view" tabs (TableCard's
     * `categoryCounts`, OrdersList.tsx), which need real per-status
     * counts rather than assuming every status is present.
     *
     * @return array<string, int> Status value => count.
     */
    public function count_by_fulfillment_status(): array {
        global $wpdb;

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            "SELECT fulfillment_status, COUNT(*) as total FROM {$this->get_orders_table()} GROUP BY fulfillment_status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static SQL, no user input.
            ARRAY_A
        );

        $counts = array();

        foreach ( $rows ? $rows : array() as $row ) {
            $counts[ $row['fulfillment_status'] ] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Persists a new order, then stamps its `order_number` from the
     * resulting auto-increment id (e.g. 'VC-000042') - a second update in
     * the same spirit as WPDBProductRepository::insert()'s find-after-insert,
     * since the number can't be known before the row exists.
     *
     * @param Order $order An order with $id === null.
     * @return Order The same order, with $id (and timestamps) populated.
     */
    public function insert( Order $order ): Order {
        global $wpdb;

        $wpdb->insert(
            $this->get_orders_table(),
            array(
                // The number needs the row's id. Until then a value of its own: the column is unique, so two orders
                // placed at the same moment must not both start out blank.
                'order_number'       => 'new-' . wp_generate_password( 28, false ),
                'access_token'       => $order->access_token,
                'cart_token'         => $order->cart_token,
                'customer_email'     => $order->customer_email,
                'customer_name'      => $order->customer_name,
                'customer_phone'     => $order->customer_phone,
                'customer_user_id'   => $order->customer_user_id,
                'status'             => $order->fulfillment_status,
                'payment_status'     => $order->payment_status,
                'fulfillment_status' => $order->fulfillment_status,
                'currency'           => $order->currency,
                'exchange_rate'      => $order->exchange_rate,
                'subtotal'           => $order->subtotal,
                'shipping_method'    => $order->shipping_method,
                'shipping_cost'      => $order->shipping_cost,
                'tax_amount'         => $order->tax_amount,
                'payment_method'     => $order->payment_method,
                'gateway_transaction_id' => $order->gateway_transaction_id,
                'authorized_amount'  => $order->authorized_amount,
                'captured_amount'    => $order->captured_amount,
                'total'              => $order->total,
                'billing_address'    => null === $order->billing_address ? null : wp_json_encode( $order->billing_address ),
                'shipping_address'   => null === $order->shipping_address ? null : wp_json_encode( $order->shipping_address ),
                'meta'               => wp_json_encode( $order->meta ),
            )
        );

        $id           = (int) $wpdb->insert_id;
        $order_number = sprintf( 'VC-%06d', $id );

        $wpdb->update( $this->get_orders_table(), array( 'order_number' => $order_number ), array( 'id' => $id ) );

        return $this->find( $id );
    }

    /**
     * Persists changes to an existing order.
     *
     * @param Order $order An order with a non-null $id.
     * @return Order The same order, with $updated_at refreshed.
     */
    public function update( Order $order ): Order {
        global $wpdb;

        $wpdb->update(
            $this->get_orders_table(),
            array(
                'status'             => $order->fulfillment_status,
                'payment_status'     => $order->payment_status,
                'fulfillment_status' => $order->fulfillment_status,
                'refunded_amount'    => $order->refunded_amount,
                'gateway_transaction_id' => $order->gateway_transaction_id,
                'authorized_amount'  => $order->authorized_amount,
                'captured_amount'    => $order->captured_amount,
                'meta'               => wp_json_encode( $order->meta ),
                'customer_email'     => $order->customer_email,
                'customer_name'      => $order->customer_name,
                'customer_phone'     => $order->customer_phone,
                'billing_address'    => null === $order->billing_address ? null : wp_json_encode( $order->billing_address ),
                'shipping_address'   => null === $order->shipping_address ? null : wp_json_encode( $order->shipping_address ),
                'shipping_method'    => $order->shipping_method,
                'payment_method'     => $order->payment_method,
            ),
            array( 'id' => $order->id )
        );

        unset( $this->cache[ $order->id ] );

        return $this->find( $order->id );
    }

    /**
     * Marks an order's units as taken off stock. Atomic, and kept outside `Order`, so saving an older copy of the order
     * can never clear it.
     *
     * @param int $id Order id.
     * @return bool True for the one caller that may take the stock, false when it was already taken.
     */
    public function claim_stock( int $id ): bool {
        global $wpdb;

        return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$this->get_orders_table()} SET stock_taken = 1 WHERE id = %d AND stock_taken = 0", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Persists a new line item under an order.
     *
     * @param OrderItem $item An item with $id === null.
     * @return OrderItem The same item, with $id (and timestamps) populated.
     */
    public function insert_item( OrderItem $item ): OrderItem {
        global $wpdb;

        $wpdb->insert(
            $this->get_order_items_table(),
            array(
                'order_id'    => $item->order_id,
                'product_id' => $item->product_id,
                'title'       => $item->title,
                'quantity'    => $item->quantity,
                'unit_price'  => $item->unit_price,
                'currency'    => $item->currency,
                'meta'        => wp_json_encode( $item->meta ),
            )
        );

        unset( $this->cache[ $item->order_id ] );

        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->get_order_items_table()} WHERE id = %d", $wpdb->insert_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        return $this->hydrate_item( $row );
    }

    /**
     * Permanently removes an order and its line items.
     *
     * @param int $id Order id.
     * @return bool True if an order was found and removed.
     */
    public function delete( int $id ): bool {
        global $wpdb;

        $wpdb->delete( $this->get_order_items_table(), array( 'order_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return (bool) $wpdb->delete( $this->get_orders_table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }
}
