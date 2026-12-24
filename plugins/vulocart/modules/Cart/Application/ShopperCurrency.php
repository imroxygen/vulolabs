<?php
/**
 * ShopperCurrency class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Cart\Application;

use VuloCart\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Says when products are shown and sold in the shopper's currency (`Currency::scope()`): on every storefront page, and
 * in REST requests that name a cart. Admin screens never name one, so they always work with a product's own prices.
 *
 * @class       ShopperCurrency class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ShopperCurrency {

    /**
     * The scope before each REST request that is running; one request can start another.
     *
     * @var array<int, string|null>
     */
    private $before = array();

    /**
     * Registers the hooks.
     */
    public function __construct() {
        add_action( 'template_redirect', array( $this, 'for_page' ), -10 );
        add_filter( 'rest_request_before_callbacks', array( $this, 'for_request' ), 10, 3 );
        add_filter( 'rest_request_after_callbacks', array( $this, 'end_request' ) );
    }

    /**
     * A storefront page.
     *
     * @return void
     */
    public function for_page(): void {
        Currency::set_scope( Currency::of_shopper() );
    }

    /**
     * A request that names a cart uses the cart's currency; one for an empty or new cart the shopper's.
     *
     * @param mixed            $response Response so far; returned as it is.
     * @param mixed            $handler  Unused.
     * @param \WP_REST_Request $request  Request.
     * @return mixed
     */
    public function for_request( $response, $handler, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
        $this->before[] = Currency::scope();

        if ( 0 !== strpos( (string) $request->get_route(), '/' . VuloCart()->rest_namespace . '/' ) ) {
            return $response;
        }

        $token = $request->get_header( 'X-Cart-Token' );
        $token = $token ? $token : $request->get_param( 'cart_token' );
        $token = is_scalar( $token ) ? substr( (string) preg_replace( '/[^a-zA-Z0-9-]/', '', (string) $token ), 0, 64 ) : '';

        if ( '' !== $token ) {
            $cart = VuloCart()->cart_service->find_cart( $token );

            Currency::set_scope( $cart && $cart->items ? $cart->currency : Currency::of_shopper() );
        }

        return $response;
    }

    /**
     * Ends what for_request() began.
     *
     * @param mixed $response Response; returned as it is.
     * @return mixed
     */
    public function end_request( $response ) {
        Currency::set_scope( array_pop( $this->before ) );

        return $response;
    }
}
