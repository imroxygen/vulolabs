<?php
/**
 * Discounts class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Coupons;

use VuloCart\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Applies coupons to the checkout and records them on the order.
 *
 * The codes a shopper applied are kept on the checkout session (`meta.coupon_codes`, in the order they were applied,
 * set by `POST /coupons/apply`), so the three places that work out a cart's total (the Review step, the payment intent
 * and the order) all read them through the `vulocart_order_total` filter and charge the same amount.
 *
 * How the discount is worked out (`calculate()`):
 * - A coupon limited to some products or categories (`product_ids`, `categories`; a category includes its
 *   subcategories) takes its discount off those lines only. Without limits it takes it off every line.
 * - Each coupon is worked out on the lines' full price: 10% and 10% make 20%. A fixed amount is spread over the lines
 *   it applies to. Together the codes never take a line below zero.
 * - A coupon marked `individual_use` cannot be combined with another code.
 * - The discount comes off the products, not shipping or tax, and tax is charged on the discounted price
 *   (`vulocart_tax_items`). Amounts are rounded to the currency's decimals.
 * - A code that stopped being valid (expired, used up, the cart fell under its minimum, nothing in the cart it applies
 *   to) is simply not applied.
 *
 * When the order is placed, each code and the amount it took off are stored on the order (`meta.coupons`), each
 * coupon's use is counted, and the codes are cleared from the session. The order also keeps what the later payments of a
 * subscription need (vulocart-pro's Subscriptions): the coupon's own discount, how many payments it lowers, and which
 * part of it each line got.
 *
 * @class       Discounts class
 * @version     1.1.0
 * @author      VuloLabs
 */
class Discounts {

    /**
     * Session meta key holding the applied codes, in the order they were applied.
     */
    const SESSION_KEY = 'coupon_codes';

    /**
     * Where 1.0 kept its single code. Still read, so a checkout started before an update keeps its code.
     */
    const LEGACY_SESSION_KEY = 'coupon_code';

    /**
     * How many codes one order can use.
     */
    const MAX_CODES = 5;

    /**
     * Coupon storage and rules.
     *
     * @var CouponRepository
     */
    private $coupons;

    /**
     * Each product's categories with their parents, per request.
     *
     * @var array<int, string[]>
     */
    private $product_categories = array();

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
     * The codes applied to a cart's checkout, in the order they were applied.
     *
     * @param string $cart_token Cart token.
     * @return string[]
     */
    public function applied_codes( string $cart_token ): array {
        $session = VuloCart()->checkout_service->get_session( $cart_token );
        $meta    = $session && is_array( $session->meta ) ? $session->meta : array();
        $codes   = isset( $meta[ self::SESSION_KEY ] ) && is_array( $meta[ self::SESSION_KEY ] ) ? $meta[ self::SESSION_KEY ] : array();

        if ( ! $codes && ! empty( $meta[ self::LEGACY_SESSION_KEY ] ) ) {
            $codes = array( (string) $meta[ self::LEGACY_SESSION_KEY ] );
        }

        return array_values( array_unique( array_filter( array_map( array( CouponRepository::class, 'normalize' ), array_map( 'strval', $codes ) ) ) ) );
    }

    /**
     * Stores the codes applied to a cart's checkout.
     *
     * @param string   $cart_token Cart token.
     * @param string[] $codes      Codes, in the order they were applied.
     * @return void
     */
    public function save_codes( string $cart_token, array $codes ): void {
        VuloCart()->checkout_service->update_progress(
            $cart_token,
            array(
                'meta' => array(
                    self::SESSION_KEY        => $codes ? array_values( $codes ) : null,
                    self::LEGACY_SESSION_KEY => null,
                ),
            )
        );
    }

    /**
     * A cart's (or an order's) lines as the discount sees them: product and price × quantity.
     *
     * @param object $cart Cart or order, with `items` and `currency`.
     * @return array<int, array{product_id: int, amount: float}>
     */
    public function cart_lines( $cart ): array {
        $lines = array();

        foreach ( (array) ( $cart->items ?? array() ) as $item ) {
            $lines[] = array(
                'product_id' => (int) $item->product_id,
                'amount'     => Currency::round( (float) $item->unit_price * (int) $item->quantity, $cart->currency ?? null ),
            );
        }

        return $lines;
    }

    /**
     * Which lines a coupon applies to: all of them, or those of its products and categories. Never a line that
     * `vulocart_coupon_line_eligible` refuses.
     *
     * @param array<string, mixed>                    $coupon Coupon row.
     * @param array<int|string, array<string, mixed>> $lines  Lines with `product_id`.
     * @return array<int, int|string> Line keys.
     */
    public function eligible_keys( array $coupon, array $lines ): array {
        $products   = CouponRepository::list_field( $coupon['product_ids'] ?? null );
        $categories = CouponRepository::list_field( $coupon['categories'] ?? null );

        $lines = array_filter(
            $lines,
            static function ( $line ) {
                /**
                 * `vulocart_coupon_line_eligible` - whether coupons may lower a line at all. Return false for something
                 * that has no price to discount (vulocart-pro's donations).
                 *
                 * @param bool                 $eligible True.
                 * @param array<string, mixed> $line     The line, with `product_id` and `amount`.
                 */
                return (bool) apply_filters( 'vulocart_coupon_line_eligible', true, $line );
            }
        );

        if ( ! $products && ! $categories ) {
            return array_keys( $lines );
        }

        $products = array_map( 'intval', $products );
        $keys     = array();

        foreach ( $lines as $key => $line ) {
            $product_id = (int) ( $line['product_id'] ?? 0 );

            if ( in_array( $product_id, $products, true ) || array_intersect( $categories, $this->categories_of( $product_id ) ) ) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Why a coupon cannot be used on these lines, or null when it can.
     *
     * @param array<string, mixed>                    $coupon Coupon row.
     * @param array<int|string, array<string, mixed>> $lines    Lines with `product_id` and `amount`.
     * @param string|null                             $currency What the lines are in; null means the store currency.
     * @return string|null A message for the shopper.
     */
    public function problem_for_lines( array $coupon, array $lines, $currency = null ): ?string {
        $problem = $this->coupons->problem( self::in_currency( $coupon, $currency ), array_sum( array_map( 'floatval', array_column( $lines, 'amount' ) ) ), $currency );

        if ( null !== $problem ) {
            return $problem;
        }

        return $this->eligible_keys( $coupon, $lines ) ? null : __( 'This coupon does not apply to the products in your cart.', 'vulocart' );
    }

    /**
     * A coupon with its amounts, which are in the store's currency, in the currency of a cart.
     *
     * @param array<string, mixed> $coupon   Coupon row as stored.
     * @param string|null          $currency ISO 4217 code; null means the store currency.
     * @return array<string, mixed>
     */
    private static function in_currency( array $coupon, $currency ): array {
        if ( 'percentage' !== $coupon['amount_type'] ) {
            $coupon['amount'] = Currency::convert( (float) $coupon['amount'], null, $currency );
        }

        if ( isset( $coupon['min_subtotal'] ) && '' !== $coupon['min_subtotal'] ) {
            $coupon['min_subtotal'] = Currency::convert( (float) $coupon['min_subtotal'], null, $currency );
        }

        return $coupon;
    }

    /**
     * Works out the discount of the codes applied to a cart on some lines.
     *
     * @param string                                  $cart_token Cart token.
     * @param array<int|string, array<string, mixed>> $lines      Lines with `product_id` and `amount`.
     * @param string|null                             $currency   ISO 4217 code; null means the store currency.
     * @return array{coupons: array<int, array{coupon: array<string, mixed>, discount: float, keys: array<int, int|string>}>, lines: array<int|string, float>, total: float}
     */
    public function calculate( string $cart_token, array $lines, $currency = null ): array {
        $result = array(
            'coupons' => array(),
            'lines'   => array_fill_keys( array_keys( $lines ), 0.0 ),
            'total'   => 0.0,
        );

        $codes = $lines ? $this->applied_codes( $cart_token ) : array();

        if ( ! $codes ) {
            return $result;
        }

        $remaining = array_map(
            static function ( $line ) {
                return max( 0.0, (float) $line['amount'] );
            },
            $lines
        );
        $alone     = false;

        foreach ( array_slice( $codes, 0, self::MAX_CODES ) as $code ) {
            $coupon = $this->coupons->find_by_code( $code );

            if ( ! $coupon || null !== $this->problem_for_lines( $coupon, $lines, $currency ) ) {
                continue;
            }

            $coupon = self::in_currency( $coupon, $currency );

            if ( $result['coupons'] && ( $alone || ! empty( $coupon['individual_use'] ) ) ) {
                continue;
            }

            $keys = $this->eligible_keys( $coupon, $lines );
            $base = 0.0;
            $left = 0.0;

            foreach ( $keys as $key ) {
                $base += max( 0.0, (float) $lines[ $key ]['amount'] );
                $left += $remaining[ $key ];
            }

            $amount   = max( 0.0, (float) $coupon['amount'] );
            $off      = 'percentage' === $coupon['amount_type'] ? $base * min( 100.0, $amount ) / 100 : $amount;
            $discount = Currency::round( min( $off, $left ), $currency );

            $this->spread( $discount, $keys, $remaining, $result['lines'], $currency );

            $result['coupons'][] = array(
                'coupon'   => $coupon,
                'discount' => $discount,
                'keys'     => $keys,
            );
            $result['total']    += $discount;
            $alone               = $alone || ! empty( $coupon['individual_use'] );
        }

        $result['total'] = Currency::round( $result['total'], $currency );

        return $result;
    }

    /**
     * Spreads one coupon's discount over its lines by what is left of each; the last line takes the rounding
     * difference, and no line goes below zero.
     *
     * @param float                    $discount  The coupon's discount.
     * @param array<int, int|string>   $keys      Its lines.
     * @param array<int|string, float> $remaining What is left of each line, updated.
     * @param array<int|string, float> $taken     The discount on each line so far, updated.
     * @param string|null              $currency  ISO 4217 code.
     * @return void
     */
    private function spread( float $discount, array $keys, array &$remaining, array &$taken, $currency ): void {
        $left  = array_sum( array_intersect_key( $remaining, array_flip( $keys ) ) );
        $rest  = $discount;
        $count = count( $keys );

        foreach ( array_values( $keys ) as $index => $key ) {
            if ( $rest <= 0 || $left <= 0 ) {
                break;
            }

            $share = $index === $count - 1 ? $rest : Currency::round( $discount * $remaining[ $key ] / $left, $currency );
            $share = min( $share, $remaining[ $key ], $rest );

            $remaining[ $key ] = Currency::round( $remaining[ $key ] - $share, $currency );
            $taken[ $key ]     = Currency::round( $taken[ $key ] + $share, $currency );
            $rest              = Currency::round( $rest - $share, $currency );
        }
    }

    /**
     * A product's category slugs with every parent category's, so a coupon for "Clothing" covers "Shirts".
     *
     * @param int $product_id Product id.
     * @return string[]
     */
    private function categories_of( int $product_id ): array {
        if ( isset( $this->product_categories[ $product_id ] ) ) {
            return $this->product_categories[ $product_id ];
        }

        $product = $product_id > 0 ? VuloCart()->product_service->get_product( $product_id ) : null;
        $slugs   = $product && is_array( $product->meta ) && isset( $product->meta['categories'] ) && is_array( $product->meta['categories'] ) ? array_map( 'strval', $product->meta['categories'] ) : array();

        if ( $slugs ) {
            $terms = VuloCart()->term_service->list_terms( \VuloCart\Domain\Term\Taxonomy::CATEGORY );
            $by_id = array();
            $ids   = array();

            foreach ( $terms as $term ) {
                $by_id[ (int) $term->id ] = $term;
                $ids[ $term->slug ]       = (int) $term->id;
            }

            foreach ( $slugs as $slug ) {
                $parent = isset( $ids[ $slug ] ) ? $by_id[ $ids[ $slug ] ]->parent_id : null;

                // Bounded, in case a category was ever made its own ancestor.
                for ( $depth = 0; $parent && isset( $by_id[ (int) $parent ] ) && $depth < 20; $depth++ ) {
                    $slugs[] = $by_id[ (int) $parent ]->slug;
                    $parent  = $by_id[ (int) $parent ]->parent_id;
                }
            }
        }

        $this->product_categories[ $product_id ] = array_values( array_unique( $slugs ) );

        return $this->product_categories[ $product_id ];
    }

    /**
     * The discount of a cart's applied codes, worked out on its own lines.
     *
     * @param string $cart_token Cart token.
     * @return array{coupons: array, lines: array, total: float}
     */
    public function for_cart( string $cart_token ): array {
        $cart = VuloCart()->cart_service->find_cart( $cart_token );

        return $cart ? $this->calculate( $cart_token, $this->cart_lines( $cart ), $cart->currency ) : $this->calculate( $cart_token, array() );
    }

    /**
     * `vulocart_order_total`: takes the coupons off the subtotal and rebuilds the total.
     *
     * @param float                                                                               $total   Total so far.
     * @param array{cart_token: string, subtotal: float, shipping_cost: float, tax_amount: float} $context What the total is made of.
     * @return float
     */
    public function apply_to_total( $total, $context ) {
        if ( empty( $context['cart_token'] ) ) {
            return $total;
        }

        $cart = VuloCart()->cart_service->find_cart( (string) $context['cart_token'] );

        if ( ! $cart ) {
            return $total;
        }

        $discount = $this->calculate( (string) $context['cart_token'], $this->cart_lines( $cart ), $cart->currency )['total'];

        return $discount > 0 ? Currency::round( (float) $total - $discount, $cart->currency ) : $total;
    }

    /**
     * `vulocart_tax_items`: takes each line's share of the discount off what it is taxed on, so tax is worked out on
     * what the shopper pays for the goods.
     *
     * @param array<int, array<string, mixed>> $items Lines, each with `product_id` and `amount`.
     * @param array<string, mixed>             $extra `cart_token`.
     * @return array<int, array<string, mixed>>
     */
    public function discount_tax_lines( $items, $extra ) {
        if ( empty( $extra['cart_token'] ) || empty( $items ) ) {
            return $items;
        }

        $cart     = VuloCart()->cart_service->find_cart( (string) $extra['cart_token'] );
        $currency = $cart ? $cart->currency : null;
        $result   = $this->calculate( (string) $extra['cart_token'], $items, $currency );

        foreach ( $result['lines'] as $key => $discount ) {
            if ( $discount > 0 ) {
                $items[ $key ]['amount'] = Currency::round( max( 0.0, (float) $items[ $key ]['amount'] - $discount ), $currency );
            }
        }

        return $items;
    }

    /**
     * `vulocart_order_created`: stores each code and its discount on the order, counts the uses, clears the session.
     *
     * @param array{order: \VuloCart\Order\Domain\Order} $payload Event payload.
     * @return void
     */
    public function record_on_order( $payload ) {
        $order = $payload['order'] ?? null;

        if ( ! $order || ! $order->id || empty( $order->cart_token ) ) {
            return;
        }

        // The cart is emptied once the order is placed; the order's lines are the same products at the same prices.
        $lines  = $this->cart_lines( $order );
        $result = $this->calculate( (string) $order->cart_token, $lines, $order->currency );

        if ( ! $result['coupons'] ) {
            return;
        }

        $applied = array();

        foreach ( $result['coupons'] as $entry ) {
            $applied[] = array(
                'code'        => (string) $entry['coupon']['code'],
                'discount'    => (float) $entry['discount'],
                'amount_type' => (string) $entry['coupon']['amount_type'],
                // In the order's currency when it is not a percentage.
                'amount'      => (float) $entry['coupon']['amount'],
                'payments'    => (int) ( $entry['coupon']['payments'] ?? 1 ),
                'shares'      => self::shares( array_values( (array) $order->items ), $lines, $entry['keys'] ),
            );

            $this->coupons->increment_usage( (int) $entry['coupon']['id'] );
        }

        VuloCart()->order_service->set_meta( (int) $order->id, 'coupons', $applied );

        $this->save_codes( (string) $order->cart_token, array() );
    }

    /**
     * Which part of a coupon each line it applies to gets, by price. Lines that cost nothing today (a free trial) get
     * equal parts.
     *
     * @param object[]                         $items The order's lines.
     * @param array<int, array<string, mixed>> $lines The same lines from cart_lines().
     * @param array<int, int|string>           $keys  Keys of the lines the coupon applies to.
     * @return array<int, float> By order line id; together 1.
     */
    private static function shares( array $items, array $lines, array $keys ): array {
        $base   = array_sum( array_column( array_intersect_key( $lines, array_flip( $keys ) ), 'amount' ) );
        $shares = array();

        foreach ( $keys as $key ) {
            $shares[ (int) $items[ $key ]->id ] = round( $base > 0 ? (float) $lines[ $key ]['amount'] / $base : 1 / count( $keys ), 6 );
        }

        return $shares;
    }

    /**
     * The coupons an order used: `meta.coupons`, or the single `meta.coupon` orders placed before 1.1 have.
     *
     * @param array<string, mixed>|null $meta Order meta.
     * @return array<int, array{code: string, discount: float}>
     */
    public static function order_coupons( $meta ): array {
        if ( ! is_array( $meta ) ) {
            return array();
        }

        $list = isset( $meta['coupons'] ) && is_array( $meta['coupons'] ) ? $meta['coupons'] : ( ! empty( $meta['coupon']['code'] ) ? array( $meta['coupon'] ) : array() );
        $out  = array();

        foreach ( $list as $entry ) {
            if ( is_array( $entry ) && ! empty( $entry['code'] ) ) {
                $out[] = array(
                    'code'     => (string) $entry['code'],
                    'discount' => (float) ( $entry['discount'] ?? 0 ),
                );
            }
        }

        return $out;
    }
}
