<?php
/**
 * CartService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Cart\Application;

use VuloCart\Application\ProductService;
use VuloCart\Application\PriceCatalog;
use VuloCart\Cart\Domain\Cart;
use VuloCart\Cart\Domain\CartItem;
use VuloCart\Cart\Domain\CartItemRejected;
use VuloCart\Cart\Domain\CartRepositoryInterface;
use VuloCart\Currency;
use VuloCart\Domain\Product\Product;
use VuloCart\Events\EventDispatcher;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Cart module CartService.
 *
 * Where Cart business logic actually lives - Rest calls only this class,
 * mirroring VuloCart\Application\ProductService's role for Products. Depends
 * on the core plugin's ProductService (not the product repository directly)
 * so an added line item's price/currency is snapshotted through the same
 * business rules any other Product consumer goes through.
 *
 * @class       CartService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CartService {

    /**
     * The bound repository implementation.
     *
     * @var CartRepositoryInterface Resolved via VuloCart's ServiceContainer, not `new`d directly.
     */
    private $repository;

    /**
     * Used to validate a product exists and to snapshot its current price.
     *
     * @var ProductService
     */
    private $product_service;

    /**
     * Broadcasts what happened after each mutation.
     *
     * @var EventDispatcher
     */
    private $events;

    /**
     * CartService constructor.
     *
     * @param CartRepositoryInterface $repository    Resolved via VuloCart's ServiceContainer, not `new`d directly.
     * @param ProductService         $product_service  Used to validate a product exists and to snapshot its current price.
     * @param EventDispatcher         $events         Broadcasts what happened; never decides what should happen.
     */
    public function __construct( CartRepositoryInterface $repository, ProductService $product_service, EventDispatcher $events ) {
        $this->repository       = $repository;
        $this->product_service = $product_service;
        $this->events           = $events;
    }

    /**
     * Finds a cart by token without creating one - used for read-only
     * lookups (e.g. GET /cart for a token that was never actually used to
     * add anything) so an anonymous page view doesn't write a row.
     *
     * @param string $token Opaque client-held cart identity.
     * @return Cart|null
     */
    public function find_cart( $token ) {
        return $this->repository->find_by_token( $token );
    }

    /**
     * Finds a cart by token, creating an empty one if none exists yet.
     *
     * @param string $token Opaque client-held cart identity.
     * @return Cart
     */
    public function get_or_create_cart( $token ) {
        $cart = $this->repository->find_by_token( $token );

        if ( $cart ) {
            return $cart;
        }

        // The store's currency (Settings → General) unless the shopper uses another: a cart is charged in its currency.
        $cart = new Cart( null, $token, Currency::of_shopper() );

        return $this->repository->insert( $cart );
    }

    /**
     * Adds a quantity of a product to a cart, or increments an existing
     * line item for the same product. Throws if the product doesn't exist -
     * the caller (Rest) turns that into a 400 WP_Error rather than
     * silently adding a bogus line item.
     *
     * @param string      $token       Opaque client-held cart identity.
     * @param int         $product_id VuloCart\Domain\Product\Product id.
     * @param int         $quantity    Quantity to add (must be >= 1).
     * @param string|null $price_id    Which of the product's prices to buy; null/'' means its default price.
     * @param array       $item_data   Shopper choices for this line (a booking's slot, ...). Free reads none of it;
     *                                 listeners of the filters below validate and store what they own.
     * @return Cart
     * @throws \InvalidArgumentException If no published product with $product_id exists, or $price_id is not one of its
     *                                   prices, or that price cannot be bought (inactive, or its type's plugin is off).
     * @throws CartItemRejected If a `vulocart_add_to_cart_validation` listener refuses the line.
     */
    public function add_item( $token, $product_id, $quantity, $price_id = null, array $item_data = array() ) {
        $cart = $this->repository->find_by_token( $token );

        // Everything below sees the product in the currency of the cart, and what the shopper typed is in it too.
        $before = Currency::set_scope( $cart && $cart->items ? $cart->currency : Currency::of_shopper() );

        try {
            return $this->write_item( $token, $product_id, $quantity, $price_id, $item_data );
        } finally {
            Currency::set_scope( $before );
        }
    }

    /**
     * Adds the line. See add_item().
     *
     * @param string      $token      Cart token.
     * @param int         $product_id Product id.
     * @param int         $quantity   Quantity to add.
     * @param string|null $price_id   Which price.
     * @param array       $item_data  Shopper choices.
     * @return Cart
     * @throws \InvalidArgumentException See add_item().
     * @throws CartItemRejected See add_item().
     */
    private function write_item( $token, $product_id, $quantity, $price_id, array $item_data ) {
        $product = $this->product_service->get_product( $product_id );

        // A draft or archived product answers like one that does not exist, so its name is not given away.
        if ( ! $product || 'published' !== $product->status ) {
            throw new \InvalidArgumentException( 'Unknown product.' );
        }

        $blocked = \VuloCart\RestAPI\Controllers\ProductTypes::purchase_block_reason( $product );

        if ( null !== $blocked ) {
            throw new CartItemRejected( esc_html( $blocked ) );
        }

        $price = $product->find_price( $price_id );

        if ( ! $price || ! PriceCatalog::is_purchasable( $price ) ) {
            throw new \InvalidArgumentException( 'This price is not available.' );
        }

        /**
         * `vulocart_add_to_cart_validation` - return a WP_Error to refuse the line; its message is shown to the
         * shopper. A listener that reserves something here (a booking hold) hands it to its own
         * `vulocart_cart_item_meta` listener, which runs next.
         *
         * @param \WP_Error|null       $error     Null when nothing refused it yet.
         * @param Product              $product   The product being added.
         * @param array<string, mixed> $price     The chosen price entry.
         * @param int                  $quantity  Quantity being added.
         * @param array                $item_data Raw shopper choices from the request.
         * @param string               $token     Cart token.
         */
        $error = apply_filters( 'vulocart_add_to_cart_validation', null, $product, $price, $quantity, $item_data, $token );

        if ( is_wp_error( $error ) ) {
            throw new CartItemRejected( esc_html( $error->get_error_message() ) );
        }

        /**
         * `vulocart_cart_item_meta` - extra, already-sanitized meta for the new line. Setting `item_key` makes the
         * line distinct from other lines of the same product and price (two booking slots stay two lines).
         * `price_label` replaces the price's own label, for an amount that is not that price (a donor's own).
         *
         * @param array<string, mixed> $extra     Meta to merge in.
         * @param Product              $product   The product being added.
         * @param array<string, mixed> $price     The chosen price entry.
         * @param int                  $quantity  Quantity being added.
         * @param array                $item_data Raw shopper choices from the request.
         * @param string               $token     Cart token.
         */
        $extra_meta = (array) apply_filters( 'vulocart_cart_item_meta', array(), $product, $price, $quantity, $item_data, $token );
        $item_key   = isset( $extra_meta['item_key'] ) ? (string) $extra_meta['item_key'] : '';

        $cart     = $this->get_or_create_cart( $token );
        $existing = null;

        // An empty cart takes the currency the shopper uses now.
        if ( ! $cart->items && $cart->currency !== Currency::scope() ) {
            $cart->currency = Currency::scope();
            $this->repository->set_currency( $cart->id, $cart->currency );
        }

        // One line per product, price and item key - the same product at two prices is two lines.
        foreach ( $cart->items as $candidate ) {
            $candidate_price = isset( $candidate->meta['price_id'] ) ? (string) $candidate->meta['price_id'] : '';
            $candidate_key   = isset( $candidate->meta['item_key'] ) ? (string) $candidate->meta['item_key'] : '';

            if ( (int) $candidate->product_id === (int) $product_id && $candidate_price === (string) $price['id'] && $candidate_key === $item_key ) {
                $existing = $candidate;
                break;
            }
        }

        if ( $existing ) {
            $existing->quantity += $quantity;
            $this->repository->update_item( $existing );
        } else {
            $meta = array_merge(
                $extra_meta,
                array(
                    'price_id'       => (string) $price['id'],
                    'price_label'    => (string) ( $extra_meta['price_label'] ?? $price['label'] ),
                    'price_type'     => (string) $price['type'],
                    'interval'       => (string) $price['interval'],
                    'interval_count' => (int) $price['interval_count'],
                    'payments'       => $price['payments'],
                    'trial_days'     => (int) $price['trial_days'],
                )
            );

            $item = new CartItem(
                null,
                $cart->id,
                $product_id,
                $quantity,
                self::unit_price( $product, $price, $meta ),
                $product->currency ? $product->currency : $cart->currency,
                $meta
            );

            $this->repository->insert_item( $item );
        }

        $this->repository->touch( $cart->id );
        $this->events->dispatch( 'cart_updated', array( 'cart_token' => $token ) );

        return $this->repository->find_by_token( $token );
    }

    /**
     * What one unit of a line costs: the chosen price, after pricing rules and what the line's own choices change.
     *
     * @param Product              $product The product, in the cart's currency.
     * @param array<string, mixed> $price   The chosen price entry.
     * @param array<string, mixed> $meta    The line's meta.
     * @return float
     */
    private static function unit_price( Product $product, array $price, array $meta ): float {
        /**
         * `vulocart_product_effective_price` - a product's price before the line's own choices are looked at.
         * vulocart-pro's Pricing Rules lowers it here.
         *
         * @param float   $amount  The chosen price, or its sale price.
         * @param Product $product The product being added to the cart.
         */
        $unit_price = (float) apply_filters( 'vulocart_product_effective_price', Product::price_amount( $price ), $product );

        /**
         * `vulocart_cart_item_unit_price` - the line's final unit price, after pricing rules. Runs after
         * `vulocart_product_effective_price` and, unlike it, sees the chosen price and the line's meta (a
         * booking's length, a subscription's trial and sign-up fee). It must depend on nothing else: a line is priced
         * again when the shopper changes to another currency.
         *
         * @param float                $unit_price Unit price so far.
         * @param Product              $product    The product being added.
         * @param array<string, mixed> $price      The chosen price entry.
         * @param array<string, mixed> $meta       The line's meta.
         */
        return max( 0.0, (float) apply_filters( 'vulocart_cart_item_unit_price', $unit_price, $product, $price, $meta ) );
    }

    /**
     * Brings a cart to the currency its shopper uses now. Called when the cart is read or added to, so the cart and the
     * shop's pages always show the same currency; never while an order is being placed.
     *
     * @param string $token Cart token.
     * @return Cart|null
     */
    public function follow_shopper( $token ) {
        $cart = $this->repository->find_by_token( $token );

        return $cart && Currency::code( $cart->currency ) !== Currency::of_shopper() ? $this->change_currency( $cart, Currency::of_shopper() ) : $cart;
    }

    /**
     * Puts a cart in another currency: every line is priced again from its product.
     *
     * @param Cart   $cart     The cart.
     * @param string $currency ISO 4217 code.
     * @return Cart
     */
    private function change_currency( Cart $cart, string $currency ): Cart {
        $before = Currency::set_scope( $currency );

        try {
            foreach ( $cart->items as $item ) {
                $product = $this->product_service->get_product( $item->product_id );
                $price   = $product ? $product->find_price( $item->meta['price_id'] ?? null ) : null;
                $from    = Currency::code( $item->currency );

                /**
                 * `vulocart_cart_line_in_currency` - the meta of a cart line that changes to another currency. A module
                 * that keeps amounts there converts them, and the texts in `details` that show them
                 * (`CartItem::with_detail()`). The line is priced again afterwards.
                 *
                 * @param array<string, mixed>      $meta    The line's meta.
                 * @param Product|null              $product The product, in the new currency.
                 * @param array<string, mixed>|null $price   The chosen price entry, in the new currency.
                 * @param string                    $from    The line's currency so far.
                 * @param string                    $to      The new one.
                 */
                $item->meta       = (array) apply_filters( 'vulocart_cart_line_in_currency', $item->meta, $product, $price, $from, $currency );
                $item->unit_price = $price ? self::unit_price( $product, $price, $item->meta ) : Currency::convert_price( (float) $item->unit_price, $from, $currency );
                $item->currency   = $currency;

                $this->repository->update_item( $item );
            }

            $this->repository->set_currency( $cart->id, $currency );
        } finally {
            Currency::set_scope( $before );
        }

        $this->events->dispatch( 'cart_updated', array( 'cart_token' => $cart->token ) );

        return $this->repository->find_by_token( $cart->token );
    }

    /**
     * Why a cart cannot be checked out as it stands (a line that can no longer be bought), or null. Run before
     * payment and before the order is written, so a line added before a module was switched off cannot slip through.
     *
     * @param Cart $cart The cart.
     * @return string|null Shopper-facing reason.
     */
    public function blocked_line_reason( Cart $cart ) {
        foreach ( $cart->items as $item ) {
            $product = $this->product_service->get_product( $item->product_id );

            if ( ! $product ) {
                return __( 'A product in your cart is no longer sold. Remove it from your cart to continue.', 'vulocart' );
            }

            $reason = 'published' === $product->status
                ? \VuloCart\RestAPI\Controllers\ProductTypes::purchase_block_reason( $product )
                /* translators: %s: product name. */
                : sprintf( __( '%s is not available to buy right now.', 'vulocart' ), $product->title );

            if ( null !== $reason ) {
                return $reason . ' ' . __( 'Remove it from your cart to continue.', 'vulocart' );
            }
        }

        return null;
    }

    /**
     * Sets a line item's quantity, removing it entirely if the new
     * quantity is zero or less.
     *
     * @param string $token    Opaque client-held cart identity.
     * @param int    $item_id  Line item id.
     * @param int    $quantity New quantity.
     * @return Cart
     * @throws CartItemRejected If a `vulocart_cart_item_quantity_validation` listener refuses the new quantity.
     */
    public function update_item_quantity( $token, $item_id, $quantity ) {
        $cart = $this->get_or_create_cart( $token );

        if ( $quantity <= 0 ) {
            $this->repository->delete_item( $cart->id, $item_id );
        } else {
            foreach ( $cart->items as $item ) {
                if ( $item->id === $item_id ) {
                    /**
                     * `vulocart_cart_item_quantity_validation` - return a WP_Error to refuse a quantity change (a
                     * booking slot without enough seats left). Same rules as `vulocart_add_to_cart_validation`.
                     *
                     * @param \WP_Error|null $error    Null when nothing refused it yet.
                     * @param CartItem       $item     The line, still at its old quantity.
                     * @param int            $quantity The requested quantity.
                     * @param string         $token    Cart token.
                     */
                    $error = apply_filters( 'vulocart_cart_item_quantity_validation', null, $item, $quantity, $token );

                    if ( is_wp_error( $error ) ) {
                        throw new CartItemRejected( esc_html( $error->get_error_message() ) );
                    }

                    $item->quantity = $quantity;
                    $this->repository->update_item( $item );
                    break;
                }
            }
        }

        $this->repository->touch( $cart->id );
        $this->events->dispatch( 'cart_updated', array( 'cart_token' => $token ) );

        return $this->repository->find_by_token( $token );
    }

    /**
     * Removes one line item from a cart.
     *
     * @param string $token   Opaque client-held cart identity.
     * @param int    $item_id Line item id.
     * @return Cart
     */
    public function remove_item( $token, $item_id ) {
        $cart = $this->get_or_create_cart( $token );

        $this->repository->delete_item( $cart->id, $item_id );
        $this->repository->touch( $cart->id );
        $this->events->dispatch( 'cart_updated', array( 'cart_token' => $token ) );

        return $this->repository->find_by_token( $token );
    }

    /**
     * Removes every line item from a cart.
     *
     * @param string $token Opaque client-held cart identity.
     * @return Cart
     */
    public function clear_cart( $token ) {
        $cart = $this->get_or_create_cart( $token );

        $this->repository->delete_items( $cart->id );
        $this->repository->touch( $cart->id );
        $this->events->dispatch( 'cart_updated', array( 'cart_token' => $token ) );

        return $this->repository->find_by_token( $token );
    }

    /**
     * Deletes carts that haven't been touched in over $days days - see
     * CartRepositoryInterface::delete_expired()'s own docblock for the
     * batching rationale. Called by Application\CartCleanupScheduler's
     * daily cron, using the Settings screen's `cart_expiry_days`.
     *
     * @param int $days Age threshold, in days.
     * @return int Total number of carts deleted.
     */
    public function delete_expired_carts( int $days ): int {
        return $this->repository->delete_expired( $days );
    }

    /**
     * Product kinds that are shipped to the buyer: type => the subtypes that ship, or true for every subtype. Anything
     * else (a download, a donation, a gift card sent by email, a booking) is delivered without a parcel.
     *
     * @var array<string, true|string[]>
     */
    const SHIPPED_KINDS = array(
        'physical'     => true,
        'rental'       => true,
        'bundle'       => true,
        'subscription' => array( 'box' ),
        'gift_card'    => array( 'physical' ),
    );

    /**
     * Whether one line has to be shipped. Filter `vulocart_cart_item_needs_shipping` lets a module decide for the
     * kinds it owns (a rental collected in store, a bundle made only of downloads).
     *
     * @param Product|null         $product The line's product; null when it was deleted.
     * @param array<string, mixed> $meta    The line's meta.
     * @return bool
     */
    public function item_needs_shipping( $product, $meta = array() ): bool {
        $needs = false;

        if ( $product ) {
            $kinds   = self::SHIPPED_KINDS[ (string) $product->type ] ?? false;
            $subtype = is_array( $product->meta ) && isset( $product->meta['subtype'] ) ? (string) $product->meta['subtype'] : '';
            $needs   = true === $kinds || ( is_array( $kinds ) && in_array( $subtype, $kinds, true ) );
        }

        /**
         * `vulocart_cart_item_needs_shipping` - whether a cart or order line has to be shipped.
         *
         * @param bool                 $needs   Free's answer from the product's type and subtype.
         * @param Product|null         $product The line's product.
         * @param array<string, mixed> $meta    The line's meta.
         */
        return (bool) apply_filters( 'vulocart_cart_item_needs_shipping', $needs, $product, is_array( $meta ) ? $meta : array() );
    }

    /**
     * Whether anything in a cart has to be shipped. When nothing does, the checkout skips the shipping address and
     * shipping method, and the order is priced without shipping.
     *
     * @param Cart $cart The cart.
     * @return bool
     */
    public function needs_shipping( Cart $cart ): bool {
        foreach ( $cart->items as $item ) {
            if ( $this->item_needs_shipping( $this->product_service->get_product( $item->product_id ), $item->meta ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Computes a cart's totals.
     *
     * `total` equals `subtotal` here. Shipping and tax are added when the order is created
     * (OrderService::create_from_cart()) and shown in the checkout's Review step.
     *
     * @param Cart $cart Cart to total.
     * @return array{currency: string|null, item_count: int, subtotal: float, total: float}
     */
    public function get_totals( Cart $cart ) {
        $subtotal   = 0.0;
        $item_count = 0;

        foreach ( $cart->items as $item ) {
            $subtotal   += $item->unit_price * $item->quantity;
            $item_count += $item->quantity;
        }

        return array(
            'currency'   => $cart->currency,
            'item_count' => $item_count,
            'subtotal'   => Currency::round( $subtotal, $cart->currency ),
            'total'      => Currency::round( $subtotal, $cart->currency ),
        );
    }
}
