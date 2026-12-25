<?php
/**
 * CustomerRows trait file.
 *
 * @package VuloCart
 */

namespace VuloCart\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugins' own tables.

/**
 * Rows that belong to a customer, for a class that owns a table with a `customer_id` column. Goes with the `Table`
 * trait. Free's and Pro's modules use it.
 *
 * @version 1.0.0
 * @author  VuloLabs
 */
trait CustomerRows {

    /**
     * A customer's rows, newest first.
     *
     * @param int $customer_id Customer id.
     * @param int $most        The most rows to return.
     * @return array<int, array<string, mixed>>
     */
    public function list_for_customer( int $customer_id, int $most = PHP_INT_MAX ): array {
        global $wpdb;

        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE customer_id = %d ORDER BY id DESC LIMIT %d', $this->get_table(), $customer_id, $most ), ARRAY_A );
    }

    /**
     * Deletes a row of a customer.
     *
     * @param int $id          Row id.
     * @param int $customer_id Customer id, checked again so that nobody deletes another customer's row by guessing its id.
     * @return bool False when the database refused.
     */
    public function delete( int $id, int $customer_id ): bool {
        global $wpdb;

        return false !== $wpdb->delete(
            $this->get_table(),
            array(
                'id'          => $id,
                'customer_id' => $customer_id,
            )
        );
    }

    /**
     * Deletes all rows of a customer.
     *
     * @param int $customer_id Customer id.
     * @return void
     */
    public function delete_for_customer( int $customer_id ): void {
        global $wpdb;

        $wpdb->delete( $this->get_table(), array( 'customer_id' => $customer_id ) );
    }
}
