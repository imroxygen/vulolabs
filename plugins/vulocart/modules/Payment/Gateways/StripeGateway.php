<?php
/**
 * StripeGateway class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Gateways;

use VuloCart\Payment\Domain\PaymentContext;
use VuloCart\Payment\Domain\PaymentGatewayInterface;
use VuloCart\Payment\Domain\PaymentResult;
use VuloCart\Currency;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Card payments through Stripe, for one-time payments.
 *
 * Talks to Stripe's REST API with `wp_remote_request()`, without the `stripe-php` SDK (which could conflict with
 * other plugins' copies). Amounts are converted to Stripe's smallest currency unit here (`to_minor_unit()`: cents, whole
 * yen, thousandths of a dinar); `PaymentContext` and `PaymentResult` stay in the site's normal decimal unit.
 *
 * The flow (see `PaymentGatewayInterface`): the checkout's card form (Stripe Elements, so card details go from the
 * shopper's browser to Stripe and never touch this site) creates a PaymentMethod, then calls `POST /payment/intent`
 * with its id. `authorize()` creates and confirms a PaymentIntent in one call. A 3-D Secure challenge comes back as
 * `requires_action` with the intent's `client_secret`; the form finishes it with `stripe.confirmCardPayment()` and
 * calls `POST /payment/intent` again with the intent id. Stripe's webhook (`payment_intent.*`) is the source of truth
 * after that; see `handle_webhook()`.
 *
 * Saving a card for later off-session charges (subscription renewals) is VuloCart Pro's: its Stripe module extends
 * this class and adds the customer and saved card in `intent_body()`.
 *
 * @class       StripeGateway class
 * @version     1.0.0
 * @author      VuloLabs
 */
class StripeGateway implements PaymentGatewayInterface {

    /**
     * {@inheritDoc}
     */
    public function get_id(): string {
        return 'stripe';
    }

    /**
     * {@inheritDoc}
     */
    public function get_label(): string {
        return __( 'Credit or debit card', 'vulocart' );
    }

    /**
     * This gateway's settings (Settings → Payments → Stripe).
     *
     * @return array{enabled: bool, publishable_key: string, secret_key: string, webhook_secret: string}
     */
    public static function settings(): array {
        $settings = wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );

        return array(
            'enabled'         => ! empty( $settings['enable_stripe'] ),
            'publishable_key' => trim( (string) $settings['stripe_publishable_key'] ),
            'secret_key'      => trim( (string) $settings['stripe_secret_key'] ),
            'webhook_secret'  => trim( (string) $settings['stripe_webhook_secret'] ),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function is_configured(): bool {
        $settings = self::settings();

        return $settings['enabled'] && '' !== $settings['publishable_key'] && '' !== $settings['secret_key'];
    }

    /**
     * {@inheritDoc}
     *
     * Free charges a card once. VuloCart Pro's Stripe module keeps the card for renewals and answers true.
     */
    public function supports_recurring(): bool {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function supports_partial_capture(): bool {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function supports_partial_refund(): bool {
        return true;
    }

    /**
     * Stripe's exceptions: currencies without decimals that Stripe still takes in hundredths, always ending in 00.
     */
    const HUNDREDTHS_WITHOUT_DECIMALS = array( 'ISK', 'UGX' );

    /**
     * How many of Stripe's units make one unit of a currency: 1 for the yen and other currencies without decimals,
     * 1000 for three-decimal dinars, 100 for the rest (and for ISK and UGX, see HUNDREDTHS_WITHOUT_DECIMALS).
     *
     * @param string $currency ISO 4217 code.
     * @return int
     */
    protected function minor_factor( string $currency ): int {
        if ( in_array( strtoupper( $currency ), self::HUNDREDTHS_WITHOUT_DECIMALS, true ) ) {
            return 100;
        }

        return (int) pow( 10, Currency::decimals( $currency ) );
    }

    /**
     * Converts a site-decimal amount to Stripe's smallest unit: 12.50 USD is 1250, 1500 JPY is 1500, 1.250 KWD is 1250.
     * Stripe wants three-decimal amounts to end in 0, so those are rounded to the nearest ten.
     *
     * @param float  $amount   Amount in the site's normal decimal unit.
     * @param string $currency ISO 4217 code.
     * @return int
     */
    protected function to_minor_unit( float $amount, string $currency ): int {
        $factor = $this->minor_factor( $currency );

        if ( (int) pow( 10, Currency::decimals( $currency ) ) !== $factor ) {
            // ISK, UGX: whole units, sent in hundredths.
            return (int) round( $amount ) * $factor;
        }

        $minor = (int) round( $amount * $factor );

        return 1000 === $factor ? (int) round( $minor / 10 ) * 10 : $minor;
    }

    /**
     * Converts an amount in Stripe's smallest unit back to the site's decimal unit.
     *
     * @param int|float|string $minor    Amount from Stripe.
     * @param string           $currency ISO 4217 code.
     * @return float
     */
    protected function from_minor_unit( $minor, string $currency ): float {
        return Currency::round( (float) $minor / $this->minor_factor( $currency ), $currency );
    }

    /**
     * A request to Stripe's API, signed with the secret key.
     *
     * @param string               $method 'GET' or 'POST'.
     * @param string               $path   Path under `https://api.stripe.com/v1/`.
     * @param array<string, mixed> $body   Form body (Stripe's API is form-encoded, not JSON).
     * @return array{success: bool, data: array<string, mixed>}
     */
    protected function request( string $method, string $path, array $body = array() ): array {
        $args = array(
            'method'  => $method,
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode( self::settings()['secret_key'] . ':' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stripe's documented HTTP Basic auth, not obfuscation.
            ),
            'timeout' => 30,
        );

        if ( ! empty( $body ) ) {
            // http_build_query() nests arrays the way Stripe expects (metadata[key]=value).
            $args['body'] = http_build_query( $body, '', '&' );
        }

        $response = wp_remote_request( 'https://api.stripe.com/v1/' . $path, $args );

        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'data'    => array( 'error' => array( 'message' => $response->get_error_message() ) ),
            );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        return array(
            'success' => $code >= 200 && $code < 300,
            'data'    => is_array( $data ) ? $data : array(),
        );
    }

    /**
     * The PaymentIntent to create, before it is sent. VuloCart Pro's Stripe module adds the Stripe customer and a
     * saved card here.
     *
     * @param array<string, mixed> $body    PaymentIntent fields.
     * @param PaymentContext       $context What is being paid.
     * @return array<string, mixed>
     */
    protected function intent_body( array $body, PaymentContext $context ): array {
        unset( $context );

        return $body;
    }

    /**
     * {@inheritDoc}
     */
    public function authorize( PaymentContext $context ): PaymentResult {
        // The second call, after a 3-D Secure challenge was finished in the browser: read the intent back.
        if ( ! empty( $context->payment_data['payment_intent_id'] ) && empty( $context->payment_data['payment_method_id'] ) ) {
            return $this->intent_response_to_result( $this->request( 'GET', 'payment_intents/' . rawurlencode( (string) $context->payment_data['payment_intent_id'] ) ) );
        }

        $body = array(
            'amount'                    => $this->to_minor_unit( $context->amount, $context->currency ),
            'currency'                  => strtolower( $context->currency ),
            'capture_method'            => $context->capture_immediately ? 'automatic' : 'manual',
            'description'               => $context->description ? $context->description : 'VuloCart order',
            'metadata'                  => array_merge( array( 'vulocart_order_id' => (string) $context->order_id ), $context->metadata ),
            'automatic_payment_methods' => array(
                'enabled'         => 'true',
                'allow_redirects' => 'never',
            ),
        );

        if ( $context->customer_email ) {
            $body['receipt_email'] = $context->customer_email;
        }

        if ( ! empty( $context->payment_data['payment_method_id'] ) ) {
            $body['payment_method'] = (string) $context->payment_data['payment_method_id'];
            $body['confirm']        = 'true';
        }

        return $this->intent_response_to_result( $this->request( 'POST', 'payment_intents', $this->intent_body( $body, $context ) ) );
    }

    /**
     * Converts a PaymentIntent response into a `PaymentResult`.
     *
     * @param array{success: bool, data: array<string, mixed>} $result A `request()` result.
     * @return PaymentResult
     */
    protected function intent_response_to_result( array $result ): PaymentResult {
        if ( ! $result['success'] ) {
            $message = isset( $result['data']['error']['message'] ) ? (string) $result['data']['error']['message'] : __( 'The card payment could not be completed.', 'vulocart' );

            return PaymentResult::failed( $message, $result['data'] );
        }

        $intent        = $result['data'];
        $status        = isset( $intent['status'] ) ? (string) $intent['status'] : '';
        $intent_id     = isset( $intent['id'] ) ? (string) $intent['id'] : null;
        $client_secret = isset( $intent['client_secret'] ) ? (string) $intent['client_secret'] : null;
        $currency      = isset( $intent['currency'] ) ? (string) $intent['currency'] : '';
        $received      = isset( $intent['amount_received'] ) ? $this->from_minor_unit( $intent['amount_received'], $currency ) : 0.0;
        $amount        = isset( $intent['amount'] ) ? $this->from_minor_unit( $intent['amount'], $currency ) : 0.0;

        switch ( $status ) {
            case 'succeeded':
                return new PaymentResult( true, PaymentResult::CAPTURED, $intent_id, 0.0, $received, 0.0, null, null, $intent );
            case 'requires_capture':
                return new PaymentResult( true, PaymentResult::AUTHORIZED, $intent_id, $amount, 0.0, 0.0, null, null, $intent );
            case 'canceled':
                return new PaymentResult( true, PaymentResult::CANCELED, $intent_id, 0.0, 0.0, 0.0, null, null, $intent );
            default:
                // requires_action, requires_confirmation, processing: the browser has something left to do, or Stripe does.
                return new PaymentResult( true, PaymentResult::REQUIRES_ACTION, $intent_id, 0.0, 0.0, 0.0, $client_secret, null, $intent );
        }
    }

    /**
     * {@inheritDoc}
     */
    public function capture( string $gateway_transaction_id, $amount, PaymentContext $context ): PaymentResult {
        $body = null !== $amount ? array( 'amount_to_capture' => $this->to_minor_unit( (float) $amount, $context->currency ) ) : array();

        return $this->intent_response_to_result( $this->request( 'POST', 'payment_intents/' . rawurlencode( $gateway_transaction_id ) . '/capture', $body ) );
    }

    /**
     * {@inheritDoc}
     */
    public function refund( string $gateway_transaction_id, $amount, PaymentContext $context ): PaymentResult {
        $body = array( 'payment_intent' => $gateway_transaction_id );

        if ( null !== $amount ) {
            $body['amount'] = $this->to_minor_unit( (float) $amount, $context->currency );
        }

        $result = $this->request( 'POST', 'refunds', $body );

        if ( ! $result['success'] || in_array( $result['data']['status'] ?? '', array( 'failed', 'canceled' ), true ) ) {
            $message = isset( $result['data']['error']['message'] ) ? (string) $result['data']['error']['message'] : __( 'The refund could not be completed.', 'vulocart' );

            return PaymentResult::failed( $message, $result['data'] );
        }

        $refunded = isset( $result['data']['amount'] ) ? $this->from_minor_unit( $result['data']['amount'], isset( $result['data']['currency'] ) ? (string) $result['data']['currency'] : $context->currency ) : (float) $amount;

        return new PaymentResult( true, PaymentResult::REFUNDED, $gateway_transaction_id, 0.0, 0.0, $refunded, null, null, $result['data'] );
    }

    /**
     * {@inheritDoc}
     */
    public function cancel( string $gateway_transaction_id, PaymentContext $context ): PaymentResult {
        return $this->intent_response_to_result( $this->request( 'POST', 'payment_intents/' . rawurlencode( $gateway_transaction_id ) . '/cancel' ) );
    }

    /**
     * {@inheritDoc}
     *
     * Verified per Stripe's documented scheme: the `Stripe-Signature` header is `t={timestamp},v1={signature}`, the
     * signature is `hash_hmac( 'sha256', "{t}.{raw body}", webhook secret )`, compared in constant time. An event
     * older than five minutes is refused, so a captured request can't be replayed.
     */
    public function handle_webhook( \WP_REST_Request $request ): PaymentResult {
        $secret  = self::settings()['webhook_secret'];
        $header  = (string) $request->get_header( 'stripe-signature' );
        $payload = $request->get_body();

        if ( '' === $secret || '' === $header ) {
            return PaymentResult::failed( 'Stripe webhook secret not configured, or no signature header present.' );
        }

        $parts = array();
        foreach ( explode( ',', $header ) as $part ) {
            $pair = explode( '=', $part, 2 );
            if ( 2 === count( $pair ) && ! isset( $parts[ $pair[0] ] ) ) {
                $parts[ $pair[0] ] = $pair[1];
            }
        }

        if ( empty( $parts['t'] ) || empty( $parts['v1'] ) ) {
            return PaymentResult::failed( 'Malformed Stripe-Signature header.' );
        }

        if ( abs( time() - (int) $parts['t'] ) > 5 * MINUTE_IN_SECONDS ) {
            return PaymentResult::failed( 'Stripe webhook timestamp is too old.' );
        }

        if ( ! hash_equals( hash_hmac( 'sha256', $parts['t'] . '.' . $payload, $secret ), $parts['v1'] ) ) {
            return PaymentResult::failed( 'Stripe webhook signature verification failed.' );
        }

        $event = json_decode( $payload, true );

        if ( ! is_array( $event ) || empty( $event['data']['object'] ) ) {
            return PaymentResult::failed( 'Malformed Stripe webhook payload.' );
        }

        // Only PaymentIntent events change a payment; others are acknowledged so Stripe doesn't retry them.
        if ( 0 !== strpos( (string) ( $event['type'] ?? '' ), 'payment_intent.' ) ) {
            return new PaymentResult( true, PaymentResult::REQUIRES_ACTION, null );
        }

        return $this->intent_response_to_result(
            array(
                'success' => true,
                'data'    => $event['data']['object'],
            )
        );
    }
}
