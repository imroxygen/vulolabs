<?php
/**
 * ShippingService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Shipping\Application;

use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * The shipping methods a cart can use, and what each costs.
 *
 * - **Zone rates**: when the address falls in a shipping zone (Settings → Shipping & Tax → Zones) that has a rate for
 *   the cart's weight, those rates are offered.
 * - **Flat rate**: everywhere else (and before the address is known), the Shipping tab's flat rate; 0 shows as
 *   "Free shipping". So checkout always has at least one method.
 * - **Local pickup**: when switched on, offered next to those (`pickup_method()`).
 *
 * `vulocart_shipping_methods` can add more (vulocart-pro's carriers add live quotes). The cost is always worked out
 * again on the server when the order is placed, from the method id and the same context (`context_for_cart()`).
 *
 * @class       ShippingService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ShippingService {

    /**
     * The local pickup method's id.
     */
    const PICKUP = 'local_pickup';

    /**
     * Zones and rates.
     *
     * @var ZoneRepository
     */
    private $zones;

    /**
     * ShippingService constructor.
     *
     * @param ZoneRepository|null $zones Zones and rates.
     */
    public function __construct( ?ZoneRepository $zones = null ) {
        $this->zones = $zones ? $zones : new ZoneRepository();
    }

    /**
     * The zones and rates store.
     *
     * @return ZoneRepository
     */
    public function zones(): ZoneRepository {
        return $this->zones;
    }

    /**
     * Every shipping method currently offered, with its cost.
     *
     * @param array{shipping_address?: array<string, mixed>|null, cart_weight?: float, cart_subtotal?: float, currency?: string} $context Where it goes, its weight and subtotal, and the currency the subtotal is in and the costs are wanted in; each optional.
     * @return array<int, array{id: string, label: string, cost: float}>
     */
    public function get_available_methods( array $context = array() ): array {
        $currency = $context['currency'] ?? \VuloCart\Currency::scope();

        // Rates and their limits are in the store's currency.
        if ( isset( $context['cart_subtotal'] ) ) {
            $context['cart_subtotal'] = \VuloCart\Currency::convert( (float) $context['cart_subtotal'], $currency, null );
        }

        $methods = $this->zone_methods( $context );

        if ( ! $methods ) {
            $settings = Utill::settings();
            $flat     = (float) $settings['flat_rate_shipping_cost'];
            $methods  = array(
                $flat <= 0
                    ? array(
                        'id'    => 'free',
                        'label' => __( 'Free shipping', 'vulocart' ),
                        'cost'  => 0.0,
                    )
                    : array(
                        'id'    => 'flat_rate',
                        'label' => __( 'Flat rate', 'vulocart' ),
                        'cost'  => $flat,
                    ),
            );
        }

        $pickup = self::pickup_method();

        if ( $pickup ) {
            $methods[] = $pickup;
        }

        /**
         * Filters the shipping methods offered for a cart (vulocart-pro's carriers add live quotes here).
         *
         * @param array<int, array{id: string, label: string, cost: float}> $methods Methods so far.
         * @param array<string, mixed>                                      $context Where it goes, its weight and subtotal. Costs and the subtotal are in the store's currency.
         */
        $methods = (array) apply_filters( 'vulocart_shipping_methods', $methods, $context );

        foreach ( $methods as $index => $method ) {
            $methods[ $index ]['cost'] = \VuloCart\Currency::convert( (float) $method['cost'], null, $currency );
        }

        return $methods;
    }

    /**
     * Local pickup (Settings → Shipping & Tax → Shipping), offered wherever the order would go, or null while it is
     * off. `details` says where and when to collect; tax on a pickup order is worked out for the store's address.
     *
     * @return array{id: string, label: string, cost: float, details: string}|null
     */
    public static function pickup_method(): ?array {
        $settings = Utill::settings();

        if ( empty( $settings['local_pickup_enabled'] ) ) {
            return null;
        }

        $label = trim( (string) $settings['local_pickup_label'] );

        return array(
            'id'      => self::PICKUP,
            'label'   => '' !== $label ? $label : __( 'Local pickup', 'vulocart' ),
            'cost'    => max( 0.0, (float) $settings['local_pickup_cost'] ),
            'details' => (string) $settings['local_pickup_details'],
        );
    }

    /**
     * The rates of the zone an address falls in that fit the cart's weight. Empty when the address is unknown, in no
     * zone, or no rate of its zone covers the weight.
     *
     * @param array<string, mixed> $context See get_available_methods().
     * @return array<int, array{id: string, label: string, cost: float}>
     */
    private function zone_methods( array $context ): array {
        $address = isset( $context['shipping_address'] ) && is_array( $context['shipping_address'] ) ? $context['shipping_address'] : null;

        if ( ! $address || empty( $address['country'] ) ) {
            return array();
        }

        $zone = $this->zones->zone_for( (string) $address['country'], isset( $address['state'] ) ? (string) $address['state'] : null );

        if ( ! $zone ) {
            return array();
        }

        $weight   = isset( $context['cart_weight'] ) ? (float) $context['cart_weight'] : 0.0;
        $subtotal = isset( $context['cart_subtotal'] ) ? (float) $context['cart_subtotal'] : 0.0;
        $methods  = array();

        foreach ( $this->zones->list_rates( (int) $zone['id'] ) as $rate ) {
            if ( $weight < $rate['min_weight'] || ( null !== $rate['max_weight'] && $weight > $rate['max_weight'] ) ) {
                continue;
            }

            $free = null !== $rate['free_shipping_threshold'] && $subtotal >= $rate['free_shipping_threshold'];

            $methods[] = array(
                'id'    => 'zone-rate-' . $rate['id'],
                'label' => $rate['label'],
                'cost'  => $free ? 0.0 : \VuloCart\Currency::round( $rate['base_cost'] + max( 0.0, $weight - $rate['min_weight'] ) * $rate['cost_per_weight_unit'] ),
            );
        }

        return $methods;
    }

    /**
     * What a cart's shipping is priced from: where it goes, its weight (each line's variant weight or product
     * `meta.weight`, times the quantity) and its subtotal. The order, the Review step and the payment intent all build it here, so a zone or
     * weight rate costs the same in all three.
     *
     * @param \VuloCart\Cart\Cart       $cart             The cart.
     * @param array<string, mixed>|null $shipping_address Where it goes, if known.
     * @param float                     $cart_subtotal    The cart's subtotal.
     * @return array{shipping_address?: array<string, mixed>, cart_weight: float, cart_subtotal: float, currency: string}
     */
    public function context_for_cart( $cart, $shipping_address, float $cart_subtotal ): array {
        $context = array(
            'cart_subtotal' => $cart_subtotal,
            'currency'      => \VuloCart\Currency::code( $cart->currency ),
        );

        if ( is_array( $shipping_address ) && ! empty( $shipping_address['country'] ) ) {
            $context['shipping_address'] = $shipping_address;
        }

        $weight = 0.0;

        foreach ( $cart->items as $item ) {
            // A variant with its own weight (Product Variants) counts that; otherwise the product's weight.
            if ( is_array( $item->meta ) && isset( $item->meta['variant_weight'] ) ) {
                $weight += (float) $item->meta['variant_weight'] * (int) $item->quantity;
                continue;
            }

            $product = VuloCart()->product_service->get_product( $item->product_id );

            if ( $product && ! empty( $product->meta['weight'] ) ) {
                $weight += (float) $product->meta['weight'] * (int) $item->quantity;
            }
        }

        $context['cart_weight'] = $weight;

        return $context;
    }

    /**
     * Why an order cannot go out with this shipping choice, or null. An order placed without a method is only accepted
     * when free shipping is on offer; one naming a method that is not offered for its address and weight is refused,
     * so shipping cannot be skipped by leaving the method out or making one up.
     *
     * @param string|null          $method_id Chosen method id.
     * @param array<string, mixed> $context   See context_for_cart().
     * @return string|null Shopper-facing reason.
     */
    public function selection_problem( $method_id, array $context ): ?string {
        $methods = $this->get_available_methods( $context );

        if ( ! $methods ) {
            return __( 'No shipping method is available for this address.', 'vulocart' );
        }

        foreach ( $methods as $method ) {
            if ( $method_id ? $method['id'] === $method_id : (float) $method['cost'] <= 0.0 ) {
                return null;
            }
        }

        return $method_id
            ? __( 'That shipping method is not available for this address. Choose another one.', 'vulocart' )
            : __( 'Choose a shipping method.', 'vulocart' );
    }

    /**
     * What a shopper read when they chose a method, to keep with their order: its id says nothing to people.
     *
     * @param string               $method_id A `get_available_methods()` id.
     * @param array<string, mixed> $context   See context_for_cart().
     * @return string Empty when it is not offered.
     */
    public function method_label( string $method_id, array $context = array() ): string {
        return (string) ( array_column( $this->get_available_methods( $context ), 'label', 'id' )[ $method_id ] ?? '' );
    }

    /**
     * Resolves a chosen method id to its cost - 0.0 for an unrecognized
     * id. Only the Review preview can meet one: the order and the payment
     * intent check the choice with selection_problem() first.
     *
     * @param string               $method_id A `get_available_methods()` id.
     * @param array<string, mixed> $context   Optional zone/weight-based rate inputs, passed through to `get_available_methods()`.
     * @return float
     */
    public function calculate_cost( string $method_id, array $context = array() ): float {
        foreach ( $this->get_available_methods( $context ) as $method ) {
            if ( $method['id'] === $method_id ) {
                return $method['cost'];
            }
        }

        return 0.0;
    }
}
