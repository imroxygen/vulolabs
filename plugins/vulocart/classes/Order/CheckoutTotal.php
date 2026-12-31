<?php
/**
 * CheckoutTotal class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order;

use VuloCart\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * What a cart costs in the end: its products, shipping, tax and other charges, less any discount. The Review step (and
 * through it the payment) and the order itself both use it, so a shopper is charged what they were shown.
 *
 * @class       CheckoutTotal class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CheckoutTotal {

    /**
     * Works out the tax, the other charges and the total.
     *
     * @param \VuloCart\Cart\Cart       $cart             The cart.
     * @param float                     $subtotal         What its products cost.
     * @param float                     $shipping_cost    What shipping costs.
     * @param array<string, mixed>|null $shipping_address Shipping address, if any.
     * @param array<string, mixed>|null $billing_address  Billing address, if any.
     * @param string                    $cart_token       The cart's token; discounts are kept with its checkout session.
     * @param string|null               $customer_email   Email address, when known: a tax exemption can depend on it.
     * @param string|null               $shipping_method  The chosen shipping method; local pickup is taxed for the store's address.
     * @return array{tax: array<string, mixed>, charges: array<int, array{id: string, label: string, amount: float}>, total: float}
     *               `tax` is what TaxService::calculate_cart() returns.
     */
    public static function of( $cart, float $subtotal, float $shipping_cost, $shipping_address, $billing_address, string $cart_token, $customer_email, $shipping_method = null ): array {
        $tax_service = VuloCart()->tax_service ?? null;
        $tax         = $tax_service
            ? $tax_service->calculate_cart(
                $cart,
                $shipping_address,
                $billing_address,
                $shipping_cost,
                array(
                    'cart_token'     => $cart_token,
                    'customer_email' => $customer_email,
                    'pickup'         => \VuloCart\Shipping\Application\ShippingService::PICKUP === $shipping_method,
                )
            )
            : array(
                'amount'    => 0.0,
                'included'  => 0.0,
                'inclusive' => false,
                'lines'     => array(),
            );
        $charges     = OrderCharges::for_cart( $cart );
        $total       = Currency::round( $subtotal + $shipping_cost + (float) $tax['amount'] + OrderCharges::total( $charges ), $cart->currency );

        /**
         * `vulocart_order_total` - the total of a cart, for a listener to take a discount off (the Marketing module, and
         * vulocart-pro's gift cards). A code the shopper applied is in the `meta` of the checkout session:
         * `VuloCart()->checkout_service->get_session( $cart_token )`.
         *
         * @param float                                                                                            $total   Total before discounts.
         * @param array{cart_token: string, subtotal: float, shipping_cost: float, tax_amount: float, charges: array} $context What it is made of.
         */
        $total = (float) apply_filters(
            'vulocart_order_total',
            $total,
            array(
                'cart_token'    => $cart_token,
                'subtotal'      => $subtotal,
                'shipping_cost' => $shipping_cost,
                'tax_amount'    => (float) $tax['amount'],
                'charges'       => $charges,
            )
        );

        return array(
            'tax'     => $tax,
            'charges' => $charges,
            'total'   => $total,
        );
    }
}
