<?php
/**
 * WPDBAddressRepository class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Customer\Infrastructure;

use VuloCart\Infrastructure\Database\CustomerRows;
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

    use CustomerRows;
    use Table {
        CustomerRows::delete insteadof Table;
    }

    /**
     * The table's name, without the site's prefix.
     *
     * @var string
     */
    const TABLE = Utill::TABLES['customer_addresses'];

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
}
