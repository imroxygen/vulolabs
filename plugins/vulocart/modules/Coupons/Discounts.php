<?php
/**
 * Discounts class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Coupons;

defined( 'ABSPATH' ) || exit;

/**
 * Applies a coupon to the checkout and records it on the order.
 *
 * The code a shopper applied is kept on the checkout session (`meta.coupon_code`, set by `POST /coupons/apply`), so the
 * three places that work out a cart's total (the Review step, the payment intent and the order) all read it through
 * the `vulocart_order_total` filter and charge the same amount. The discount comes off the subtotal, not shipping or
 * tax, and tax is charged on the discounted price (`vulocart_tax_items`). A code that stopped being valid (expired,
 * used up, the cart fell under its minimum) is simply not applied.
 *
 * When the order is placed, the code and the amount it took off are stored on the order (`meta.coupon`), the coupon's
 * use is counted, and the code is cleared from the session.
 *
 * @class       Discounts class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Discounts {

    /**
     * Session meta key holding the applied code.
     */
    const SESSION_KEY = 'coupon_code';

    /**
     * Coupon storage and rules.
     *
     * @var CouponRepository
     */
    private $coupons;

    /**
     * Discounts constructor.
     *
     * @param CouponRepository $coupons Coupon storage and rules.
     */
    public function __construct( CouponRepository $coupons ) {
        $this->coupons = $coupons;

        add_filter( 'vulocart_order_total', array( $this, 'apply_to_total' ), 10, 2 );
        add_filter( 'vulocart_tax_items', array( $this, 'discount_tax_lines' ), 10, 2 );
        add_action( 'vulocart_order_created', array( $this, 'record_on_order' ) );
    }

    /**
     * The coupon applied to a cart, if it can still be used on this subtotal.
     *
     * @param string $cart_token Cart token.
     * @param float  $subtotal   Cart subtotal.
     * @return array<string, mixed>|null
     */
    public function applied_coupon( string $cart_token, float $subtotal ): ?array {
        $session = VuloCart()->checkout_service->get_session( $cart_token );
        $code    = $session && is_array( $session->meta ) ? (string) ( $session->meta[ self::SESSION_KEY ] ?? '' ) : '';

        if ( '' === $code ) {
            return null;
        }

        $coupon = $this->coupons->find_by_code( $code );

        return $coupon && null === $this->coupons->problem( $coupon, $subtotal ) ? $coupon : null;
    }

    /**
     * `vulocart_order_total`: takes the coupon off the subtotal and rebuilds the total.
     *
     * @param float                                                                               $total   Total so far.
     * @param array{cart_token: string, subtotal: float, shipping_cost: float, tax_amount: float} $context What the total is made of.
     * @return float
     */
    public function apply_to_total( $total, $context ) {
        if ( empty( $context['cart_token'] ) ) {
            return $total;
        }

        $subtotal = (float) $context['subtotal'];
        $coupon   = $this->applied_coupon( (string) $context['cart_token'], $subtotal );

        if ( ! $coupon ) {
            return $total;
        }

        return round( (float) $total - CouponRepository::discount( $coupon, $subtotal ), 2 );
    }

    /**
     * `vulocart_tax_items`: spreads the coupon's discount over the lines by their share of the subtotal, so tax is
     * worked out on what the shopper pays for the goods. The last line takes the rounding difference.
     *
     * @param array<int, array<string, mixed>> $items Lines, each with `amount`.
     * @param array<string, mixed>             $extra `cart_token`.
     * @return array<int, array<string, mixed>>
     */
    public function discount_tax_lines( $items, $extra ) {
        if ( empty( $extra['cart_token'] ) || empty( $items ) ) {
            return $items;
        }

        $subtotal = round( array_sum( array_map( 'floatval', array_column( $items, 'amount' ) ) ), 2 );
        $coupon   = $subtotal > 0 ? $this->applied_coupon( (string) $extra['cart_token'], $subtotal ) : null;
        $discount = $coupon ? min( CouponRepository::discount( $coupon, $subtotal ), $subtotal ) : 0.0;

        if ( $discount <= 0 ) {
            return $items;
        }

        $left = $discount;
        $keys = array_keys( $items );
        $last = end( $keys );

        foreach ( $keys as $key ) {
            $share                   = $key === $last ? $left : round( $discount * (float) $items[ $key ]['amount'] / $subtotal, 2 );
            $share                   = min( $share, (float) $items[ $key ]['amount'] );
            $items[ $key ]['amount'] = round( (float) $items[ $key ]['amount'] - $share, 2 );
            $left                    = round( $left - $share, 2 );
        }

        return $items;
    }

    /**
     * `vulocart_order_created`: stores the code and its discount on the order, counts the use, clears the session.
     *
     * @param array{order: \VuloCart\Order\Domain\Order} $payload Event payload.
     * @return void
     */
    public function record_on_order( $payload ) {
        $order = $payload['order'] ?? null;

        if ( ! $order || ! $order->id || empty( $order->cart_token ) ) {
            return;
        }

        $coupon = $this->applied_coupon( (string) $order->cart_token, (float) $order->subtotal );

        if ( ! $coupon ) {
            return;
        }

        VuloCart()->order_service->set_meta(
            (int) $order->id,
            'coupon',
            array(
                'code'     => (string) $coupon['code'],
                'discount' => CouponRepository::discount( $coupon, (float) $order->subtotal ),
            )
        );

        $this->coupons->increment_usage( (int) $coupon['id'] );

        VuloCart()->checkout_service->update_progress( (string) $order->cart_token, array( 'meta' => array( self::SESSION_KEY => null ) ) );
    }
}
