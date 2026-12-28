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
 *   transfer, a webhook). Nothing is held before payment, and a refund does not put units back:
 *   whoever finds the goods fit to sell again calls `put_back()`.
 *
 * A line can stand for several products (vulocart-pro's bundles): `cart_item_lines()` says which, so a bundle and a loose
 * unit of the same product in one cart share what is left.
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
     * Whether a product's own stock is counted. A Variable product's is not: its variants have their own. Nor is a Made
     * to order product's, which is produced after the sale.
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

        return ! ( 'physical' === $product->type && in_array( $product->meta['subtype'] ?? '', array( 'variable', 'made_to_order' ), true ) );
    }

    /**
     * How many units can still be sold, or null when there is no limit.
     *
     * @param \VuloCart\Domain\Product\Product|null $product The product.
     * @return int|null
     */
    public static function units_left( $product ): ?int {
        if ( ! $product ) {
            return null;
        }

        /**
         * `vulocart_product_units_left` - how many units of a product can still be sold; null for no limit. By default
         * its stock count. vulocart-pro's Pre-orders answers with what is left of the pre-order limit, and keeps back
         * units already promised.
         *
         * @param int|null                         $left    Units on hand, or null.
         * @param \VuloCart\Domain\Product\Product $product The product.
         */
        $left = apply_filters( 'vulocart_product_units_left', self::units_on_hand( $product ), $product );

        return null === $left ? null : max( 0, (int) $left );
    }

    /**
     * How many units the product's own count says there are, or null when nothing limits it.
     *
     * @param \VuloCart\Domain\Product\Product|null $product The product.
     * @return int|null
     */
    public static function units_on_hand( $product ): ?int {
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
     * What a line uses when nothing says otherwise: its own product, and variant if it has one.
     *
     * @param object $item     Cart or order line.
     * @param int    $quantity Units.
     * @return array<int, array{product_id: int, quantity: int, variant_id: int}>
     */
    public static function own_line( $item, int $quantity ): array {
        return array(
            array(
                'product_id' => (int) $item->product_id,
                'quantity'   => $quantity,
                'variant_id' => is_array( $item->meta ) ? (int) ( $item->meta['variant_id'] ?? 0 ) : 0,
            ),
        );
    }

    /**
     * Drops anything from a filtered list of lines that is not a product and a quantity.
     *
     * @param mixed $lines Lines as a filter returned them.
     * @return array<int, array{product_id: int, quantity: int, variant_id: int}>
     */
    public static function clean_lines( $lines ): array {
        $clean = array();

        foreach ( is_array( $lines ) ? $lines : array() as $line ) {
            if ( is_array( $line ) && ! empty( $line['product_id'] ) && isset( $line['quantity'] ) && (int) $line['quantity'] > 0 ) {
                $clean[] = array(
                    'product_id' => (int) $line['product_id'],
                    'quantity'   => (int) $line['quantity'],
                    'variant_id' => (int) ( $line['variant_id'] ?? 0 ),
                );
            }
        }

        return $clean;
    }

    /**
     * The products a cart line uses, the cart's counterpart of `OrderService::stock_lines()`.
     *
     * @param \VuloCart\Cart\Domain\CartItem $item     The line.
     * @param int|null                       $quantity Units, when not the line's own quantity.
     * @return array<int, array{product_id: int, quantity: int, variant_id: int}>
     */
    public static function cart_item_lines( $item, ?int $quantity = null ): array {
        $quantity = null === $quantity ? (int) $item->quantity : $quantity;

        /**
         * `vulocart_cart_item_stock_lines` - which products' stock a cart line uses, and how much of each. Answer the
         * same here as in `vulocart_order_item_stock_lines`.
         *
         * @param array<int, array{product_id: int, quantity: int, variant_id: int}> $lines    Its own product, quantity and variant (0 for none).
         * @param \VuloCart\Cart\Domain\CartItem                                     $item     The line.
         * @param int                                                                $quantity Units of the line.
         */
        return self::clean_lines( apply_filters( 'vulocart_cart_item_stock_lines', self::own_line( $item, $quantity ), $item, $quantity ) );
    }

    /**
     * Why these units cannot be added to a cart, or null. Counts what the cart already holds.
     *
     * @param array<int, array{product_id: int, quantity: int, variant_id: int}> $lines     Units wanted.
     * @param string                                                             $token     Cart token.
     * @param int                                                                $skip_item Cart line id these units replace.
     * @return \WP_Error|null
     */
    public static function lines_problem( array $lines, $token, int $skip_item = 0 ) {
        $products = array();
        $variants = array();

        foreach ( $lines as $line ) {
            $products[ $line['product_id'] ] = ( $products[ $line['product_id'] ] ?? 0 ) + $line['quantity'];

            if ( $line['variant_id'] ) {
                $variants[ $line['variant_id'] ] = ( $variants[ $line['variant_id'] ] ?? 0 ) + $line['quantity'];
            }
        }

        $cart = VuloCart()->cart_service->find_cart( $token );

        foreach ( $cart ? $cart->items : array() as $item ) {
            if ( (int) $item->id === $skip_item ) {
                continue;
            }

            foreach ( self::cart_item_lines( $item ) as $line ) {
                if ( isset( $products[ $line['product_id'] ] ) ) {
                    $products[ $line['product_id'] ] += $line['quantity'];
                }

                if ( isset( $variants[ $line['variant_id'] ] ) ) {
                    $variants[ $line['variant_id'] ] += $line['quantity'];
                }
            }
        }

        foreach ( $products as $product_id => $quantity ) {
            $problem = self::problem( VuloCart()->product_service->get_product( $product_id ), $quantity );

            if ( $problem ) {
                return $problem;
            }
        }

        /**
         * `vulocart_variant_stock_problem` - return a WP_Error when a variant cannot be sold in this quantity. Answered
         * by the Product Variants module, which keeps variant stock.
         *
         * @param \WP_Error|null  $error    Null when nothing refused it yet.
         * @param array<int, int> $variants Variant id => units wanted in total.
         */
        return $variants ? apply_filters( 'vulocart_variant_stock_problem', null, $variants ) : null;
    }

    /**
     * Why a product cannot be sold in this quantity, or null.
     *
     * @param \VuloCart\Domain\Product\Product|null $product  The product.
     * @param int                                   $quantity Units wanted in total.
     * @return \WP_Error|null
     */
    private static function problem( $product, int $quantity ) {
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
        if ( is_wp_error( $error ) || null === self::units_left( $product ) ) {
            return $error;
        }

        return self::lines_problem(
            array(
                array(
                    'product_id' => (int) $product->id,
                    'quantity'   => (int) $quantity,
                    'variant_id' => 0,
                ),
            ),
            $token
        );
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

        return self::lines_problem( self::cart_item_lines( $item, (int) $quantity ), $token, (int) $item->id );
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
            foreach ( self::cart_item_lines( $item ) as $line ) {
                $units[ $line['product_id'] ] = ( $units[ $line['product_id'] ] ?? 0 ) + $line['quantity'];
            }
        }

        foreach ( $units as $product_id => $quantity ) {
            $problem = self::problem( VuloCart()->product_service->get_product( $product_id ), $quantity );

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
                self::take_units( $line['product_id'], $line['quantity'], $order, $item );
            }
        }
    }

    /**
     * Takes sold units of one product off stock. Called for each product of a paid order, and by a module that takes
     * them later than payment (vulocart-pro's Pre-orders, on release). The caller makes sure it happens once.
     *
     * @param int                              $product_id Product id.
     * @param int                              $quantity   Units sold.
     * @param \VuloCart\Order\Domain\Order     $order      The order.
     * @param \VuloCart\Order\Domain\OrderItem $item       The order line.
     * @return void
     */
    public static function take_units( int $product_id, int $quantity, $order, $item ): void {
        /**
         * `vulocart_take_product_stock` - return true when you took the units from your own stock records, so VuloCart
         * leaves the product's stock count alone. Runs once for each product of each line
         * (`OrderService::stock_lines()`), tracked or not.
         *
         * @param bool                             $taken      Whether something took them already.
         * @param int                              $product_id Product id.
         * @param int                              $quantity   Units sold.
         * @param \VuloCart\Order\Domain\Order     $order      The order.
         * @param \VuloCart\Order\Domain\OrderItem $item       The order line.
         */
        $taken = apply_filters( 'vulocart_take_product_stock', false, $product_id, $quantity, $order, $item );

        if ( ! $taken ) {
            VuloCart()->product_service->reduce_stock( $product_id, $quantity );
        }
    }

    /**
     * Puts units of an order line back into stock: the product, its variant, or each product inside a bundle. The caller
     * makes sure it happens once.
     *
     * @param \VuloCart\Order\Domain\Order     $order    The order.
     * @param \VuloCart\Order\Domain\OrderItem $item     The order line.
     * @param int                              $quantity Units of the line that came back.
     * @return bool Whether any stock changed; false when none of it is counted.
     */
    public static function put_back( $order, $item, int $quantity ): bool {
        $changed = false;

        // Not `OrderService::stock_lines()`: that says what payment takes, which is nothing for a pre-order.
        foreach ( self::cart_item_lines( $item, $quantity ) as $line ) {
            /**
             * `vulocart_return_product_stock` - return true when you put the units back into your own stock records, so
             * VuloCart leaves the product's stock count alone. The counterpart of `vulocart_take_product_stock`.
             *
             * @param bool                             $returned   Whether something put them back already.
             * @param int                              $product_id Product id.
             * @param int                              $quantity   Units that came back.
             * @param \VuloCart\Order\Domain\Order     $order      The order.
             * @param \VuloCart\Order\Domain\OrderItem $item       The order line.
             */
            $done = apply_filters( 'vulocart_return_product_stock', false, $line['product_id'], $line['quantity'], $order, $item );
            $done = $done || VuloCart()->product_service->add_stock( $line['product_id'], $line['quantity'] );

            if ( $line['variant_id'] ) {
                /**
                 * `vulocart_return_variant_stock` - puts units back into a variant's stock. Answered by the Product
                 * Variants module, which keeps it.
                 *
                 * @param bool $returned   Whether the variant's stock changed.
                 * @param int  $variant_id Variant id.
                 * @param int  $quantity   Units that came back.
                 */
                $done = apply_filters( 'vulocart_return_variant_stock', false, $line['variant_id'], $line['quantity'] ) || $done;
            }

            $changed = $changed || $done;
        }

        return $changed;
    }
}
