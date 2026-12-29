<?php
/**
 * OrderReviewService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Checkout;

use VuloCart\Order\CheckoutTotal;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Review OrderReviewService.
 *
 * Recomputes exactly what `Order\OrderService::
 * create_from_cart()` would charge - same subtotal-from-cart, same
 * Shipping/Taxes cost resolution - without persisting anything, so the
 * checkout wizard's Review step shows the real final total before the
 * buyer commits.
 *
 * @class       OrderReviewService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderReviewService {

    /**
     * Builds a full order preview for a cart plus in-progress checkout
     * selections - everything the wizard's Review step needs to render,
     * matching `Order\Rest`'s own response shape closely enough that the
     * UI can reuse most of its rendering.
     *
     * @param string                    $cart_token       Opaque client-held cart identity.
     * @param array<string, mixed>|null $billing_address  Sanitized billing address, if given.
     * @param array<string, mixed>|null $shipping_address Sanitized shipping address, if given.
     * @param string|null               $shipping_method  Chosen shipping method id.
     * @param string|null               $payment_method   Chosen payment method id.
     * @param string|null               $customer_email   The buyer's email, when known (a tax exemption can depend on it).
     * @return array<string, mixed>
     * @throws \InvalidArgumentException If the Cart module isn't active, or the cart doesn't exist/is empty.
     */
    public function build_summary(
        string $cart_token,
        $billing_address = null,
        $shipping_address = null,
        $shipping_method = null,
        $payment_method = null,
        $customer_email = null
    ): array {
        $cart_service = VuloCart()->cart_service ?? null;

        if ( ! $cart_service ) {
            throw new \InvalidArgumentException( 'The Cart module is not active.' );
        }

        $cart = $cart_service->find_cart( $cart_token );

        if ( ! $cart || empty( $cart->items ) ) {
            throw new \InvalidArgumentException( 'Cart is empty or does not exist.' );
        }

        $totals = $cart_service->get_totals( $cart );

        // Same rule as OrderService::create_from_cart(): a cart with nothing to ship is priced without shipping.
        if ( ! $cart_service->needs_shipping( $cart ) ) {
            $shipping_method  = null;
            $shipping_address = null;
        }

        $shipping_service = VuloCart()->shipping_service ?? null;
        $shipping_cost    = ( $shipping_service && $shipping_method ) ? $shipping_service->calculate_cost( $shipping_method, $shipping_service->context_for_cart( $cart, $shipping_address ? $shipping_address : $billing_address, (float) $totals['subtotal'] ) ) : 0.0;

        $sum = CheckoutTotal::of( $cart, (float) $totals['subtotal'], (float) $shipping_cost, $shipping_address, $billing_address, $cart_token, $customer_email, $shipping_method );
        $tax = $sum['tax'];

        $payment_service = VuloCart()->payment_service ?? null;
        $payment_status  = $payment_service ? $payment_service->get_initial_payment_status() : 'pending';

        $product_service = VuloCart()->product_service;

        $items = array();

        foreach ( $cart->items as $item ) {
            $product = $product_service->get_product( $item->product_id );

            $items[] = array(
                'product_id' => $item->product_id,
                'title'       => $product ? $product->title : '',
                'quantity'    => $item->quantity,
                'unit_price'  => $item->unit_price,
                'currency'    => $item->currency,
                'subtotal'    => \VuloCart\Currency::round( $item->unit_price * $item->quantity, $item->currency ),
            );
        }

        return array(
            'currency'               => $cart->currency,
            'items'                  => $items,
            'billing_address'        => $billing_address,
            'shipping_address'       => $shipping_address,
            'shipping_method'        => $shipping_method,
            'shipping_cost'          => $shipping_cost,
            'payment_method'         => $payment_method,
            'initial_payment_status' => $payment_status,
            'subtotal'               => $totals['subtotal'],
            'tax_amount'             => (float) $tax['amount'],
            // Each tax on its own line (name, rate, amount), and - when prices include tax - the part of the total that is tax.
            'tax_lines'              => $tax['lines'],
            'tax_included'           => (float) $tax['included'],
            'prices_include_tax'     => (bool) $tax['inclusive'],
            // Added besides products, shipping and tax, e.g. a refundable deposit.
            'charges'                => $sum['charges'],
            'total'                  => $sum['total'],
            // The same amounts with or without tax, when Settings → Tax → Display shows them other than entered.
            'display'                => self::display( $cart, $tax, (float) $shipping_cost ),
        );
    }

    /**
     * The summary's amounts as the cart and checkout show them (Settings → Tax → Display), or null when they are shown
     * as entered. Lines and shipping get their own tax added or taken out; the total stays what is charged, and the
     * tax is then added (`tax_amount`, `tax_lines`) or said to be included (`tax_included`). A discount, being the
     * difference, comes out with or without its tax too.
     *
     * @param \VuloCart\Cart\Cart  $cart          The cart.
     * @param array<string, mixed> $tax           What TaxService::calculate_cart() answered.
     * @param float                $shipping_cost What shipping costs.
     * @return array{inclusive: bool, items: array<int, float>, subtotal: float, shipping_cost: float, tax_amount: float, tax_lines: array, tax_included: float}|null
     *         `items`: each line's amount, by cart item id.
     */
    public static function display( $cart, array $tax, float $shipping_cost ): ?array {
        $service = VuloCart()->tax_service ?? null;

        if ( ! $service || ! $service->is_enabled() ) {
            return null;
        }

        $incl    = 'incl' === $service->display_mode( 'cart' );
        $entered = (bool) $tax['inclusive'];

        if ( $incl === $entered ) {
            return null;
        }

        // A line's own rate, from what was taxed (after discounts the rate is the same); ours when a provider left it out.
        $rate_of = static function ( $part, int $product_id ) use ( $service ): float {
            if ( is_array( $part ) && (float) ( $part['net'] ?? 0 ) > 0 ) {
                return (float) $part['tax'] / (float) $part['net'];
            }

            return $service->product_rate( $product_id ) / 100;
        };
        $shown   = static fn( float $amount, float $rate ) => $incl ? $amount * ( 1 + $rate ) : $amount / ( 1 + $rate );
        $items   = array();
        $parts   = array_values( (array) ( $tax['items'] ?? array() ) );

        foreach ( array_values( (array) $cart->items ) as $at => $item ) {
            $amount             = (float) $item->unit_price * (int) $item->quantity;
            $items[ $item->id ] = \VuloCart\Currency::round( $shown( $amount, $rate_of( $parts[ $at ] ?? null, (int) $item->product_id ) ), $cart->currency );
        }

        $ship  = is_array( $tax['shipping'] ?? null ) ? $tax['shipping'] : null;
        $taxed = round( (float) $tax['amount'] + (float) $tax['included'], 4 );

        return array(
            'inclusive'     => $incl,
            'items'         => $items,
            'subtotal'      => \VuloCart\Currency::round( array_sum( $items ), $cart->currency ),
            'shipping_cost' => $ship ? \VuloCart\Currency::round( $incl ? (float) $ship['net'] + (float) $ship['tax'] : (float) $ship['net'], $cart->currency ) : $shipping_cost,
            'tax_amount'    => $incl ? 0.0 : $taxed,
            'tax_lines'     => $incl ? array() : (array) $tax['lines'],
            'tax_included'  => $incl ? $taxed : 0.0,
        );
    }
}
