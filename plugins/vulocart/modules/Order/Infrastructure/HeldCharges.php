<?php
/**
 * HeldCharges class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order\Infrastructure;

use VuloCart\Order\Domain\OrderCharges;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * What orders contain that is not the store's: deposits (`OrderCharges`) that go back. The sales report and the
 * dashboard add up order totals in SQL and then take these amounts off, so a deposit never looks like a sale.
 *
 * What a module notes in the order's `meta.charges_kept` (a deposit kept for damage) is the store's, and stays in the
 * sales. A refund counts against the deposit first.
 *
 * @class       HeldCharges class
 * @version     1.0.0
 * @author      VuloLabs
 */
class HeldCharges {

    /**
     * The orders with charges that were placed in a period. There are few, so they are read one by one.
     *
     * @param string $from From this moment on, in UTC, `Y-m-d H:i:s`.
     * @param string $to   Up to, and not including, this moment.
     * @return array<int, array{created_at: string, status: string, payment_status: string, method: string, held: float, refunded: float, discount: float}> `held` is what to take off the total, `refunded` the part of it that a refund has given back, `discount` what the charges hide when a discount is worked out from the total.
     */
    public static function between( string $from, string $to ): array {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- a report over the orders table.
        $orders = (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT created_at, status, payment_status, payment_method, currency, subtotal, shipping_cost, tax_amount, total, refunded_amount, exchange_rate, meta
                FROM %i WHERE created_at >= %s AND created_at < %s AND meta LIKE %s',
                $wpdb->prefix . Utill::TABLES['orders'],
                $from,
                $to,
                '%' . $wpdb->esc_like( '"charges":[{' ) . '%'
            )
        );
        // phpcs:enable

        $rows = array();

        foreach ( $orders as $order ) {
            $order->meta = (array) json_decode( (string) $order->meta, true );
            $total       = (float) $order->total;
            $charged     = OrderCharges::total( OrderCharges::of_order( $order ) );
            $held        = min( $total, max( 0.0, $charged - (float) ( $order->meta['charges_kept'] ?? 0 ) ) );
            $refunded    = 'refunded' === $order->payment_status ? $total : 0.0;
            $refunded    = null === $order->refunded_amount ? $refunded : (float) $order->refunded_amount;
            $rate        = (float) $order->exchange_rate > 0 ? (float) $order->exchange_rate : 1.0;
            $parts       = (float) $order->subtotal + (float) $order->shipping_cost + (float) $order->tax_amount;

            $rows[] = array(
                'created_at'     => (string) $order->created_at,
                'status'         => (string) $order->status,
                'payment_status' => (string) $order->payment_status,
                'method'         => (string) $order->payment_method,
                'held'           => $held / $rate,
                'refunded'       => min( $held, $refunded ) / $rate,
                'discount'       => ( max( 0.0, $parts + $charged - $total ) - max( 0.0, $parts - $total ) ) / $rate,
            );
        }

        return $rows;
    }
}
