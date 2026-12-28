<?php
/**
 * WPDBNoteRepository class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Customer\Infrastructure;

use VuloCart\Infrastructure\Database\CustomerRows;
use VuloCart\Infrastructure\Database\Table;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Customer module WPDBNoteRepository.
 *
 * Owns `vulocart_customer_notes` - admin-only internal notes about a
 * customer (never shown to the customer themselves), same role
 * `vulocart-pro`'s own OrderNotes module plays for an Order.
 *
 * @class       WPDBNoteRepository class
 * @version     1.0.0
 * @author      VuloLabs
 */
class WPDBNoteRepository {

    use CustomerRows;
    use Table {
        CustomerRows::delete insteadof Table;
    }

    /**
     * The table's name, without the site's prefix.
     *
     * @var string
     */
    const TABLE = Utill::TABLES['customer_notes'];

    /**
     * Adds a note.
     *
     * @param int    $customer_id    Owning customer's id.
     * @param int    $author_user_id The WP user id who wrote it.
     * @param string $note           Note text.
     * @return array<string, mixed> The created row.
     */
    public function add( int $customer_id, int $author_user_id, string $note ): array {
        global $wpdb;

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $this->get_table(),
            array(
                'customer_id'    => $customer_id,
                'author_user_id' => $author_user_id,
                'note'           => $note,
            )
        );

        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->get_table()} WHERE id = %d", $wpdb->insert_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return $row ? $row : array();
    }
}
