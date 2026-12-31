<?php
/**
 * PaypalGateway class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Gateways;

use VuloCart\Payment\PaymentContext;
use VuloCart\Payment\PaymentGatewayInterface;
use VuloCart\Payment\PaymentResult;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * PayPal Checkout (Orders API v2) for one-time payments, with `wp_remote_request()` and no SDK.
 *
 * The flow: the checkout's PayPal button calls `POST /payment/intent` with no `payment_data`, and `authorize()`
 * creates a PayPal order (`requires_action`, its id as both the transaction id and the client secret). The buyer
 * approves it in PayPal's window; the button calls `POST /payment/intent` again with `payment_data.order_id`, and
 * `authorize()` captures it, or only authorizes it when Settings → Payments says to charge later.
 *
 * @class       PaypalGateway class
 * @version     1.0.0
 * @author      VuloLabs
 */
class PaypalGateway implements PaymentGatewayInterface {

    /**
     * {@inheritDoc}
     */
    public function get_id(): string {
        return 'paypal';
    }

    /**
     * {@inheritDoc}
     */
    public function get_label(): string {
        return __( 'PayPal', 'vulocart' );
    }

    /**
     * This gateway's settings (Settings → Payments → PayPal), with the credentials of the chosen mode: the live ones, or
     * in sandbox mode the `paypal_test_*` ones.
     *
     * @return array{enabled: bool, client_id: string, client_secret: string, sandbox: bool, webhook_id: string}
     */
    public static function settings(): array {
        $settings = Utill::settings();
        $sandbox  = 'sandbox' === ( $settings['paypal_mode'] ?? 'live' );
        $prefix   = $sandbox ? 'paypal_test_' : 'paypal_';

        return array(
            'enabled'       => ! empty( $settings['enable_paypal'] ),
            'client_id'     => trim( (string) ( $settings[ $prefix . 'client_id' ] ?? '' ) ),
            'client_secret' => trim( (string) ( $settings[ $prefix . 'client_secret' ] ?? '' ) ),
            'sandbox'       => $sandbox,
            'webhook_id'    => trim( (string) ( $settings[ $prefix . 'webhook_id' ] ?? '' ) ),
        );
    }

    /**
     * PayPal's sandbox used to be one switch (`paypal_sandbox`) over a single set of credentials. A store that had it
     * on keeps its sandbox: the mode becomes `sandbox` and the credentials move to the sandbox fields. Does nothing once
     * the store has a `paypal_mode` of its own.
     *
     * @return void
     */
    public static function adopt_legacy_sandbox(): void {
        $settings = get_option( Utill::SETTINGS_KEY, array() );

        if ( ! is_array( $settings ) || isset( $settings['paypal_mode'] ) || empty( $settings['paypal_sandbox'] ) ) {
            return;
        }

        foreach ( array( 'client_id', 'client_secret', 'webhook_id' ) as $field ) {
            $settings[ 'paypal_test_' . $field ] = $settings[ 'paypal_' . $field ] ?? '';
            $settings[ 'paypal_' . $field ]      = '';
        }

        $settings['paypal_mode'] = 'sandbox';
        unset( $settings['paypal_sandbox'] );

        update_option( Utill::SETTINGS_KEY, $settings );
    }

    /**
     * {@inheritDoc}
     */
    public function is_configured(): bool {
        $settings = self::settings();

        return $settings['enabled'] && '' !== $settings['client_id'] && '' !== $settings['client_secret'];
    }

    /**
     * {@inheritDoc}
     */
    public function supports_recurring(): bool {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function supports_partial_capture(): bool {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function supports_partial_refund(): bool {
        return true;
    }

    /**
     * Whether PayPal takes a currency. Three it takes only from accounts in their own country, so they are left out.
     *
     * @param string $currency ISO 4217 code, upper case.
     * @return bool
     */
    public function supports_currency( string $currency ): bool {
        $currencies = array( 'AUD', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'HUF', 'ILS', 'JPY', 'MXN', 'NOK', 'NZD', 'PHP', 'PLN', 'SEK', 'SGD', 'THB', 'TWD', 'USD' );

        // A store in Brazil, China or Malaysia may well have such an account.
        if ( \VuloCart\Currency::code() === $currency ) {
            $currencies = array_merge( $currencies, array( 'BRL', 'CNY', 'MYR' ) );
        }

        /**
         * `vulocart_paypal_currencies` - the currencies PayPal is offered for.
         *
         * @param string[] $currencies ISO 4217 codes.
         */
        return in_array( $currency, (array) apply_filters( 'vulocart_paypal_currencies', $currencies ), true );
    }

    /**
     * PayPal's API host: sandbox or live.
     *
     * @return string
     */
    protected function base_url(): string {
        return self::settings()['sandbox'] ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    /**
     * An OAuth access token, cached until shortly before it expires.
     *
     * @return string|null Null when PayPal refused the credentials or could not be reached.
     */
    protected function access_token() {
        $settings  = self::settings();
        $cache_key = 'vulocart_paypal_token_' . md5( $settings['client_id'] . ( $settings['sandbox'] ? 'sandbox' : 'live' ) );
        $cached    = get_transient( $cache_key );

        if ( $cached ) {
            return (string) $cached;
        }

        $response = wp_remote_post(
            $this->base_url() . '/v1/oauth2/token',
            array(
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode( $settings['client_id'] . ':' . $settings['client_secret'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PayPal's documented HTTP Basic auth, not obfuscation.
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ),
                'body'    => array( 'grant_type' => 'client_credentials' ),
                'timeout' => 30,
            )
        );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( empty( $data['access_token'] ) ) {
            return null;
        }

        set_transient( $cache_key, $data['access_token'], max( 60, (int) ( $data['expires_in'] ?? 300 ) - 60 ) );

        return (string) $data['access_token'];
    }

    /**
     * A JSON request to PayPal's API.
     *
     * @param string                    $method  HTTP method.
     * @param string                    $path    Path under the API host.
     * @param array<string, mixed>|null $body    JSON body, or null for none.
     * @param array<string, string>     $headers More headers, such as `PayPal-Request-Id`.
     * @return array{success: bool, data: array<string, mixed>}
     */
    protected function request( string $method, string $path, $body = null, array $headers = array() ): array {
        $token = $this->access_token();

        if ( ! $token ) {
            return array(
                'success' => false,
                'data'    => array( 'message' => __( 'Could not sign in to PayPal. Check the client ID and secret.', 'vulocart' ) ),
            );
        }

        $args = array(
            'method'  => $method,
            'headers' => $headers + array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ),
            'timeout' => 30,
        );

        if ( null !== $body ) {
            $args['body'] = wp_json_encode( $body );
        }

        return JsonRequest::send( $this->base_url() . $path, $args, static fn( $message ) => array( 'message' => $message ) );
    }

    /**
     * Currencies PayPal refuses decimals for, although HUF and TWD have them.
     */
    const WHOLE_UNITS = array( 'HUF', 'JPY', 'TWD' );

    /**
     * An amount in PayPal's format: a decimal string with the currency's decimals ("12.50", "1500" for JPY).
     *
     * @param float  $amount   Amount.
     * @param string $currency ISO 4217 code.
     * @return array{currency_code: string, value: string}
     */
    protected function money( float $amount, string $currency ): array {
        $code     = strtoupper( $currency );
        $decimals = in_array( $code, self::WHOLE_UNITS, true ) ? 0 : \VuloCart\Currency::decimals( $code );

        return array(
            'currency_code' => $code,
            'value'         => number_format( $amount, $decimals, '.', '' ),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function authorize( PaymentContext $context ): PaymentResult {
        // Second call: the buyer approved the order in PayPal's window.
        if ( ! empty( $context->payment_data['order_id'] ) ) {
            $action = $context->capture_immediately ? 'capture' : 'authorize';
            $path   = '/v2/checkout/orders/' . rawurlencode( (string) $context->payment_data['order_id'] );
            $result = $this->order_response_to_result( $this->request( 'POST', $path . '/' . $action ) );

            // PayPal may answer without saying what became of the money: read the order back.
            if ( PaymentResult::REQUIRES_ACTION === $result->status && empty( $result->raw['purchase_units'][0]['payments'] ) ) {
                $read = $this->order_response_to_result( $this->request( 'GET', $path ) );

                return $read->gateway_transaction_id ? $read : $result;
            }

            return $result;
        }

        $result = $this->request(
            'POST',
            '/v2/checkout/orders',
            $this->order_body(
                array(
                    'intent'         => $context->capture_immediately ? 'CAPTURE' : 'AUTHORIZE',
                    'purchase_units' => array(
                        array(
                            'custom_id' => $context->order_id ? (string) $context->order_id : null,
                            'amount'    => $this->money( $context->amount, $context->currency ),
                        ),
                    ),
                ),
                $context
            )
        );

        if ( ! $result['success'] ) {
            return PaymentResult::failed( isset( $result['data']['message'] ) ? (string) $result['data']['message'] : __( 'PayPal could not start this payment.', 'vulocart' ), $result['data'] );
        }

        $order_id = isset( $result['data']['id'] ) ? (string) $result['data']['id'] : null;

        return new PaymentResult( true, PaymentResult::REQUIRES_ACTION, $order_id, 0.0, 0.0, 0.0, $order_id, null, $result['data'] );
    }

    /**
     * What a new PayPal order is made of. Pro adds that the buyer's PayPal account is kept for renewals.
     *
     * @param array<string, mixed> $body    Fields of the order.
     * @param PaymentContext       $context What is being paid.
     * @return array<string, mixed>
     */
    protected function order_body( array $body, PaymentContext $context ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- for a class that extends this one.
        return $body;
    }

    /**
     * Converts a PayPal order response into a `PaymentResult`. A PayPal order is `COMPLETED` once it was processed, also
     * when the money was declined or is still clearing, so the capture or authorization under it decides.
     *
     * @param array{success: bool, data: array<string, mixed>} $result A `request()` result.
     * @return PaymentResult
     */
    protected function order_response_to_result( array $result ): PaymentResult {
        if ( ! $result['success'] ) {
            $message = isset( $result['data']['message'] ) ? (string) $result['data']['message'] : __( 'The PayPal payment could not be completed.', 'vulocart' );

            return PaymentResult::failed( $message, $result['data'] );
        }

        $order    = $result['data'];
        $order_id = isset( $order['id'] ) ? (string) $order['id'] : null;
        $payments = $order['purchase_units'][0]['payments'] ?? array();
        $payment  = $this->deciding_payment( $payments['captures'] ?? array() );
        $payment  = $payment ? $payment : $this->deciding_payment( $payments['authorizations'] ?? array() );
        $amount   = (float) ( $payment['amount']['value'] ?? 0 );

        switch ( $payment['status'] ?? '' ) {
            case 'COMPLETED':
            case 'PARTIALLY_REFUNDED':
                return new PaymentResult( true, PaymentResult::CAPTURED, $order_id, 0.0, $amount, 0.0, null, null, $order );
            case 'REFUNDED':
                return new PaymentResult( true, PaymentResult::REFUNDED, $order_id, 0.0, 0.0, $amount, null, null, $order );
            case 'CREATED':
                return new PaymentResult( true, PaymentResult::AUTHORIZED, $order_id, $amount, 0.0, 0.0, null, null, $order );
            case 'VOIDED':
            case 'EXPIRED':
                return new PaymentResult( true, PaymentResult::CANCELED, $order_id, 0.0, 0.0, 0.0, null, null, $order );
            case 'DECLINED':
            case 'DENIED':
            case 'FAILED':
                // `success` says PayPal's answer was read, not that the buyer paid: a webhook with this news is accepted.
                return new PaymentResult( true, PaymentResult::FAILED, $order_id, 0.0, 0.0, 0.0, null, __( 'PayPal declined this payment. Try again or choose another way to pay.', 'vulocart' ), $order );
        }

        // Not approved yet, or PENDING: an eCheck or a review PayPal reports the end of by webhook.
        return new PaymentResult( true, PaymentResult::REQUIRES_ACTION, $order_id, 0.0, 0.0, 0.0, $order_id, null, $order );
    }

    /**
     * The capture (or authorization) that says how a PayPal order stands. A declined try can sit next to a later one
     * that worked, so one that took or holds money comes first, then the newest.
     *
     * @param array<int, array<string, mixed>> $payments Captures or authorizations under one order.
     * @return array<string, mixed>|null
     */
    private function deciding_payment( array $payments ) {
        foreach ( $payments as $payment ) {
            if ( in_array( $payment['status'] ?? '', array( 'COMPLETED', 'PARTIALLY_REFUNDED', 'REFUNDED', 'CREATED' ), true ) ) {
                return $payment;
            }
        }

        return $payments ? end( $payments ) : null;
    }

    /**
     * The id of the authorization or capture that counts under a PayPal order.
     *
     * @param string $order_id  PayPal order id.
     * @param string $node_type 'authorizations' or 'captures'.
     * @return string|null
     */
    private function child_resource_id( string $order_id, string $node_type ) {
        $result = $this->request( 'GET', '/v2/checkout/orders/' . rawurlencode( $order_id ) );

        $payment = $this->deciding_payment( $result['data']['purchase_units'][0]['payments'][ $node_type ] ?? array() );

        return $payment['id'] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function capture( string $gateway_transaction_id, $amount, PaymentContext $context ): PaymentResult {
        $authorization_id = $this->child_resource_id( $gateway_transaction_id, 'authorizations' );

        if ( ! $authorization_id ) {
            return PaymentResult::failed( __( 'No PayPal authorization was found for this order.', 'vulocart' ) );
        }

        $body   = null !== $amount ? array( 'amount' => $this->money( (float) $amount, $context->currency ) ) : null;
        $result = $this->request( 'POST', '/v2/payments/authorizations/' . rawurlencode( $authorization_id ) . '/capture', $body );

        if ( ! $result['success'] ) {
            return PaymentResult::failed( isset( $result['data']['message'] ) ? (string) $result['data']['message'] : __( 'PayPal could not capture this payment.', 'vulocart' ), $result['data'] );
        }

        $status = (string) ( $result['data']['status'] ?? 'COMPLETED' );

        if ( in_array( $status, array( 'DECLINED', 'FAILED' ), true ) ) {
            return PaymentResult::failed( __( 'PayPal could not capture this payment.', 'vulocart' ), $result['data'] );
        }

        if ( 'PENDING' === $status ) {
            // Still clearing: PayPal's webhook reports the end.
            return new PaymentResult( true, PaymentResult::REQUIRES_ACTION, $gateway_transaction_id, $context->amount, 0.0, 0.0, null, null, $result['data'] );
        }

        $captured = isset( $result['data']['amount']['value'] ) ? (float) $result['data']['amount']['value'] : (float) $amount;

        return new PaymentResult( true, PaymentResult::CAPTURED, $gateway_transaction_id, 0.0, $captured, 0.0, null, null, $result['data'] );
    }

    /**
     * {@inheritDoc}
     */
    public function refund( string $gateway_transaction_id, $amount, PaymentContext $context ): PaymentResult {
        $capture_id = $this->child_resource_id( $gateway_transaction_id, 'captures' );

        if ( ! $capture_id ) {
            return PaymentResult::failed( __( 'No PayPal capture was found for this order.', 'vulocart' ) );
        }

        $body   = null !== $amount ? array( 'amount' => $this->money( (float) $amount, $context->currency ) ) : null;
        $result = $this->request( 'POST', '/v2/payments/captures/' . rawurlencode( $capture_id ) . '/refund', $body );

        if ( ! $result['success'] || in_array( $result['data']['status'] ?? '', array( 'FAILED', 'CANCELLED' ), true ) ) {
            return PaymentResult::failed( isset( $result['data']['message'] ) ? (string) $result['data']['message'] : __( 'PayPal could not refund this payment.', 'vulocart' ), $result['data'] );
        }

        $refunded = isset( $result['data']['amount']['value'] ) ? (float) $result['data']['amount']['value'] : (float) $amount;

        return new PaymentResult( true, PaymentResult::REFUNDED, $gateway_transaction_id, 0.0, 0.0, $refunded, null, null, $result['data'] );
    }

    /**
     * {@inheritDoc}
     */
    public function cancel( string $gateway_transaction_id, PaymentContext $context ): PaymentResult {
        $authorization_id = $this->child_resource_id( $gateway_transaction_id, 'authorizations' );

        if ( ! $authorization_id ) {
            return PaymentResult::failed( __( 'No PayPal authorization was found for this order.', 'vulocart' ) );
        }

        $result = $this->request( 'POST', '/v2/payments/authorizations/' . rawurlencode( $authorization_id ) . '/void' );

        if ( ! $result['success'] ) {
            return PaymentResult::failed( __( 'PayPal could not void this authorization.', 'vulocart' ), $result['data'] );
        }

        return new PaymentResult( true, PaymentResult::CANCELED, $gateway_transaction_id );
    }

    /**
     * {@inheritDoc}
     *
     * Verified by PayPal itself (`/v1/notifications/verify-webhook-signature`) against the webhook id from the
     * PayPal developer dashboard. The event's order is then read back from PayPal rather than trusted from the body.
     */
    public function handle_webhook( \WP_REST_Request $request ): PaymentResult {
        $webhook_id = self::settings()['webhook_id'];
        $payload    = json_decode( $request->get_body(), true );

        if ( '' === $webhook_id || ! is_array( $payload ) ) {
            return PaymentResult::failed( 'PayPal webhook id not configured, or malformed payload.' );
        }

        $verification = $this->request(
            'POST',
            '/v1/notifications/verify-webhook-signature',
            array(
                'transmission_id'   => $request->get_header( 'paypal-transmission-id' ),
                'transmission_time' => $request->get_header( 'paypal-transmission-time' ),
                'cert_url'          => $request->get_header( 'paypal-cert-url' ),
                'auth_algo'         => $request->get_header( 'paypal-auth-algo' ),
                'transmission_sig'  => $request->get_header( 'paypal-transmission-sig' ),
                'webhook_id'        => $webhook_id,
                'webhook_event'     => $payload,
            )
        );

        if ( ! $verification['success'] || 'SUCCESS' !== ( $verification['data']['verification_status'] ?? '' ) ) {
            return PaymentResult::failed( 'PayPal webhook signature verification failed.' );
        }

        $event_type = (string) ( $payload['event_type'] ?? '' );

        if ( 0 !== strpos( $event_type, 'CHECKOUT.ORDER.' ) && 0 !== strpos( $event_type, 'PAYMENT.CAPTURE.' ) && 0 !== strpos( $event_type, 'PAYMENT.AUTHORIZATION.' ) ) {
            return new PaymentResult( true, PaymentResult::REQUIRES_ACTION, null );
        }

        $resource = is_array( $payload['resource'] ?? null ) ? $payload['resource'] : array();
        $order_id = $resource['supplementary_data']['related_ids']['order_id'] ?? ( $resource['id'] ?? null );

        if ( ! $order_id ) {
            return new PaymentResult( true, PaymentResult::REQUIRES_ACTION, null );
        }

        return $this->order_response_to_result( $this->request( 'GET', '/v2/checkout/orders/' . rawurlencode( (string) $order_id ) ) );
    }
}
