<?php
/**
 * Checkout class file.
 *
 * @package VuloCart
 */

namespace VuloCart\ProductVariants;

use VuloCart\Application\ProductStock;
use VuloCart\Currency;
use VuloCart\Domain\Product\Product;
use VuloCart\Order\Domain\PaymentStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Selling a Variable product: the shopper's chosen variant decides the price, the stock that is checked and taken,
 * and what the cart, checkout and order show ("Colour: Black, Size: M").
 *
 * - Add to cart: a Variable product needs `item_data.variant_id`, a variant of that product with a price and stock.
 *   One cart line per variant, priced at the variant's price (pricing rules still apply).
 * - Quantity changes and checkout re-check stock, counting every line of the same variant.
 * - A paid order takes the sold units off variant stock, once (`Util::record_sale()`).
 *
 * @class       Checkout class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Checkout {

    /**
     * Owns the variant tables.
     *
     * @var Util
     */
    private $util;

    /**
     * Checkout constructor.
     *
     * @param Util $util Owns the variant tables.
     */
    public function __construct( Util $util ) {
        $this->util = $util;

        add_filter( 'vulocart_add_to_cart_validation', array( $this, 'validate_add' ), 10, 6 );
        add_filter( 'vulocart_cart_item_meta', array( $this, 'add_line_meta' ), 10, 5 );
        add_filter( 'vulocart_cart_item_unit_price', array( $this, 'variant_price' ), 10, 4 );
        add_filter( 'vulocart_cart_line_in_currency', array( $this, 'change_currency' ), 10, 5 );
        add_filter( 'vulocart_cart_item_quantity_validation', array( $this, 'validate_quantity' ), 10, 4 );
        add_filter( 'vulocart_validate_cart_for_order', array( $this, 'validate_cart' ), 10, 2 );
        add_filter( 'vulocart_variant_stock_problem', array( $this, 'units_problem' ), 10, 2 );
        add_action( 'vulocart_order_created', array( $this, 'take_stock' ) );
        add_action( 'vulocart_order_payment_status_changed', array( $this, 'take_stock' ) );
    }

    /**
     * Whether a product is sold by variant.
     *
     * @param Product $product The product.
     * @return bool
     */
    public static function is_variable( $product ): bool {
        return $product && 'physical' === $product->type && is_array( $product->meta ) && 'variable' === ( $product->meta['subtype'] ?? '' );
    }

    /**
     * The variant a request asks for, if it belongs to the product.
     *
     * @param Product $product   The product.
     * @param array   $item_data Shopper choices.
     * @return array<string, mixed>|null
     */
    private function chosen_variant( $product, $item_data ): ?array {
        $id  = is_array( $item_data ) && isset( $item_data['variant_id'] ) ? absint( $item_data['variant_id'] ) : 0;
        $row = $id ? $this->util->find( $id ) : null;

        return $row && (int) $row['product_id'] === (int) $product->id ? $row : null;
    }

    /**
     * Why a variant cannot be sold in this quantity, or null.
     *
     * @param array<string, mixed> $variant  A variant row.
     * @param int                  $quantity Units wanted in total.
     * @return \WP_Error|null
     */
    private function stock_problem( array $variant, int $quantity ) {
        $variant = Util::for_sale( $variant );

        if ( null === $variant['price'] || empty( $variant['enabled'] ) ) {
            return new \WP_Error( 'vulocart_variant_unavailable', __( 'That option is not available.', 'vulocart' ) );
        }

        if ( 'out_of_stock' === $variant['stock_status'] || ( null !== $variant['stock_quantity'] && (int) $variant['stock_quantity'] <= 0 ) ) {
            return new \WP_Error( 'vulocart_variant_sold_out', __( 'That option is sold out.', 'vulocart' ) );
        }

        if ( null !== $variant['stock_quantity'] && $quantity > (int) $variant['stock_quantity'] ) {
            return new \WP_Error(
                'vulocart_variant_stock',
                /* translators: %d: units left. */
                sprintf( _n( 'Only %d of that option is left.', 'Only %d of that option are left.', (int) $variant['stock_quantity'], 'vulocart' ), (int) $variant['stock_quantity'] )
            );
        }

        return null;
    }

    /**
     * Units of a variant already in a cart, optionally leaving one line out.
     *
     * @param string $token      Cart token.
     * @param int    $variant_id Variant id.
     * @param int    $skip_item  Cart line id to leave out.
     * @return int
     */
    private function in_cart( $token, int $variant_id, int $skip_item = 0 ): int {
        $cart  = VuloCart()->cart_service->find_cart( $token );
        $units = 0;

        foreach ( $cart ? $cart->items : array() as $item ) {
            if ( (int) $item->id === $skip_item ) {
                continue;
            }

            foreach ( ProductStock::cart_item_lines( $item ) as $line ) {
                $units += $line['variant_id'] === $variant_id ? $line['quantity'] : 0;
            }
        }

        return $units;
    }

    /**
     * Refuses more units of a variant than are left, wherever they are asked for (a line of its own, a bundle).
     *
     * @param \WP_Error|null  $error    Earlier refusal.
     * @param array<int, int> $variants Variant id => units wanted in total.
     * @return \WP_Error|null
     */
    public function units_problem( $error, $variants ) {
        foreach ( is_wp_error( $error ) ? array() : (array) $variants as $variant_id => $quantity ) {
            $variant = $this->util->find( (int) $variant_id );
            $problem = $variant ? $this->stock_problem( $variant, (int) $quantity ) : new \WP_Error( 'vulocart_variant_unavailable', __( 'An option in your cart is no longer available. Remove it to continue.', 'vulocart' ) );

            if ( $problem ) {
                return $problem;
            }
        }

        return $error;
    }

    /**
     * A Variable product is bought one variant at a time.
     *
     * @param \WP_Error|null       $error     Earlier refusal.
     * @param Product              $product   The product.
     * @param array<string, mixed> $price     Unused.
     * @param int                  $quantity  Units.
     * @param array                $item_data Shopper choices.
     * @param string               $token     Cart token.
     * @return \WP_Error|null
     */
    public function validate_add( $error, $product, $price, $quantity, $item_data, $token ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
        if ( is_wp_error( $error ) || ! self::is_variable( $product ) ) {
            return $error;
        }

        $variant = $this->chosen_variant( $product, $item_data );

        if ( ! $variant ) {
            return new \WP_Error( 'vulocart_variant_required', __( 'Choose an option first.', 'vulocart' ) );
        }

        $problem = $this->stock_problem( $variant, (int) $quantity + $this->in_cart( $token, (int) $variant['id'] ) );

        return $problem ? $problem : $error;
    }

    /**
     * One cart line per variant, labelled with its options.
     *
     * @param array<string, mixed> $extra     Meta so far.
     * @param Product              $product   The product.
     * @param array<string, mixed> $price     Unused.
     * @param int                  $quantity  Unused.
     * @param array                $item_data Shopper choices.
     * @return array<string, mixed>
     */
    public function add_line_meta( $extra, $product, $price, $quantity, $item_data ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassAfterLastUsed
        if ( ! self::is_variable( $product ) ) {
            return $extra;
        }

        $variant = $this->chosen_variant( $product, $item_data );

        if ( ! $variant ) {
            return $extra;
        }

        $details = isset( $extra['details'] ) && is_array( $extra['details'] ) ? $extra['details'] : array();

        $options = (array) json_decode( (string) $variant['attribute_values'], true );

        foreach ( $options as $name => $value ) {
            $details[] = array(
				'label' => (string) $name,
				'value' => (string) $value,
			);
        }

        $extra['variant_id'] = (int) $variant['id'];
        // In words, e.g. "Red, XL", for lists without room for the details.
        $extra['variant_options'] = implode( ', ', array_map( 'strval', $options ) );
        $extra['variant_price']   = Util::price_for( $variant, $product );
        $extra['item_key']        = 'variant-' . (int) $variant['id'];
        $extra['details']         = $details;

        if ( $variant['sku'] ) {
            $extra['variant_sku'] = (string) $variant['sku'];
        }

        // Shipping weighs the line by its variant when the variant has its own weight (ShippingService::context_for_cart()).
        if ( null !== $variant['weight'] && '' !== $variant['weight'] ) {
            $extra['variant_weight'] = (float) $variant['weight'];
        }

        return $extra;
    }

    /**
     * Prices a line's variant again when its cart changes to another currency.
     *
     * @param array<string, mixed>      $meta    Line meta.
     * @param Product|null              $product The product, in the new currency.
     * @param array<string, mixed>|null $price   Unused.
     * @param string                    $from    The line's currency so far.
     * @param string                    $to      The new one.
     * @return array<string, mixed>
     */
    public function change_currency( $meta, $product, $price, $from, $to ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
        if ( isset( $meta['variant_price'] ) ) {
            $variant = $product ? $this->util->find( (int) ( $meta['variant_id'] ?? 0 ) ) : null;

            $meta['variant_price'] = $variant && null !== $variant['price'] ? Util::price_for( $variant, $product ) : Currency::convert_price( (float) $meta['variant_price'], $from, $to );
        }

        return $meta;
    }

    /**
     * The line costs the variant's price, after the store's pricing rules.
     *
     * @param float                $unit_price Unit price so far.
     * @param Product              $product    The product.
     * @param array<string, mixed> $price      Unused.
     * @param array<string, mixed> $meta       Line meta.
     * @return float
     */
    public function variant_price( $unit_price, $product, $price, $meta ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
        if ( ! self::is_variable( $product ) || ! isset( $meta['variant_price'] ) ) {
            return $unit_price;
        }

        /** This filter is documented in Cart\Application\CartService::add_item(). */
        return (float) apply_filters( 'vulocart_product_effective_price', (float) $meta['variant_price'], $product );
    }

    /**
     * Raising a variant line's quantity is checked against its stock.
     *
     * @param \WP_Error|null                 $error    Earlier refusal.
     * @param \VuloCart\Cart\Domain\CartItem $item     The line.
     * @param int                            $quantity Requested quantity.
     * @param string                         $token    Cart token.
     * @return \WP_Error|null
     */
    public function validate_quantity( $error, $item, $quantity, $token ) {
        if ( is_wp_error( $error ) || empty( $item->meta['variant_id'] ) ) {
            return $error;
        }

        $variant = $this->util->find( (int) $item->meta['variant_id'] );

        if ( ! $variant ) {
            return new \WP_Error( 'vulocart_variant_unavailable', __( 'That option is no longer available. Remove it from your cart.', 'vulocart' ) );
        }

        $problem = $this->stock_problem( $variant, (int) $quantity + $this->in_cart( $token, (int) $variant['id'], (int) $item->id ) );

        return $problem ? $problem : $error;
    }

    /**
     * Before payment and before the order: every variant line still exists and has the stock.
     *
     * @param \WP_Error|null             $error Earlier refusal.
     * @param \VuloCart\Cart\Domain\Cart $cart  The cart.
     * @return \WP_Error|null
     */
    public function validate_cart( $error, $cart ) {
        if ( is_wp_error( $error ) ) {
            return $error;
        }

        $units = array();

        foreach ( $cart->items as $item ) {
            $product = VuloCart()->product_service->get_product( (int) $item->product_id );

            if ( self::is_variable( $product ) && empty( $item->meta['variant_id'] ) ) {
                /* translators: %s: product name. */
                return new \WP_Error( 'vulocart_variant_required', sprintf( __( 'Choose an option for %s. Remove it from your cart and add it again.', 'vulocart' ), $product->title ) );
            }

            foreach ( ProductStock::cart_item_lines( $item ) as $line ) {
                if ( $line['variant_id'] ) {
                    $units[ $line['variant_id'] ] = ( $units[ $line['variant_id'] ] ?? 0 ) + $line['quantity'];
                }
            }
        }

        return $this->units_problem( $error, $units );
    }

    /**
     * Once an order is paid, its variant units come off stock (once per order).
     *
     * @param array{order: \VuloCart\Order\Domain\Order} $payload Event payload.
     * @return void
     */
    public function take_stock( $payload ) {
        $order = $payload['order'] ?? null;

        if ( ! $order || ! $order->id || PaymentStatus::PAID !== $order->payment_status ) {
            return;
        }

        $sold = array();

        foreach ( (array) $order->items as $item ) {
            foreach ( VuloCart()->order_service->stock_lines( $item, $order ) as $line ) {
                if ( $line['variant_id'] ) {
                    $sold[ $line['variant_id'] ] = ( $sold[ $line['variant_id'] ] ?? 0 ) + $line['quantity'];
                }
            }
        }

        if ( $sold ) {
            $this->util->record_sale( (int) $order->id, $sold );
        }
    }
}
