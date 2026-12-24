<?php
/**
 * OrderCharges class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order\Domain;

use VuloCart\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Amounts added to an order besides its products, shipping and tax: a rental's refundable deposit. They are neither
 * taxed nor discounted. A module adds them with `vulocart_order_charges`; the order keeps them in `meta.charges`.
 *
 * @class       OrderCharges class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderCharges {

    /**
     * The charges of a cart.
     *
     * @param \VuloCart\Cart\Domain\Cart $cart The cart.
     * @return array<int, array{id: string, label: string, amount: float}>
     */
    public static function for_cart( $cart ): array {
        /**
         * `vulocart_order_charges` - amounts to charge besides products, shipping and tax, e.g. a refundable deposit.
         *
         * @param array<int, array{id: string, label: string, amount: float}> $charges Charges so far.
         * @param \VuloCart\Cart\Domain\Cart                                  $cart    The cart.
         */
        return self::clean( apply_filters( 'vulocart_order_charges', array(), $cart ), $cart->currency );
    }

    /**
     * The charges an order was placed with.
     *
     * @param Order $order The order.
     * @return array<int, array{id: string, label: string, amount: float}>
     */
    public static function of_order( $order ): array {
        return self::clean( is_array( $order->meta ) ? ( $order->meta['charges'] ?? array() ) : array(), $order->currency );
    }

    /**
     * What charges add up to.
     *
     * @param array<int, array{amount: float}> $charges Charges.
     * @return float
     */
    public static function total( array $charges ): float {
        return (float) array_sum( array_column( $charges, 'amount' ) );
    }

    /**
     * What an order's coupons and gift cards took off: the parts of the total less the total.
     *
     * @param Order $order The order.
     * @return float
     */
    public static function discount( $order ): float {
        $parts = (float) $order->subtotal + (float) $order->shipping_cost + (float) $order->tax_amount + self::total( self::of_order( $order ) );

        return max( 0.0, round( $parts - (float) $order->total, 2 ) );
    }

    /**
     * Drops anything that is not a labelled, positive amount.
     *
     * @param mixed       $charges  Charges.
     * @param string|null $currency Currency they are rounded in.
     * @return array<int, array{id: string, label: string, amount: float}>
     */
    private static function clean( $charges, $currency ): array {
        $clean = array();

        foreach ( is_array( $charges ) ? $charges : array() as $charge ) {
            $amount = is_array( $charge ) ? Currency::round( (float) ( $charge['amount'] ?? 0 ), $currency ) : 0.0;

            if ( $amount > 0 ) {
                $clean[] = array(
                    'id'     => sanitize_key( (string) ( $charge['id'] ?? '' ) ),
                    'label'  => (string) ( $charge['label'] ?? '' ),
                    'amount' => $amount,
                );
            }
        }

        return $clean;
    }
}
