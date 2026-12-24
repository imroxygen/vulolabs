<?php
/**
 * Lock class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * A lock shared by every request, so two of them cannot do the same thing at once: place an order for one cart, refund
 * one order. The database releases it if PHP stops.
 *
 * @class       Lock class
 * @version     1.0.0
 * @author      VuloLabs
 */
final class Lock {

    /**
     * Waits for a lock and takes it.
     *
     * @param string $name What is locked.
     * @param int    $wait Seconds to wait: longer than a payment gateway may take to answer.
     * @return bool False when another request still has it. A database without locks answers true.
     */
    public static function acquire( string $name, int $wait = 40 ): bool {
        global $wpdb;

        return '0' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::key( $name ), $wait ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Gives a lock back.
     *
     * @param string $name What was locked.
     * @return void
     */
    public static function release( string $name ): void {
        global $wpdb;

        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::key( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * MySQL lock names are server-wide and at most 64 characters.
     *
     * @param string $name What is locked.
     * @return string
     */
    private static function key( string $name ): string {
        global $wpdb;

        return 'vulocart_' . md5( DB_NAME . $wpdb->prefix . $name );
    }
}
