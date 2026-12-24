<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment;

defined( 'ABSPATH' ) || exit;

/**
 * Payment REST controller.
 *
 * `GET /payment/methods` and `POST /payment/intent` are public: a guest at checkout has no WordPress session. `POST
 * /payments/webhook/{gateway}` is public too, because the caller is the gateway's own server; the gateway's signature
 * check in `handle_webhook()` is the real access control. Capturing, cancelling and refunding an order's payment
 * require `manage_options`.
 *
 * @class       Rest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

    /**
     * @var string
     */
    protected $rest_base = 'payment';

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
            '/payment/methods',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_methods' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            VuloCart()->rest_namespace,
            '/payment/intent',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'create_intent' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            VuloCart()->rest_namespace,
            '/payments/webhook/(?P<gateway>[a-z0-9-]+)',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle_webhook' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            VuloCart()->rest_namespace,
            '/orders/(?P<id>\d+)/capture-payment',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'capture_order_payment' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );

        register_rest_route(
            VuloCart()->rest_namespace,
            '/orders/(?P<id>\d+)/cancel-payment',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'cancel_order_payment' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );

        register_rest_route(
            VuloCart()->rest_namespace,
            '/orders/(?P<id>\d+)/payment-transactions',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_order_transactions' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );
    }

    /**
     * Checks whether the current user can manage payments.
     *
     * @return bool
     */
    public function admin_permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Returns every currently-available payment method. The checkout names its cart in the `X-Cart-Token` header.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_methods( $request ) {
        $token = sanitize_text_field( (string) $request->get_header( 'X-Cart-Token' ) );

        /**
         * `vulocart_checkout_payment_methods` - the payment methods this shopper is offered. Leave out one they cannot
         * use (a wallet with nothing in it). Hiding is not a check: the gateway must still refuse.
         *
         * @param array<int, array{id: string, label: string, supports_recurring: bool}> $methods Methods switched on.
         * @param \VuloCart\Cart\Domain\Cart|null                                      $cart    The cart that is paid for; null for an
         *                                                                                        order that already exists.
         */
        $methods = (array) apply_filters( 'vulocart_checkout_payment_methods', VuloCart()->payment_service->get_available_methods(), $token ? VuloCart()->cart_service->find_cart( $token ) : null );

        return rest_ensure_response( array_values( $methods ) );
    }

    /**
     * Creates a payment intent against a cart - the step a real gateway's
     * own storefront widget (`vulocart-pro`'s Stripe/PayPal/Razorpay
     * modules) calls before the buyer finishes checkout, to get a
     * `client_secret`/equivalent handle to confirm directly with that
     * gateway's own JS SDK.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function create_intent( $request ) {
        $gateway_id = sanitize_key( (string) $request->get_param( 'gateway' ) );
        $cart_token = $request->get_header( 'X-Cart-Token' );

        if ( ! $cart_token ) {
            $cart_token = (string) $request->get_param( 'cart_token' );
        }

        $cart_token = substr( preg_replace( '/[^a-zA-Z0-9-]/', '', (string) $cart_token ), 0, 64 );

        if ( '' === $cart_token ) {
            return new \WP_Error( 'vulocart_missing_cart_token', __( 'A cart_token (or X-Cart-Token header) is required.', 'vulocart' ), array( 'status' => 400 ) );
        }

        // An order that already exists, paid from the account page.
        if ( VuloCart()->order_payments->is_pay_token( $cart_token ) ) {
            $payment_data = $request->get_param( 'payment_data' );

            return rest_ensure_response( VuloCart()->order_payments->pay( $cart_token, $gateway_id, is_array( $payment_data ) ? $payment_data : array() ) );
        }

        $cart = VuloCart()->cart_service->find_cart( $cart_token );

        if ( ! $cart || empty( $cart->items ) ) {
            return new \WP_Error( 'vulocart_empty_cart', __( 'Cart is empty or does not exist.', 'vulocart' ), array( 'status' => 400 ) );
        }

        // Same check OrderService::create_from_cart() runs, so nothing is charged for a cart checkout would refuse.
        $blocked = VuloCart()->cart_service->blocked_line_reason( $cart );

        if ( null !== $blocked ) {
            return new \WP_Error( 'vulocart_cart_item_rejected', $blocked, array( 'status' => 409 ) );
        }

        $customer_email = $request->get_param( 'customer_email' ) ? sanitize_email( (string) $request->get_param( 'customer_email' ) ) : null;
        $refusal        = apply_filters(
            'vulocart_validate_cart_for_order',
            null,
            $cart,
            array(
                'stage'            => 'payment',
                'customer_email'   => $customer_email,
                'customer_user_id' => get_current_user_id() ? get_current_user_id() : null,
            )
        );

        if ( is_wp_error( $refusal ) ) {
            return new \WP_Error( 'vulocart_cart_item_rejected', $refusal->get_error_message(), array( 'status' => 409 ) );
        }

        $billing_address  = $this->clean_address( $request->get_param( 'billing_address' ) );
        $shipping_address = $this->clean_address( $request->get_param( 'shipping_address' ) );
        $shipping_method  = $request->get_param( 'shipping_method' ) ? sanitize_key( (string) $request->get_param( 'shipping_method' ) ) : null;

        $payment_data = $request->get_param( 'payment_data' );
        $payment_data = is_array( $payment_data ) ? $payment_data : array();

        // The second request, after 3-D Secure or PayPal's window, names the payment the first one started and carries
        // nothing to price the cart with: it is finished for the amount it was started with.
        $started = VuloCart()->payment_service->find_started_intent( $gateway_id, $cart_token, $payment_data );

        if ( is_wp_error( $started ) ) {
            return $started;
        }

        if ( $started ) {
            return $this->intent_response( $gateway_id, $cart_token, (float) $started['amount'], (string) $started['currency'], $customer_email, $payment_data );
        }

        // Also as create_from_cart() does: never charge for a shipping choice the order would then refuse.
        if ( isset( VuloCart()->shipping_service ) && VuloCart()->cart_service->needs_shipping( $cart ) ) {
            $totals  = VuloCart()->cart_service->get_totals( $cart );
            $problem = VuloCart()->shipping_service->selection_problem(
                $shipping_method,
                VuloCart()->shipping_service->context_for_cart( $cart, $shipping_address ? $shipping_address : $billing_address, (float) $totals['subtotal'] )
            );

            if ( null !== $problem ) {
                return new \WP_Error( 'vulocart_shipping_method_rejected', esc_html( $problem ), array( 'status' => 409 ) );
            }
        }

        // The amount to charge is the order's total as the Review step shows it and the order will record it: shipping
        // priced for this address and weight, tax for where it goes, and any discount (`vulocart_order_total`).
        try {
            $summary = VuloCart()->order_review_service->build_summary(
                $cart_token,
                $billing_address,
                $shipping_address,
                $shipping_method,
                null,
                $customer_email
            );
        } catch ( \Exception $e ) {
            return new \WP_Error( 'vulocart_empty_cart', esc_html__( 'Cart is empty or does not exist.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $amount = \VuloCart\Currency::round( (float) $summary['total'], $cart->currency );

        // A free order is placed without a payment (OrderService::create_from_cart()); the checkout hides the gateways.
        if ( $amount <= 0 ) {
            return new \WP_Error( 'vulocart_nothing_to_pay', esc_html__( 'There is nothing to pay for this order. Place the order without a payment.', 'vulocart' ), array( 'status' => 400 ) );
        }

        return $this->intent_response(
            $gateway_id,
            $cart_token,
            $amount,
            $cart->currency ? $cart->currency : (string) wp_parse_args( get_option( \VuloCart\Utill::SETTINGS_KEY, array() ), \VuloCart\Utill::SETTINGS_DEFAULTS )['default_currency'],
            $customer_email,
            $payment_data
        );
    }

    /**
     * Asks the gateway to start or finish a payment, and answers the storefront.
     *
     * @param string               $gateway_id     Gateway id.
     * @param string               $cart_token     Cart token.
     * @param float                $amount         Amount to charge.
     * @param string               $currency       ISO 4217 code.
     * @param string|null          $customer_email Customer email.
     * @param array<string, mixed> $payment_data   What the storefront sent for the gateway.
     * @return \WP_REST_Response|\WP_Error
     */
    private function intent_response( string $gateway_id, string $cart_token, float $amount, string $currency, $customer_email, array $payment_data ) {
        $result = VuloCart()->payment_service->create_intent(
            $gateway_id,
            $cart_token,
            $amount,
            $currency,
            array(
                'customer_email' => $customer_email,
                'payment_data'   => $payment_data,
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response(
            array(
                'gateway_transaction_id' => $result->gateway_transaction_id,
                'status'                 => $result->status,
                'client_secret'          => $result->client_secret,
                'amount'                 => $amount,
                'error_message'          => $result->error_message,
            )
        );
    }

    /**
     * Dispatches an inbound gateway webhook - public, see class docblock
     * for why. Always replies 200 on a recognized-but-unlinked event
     * (nothing this codebase needs to do yet) so the gateway doesn't
     * retry a call it already delivered successfully; a genuinely
     * unverifiable payload gets a 400 so the gateway's own dashboard
     * flags it.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function handle_webhook( $request ) {
        $gateway_id = sanitize_key( (string) $request->get_param( 'gateway' ) );
        $result     = VuloCart()->payment_service->handle_webhook( $gateway_id, $request );

        if ( ! $result->success ) {
            return new \WP_Error( 'vulocart_webhook_verification_failed', esc_html( (string) $result->error_message ), array( 'status' => 400 ) );
        }

        if ( $result->gateway_transaction_id && ! $this->settle_order( $result ) ) {
            return new \WP_Error( 'vulocart_webhook_too_early', 'The order is still being written. Send this event again.', array( 'status' => 503 ) );
        }

        return rest_ensure_response( array( 'received' => true ) );
    }

    /**
     * Brings a waiting order up to date when its gateway reports how the payment ended: an eCheck that cleared, a bank
     * that said no. Only an unpaid order changes; refunds are recorded where they are made.
     *
     * @param \VuloCart\Payment\Domain\PaymentResult $result What the gateway reported.
     * @return bool False when the order is still being written, so the gateway must send the event again.
     */
    private function settle_order( $result ): bool {
        $status = $result->to_order_payment_status();

        if ( ! in_array( $status, array( 'paid', 'failed' ), true ) || ! isset( VuloCart()->order_service ) ) {
            return true;
        }

        $order_id = VuloCart()->payment_service->get_order_id_for_payment( (string) $result->gateway_transaction_id );
        $order    = $order_id ? VuloCart()->order_service->get_order( $order_id ) : null;

        if ( ! $order_id && 'paid' === $status ) {
            // Made for an order that already exists.
            $settled = VuloCart()->order_payments->settle( (string) $result->gateway_transaction_id );

            if ( null !== $settled ) {
                return $settled;
            }

            VuloCart()->payment_service->return_late_payment( (string) $result->gateway_transaction_id );
        }

        if ( ! $order ) {
            return true;
        }

        // Checkout has claimed the payment but not saved it on the order yet.
        if ( ! $order->gateway_transaction_id ) {
            return false;
        }

        if ( $order->gateway_transaction_id !== $result->gateway_transaction_id || 'pending' !== $order->payment_status ) {
            return true;
        }

        $order->payment_status    = $status;
        $order->authorized_amount = $result->authorized_amount;
        $order->captured_amount   = $result->captured_amount;
        VuloCart()->order_service->apply_payment_result( $order );

        return true;
    }

    /**
     * Captures an order's authorized payment - admin only.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function capture_order_payment( $request ) {
        $order = VuloCart()->order_service->get_order( absint( $request->get_param( 'id' ) ) );

        if ( ! $order ) {
            return new \WP_Error( 'vulocart_order_not_found', __( 'Order not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        $amount_param = $request->get_param( 'amount' );
        $amount       = ( null !== $amount_param && is_numeric( $amount_param ) ) ? (float) $amount_param : null;

        $result = VuloCart()->payment_service->capture_for_order( $order->payment_method, $order->gateway_transaction_id, $order->id, $amount, (string) $order->currency, (float) $order->authorized_amount );

        if ( ! $result ) {
            return new \WP_Error( 'vulocart_no_payment_gateway', __( 'This order has no linked payment gateway to capture from.', 'vulocart' ), array( 'status' => 400 ) );
        }

        if ( ! $result->success ) {
            return new \WP_Error(
                'vulocart_capture_failed',
                /* translators: %s: the payment gateway's reason. */
                sprintf( __( 'Nothing was captured. The payment gateway answered: %s', 'vulocart' ), $result->error_message ? $result->error_message : __( 'no reason given', 'vulocart' ) ),
                array( 'status' => 409 )
            );
        }

        $order->payment_status    = $result->to_order_payment_status();
        $order->authorized_amount = $result->authorized_amount;
        $order->captured_amount   = $result->captured_amount;
        $order                    = VuloCart()->order_service->apply_payment_result( $order );

        return rest_ensure_response(
            array(
                'success' => $result->success,
                'status'  => $result->status,
                'order'   => array(
                    'payment_status'    => $order->payment_status,
                    'authorized_amount' => $order->authorized_amount,
                    'captured_amount'   => $order->captured_amount,
                ),
            )
        );
    }

    /**
     * Voids an order's authorized (not yet captured) payment - admin
     * only.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function cancel_order_payment( $request ) {
        $order = VuloCart()->order_service->get_order( absint( $request->get_param( 'id' ) ) );

        if ( ! $order ) {
            return new \WP_Error( 'vulocart_order_not_found', __( 'Order not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        $result = VuloCart()->payment_service->cancel_for_order( $order->payment_method, $order->gateway_transaction_id, $order->id, (string) $order->currency );

        if ( ! $result ) {
            return new \WP_Error( 'vulocart_no_payment_gateway', __( 'This order has no linked payment gateway to cancel.', 'vulocart' ), array( 'status' => 400 ) );
        }

        if ( ! $result->success ) {
            return new \WP_Error(
                'vulocart_cancel_failed',
                /* translators: %s: the payment gateway's reason. */
                sprintf( __( 'The payment was not cancelled. The payment gateway answered: %s', 'vulocart' ), $result->error_message ? $result->error_message : __( 'no reason given', 'vulocart' ) ),
                array( 'status' => 409 )
            );
        }

        $order->payment_status = $result->to_order_payment_status();
        $order                 = VuloCart()->order_service->apply_payment_result( $order );

        return rest_ensure_response(
            array(
                'success' => $result->success,
                'status'  => $result->status,
                'order'   => array( 'payment_status' => $order->payment_status ),
            )
        );
    }

    /**
     * Returns an order's own payment transaction history - admin only.
     * Backs the admin order detail screen's "payment history" panel.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_order_transactions( $request ) {
        $order_id = absint( $request->get_param( 'id' ) );

        return rest_ensure_response( VuloCart()->payment_service->get_transaction_history( $order_id ) );
    }

    /**
     * An address from the request, reduced to the fields tax and shipping read, or null when there is none.
     *
     * @param mixed $address Raw request value.
     * @return array<string, string>|null
     */
    private function clean_address( $address ) {
        if ( ! is_array( $address ) ) {
            return null;
        }

        $clean = array();

        foreach ( array( 'country', 'state', 'postcode', 'city', 'tax_id' ) as $key ) {
            if ( isset( $address[ $key ] ) ) {
                $clean[ $key ] = sanitize_text_field( (string) $address[ $key ] );
            }
        }

        return $clean;
    }
}
