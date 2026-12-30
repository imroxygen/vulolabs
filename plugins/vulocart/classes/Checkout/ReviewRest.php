<?php
/**
 * ReviewRest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Checkout;

use VuloCart\RestAPI\CartToken;
use VuloCart\RestAPI\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * Review REST controller. Public like the other checkout routes. `POST /review/summary` backs the checkout's Review
 * step.
 *
 * @class       ReviewRest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ReviewRest extends \WP_REST_Controller {

    use Routes;

    /**
     * @var string
     */
    protected $rest_base = 'review';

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
                array( \WP_REST_Server::CREATABLE, '/review/summary', 'get_summary', '__return_true' ),
            )
        );
    }

    /**
     * Builds and returns a full order preview for the current cart plus
     * in-progress checkout selections.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_summary( $request ) {
        $token = CartToken::of( $request );

        if ( '' === $token ) {
            return new \WP_Error( 'vulocart_missing_cart_token', esc_html__( 'A cart_token (or X-Cart-Token header) is required.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $billing_address  = $request->get_param( 'billing_address' );
        $shipping_address = $request->get_param( 'shipping_address' );
        $shipping_method  = $request->get_param( 'shipping_method' ) ? sanitize_key( (string) $request->get_param( 'shipping_method' ) ) : null;
        $payment_method   = $request->get_param( 'payment_method' ) ? sanitize_key( (string) $request->get_param( 'payment_method' ) ) : null;

        try {
            $address_service = VuloCart()->address_service;

            if ( is_array( $billing_address ) ) {
                $billing_address = $address_service->sanitize( $billing_address );
            }

            if ( is_array( $shipping_address ) ) {
                $shipping_address = $address_service->sanitize( $shipping_address );
            }
        } catch ( \Exception $e ) {
            $billing_address  = is_array( $billing_address ) ? $billing_address : null;
            $shipping_address = is_array( $shipping_address ) ? $shipping_address : null;
        }

        try {
            $summary = VuloCart()->order_review_service->build_summary(
                $token,
                is_array( $billing_address ) ? $billing_address : null,
                is_array( $shipping_address ) ? $shipping_address : null,
                $shipping_method,
                $payment_method
            );
        } catch ( \InvalidArgumentException $exception ) {
            return new \WP_Error( 'vulocart_review_unavailable', esc_html( $exception->getMessage() ), array( 'status' => 400 ) );
        }

        return rest_ensure_response( $summary );
    }
}
