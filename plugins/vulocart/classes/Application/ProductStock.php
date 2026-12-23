<?php
/**
 * ProductStock class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Application;

use VuloCart\RestAPI\Controllers\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Stock of products that are not sold by variant: what a shopper may still buy, and taking sold units off.
 *
 * - Add to cart, quantity changes, payment and checkout refuse more units than are left, counting every cart line of
 *   the product. "Available on backorder", and a tracked product with no quantity entered, have no limit.
 * - A paid order takes its units off stock once, whether it was paid when placed or later (cash on delivery, a bank
 *   transfer, a webhook). Nothing is held before payment, and a refund does not put units back.
 *
 * Variants keep their own stock (ProductVariants\Checkout). A module that keeps stock elsewhere (vulocart-pro's
 * Inventory, per warehouse) answers `vulocart_take_product_stock`.
 *
 * @class       ProductStock class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ProductStock {

    /**
     * Registers the cart checks and the order listeners.
     */
    public function __construct() {
        add_filter( 'vulocart_add_to_cart_validation', array( $this, 'validate_add' ), 10, 6 );
        add_filter( 'vulocart_cart_item_quantity_validation', array( $this, 'validate_quantity' ), 10, 4 );
        add_filter( 'vulocart_validate_cart_for_order', array( $this, 'validate_cart' ), 10, 2 );
        add_action( 'vulocart_order_created', array( $this, 'take_stock' ) );
        add_action( 'vulocart_order_payment_status_changed', array( $this, 'take_stock' ) );
    }

    /**
     * Whether a product's own stock is counted. A Variable product's is not: its variants have their own.
     *
     * @param \VuloCart\Domain\Product\Product|null $product The product.
     * @return bool
     */
    public static function is_tracked( $product ): bool {
        if ( ! $product || ! is_array( $product->meta ) || empty( $product->meta['stock_management'] ) ) {
            return false;
        }

        if ( ! in_array( $product->type, Inventory::STOCK_TRACKED_TYPES, true ) ) {
            return false;
        }

        return ! ( 'physical' === $product->type && 'variable' === ( $product->meta['subtype'] ?? '' ) );
    }

    /**
     * How many units can still be sold, or null when there is no limit.
     *
     * @param \VuloCart\Domain\Product\Product|null $product The product.
     * @return int|null
     */
    public static function units_left( $product ): ?int {
        if ( ! self::is_tracked( $product ) ) {
            return null;
        }

        $status = $product->meta['stock_status'] ?? 'in_stock';

        if ( 'backorder' === $status ) {
            return null;
        }

        if ( 'out_of_stock' === $status ) {
            return 0;
        }

        $quantity = $product->meta['stock_quantity'] ?? null;

        return is_numeric( $quantity ) ? max( 0, (int) $quantity ) : null;
    }

    /**
     * Whether nothing is left to sell.
     *
     * @param \VuloCart\Domain\Product\Product|null $product The product.
     * @return bool
     */
    public static function is_sold_out( $product ): bool {
        return 0 === self::units_left( $product );
    }

    /**
     * Why a product cannot be sold in this quantity, or null.
     *
     * @param \VuloCart\Domain\Product\Product|null $product  The product.
     * @param int                                   $quantity Units wanted in total.
     * @return \WP_Error|null
     */
    private function problem( $product, int $quantity ) {
        $left = self::units_left( $product );

        if ( null === $left || $quantity <= $left ) {
            return null;
        }

        if ( 0 === $left ) {
            /* translators: %s: product name. */
            return new \WP_Error( 'vulocart_product_sold_out', sprintf( __( '%s is sold out.', 'vulocart' ), $product->title ) );
        }

        return new \WP_Error(
            'vulocart_product_stock',
            /* translators: 1: units left, 2: product name. */
            sprintf( _n( 'Only %1$d of %2$s is left.', 'Only %1$d of %2$s are left.', $left, 'vulocart' ), $left, $product->title )
        );
    }

    /**
     * Units of a product already in a cart, optionally leaving one line out.
     *
     * @param string $token      Cart token.
     * @param int    $product_id Product id.
     * @param int    $skip_item  Cart line id to leave out.
     * @return int
     */
    private function in_cart( $token, int $product_id, int $skip_item = 0 ): int {
        $cart  = VuloCart()->cart_service->find_cart( $token );
        $units = 0;

        foreach ( $cart ? $cart->items : array() as $item ) {
            if ( (int) $item->product_id === $product_id && (int) $item->id !== $skip_item ) {
                $units += (int) $item->quantity;
            }
        }

        return $units;
    }

    /**
     * Refuses adding more than is left.
     *
     * @param \WP_Error|null                   $error     Earlier refusal.
     * @param \VuloCart\Domain\Product\Product $product   The product.
     * @param array<string, mixed>             $price     Unused.
     * @param int                              $quantity  Units being added.
     * @param array                            $item_data Unused.
     * @param string                           $token     Cart token.
     * @return \WP_Error|null
     */
    public function validate_add( $error, $product, $price, $quantity, $item_data, $token ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
        if ( is_wp_error( $error ) || ! self::is_tracked( $product ) ) {
            return $error;
        }

        return $this->problem( $product, (int) $quantity + $this->in_cart( $token, (int) $product->id ) );
    }

    /**
     * Refuses raising a line above what is left. Lowering it is always allowed, so a shopper can correct a cart whose
     * stock has since been sold.
     *
     * @param \WP_Error|null                 $error    Earlier refusal.
     * @param \VuloCart\Cart\Domain\CartItem $item     The line, at its old quantity.
     * @param int                            $quantity Requested quantity.
     * @param string                         $token    Cart token.
     * @return \WP_Error|null
     */
    public function validate_quantity( $error, $item, $quantity, $token ) {
        if ( is_wp_error( $error ) || (int) $quantity <= (int) $item->quantity ) {
            return $error;
        }

        $product = VuloCart()->product_service->get_product( (int) $item->product_id );

        if ( ! self::is_tracked( $product ) ) {
            return $error;
        }

        return $this->problem( $product, (int) $quantity + $this->in_cart( $token, (int) $item->product_id, (int) $item->id ) );
    }

    /**
     * Before payment and before the order is written: every product still has the units the cart asks for.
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
            $units[ (int) $item->product_id ] = ( $units[ (int) $item->product_id ] ?? 0 ) + (int) $item->quantity;
        }

        foreach ( $units as $product_id => $quantity ) {
            $problem = $this->problem( VuloCart()->product_service->get_product( $product_id ), $quantity );

            if ( $problem ) {
                return $problem;
            }
        }

        return $error;
    }

    /**
     * Once an order is paid, takes its units off stock, once per order.
     *
     * @param array{order: \VuloCart\Order\Domain\Order} $payload Event payload.
     * @return void
     */
    public function take_stock( $payload ): void {
        $order = $payload['order'] ?? null;

        if ( ! $order || ! $order->id || 'paid' !== $order->payment_status ) {
            return;
        }

        // An order copied from another store: the stock counts copied with it already leave these units out.
        if ( ! empty( $order->meta['migrated_from'] ) ) {
            return;
        }

        if ( ! VuloCart()->order_service->claim_stock( (int) $order->id ) ) {
            return;
        }

        foreach ( (array) $order->items as $item ) {
            foreach ( VuloCart()->order_service->stock_lines( $item, $order ) as $line ) {
                /**
                 * `vulocart_take_product_stock` - return true when you took the units from your own stock records, so
                 * VuloCart leaves the product's stock count alone. Runs once per order, when it is paid, for each
                 * product of each line (`OrderService::stock_lines()`), tracked or not.
                 *
                 * @param bool                             $taken      Whether something took them already.
                 * @param int                              $product_id Product id.
                 * @param int                              $quantity   Units sold.
                 * @param \VuloCart\Order\Domain\Order     $order      The order.
                 * @param \VuloCart\Order\Domain\OrderItem $item       The order line.
                 */
                $taken = apply_filters( 'vulocart_take_product_stock', false, $line['product_id'], $line['quantity'], $order, $item );

                if ( ! $taken ) {
                    VuloCart()->product_service->reduce_stock( $line['product_id'], $line['quantity'] );
                }
            }
        }
    }
}
