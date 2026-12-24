<?php
/**
 * GatewayConfigRest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment;

use VuloCart\Payment\Gateways\PaypalGateway;
use VuloCart\Payment\Gateways\StripeGateway;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * What the checkout's Stripe and PayPal widgets need in the browser, and nothing secret: Stripe's publishable key,
 * and PayPal's client id with the store currency and whether the card is charged now or later (PayPal's button
 * script is loaded with both, and refuses an order that doesn't match them). Empty values while a gateway is off.
 *
 * @class       GatewayConfigRest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class GatewayConfigRest extends \WP_REST_Controller {

    /**
     * GatewayConfigRest constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers the two public config routes.
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            VuloCart()->rest_namespace,
            '/payments/stripe/config',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'stripe_config' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            VuloCart()->rest_namespace,
            '/payments/paypal/config',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'paypal_config' ),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Stripe's publishable key (meant to be public, unlike the secret key).
     *
     * @return \WP_REST_Response
     */
    public function stripe_config() {
        $gateway = new StripeGateway();

        return rest_ensure_response(
            array(
                'publishable_key' => $gateway->is_configured() ? StripeGateway::settings()['publishable_key'] : '',
            )
        );
    }

    /**
     * PayPal's client id, the store currency and the charge mode.
     *
     * @return \WP_REST_Response
     */
    public function paypal_config() {
        $gateway  = new PaypalGateway();
        $settings = wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );

        $config   = array(
            'client_id' => $gateway->is_configured() ? PaypalGateway::settings()['client_id'] : '',
            'currency'  => strtoupper( (string) $settings['default_currency'] ),
            'intent'    => 'manual' === $settings['payment_capture_mode'] ? 'authorize' : 'capture',
        );

        /**
         * `vulocart_paypal_config` - what the checkout's PayPal button is loaded with. `user_id_token` lets PayPal keep
         * the buyer's account for later payments.
         *
         * @param array<string, string> $config `client_id`, `currency` (the store's), `intent`.
         */
        return rest_ensure_response( apply_filters( 'vulocart_paypal_config', $config ) );
    }
}
