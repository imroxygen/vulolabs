<?php
/**
 * TaxService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Taxes\Application;

use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Taxes module TaxService.
 *
 * Works out the tax on a cart the way current stores do it: by where the order is going and what each product is,
 * not one rate for everything.
 *
 * - **Destination.** Rates are matched on country, state and postcode, taken from the shipping address, the billing
 *   address or the store's own address (Settings → Tax → "Calculate tax based on").
 * - **Tax classes.** Each product is taxable or not, and belongs to a class (standard, reduced, zero, or your own);
 *   a class has its own rates.
 * - **Stacked taxes.** Within one priority the most specific matching rate wins; every priority that matches adds its
 *   rate, so a federal tax and a regional one can both apply (India's CGST + SGST, Canada's GST + PST).
 * - **Shipping.** Optionally taxed, with the standard class's rates that are marked for shipping.
 * - **Inclusive prices.** When prices already include tax, the tax is backed out of the price for display and nothing
 *   is added on top.
 * - **No rates yet.** A store that has not entered any rates keeps the old behaviour: one flat rate
 *   (`default_tax_rate_percent`) on everything, so upgrading changes nothing until rates are added.
 * - **Providers and exemptions.** `vulocart_tax_calculation` lets a provider (vulocart-pro's Stripe Tax) return the
 *   whole result; `vulocart_tax_exempt` lets a module (tax-ID / reverse charge) zero the tax for a buyer.
 *
 * @class       TaxService class
 * @version     2.0.0
 * @author      VuloLabs
 */
class TaxService {

    /**
     * Rates and classes.
     *
     * @var RateRepository
     */
    private $rates;

    /**
     * TaxService constructor.
     *
     * @param RateRepository $rates Rates and classes.
     */
    public function __construct( RateRepository $rates ) {
        $this->rates = $rates;
    }

    /**
     * The rates and classes store.
     *
     * @return RateRepository
     */
    public function rates(): RateRepository {
        return $this->rates;
    }

    /**
     * Whether tax is being charged: any rate entered, or a flat fallback rate above 0.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return $this->rates->count() > 0 || $this->get_rate_percent() > 0;
    }

    /**
     * The flat fallback rate, as a percentage (e.g. `10.0` for 10%).
     *
     * @return float
     */
    public function get_rate_percent(): float {
        return (float) Utill::settings()['default_tax_rate_percent'];
    }

    /**
     * Whether product prices already include tax.
     *
     * @return bool
     */
    public function prices_include_tax(): bool {
        return ! empty( Utill::settings()['prices_include_tax'] );
    }

    /**
     * Tax on a plain amount at the flat fallback rate. Kept for callers that only have a subtotal; carts should use
     * `calculate_cart()`, which knows where the order is going.
     *
     * @param float $taxable_amount The amount tax is calculated against.
     * @return float
     */
    public function calculate( float $taxable_amount ): float {
        if ( $this->get_rate_percent() <= 0 || $this->prices_include_tax() ) {
            return 0.0;
        }

        return round( $taxable_amount * ( $this->get_rate_percent() / 100 ), 2 );
    }

    /**
     * Where the tax should be worked out for: the shipping or billing address (per the setting), or the store's own.
     *
     * @param array<string, mixed>|null $shipping_address Shipping address, if any.
     * @param array<string, mixed>|null $billing_address  Billing address, if any.
     * @return array{country: string, state: string, postcode: string}
     */
    public function destination( $shipping_address, $billing_address ): array {
        $settings = Utill::settings();
        $based_on = (string) $settings['tax_based_on'];
        $address  = 'billing' === $based_on ? $billing_address : $shipping_address;

        // An unset shipping address means "same as billing", and vice versa.
        if ( ! is_array( $address ) || empty( $address['country'] ) ) {
            $address = is_array( $shipping_address ) && ! empty( $shipping_address['country'] ) ? $shipping_address : $billing_address;
        }

        if ( 'store' === $based_on || ! is_array( $address ) || empty( $address['country'] ) ) {
            return $this->store_destination();
        }

        return array(
            'country'  => strtoupper( (string) ( $address['country'] ?? '' ) ),
            'state'    => strtoupper( (string) ( $address['state'] ?? '' ) ),
            'postcode' => strtoupper( trim( (string) ( $address['postcode'] ?? '' ) ) ),
        );
    }

    /**
     * Whether prices are shown with tax (`incl`) or without (`excl`) in the shop or the cart and checkout
     * (Settings → Tax → Display). Without a choice they are shown as they are entered.
     *
     * @param string $where `shop` or `cart`.
     * @return string `incl` or `excl`.
     */
    public function display_mode( string $where ): string {
        $chosen = (string) ( Utill::settings()[ 'cart' === $where ? 'tax_display_cart' : 'tax_display_shop' ] ?? '' );

        if ( in_array( $chosen, array( 'incl', 'excl' ), true ) ) {
            return $chosen;
        }

        return $this->prices_include_tax() ? 'incl' : 'excl';
    }

    /**
     * The tax rate of a product at a destination, all stacked taxes added up (`20.0` for 20%); 0 when it is not taxed.
     *
     * @param int                        $product_id  Product id.
     * @param array<string, string>|null $destination Country, state, postcode; the store's address when null.
     * @return float
     */
    public function product_rate( int $product_id, ?array $destination = null ): float {
        $taxed = $this->taxed_as( $product_id );

        if ( ! $taxed['taxable'] ) {
            return 0.0;
        }

        $matched = $this->rates->count() > 0 ? $this->match( $taxed['tax_class'], $destination ?? $this->store_destination(), false ) : $this->flat_rate();

        return (float) array_sum( array_column( $matched, 'rate' ) );
    }

    /**
     * A price as the shop or cart shows it: with tax added, or taken out, when that is not how it was entered. The tax
     * is the store address's: before checkout nobody knows where the order goes.
     *
     * @param float       $amount     The price as entered.
     * @param int         $product_id Product id.
     * @param string      $where      `shop` or `cart`.
     * @param string|null $currency   Currency the amount is in, for rounding.
     * @return float
     */
    public function shown_price( float $amount, int $product_id, string $where = 'shop', $currency = null ): float {
        $incl = 'incl' === $this->display_mode( $where );

        if ( $incl === $this->prices_include_tax() || ! $this->is_enabled() ) {
            return $amount;
        }

        $rate = $this->product_rate( $product_id ) / 100;

        if ( $rate <= 0 ) {
            return $amount;
        }

        return \VuloCart\Currency::round( $incl ? $amount * ( 1 + $rate ) : $amount / ( 1 + $rate ), $currency );
    }

    /**
     * The store's own address (Settings → General), as a destination.
     *
     * @return array{country: string, state: string, postcode: string}
     */
    public function store_destination(): array {
        $settings = Utill::settings();

        return array(
            'country'  => strtoupper( (string) $settings['store_country'] ),
            'state'    => strtoupper( (string) $settings['store_state'] ),
            'postcode' => strtoupper( trim( (string) $settings['store_postcode'] ) ),
        );
    }

    /**
     * Tax for a cart.
     *
     * @param object                    $cart             The cart (with `items`, each `product_id`/`unit_price`/`quantity`).
     * @param array<string, mixed>|null $shipping_address Shipping address, if any.
     * @param array<string, mixed>|null $billing_address  Billing address, if any.
     * @param float                     $shipping_cost    Shipping charged on the order.
     * @param array<string, mixed>      $extra            Anything a provider or exemption handler may want (cart token, customer email).
     *                                                     `pickup` true: collected at the store, so taxed for the store's address.
     * @return array{amount: float, included: float, inclusive: bool, lines: array<int, array{name: string, rate: float, amount: float}>, source: string, country: string, state: string, items: array, shipping: array|null}
     *         `items` (one per cart line, in the same order) and `shipping` say what was taxed: `net` (without tax, after
     *         discounts), `tax`, and `rates` with the name, rate and amount of each tax. A provider may leave them out.
     *         A line whose products are taxed in different ways has the same for each part in `split`.
     */
    public function calculate_cart( $cart, $shipping_address = null, $billing_address = null, float $shipping_cost = 0.0, array $extra = array() ): array {
        $destination = empty( $extra['pickup'] ) ? $this->destination( $shipping_address, $billing_address ) : $this->store_destination();
        $inclusive   = $this->prices_include_tax();
        $items       = array();
        $splits      = array();

        foreach ( (array) ( $cart->items ?? array() ) as $item ) {
            $items[]  = array(
                'product_id' => (int) $item->product_id,
                'amount'     => \VuloCart\Currency::round( (float) $item->unit_price * (int) $item->quantity, $cart->currency ?? null ),
            ) + $this->taxed_as( (int) $item->product_id );
            $splits[] = $this->split_of( $item );
        }

        /**
         * Lets a discount lower what each line is taxed on. Free's Marketing module spreads the applied coupon across
         * the lines, so tax is charged on the discounted price.
         *
         * @param array<int, array{product_id: int, amount: float, taxable: bool, tax_class: string, tax_code: string}> $items Lines, `amount` being price × quantity.
         * @param array<string, mixed> $extra `cart_token`, `customer_email`.
         */
        $items  = array_values( (array) apply_filters( 'vulocart_tax_items', $items, $extra ) );
        $counts = array();
        $parts  = array();

        foreach ( $items as $at => $item ) {
            $pieces        = $this->pieces( $item, $splits[ $at ] ?? array(), $cart->currency ?? null );
            $counts[ $at ] = count( $pieces );
            $parts         = array_merge( $parts, $pieces );
        }

        $result = $this->work_out(
            array(
				'items'            => $parts,
				'shipping_cost'    => $shipping_cost,
				'destination'      => $destination,
				'inclusive'        => $inclusive,
				'currency'         => (string) ( $cart->currency ?? '' ),
				'shipping_address' => $shipping_address,
				'billing_address'  => $billing_address,
				'extra'            => $extra,
            )
        );

        $result['items'] = $this->join( (array) $result['items'], $counts, $splits );

        return $result;
    }

    /**
     * How a product is taxed, as the keys of a line.
     *
     * @param int $product_id Product id.
     * @return array{taxable: bool, tax_class: string, tax_code: string}
     */
    private function taxed_as( int $product_id ): array {
        $meta = $this->product_tax_meta( $product_id );

        return array(
            'taxable'   => 'none' !== $meta['status'],
            'tax_class' => $meta['class'],
            'tax_code'  => $meta['code'],
        );
    }

    /**
     * The parts of a line that are taxed in different ways. Products taxed the same way are one part.
     *
     * @param object $item The line.
     * @return array<int, array{share: float, label: string, ships: bool, taxed_as: array<string, mixed>}> Shares add up to 1. Empty for a line that is taxed as its product.
     */
    private function split_of( $item ): array {
        /**
         * `vulocart_tax_item_split` - the products a line stands for, when each is taxed its own way (vulocart-pro's
         * Bundles). The line's price is divided over them by `share`.
         *
         * @param array<int, array{product_id: int, share: float, label: string, ships: bool}> $split Empty: the line is taxed as its own product.
         * @param object                                                                       $item  The line: `product_id`, `quantity`, `unit_price`, `meta`.
         */
        $split  = (array) apply_filters( 'vulocart_tax_item_split', array(), $item );
        $total  = array_sum( array_map( static fn( $part ) => max( 0.0, (float) $part['share'] ), $split ) );
        $groups = array();

        foreach ( $total > 0 ? $split : array() as $part ) {
            $taxed_as = $this->taxed_as( (int) $part['product_id'] );
            $key      = (string) wp_json_encode( array( $taxed_as, ! empty( $part['ships'] ) ) );

            $groups[ $key ]['share']    = ( $groups[ $key ]['share'] ?? 0.0 ) + max( 0.0, (float) $part['share'] ) / $total;
            $groups[ $key ]['label']    = ( isset( $groups[ $key ]['label'] ) ? $groups[ $key ]['label'] . ', ' : '' ) . (string) $part['label'];
            $groups[ $key ]['ships']    = ! empty( $part['ships'] );
            $groups[ $key ]['taxed_as'] = $taxed_as;
        }

        return array_values( $groups );
    }

    /**
     * A line as the amounts tax is worked out on: itself, or one per part. They add up to the line's amount.
     *
     * @param array<string, mixed>             $line     The line.
     * @param array<int, array<string, mixed>> $split    See split_of().
     * @param string|null                      $currency Currency.
     * @return array<int, array<string, mixed>>
     */
    private function pieces( array $line, array $split, $currency ): array {
        $pieces = array();
        $left   = (float) $line['amount'];

        foreach ( $split as $at => $part ) {
            $amount   = count( $split ) - 1 === $at ? $left : \VuloCart\Currency::round( (float) $line['amount'] * $part['share'], $currency );
            $left     = round( $left - $amount, 4 );
            $pieces[] = array( 'amount' => $amount ) + $part['taxed_as'] + $line;
        }

        return $pieces ? $pieces : array( $line );
    }

    /**
     * Puts the results of a line's parts together again, so there is one per line. A line with several parts keeps them
     * as `split`, each with its `share` of the price, `label` and `ships`.
     *
     * @param array<int, array<string, mixed>>             $results One per amount that was taxed.
     * @param array<int, int>                              $counts  How many of them each line has.
     * @param array<int, array<int, array<string, mixed>>> $splits  See split_of(), by line.
     * @return array<int, array<string, mixed>>
     */
    private function join( array $results, array $counts, array $splits ): array {
        // A provider may leave them out.
        if ( ! $results || count( $results ) !== array_sum( $counts ) ) {
            return array_sum( $counts ) === count( $counts ) ? $results : array();
        }

        $lines = array();

        foreach ( $counts as $at => $count ) {
            $own = array_splice( $results, 0, $count );

            if ( 1 === $count ) {
                $lines[] = $own[0];
                continue;
            }

            $rates = array();
            $parts = array();

            foreach ( $own as $index => $part ) {
                foreach ( (array) $part['rates'] as $rate ) {
                    $key           = $rate['name'] . '|' . $rate['rate'];
                    $rates[ $key ] = array( 'amount' => round( ( $rates[ $key ]['amount'] ?? 0.0 ) + (float) $rate['amount'], 4 ) ) + $rate;
                }

                $parts[] = $part + array_intersect_key( $splits[ $at ][ $index ], array_flip( array( 'share', 'label', 'ships' ) ) );
            }

            $lines[] = array(
                'net'   => round( array_sum( array_column( $own, 'net' ) ), 4 ),
                'tax'   => round( array_sum( array_column( $own, 'tax' ) ), 4 ),
                'rates' => array_values( $rates ),
                'split' => $parts,
            );
        }

        return $lines;
    }

    /**
     * The tax of a calculation: a provider's, none for an exempt buyer, or the store's own rates.
     *
     * @param array<string, mixed> $context What is taxed, and where.
     * @return array<string, mixed> See calculate_cart(); `items` has one entry per entry of the context's.
     */
    private function work_out( array $context ): array {
        $inclusive     = (bool) $context['inclusive'];
        $destination   = $context['destination'];
        $shipping_cost = (float) $context['shipping_cost'];

        /**
         * Lets a tax provider (vulocart-pro's Stripe Tax) supply the whole result. Return null to use the built-in rates.
         *
         * @param array|null $result  Same shape `calculate_cart()` returns, or null.
         * @param array      $context Items (with tax class), shipping cost, destination, addresses, `extra`.
         */
        $provided = apply_filters( 'vulocart_tax_calculation', null, $context );

        if ( is_array( $provided ) && isset( $provided['amount'] ) ) {
            return $provided + array(
                'included'  => 0.0,
                'inclusive' => $inclusive,
                'lines'     => array(),
                'source'    => 'provider',
                'country'   => $destination['country'],
                'state'     => $destination['state'],
                'items'     => array(),
                'shipping'  => null,
            );
        }

        /**
         * Lets a module (a tax-ID / reverse-charge handler) make this order tax-free.
         *
         * @param bool  $exempt  Whether the buyer is exempt.
         * @param array $context Same context as `vulocart_tax_calculation`.
         */
        if ( apply_filters( 'vulocart_tax_exempt', false, $context ) ) {
            $parts = array( array(), null );

            foreach ( $context['items'] as $line ) {
                $parts[0][] = $this->part( array(), (float) $line['amount'], $inclusive );
            }

            if ( $shipping_cost > 0 ) {
                $parts[1] = $this->part( array(), $shipping_cost, $inclusive );
            }

            return $this->result( array(), $context, 'exempt', $parts );
        }

        return $this->from_rates( $context );
    }

    /**
     * The built-in calculation: rates (or the flat fallback) applied per line and to shipping.
     *
     * @param array<string, mixed> $context Calculation context.
     * @return array
     */
    private function from_rates( array $context ): array {
        $settings  = Utill::settings();
        $inclusive = (bool) $context['inclusive'];
        $has_rates = $this->rates->count() > 0;
        // Shipping is only taxed once real rates exist, so a store on the old flat rate keeps its old totals.
        $tax_ship = $has_rates && ! empty( $settings['tax_shipping'] );
        $amounts  = array(); // "name|rate" => tax amount.
        $labels   = array();
        $parts    = array( array(), null );

        foreach ( $context['items'] as $line ) {
            if ( ! $line['taxable'] || $line['amount'] <= 0 ) {
                $parts[0][] = $this->part( array(), (float) $line['amount'], $inclusive );
                continue;
            }

            $matched = $has_rates ? $this->match( (string) $line['tax_class'], $context['destination'], false ) : $this->flat_rate();

            $this->accumulate( $amounts, $labels, $matched, (float) $line['amount'], $inclusive );
            $parts[0][] = $this->part( $matched, (float) $line['amount'], $inclusive );
        }

        if ( $context['shipping_cost'] > 0 ) {
            $matched = $tax_ship ? $this->match( 'standard', $context['destination'], true ) : array();

            $this->accumulate( $amounts, $labels, $matched, (float) $context['shipping_cost'], $inclusive );
            $parts[1] = $this->part( $matched, (float) $context['shipping_cost'], $inclusive );
        }

        $lines = array();

        foreach ( $amounts as $key => $amount ) {
            $lines[] = array(
                'name'   => $labels[ $key ]['name'],
                'rate'   => $labels[ $key ]['rate'],
                'amount' => \VuloCart\Currency::round( $amount, $context['currency'] ),
            );
        }

        return $this->result( $lines, $context, $has_rates ? 'rates' : 'flat', $parts );
    }

    /**
     * The flat fallback as a one-rate match.
     *
     * @return array<int, array{name: string, rate: float}>
     */
    private function flat_rate(): array {
        $rate = $this->get_rate_percent();

        return $rate > 0 ? array(
			array(
				'name' => __( 'Tax', 'vulocart' ),
				'rate' => $rate,
			),
		) : array();
    }

    /**
     * Adds one amount's tax, for each matched rate, to the running totals.
     *
     * @param array             $amounts   Running tax per rate.
     * @param array             $labels    Name and rate per key.
     * @param array<int, array> $matched   Matched rates.
     * @param float             $amount    The line (or shipping) amount.
     * @param bool              $inclusive Whether the amount already includes tax.
     * @return void
     */
    private function accumulate( array &$amounts, array &$labels, array $matched, float $amount, bool $inclusive ): void {
        $total_rate = array_sum( array_column( $matched, 'rate' ) );

        foreach ( $matched as $rate ) {
            $key = $rate['name'] . '|' . $rate['rate'];

            // Inclusive: the share of the price that is tax, split across the matched rates by their size.
            $tax = $inclusive
                ? ( $total_rate > 0 ? ( $amount - $amount / ( 1 + $total_rate / 100 ) ) * ( $rate['rate'] / $total_rate ) : 0.0 )
                : $amount * $rate['rate'] / 100;

            $amounts[ $key ] = ( $amounts[ $key ] ?? 0.0 ) + $tax;
            $labels[ $key ]  = array(
                'name' => $rate['name'],
                'rate' => (float) $rate['rate'],
            );
        }
    }

    /**
     * What one amount is made of: its net and each tax on it. Not rounded to cents, so the parts add up to what was charged.
     *
     * @param array<int, array{name: string, rate: float}> $matched   Matched rates.
     * @param float                                        $amount    The line (or shipping) amount.
     * @param bool                                         $inclusive Whether the amount already includes tax.
     * @return array{net: float, tax: float, rates: array<int, array{name: string, rate: float, amount: float}>}
     */
    private function part( array $matched, float $amount, bool $inclusive ): array {
        $amounts = array();
        $labels  = array();
        $rates   = array();

        $this->accumulate( $amounts, $labels, $matched, $amount, $inclusive );

        foreach ( $amounts as $key => $tax ) {
            $rates[] = $labels[ $key ] + array( 'amount' => round( $tax, 4 ) );
        }

        $tax = array_sum( $amounts );

        return array(
            'net'   => round( $inclusive ? $amount - $tax : $amount, 4 ),
            'tax'   => round( $tax, 4 ),
            'rates' => $rates,
        );
    }

    /**
     * Rates that apply to a class at a destination: per priority, the most specific match; all priorities stack.
     *
     * @param string                $tax_class   Class slug.
     * @param array<string, string> $destination Country, state, postcode.
     * @param bool                  $for_shipping Only rates marked for shipping.
     * @return array<int, array{name: string, rate: float}>
     */
    public function match( string $tax_class, array $destination, bool $for_shipping ): array {
        $class   = isset( $this->rates->classes()[ $tax_class ] ) ? $tax_class : 'standard';
        $by_prio = array();

        foreach ( $this->rates->all( $class ) as $rate ) {
            if ( $for_shipping && ! $rate['shipping'] ) {
                continue;
            }

            if ( '' !== $rate['country'] && $rate['country'] !== $destination['country'] ) {
                continue;
            }

            if ( '' !== $rate['state'] && $rate['state'] !== $destination['state'] ) {
                continue;
            }

            if ( '' !== $rate['postcode'] && ! $this->postcode_matches( $rate['postcode'], $destination['postcode'] ) ) {
                continue;
            }

            $specificity = ( '' !== $rate['country'] ? 1 : 0 ) + ( '' !== $rate['state'] ? 2 : 0 ) + ( '' !== $rate['postcode'] ? 4 : 0 );

            if ( ! isset( $by_prio[ $rate['priority'] ] ) || $specificity > $by_prio[ $rate['priority'] ]['specificity'] ) {
                $by_prio[ $rate['priority'] ] = array(
                    'specificity' => $specificity,
                    'name'        => '' !== $rate['name'] ? $rate['name'] : __( 'Tax', 'vulocart' ),
                    'rate'        => (float) $rate['rate'],
                );
            }
        }

        ksort( $by_prio );

        return array_values(
            array_map(
                static fn( $m ) => array(
					'name' => $m['name'],
					'rate' => $m['rate'],
                ),
                $by_prio
            )
        );
    }

    /**
     * Whether a postcode matches a rate's postcode field: a comma- or semicolon-separated list of exact codes,
     * wildcards (`SW1*`) and numeric ranges (`2000...3000`).
     *
     * @param string $pattern  The rate's postcode field.
     * @param string $postcode The destination postcode.
     * @return bool
     */
    public function postcode_matches( string $pattern, string $postcode ): bool {
        $postcode = strtoupper( str_replace( ' ', '', $postcode ) );

        if ( '' === $postcode ) {
            return false;
        }

        foreach ( preg_split( '/[,;]/', strtoupper( $pattern ) ) as $part ) {
            $part = str_replace( ' ', '', $part );

            if ( '' === $part ) {
                continue;
            }

            if ( false !== strpos( $part, '...' ) ) {
                list( $from, $to ) = array_pad( explode( '...', $part, 2 ), 2, '' );

                if ( is_numeric( $from ) && is_numeric( $to ) && is_numeric( $postcode ) && (float) $postcode >= (float) $from && (float) $postcode <= (float) $to ) {
                    return true;
                }

                continue;
            }

            if ( false !== strpos( $part, '*' ) ) {
                $regex = '/^' . str_replace( '\*', '.*', preg_quote( $part, '/' ) ) . '$/';

                if ( preg_match( $regex, $postcode ) ) {
                    return true;
                }

                continue;
            }

            if ( $part === $postcode ) {
                return true;
            }
        }

        return false;
    }

    /**
     * A product's tax status and class.
     *
     * @param int $product_id Product id.
     * @return array{status: string, class: string, code: string}
     */
    private function product_tax_meta( int $product_id ): array {
        $product = function_exists( 'VuloCart' ) && isset( VuloCart()->product_service ) ? VuloCart()->product_service->get_product( $product_id ) : null;
        $meta    = $product && is_array( $product->meta ) ? $product->meta : array();

        return array(
            'status' => isset( $meta['tax_status'] ) && 'none' === $meta['tax_status'] ? 'none' : 'taxable',
            'class'  => isset( $meta['tax_class'] ) && '' !== $meta['tax_class'] ? (string) $meta['tax_class'] : 'standard',
            'code'   => isset( $meta['tax_code'] ) ? (string) $meta['tax_code'] : '',
        );
    }

    /**
     * The result shape: what is added to the total, what is already included, and the per-tax lines.
     *
     * @param array<int, array{name: string, rate: float, amount: float}> $lines   Tax lines.
     * @param array<string, mixed>                                        $context Calculation context.
     * @param string                                                      $source  Where the numbers came from.
     * @param array{0: array, 1: array|null}                              $parts   What each cart line and the shipping are made of, see part().
     * @return array<string, mixed> See calculate_cart().
     */
    private function result( array $lines, array $context, string $source, array $parts ): array {
        $inclusive = (bool) $context['inclusive'];
        // The lines are already rounded to the currency's decimals; this only clears float noise from the sum.
        $sum = round( array_sum( array_column( $lines, 'amount' ) ), 4 );

        return array(
            'amount'    => $inclusive ? 0.0 : $sum,
            'included'  => $inclusive ? $sum : 0.0,
            'inclusive' => $inclusive,
            'lines'     => $lines,
            'source'    => $source,
            'country'   => $context['destination']['country'],
            'state'     => $context['destination']['state'],
            'items'     => $parts[0],
            'shipping'  => $parts[1],
        );
    }
}
