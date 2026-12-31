<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Cart;

use VuloCart\VuloCartException;
use VuloCart\Product\PriceCatalog;
use VuloCart\Cart\Cart as CartEntity;
use VuloCart\RestAPI\CartToken;
use VuloCart\RestAPI\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * Cart REST controller: `/cart`, `/cart/items`, `/cart/items/{id}` and `/cart/totals`. It calls only
 * `VuloCart()->cart_service`.
 *
 * The routes are public (no `manage_options` and no nonce), because a cart must work for a client with no WordPress
 * session: a headless storefront, a mobile app or an MCP client. The cart token is the access control, in the same
 * way as a session id.
 *
 * @class       Rest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

    use Routes;

    /**
     * The route segment this controller owns.
     *
     * @var string
     */
    protected $rest_base = 'cart';

    /**
     * Rest constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers its REST routes.
     *
     * @return void
     */
    public function register_routes(): void {
        $this->add_routes(
            array(
                array( \WP_REST_Server::READABLE, '/cart', 'get_item', '__return_true' ),
                array( \WP_REST_Server::DELETABLE, '/cart', 'clear_cart', '__return_true' ),
                array( \WP_REST_Server::READABLE, '/cart/totals', 'get_totals', '__return_true' ),
                array( \WP_REST_Server::CREATABLE, '/cart/items', 'add_item', '__return_true' ),
                array( \WP_REST_Server::EDITABLE, '/cart/items/(?P<item_id>\d+)', 'update_item', '__return_true' ),
                array( \WP_REST_Server::DELETABLE, '/cart/items/(?P<item_id>\d+)', 'remove_item', '__return_true' ),
            )
        );
    }

    /**
     * Resolves the cart token for a request: the `X-Cart-Token` header
     * takes precedence (the convention a headless client is expected to
     * use), falling back to a `cart_token` body/query param for simpler
     * same-origin callers. Sanitized to a safe, bounded token shape rather
     * than trusted as-is, even though it's only ever used in a `%s`
     * prepared placeholder.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return string
     */
    private function resolve_token( \WP_REST_Request $request ): string {
        $token = CartToken::of( $request );

        return '' !== $token ? $token : wp_generate_uuid4();
    }

    /**
     * A small photo of a product for a cart or order line, or null when it has none (or its file is gone).
     *
     * @param \VuloCart\Product\Product|null $product Product, or null when it no longer exists.
     * @return string|null
     */
    public static function product_image_url( $product ): ?string {
        $meta = $product && is_array( $product->meta ) ? $product->meta : array();
        $id   = isset( $meta['featured_image']['id'] ) ? (int) $meta['featured_image']['id'] : 0;
        $file = $id ? get_attached_file( $id ) : '';

        if ( ! $id || ! $file || ! file_exists( $file ) ) {
            return null;
        }

        $url = wp_get_attachment_image_url( $id, 'thumbnail' );

        return $url ? $url : null;
    }

    /**
     * Converts a domain CartItem into the REST response shape, including
     * a display title from its Product - bounded by cart size (a handful of
     * items), and ProductService's own in-request cache-by-id
     * (performance.md) means this never re-queries the same product twice.
     *
     * @param CartItem $item Cart item to convert to a REST response shape.
     * @return array<string, mixed>
     */
    private function format_cart_item_for_response( CartItem $item ): array {
        $product = VuloCart()->product_service->get_product( $item->product_id );

        return array(
            'id'               => $item->id,
            'product_id'       => $item->product_id,
            'title'            => $product ? $product->title : null,
            'type'             => $product ? $product->type : null,
            'image'            => self::product_image_url( $product ),
            'quantity'         => $item->quantity,
            'unit_price'       => $item->unit_price,
            'currency'         => $item->currency,
            'subtotal'         => \VuloCart\Currency::round( $item->unit_price * $item->quantity, $item->currency ),
            // With or without tax, as Settings → Tax → Display shows cart prices (the same when shown as entered).
            'shown_unit_price' => self::shown( (float) $item->unit_price, (int) $item->product_id, $item->currency ),
            'shown_subtotal'   => self::shown( (float) $item->unit_price * $item->quantity, (int) $item->product_id, $item->currency ),
            'price'            => PriceCatalog::line_price( $item->meta ),
            'details'          => self::line_details( $item->meta ),
            'needs_shipping'   => VuloCart()->cart_service->item_needs_shipping( $product, $item->meta ),
        );
    }

    /**
     * The `details` a `vulocart_cart_item_meta` listener stored on a line: `{label, value}` pairs shown under it.
     *
     * @param array<string, mixed>|null $meta Line meta.
     * @return array<int, array{label: string, value: string}>
     */
    public static function line_details( $meta ): array {
        $details = is_array( $meta ) && isset( $meta['details'] ) && is_array( $meta['details'] ) ? $meta['details'] : array();
        $out     = array();

        foreach ( $details as $detail ) {
            if ( is_array( $detail ) && isset( $detail['label'], $detail['value'] ) ) {
                $out[] = array(
                    'label' => sanitize_text_field( (string) $detail['label'] ),
                    'value' => sanitize_text_field( (string) $detail['value'] ),
                );
            }
        }

        return $out;
    }

    /**
     * Converts a domain Cart into the REST response shape.
     *
     * @param CartEntity $cart Cart to convert to a REST response shape.
     * @return array<string, mixed>
     */
    private function prepare_cart_for_response( CartEntity $cart ): array {
        return array(
            'token'          => $cart->token,
            'currency'       => $cart->currency,
            'item_count'     => array_sum( array_map( fn( $item ) => $item->quantity, $cart->items ) ),
            'items'          => array_map( array( $this, 'format_cart_item_for_response' ), $cart->items ),
            'totals'         => self::totals( $cart ),
            // False when nothing in the cart is shipped: the checkout then skips the shipping address and method.
            'needs_shipping' => VuloCart()->cart_service->needs_shipping( $cart ),
            'created_at'     => $cart->created_at,
            'updated_at'     => $cart->updated_at,
        );
    }

    /**
     * Returns a cart, without creating a row for a token nothing has been
     * added to yet - an anonymous page view shouldn't write a DB row just
     * because a client sent a freshly-generated token along with its
     * first, empty GET /cart.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_item( $request ) {
        $token = $this->resolve_token( $request );
        $cart  = VuloCart()->cart_service->follow_shopper( $token );

        if ( ! $cart ) {
            return rest_ensure_response(
                array(
                    'token'          => $token,
                    'currency'       => null,
                    'item_count'     => 0,
                    'items'          => array(),
                    'totals'         => array(
                        'currency'   => null,
                        'item_count' => 0,
                        'subtotal'   => 0.0,
                        'total'      => 0.0,
                    ),
                    'needs_shipping' => false,
                    'created_at'     => null,
                    'updated_at'     => null,
                )
            );
        }

        return rest_ensure_response( $this->prepare_cart_for_response( $cart ) );
    }

    /**
     * Returns just a cart's totals.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_totals( $request ) {
        $token = $this->resolve_token( $request );
        $cart  = VuloCart()->cart_service->follow_shopper( $token );

        if ( ! $cart ) {
            return rest_ensure_response(
                array(
                    'currency'   => null,
                    'item_count' => 0,
                    'subtotal'   => 0.0,
                    'total'      => 0.0,
                )
            );
        }

        return rest_ensure_response( self::totals( $cart ) );
    }

    /**
     * A cart amount as the cart shows it: with or without tax (Settings → Tax → Display). The tax is the store
     * address's; the checkout works it out for the real address.
     *
     * @param float       $amount     Amount as entered.
     * @param int         $product_id Product id.
     * @param string|null $currency   Currency.
     * @return float
     */
    private static function shown( float $amount, int $product_id, $currency ): float {
        $tax = VuloCart()->tax_service ?? null;

        return $tax ? $tax->shown_price( $amount, $product_id, 'cart', $currency ) : \VuloCart\Currency::round( $amount, $currency );
    }

    /**
     * A cart's totals, with `shown_subtotal`/`shown_total` as the cart shows them and `tax_display` (`incl` or `excl`)
     * when that differs from how prices are entered, '' otherwise.
     *
     * @param CartEntity $cart The cart.
     * @return array<string, mixed>
     */
    private static function totals( CartEntity $cart ): array {
        $totals  = VuloCart()->cart_service->get_totals( $cart );
        $tax     = VuloCart()->tax_service ?? null;
        $mode    = $tax && $tax->is_enabled() ? $tax->display_mode( 'cart' ) : '';
        $display = '' !== $mode && ( 'incl' === $mode ) !== $tax->prices_include_tax() ? $mode : '';
        $shown   = 0.0;

        foreach ( $cart->items as $item ) {
            $shown += self::shown( (float) $item->unit_price * $item->quantity, (int) $item->product_id, $cart->currency );
        }

        $totals['shown_subtotal'] = \VuloCart\Currency::round( $shown, $cart->currency );
        // What is paid before shipping: with display incl. tax the tax is in it; otherwise the total as before.
        $totals['shown_total'] = 'incl' === $display ? $totals['shown_subtotal'] : $totals['total'];
        $totals['tax_display'] = $display;

        return $totals;
    }

    /**
     * Adds a quantity of a product to a cart.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function add_item( $request ) {
        $product_id = absint( $request->get_param( 'product_id' ) );

        if ( ! $product_id ) {
            return new \WP_Error(
                'vulocart_missing_product_id',
                esc_html__( 'A product_id is required.', 'vulocart' ),
                array( 'status' => 400 )
            );
        }

        $price_param    = $request->get_param( 'price_id' );
        $price_id       = null === $price_param ? null : sanitize_key( (string) $price_param );
        $quantity_param = $request->get_param( 'quantity' );
        $quantity       = null === $quantity_param ? 1 : max( 1, absint( $quantity_param ) );
        $token          = $this->resolve_token( $request );
        $item_data      = $request->get_param( 'item_data' );

        VuloCart()->cart_service->follow_shopper( $token );

        try {
            $cart = VuloCart()->cart_service->add_item( $token, $product_id, $quantity, $price_id, is_array( $item_data ) ? $item_data : array() );
        } catch ( VuloCartException $exception ) {
            return new \WP_Error( 'vulocart_cart_item_rejected', $exception->getMessage(), array( 'status' => 409 ) );
        } catch ( \InvalidArgumentException $exception ) {
            // An internal fault (unknown product, unavailable price): a fixed message, so a draft product's title
            // never reaches the storefront.
            return new \WP_Error(
                'vulocart_invalid_product',
                esc_html__( 'Invalid product or price.', 'vulocart' ),
                array( 'status' => 400 )
            );
        }

        $response = rest_ensure_response( $this->prepare_cart_for_response( $cart ) );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * Sets a line item's quantity.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function update_item( $request ) {
        $token    = $this->resolve_token( $request );
        $item_id  = absint( $request->get_param( 'item_id' ) );
        $quantity = absint( $request->get_param( 'quantity' ) );

        try {
            $cart = VuloCart()->cart_service->update_item_quantity( $token, $item_id, $quantity );
        } catch ( VuloCartException $exception ) {
            return new \WP_Error( 'vulocart_cart_item_rejected', $exception->getMessage(), array( 'status' => 409 ) );
        }

        return rest_ensure_response( $this->prepare_cart_for_response( $cart ) );
    }

    /**
     * Removes one line item from a cart.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function remove_item( $request ) {
        $token   = $this->resolve_token( $request );
        $item_id = absint( $request->get_param( 'item_id' ) );

        $cart = VuloCart()->cart_service->remove_item( $token, $item_id );

        return rest_ensure_response( $this->prepare_cart_for_response( $cart ) );
    }

    /**
     * Removes every line item from a cart.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function clear_cart( $request ) {
        $token = $this->resolve_token( $request );
        $cart  = VuloCart()->cart_service->clear_cart( $token );

        return rest_ensure_response( $this->prepare_cart_for_response( $cart ) );
    }
}
