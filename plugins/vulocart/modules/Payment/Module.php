<?php
/**
 * Module class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment;

defined( 'ABSPATH' ) || exit;

/**
 * Payment module: the payment framework and the built-in offline gateways.
 *
 * Owns the `vulocart_payment_transactions` ledger, registers the offline gateways (manual, bank transfer, cash on
 * delivery) on the `vulocart_payment_gateways` filter, and creates the payment service that charges, captures, voids and
 * refunds through them. Online gateways (Stripe, PayPal, Razorpay in vulocart-pro) add themselves to the same filter.
 *
 * @class       Module class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Module {

    /**
     * Creates the transaction ledger table and the payment service (`VuloCart()->payment_service`), registers the
     * payment routes, the Payment checkout step and the offline gateways.
     */
    public function __construct() {
        new Install();

        $ledger   = new Infrastructure\WPDBTransactionLedger();
        $registry = new Application\GatewayRegistry();
        $service  = new Application\PaymentService( $registry, $ledger );

        VuloCart()->payment_service = $service;
        VuloCart()->order_payments  = new Application\OrderPayments( $service, $ledger );

        new Application\AbandonedPayments( $service, $ledger );

        new Rest();
        new GatewayConfigRest();

        add_filter( 'vulocart_checkout_steps', array( $this, 'register_checkout_step' ) );
        add_filter( 'vulocart_payment_gateways', array( $this, 'register_offline_gateways' ) );
        add_filter( 'vulocart_payment_gateways', array( $this, 'register_online_gateways' ) );
        add_action( 'admin_init', array( $this, 'adopt_pro_gateway_settings' ) );
    }

    /**
     * Registers Stripe and PayPal, for one-time payments. A gateway registered later with the same id replaces one
     * of these (VuloCart Pro's Stripe module does, to keep cards for subscription renewals).
     *
     * @param array<int, Domain\PaymentGatewayInterface> $gateways Already-registered gateways.
     * @return array<int, Domain\PaymentGatewayInterface>
     */
    public function register_online_gateways( $gateways ) {
        $gateways[] = new Gateways\StripeGateway();
        $gateways[] = new Gateways\PaypalGateway();

        return $gateways;
    }

    /**
     * Stripe and PayPal used to be VuloCart Pro modules, with their settings under `vulocart_pro_stripe_*` and
     * `vulocart_pro_paypal_*`. Copies a store's old values to the keys Free reads, once, so a store that already took
     * card payments keeps doing so. Only fills keys that are still empty, and leaves the old keys as they were.
     *
     * @return void
     */
    public function adopt_pro_gateway_settings(): void {
        if ( get_option( 'vulocart_gateway_settings_adopted' ) ) {
            return;
        }

        $settings = get_option( \VuloCart\Utill::SETTINGS_KEY, array() );
        $settings = is_array( $settings ) ? $settings : array();
        $changed  = false;

        $map = array(
            'vulocart_pro_stripe_enabled'         => 'enable_stripe',
            'vulocart_pro_stripe_publishable_key' => 'stripe_publishable_key',
            'vulocart_pro_stripe_secret_key'      => 'stripe_secret_key',
            'vulocart_pro_stripe_webhook_secret'  => 'stripe_webhook_secret',
            'vulocart_pro_paypal_enabled'         => 'enable_paypal',
            'vulocart_pro_paypal_sandbox'         => 'paypal_sandbox',
            'vulocart_pro_paypal_client_id'       => 'paypal_client_id',
            'vulocart_pro_paypal_client_secret'   => 'paypal_client_secret',
            'vulocart_pro_paypal_webhook_id'      => 'paypal_webhook_id',
        );

        foreach ( $map as $old => $new ) {
            if ( empty( $settings[ $old ] ) || ! empty( $settings[ $new ] ) ) {
                continue;
            }

            // A toggle is stored as the list of its checked option values, so it takes the new key's own value.
            $settings[ $new ] = is_array( $settings[ $old ] ) ? array( $new ) : $settings[ $old ];
            $changed          = true;
        }

        if ( $changed ) {
            update_option( \VuloCart\Utill::SETTINGS_KEY, $settings );
        }

        update_option( 'vulocart_gateway_settings_adopted', 1, false );
    }

    /**
     * Registers this plugin's own three offline gateways.
     *
     * @param array<int, Domain\PaymentGatewayInterface> $gateways Already-registered gateways.
     * @return array<int, Domain\PaymentGatewayInterface>
     */
    public function register_offline_gateways( $gateways ) {
        $gateways[] = new Gateways\ManualGateway();
        $gateways[] = new Gateways\BankTransferGateway();
        $gateways[] = new Gateways\CashOnDeliveryGateway();

        return $gateways;
    }

    /**
     * Registers this module's own step - see Customer/Module.php's own
     * docblock on register_checkout_step() for what this mechanism is.
     *
     * @param array<int, array<string, mixed>> $steps Already-registered step descriptors.
     * @return array<int, array<string, mixed>>
     */
    public function register_checkout_step( $steps ) {
        $steps[] = array(
            'id'        => 'payment',
            'label'     => __( 'Payment', 'vulocart' ),
            'order'     => 40,
            'rest_base' => 'payment',
        );

        return $steps;
    }
}
