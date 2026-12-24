<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping REST controller. Public like the other checkout routes, because a guest at checkout has no WordPress
 * session.
 *
 * Backs the Shipping step: which methods are available and what each costs. The optional `cart_token`, `country` and
 * `state` parameters build a context (cart weight, from each product's `meta.weight`, and the shipping address) that
 * the `vulocart_shipping_methods` filter can use to match zone or weight rates.
 *
 * @class       Rest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'shipping';

    /**
     * Rest constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers this module's REST routes.
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            VuloCart()->rest_namespace,
            '/shipping/methods',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_methods' ),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Returns every currently-available shipping method.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_methods( $request ) {
        return rest_ensure_response( VuloCart()->shipping_service->get_available_methods( $this->build_context( $request ) ) );
    }

    /**
     * Resolves `get_methods()`'s own optional `$context` - see this
     * class's own docblock. Silently omits `shipping_address`/
     * `cart_weight` when the caller doesn't supply enough to resolve
     * them (an early checkout step, before a cart token or address is
     * known yet) rather than erroring - `get_available_methods()` and
     * everything hooked into `vulocart_shipping_methods` already treat a
     * missing context key as "can't match a zone/weight rate, fall back
     * to flat rate."
     *
     * @param \WP_REST_Request $request Full request object.
     * @return array{shipping_address?: array<string, mixed>, cart_weight?: float, cart_subtotal?: float}
     */
    private function build_context( $request ): array {
        $context = array();

        $country = $request->get_param( 'country' );

        if ( $country ) {
            $context['shipping_address'] = array(
                'country' => sanitize_text_field( (string) $country ),
                'state'   => $request->get_param( 'state' ) ? sanitize_text_field( (string) $request->get_param( 'state' ) ) : null,
            );

            // A carrier's live rates (vulocart-pro) need these too.
            foreach ( array( 'city', 'postcode' ) as $key ) {
                if ( $request->get_param( $key ) && is_scalar( $request->get_param( $key ) ) ) {
                    $context['shipping_address'][ $key ] = sanitize_text_field( (string) $request->get_param( $key ) );
                }
            }
        }

        $cart_token = $request->get_param( 'cart_token' );

        if ( $cart_token ) {
            $cart = VuloCart()->cart_service->find_cart( sanitize_text_field( (string) $cart_token ) );

            if ( $cart && ! empty( $cart->items ) ) {
                $totals  = VuloCart()->cart_service->get_totals( $cart );
                $context = VuloCart()->shipping_service->context_for_cart( $cart, isset( $context['shipping_address'] ) ? $context['shipping_address'] : null, (float) $totals['subtotal'] );
            }
        }

        return $context;
    }
}
