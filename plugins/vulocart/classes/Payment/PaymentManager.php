<?php
/**
 * PaymentManager class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment;

defined( 'ABSPATH' ) || exit;

/**
 * Payment, part of the store core (not a module): the payment framework and the built-in offline gateways.
 *
 * Owns the `vulocart_payment_transactions` ledger, registers the offline gateways (manual, bank transfer, cash on
 * delivery) on the `vulocart_payment_gateways` filter, and creates the payment service that charges, captures, voids and
 * refunds through them. Online gateways (Stripe, PayPal, Razorpay in vulocart-pro) add themselves to the same filter.
 *
 * @class       PaymentManager class
 * @version     1.0.0
 * @author      VuloLabs
 */
class PaymentManager {

    /**
     * Creates the transaction ledger table and the payment service (`VuloCart()->payment_service`), registers the
     * payment routes, the Payment checkout step and the offline gateways.
     */
    public function __construct() {
        new Install();

        $ledger   = new WPDBTransactionLedger();
        $registry = new GatewayRegistry();
        $service  = new PaymentService( $registry, $ledger );

        VuloCart()->payment_service = $service;
        VuloCart()->order_payments  = new OrderPayments( $service, $ledger );

        new AbandonedPayments( $service, $ledger );

        new Rest();
        new GatewayConfigRest();

        add_filter( 'vulocart_checkout_steps', array( $this, 'register_checkout_step' ) );
        add_filter( 'vulocart_payment_gateways', array( $this, 'register_offline_gateways' ) );
        add_filter( 'vulocart_payment_gateways', array( $this, 'register_online_gateways' ) );
        add_filter( 'vulocart_order_sections', array( Gateways\BankTransferGateway::class, 'order_section' ), 5, 3 );
        add_action( 'init', array( Gateways\PaypalGateway::class, 'adopt_legacy_sandbox' ) );
    }

    /**
     * Registers Stripe and PayPal, for one-time payments. A gateway registered later with the same id replaces one
     * of these (VuloCart Pro's Stripe module does, to keep cards for subscription renewals).
     *
     * @param array<int, PaymentGatewayInterface> $gateways Already-registered gateways.
     * @return array<int, PaymentGatewayInterface>
     */
    public function register_online_gateways( $gateways ) {
        $gateways[] = new Gateways\StripeGateway();
        $gateways[] = new Gateways\PaypalGateway();

        return $gateways;
    }

    /**
     * Registers this plugin's own three offline gateways.
     *
     * @param array<int, PaymentGatewayInterface> $gateways Already-registered gateways.
     * @return array<int, PaymentGatewayInterface>
     */
    public function register_offline_gateways( $gateways ) {
        $gateways[] = new Gateways\ManualGateway();
        $gateways[] = new Gateways\BankTransferGateway();
        $gateways[] = new Gateways\CashOnDeliveryGateway();

        return $gateways;
    }

    /**
     * Registers its own checkout step - see Customer/CustomerManager.php's own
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
