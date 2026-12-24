<?php
/**
 * OrderRepositoryInterface class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Order module OrderRepositoryInterface.
 *
 * The contract Application\OrderService depends on - bound to a concrete
 * implementation only in Module::wire_services() (via VuloCart's own
 * ServiceContainer), same seam every other *RepositoryInterface in this
 * codebase already establishes.
 *
 * @class       OrderRepositoryInterface interface
 * @version     1.0.0
 * @author      VuloLabs
 */
interface OrderRepositoryInterface {

    /**
     * Finds one order by id, with its items loaded.
     *
     * @param int $id Order id.
     * @return Order|null Null if no order with this id exists.
     */
    public function find( int $id ): ?Order;

    /**
     * Finds one order by its human-facing order number and access token -
     * the guest order-tracking lookup.
     *
     * @param string $order_number Human-facing order identifier.
     * @param string $access_token Opaque buyer-held access token.
     * @return Order|null Null if no order matches both values.
     */
    public function find_by_number_and_token( string $order_number, string $access_token ): ?Order;

    /**
     * Finds the most recent order placed with a given customer email -
     * vulocart-pro's One-Click Checkout uses this to source a returning
     * (or repeat-guest) buyer's last-used address/payment as their
     * one-click default.
     *
     * @param string $customer_email Customer email to match.
     * @return Order|null Null if no order has ever been placed with this email.
     */
    public function find_latest_by_customer_email( string $customer_email ): ?Order;

    /**
     * Returns a page of orders, optionally filtered.
     *
     * @param array{page?: int, per_page?: int, payment_status?: string, fulfillment_status?: string, search?: string, date_from?: string, date_to?: string, customer_user_id?: int, customer_email?: string} $args Pagination/filter args.
     * @return array{data: Order[], total: int}
     */
    public function paginate( array $args = array() ): array;

    /**
     * Counts orders in each FulfillmentStatus bucket, in one query.
     *
     * @return array<string, int> Status value => count.
     */
    public function count_by_fulfillment_status(): array;

    /**
     * Marks an order's units as taken off stock. Atomic, and kept outside `Order`, so saving an older copy of the order
     * can never clear it.
     *
     * @param int $id Order id.
     * @return bool True for the one caller that may take the stock, false when it was already taken.
     */
    public function claim_stock( int $id ): bool;

    /**
     * Persists a new order (without items - see insert_item()).
     *
     * @param Order $order An order with $id === null.
     * @return Order The same order, with $id (and timestamps) populated.
     */
    public function insert( Order $order ): Order;

    /**
     * Persists changes to an existing order (status, etc.).
     *
     * @param Order $order An order with a non-null $id.
     * @return Order The same order, with $updated_at refreshed.
     */
    public function update( Order $order ): Order;

    /**
     * Persists a new line item under an order.
     *
     * @param OrderItem $item An item with $id === null.
     * @return OrderItem The same item, with $id (and timestamps) populated.
     */
    public function insert_item( OrderItem $item ): OrderItem;

    /**
     * Permanently removes an order and its line items.
     *
     * @param int $id Order id.
     * @return bool True if an order was found and removed.
     */
    public function delete( int $id ): bool;
}
