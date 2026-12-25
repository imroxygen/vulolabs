<?php
/**
 * WPDBAddressRepository class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Customer\Infrastructure;

use VuloCart\Infrastructure\Database\Table;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Customer module WPDBAddressRepository.
 *
 * Owns `vulocart_customer_addresses` - the real address book
 * `Address\Application\AddressService`'s own docblock (pre-dating this
 * pass) explicitly said this plugin didn't have yet. Kept plain-array-
 * in/out (no domain entity) - an address book entry is a flat record
 * with no behavior of its own, same reasoning `Payment\Infrastructure\
 * WPDBTransactionLedger` gives for skipping a domain entity on its table.
 *
 * @class       WPDBAddressRepository class
 * @version     1.0.0
 * @author      VuloLabs
 */
class WPDBAddressRepository {

    use Table;

    /**
     * The table's name, without the site's prefix.
     *
     * @var string
     */
    const TABLE = Utill::TABLES['customer_addresses'];

    /**
     * Every address belonging to a customer.
     *
     * @param int $customer_id Owning customer's id.
     * @return array<int, array<string, mixed>>
     */
    public function list_for_customer( int $customer_id ): array {
        global $wpdb;

        return (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$this->get_table()} WHERE customer_id = %d ORDER BY id DESC", $customer_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
    }

    /**
     * Clears an existing default-billing/default-shipping flag across
     * every one of a customer's own addresses - called before setting a
     * new default, so "default" always means exactly one row, never zero
     * or several.
     *
     * @param int    $customer_id Owning customer's id.
     * @param string $column      'is_default_billing' or 'is_default_shipping'.
     * @return void
     */
    public function clear_default( int $customer_id, string $column ): void {
        global $wpdb;

        $wpdb->update( $this->get_table(), array( $column => 0 ), array( 'customer_id' => $customer_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Deletes an address.
     *
     * @param int $id          Address id.
     * @param int $customer_id Owning customer's id, re-checked so one customer can't delete another's address by guessing an id.
     * @return bool True if a matching row was found and deleted.
     */
    public function delete( int $id, int $customer_id ): bool {
        global $wpdb;

        return false !== $wpdb->delete( $this->get_table(), array( 'id' => $id, 'customer_id' => $customer_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Removes every saved address of one customer (used when the customer is deleted).
     *
     * @param int $customer_id Customer id.
     * @return void
     */
    public function delete_for_customer( int $customer_id ): void {
        global $wpdb;

        $wpdb->delete( $this->get_table(), array( 'customer_id' => $customer_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }
}
