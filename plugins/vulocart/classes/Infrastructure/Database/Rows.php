<?php
/**
 * Rows class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.

/**
 * Queries the repositories have in common. Classes that own one plain table use the `Table` trait instead.
 *
 * @class       Rows class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rows {

    /**
     * How many rows there are of each value of a column.
     *
     * @param string $table  Table name, with the site's prefix.
     * @param string $column Column name.
     * @return array<string, int> By value.
     */
    public static function count_by( string $table, string $column ): array {
        global $wpdb;

        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS value, COUNT(*) AS total FROM %i GROUP BY %i', $column, $table, $column ), ARRAY_A );

        return array_map( 'intval', array_column( $rows, 'total', 'value' ) );
    }

    /**
     * The rows that belong to another row, oldest first.
     *
     * @param string $table  Table name, with the site's prefix.
     * @param string $column Column with the other row's id.
     * @param int    $id     The other row's id.
     * @return array<int, array<string, mixed>>
     */
    public static function of( string $table, string $column, int $id ): array {
        global $wpdb;

        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %d ORDER BY id ASC', $table, $column, $id ), ARRAY_A );
    }

    /**
     * A page of rows, and how many there are on all pages.
     *
     * @param string            $table  Table name, with the site's prefix.
     * @param array             $args   `page`, from 1, and `per_page`, 100 at most.
     * @param string[]          $where  Conditions, with placeholders; all must hold.
     * @param array<int, mixed> $values Values for the placeholders.
     * @param string            $order  The code's own ORDER BY.
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    public static function page( string $table, array $args, array $where = array(), array $values = array(), string $order = 'id DESC' ): array {
        global $wpdb;

        $size   = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
        $offset = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $size;
        $filter = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the conditions and the order are the code's own, and $values has one value for each placeholder.
        $rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i {$filter} ORDER BY {$order} LIMIT %d OFFSET %d", array_merge( array( $table ), $values, array( $size, $offset ) ) ), ARRAY_A );
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i {$filter}", array_merge( array( $table ), $values ) ) );
        // phpcs:enable

        return array( $rows, $total );
    }
}
