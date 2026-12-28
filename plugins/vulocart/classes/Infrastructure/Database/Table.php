<?php
/**
 * Table trait file.
 *
 * @package VuloCart
 */

namespace VuloCart\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Reading and changing the rows of one table with an `id` column, for a class that owns the table. Free's and Pro's
 * modules use it.
 *
 * The class names its table in a `TABLE` constant, without the site's prefix. It writes a method itself only where its
 * rows need more than this: that one is used instead, and may take other arguments, which is why this is a trait and
 * not a parent class.
 *
 * Values are stored as they are given: clean them first.
 *
 * @version 1.0.0
 * @author  VuloLabs
 */
trait Table {

    /**
     * The table's name with the site's prefix.
     *
     * @return string
     */
    public function get_table(): string {
        global $wpdb;

        return $wpdb->prefix . self::TABLE;
    }

    /**
     * One row.
     *
     * @param int $id Row id.
     * @return array<string, mixed>|null Null when there is none.
     */
    public function find( int $id ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->get_table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return $row ? $row : null;
    }

    /**
     * The row with a value in one of its columns.
     *
     * @param string     $column Column whose values are unique.
     * @param int|string $value  Value to look for.
     * @return array<string, mixed>|null Null when there is none.
     */
    protected function find_by( string $column, $value ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s LIMIT 1', $this->get_table(), $column, $value ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return $row ? $row : null;
    }

    /**
     * The rows, newest first.
     *
     * @param string|null $status Only those with this status.
     * @return array<int, array<string, mixed>>
     */
    protected function newest( ?string $status = null ): array {
        global $wpdb;

        $query = null === $status
            ? $wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC', $this->get_table() )
            : $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY created_at DESC', $this->get_table(), $status );

        return (array) $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- prepared above.
    }

    /**
     * Adds a row.
     *
     * @param array<string, mixed> $data Values by column.
     * @return array<string, mixed> The row as it was stored.
     */
    public function insert( array $data ): array {
        global $wpdb;

        $wpdb->insert( $this->get_table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return $this->find( (int) $wpdb->insert_id );
    }

    /**
     * Changes a row.
     *
     * @param int                  $id   Row id.
     * @param array<string, mixed> $data The values to change, by column.
     * @return array<string, mixed>|null The row as it is now, or null when there is none.
     */
    public function update( int $id, array $data ): ?array {
        if ( ! $this->find( $id ) ) {
            return null;
        }

        global $wpdb;

        $wpdb->update( $this->get_table(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return $this->find( $id );
    }

    /**
     * Deletes a row.
     *
     * @param int $id Row id.
     * @return bool Whether there was one and it is gone.
     */
    public function delete( int $id ): bool {
        if ( ! $this->find( $id ) ) {
            return false;
        }

        global $wpdb;

        return false !== $wpdb->delete( $this->get_table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * How many rows there are.
     *
     * @return int
     */
    public function count_rows(): int {
        global $wpdb;

        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->get_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }
}
