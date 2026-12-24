<?php
/**
 * OrderPayments class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Application;

use VuloCart\Currency;
use VuloCart\Infrastructure\Lock;
use VuloCart\Order\Domain\FulfillmentStatus;
use VuloCart\Order\Domain\Order;
use VuloCart\Order\Domain\PaymentStatus;
use VuloCart\Payment\Domain\PaymentResult;
use VuloCart\Payment\Infrastructure\WPDBTransactionLedger;

defined( 'ABSPATH' ) || exit;

/**
 * Pays for an order that already exists: one the store wrote by hand, a subscription renewal, or a payment that failed.
 *
 * The gateways' forms are the checkout's own. A form knows one thing about what it pays for, the cart token it sends to
 * `POST /payment/intent`; here it gets a pay token (`order-{id}-{signature}`) in its place, and the route hands the
 * request to pay(). The amount is always the order's total, read on the server. The pay token only lets its holder pay
 * that order, so the account page can hand it out without the order's access token.
 *
 * The order is marked paid in the same request that takes the payment, or by the gateway's webhook (settle()) when the
 * customer's browser never came back. A payment that can no longer be used, because the order was paid in another
 * window or changed, is returned.
 *
 * @class       OrderPayments class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderPayments {

    /**
     * What a pay token starts with.
     *
     * @var string
     */
    const PREFIX = 'order-';

    /**
     * Free's payment methods that take no money online.
     *
     * @var string[]
     */
    const OFFLINE = array( 'manual', 'bank-transfer', 'cash-on-delivery' );

    /**
     * Talks to the gateways.
     *
     * @var PaymentService
     */
    private $payments;

    /**
     * Knows every payment.
     *
     * @var WPDBTransactionLedger
     */
    private $ledger;

    /**
     * OrderPayments constructor.
     *
     * @param PaymentService        $payments Talks to the gateways.
     * @param WPDBTransactionLedger $ledger   Knows every payment.
     */
    public function __construct( PaymentService $payments, WPDBTransactionLedger $ledger ) {
        $this->payments = $payments;
        $this->ledger   = $ledger;
    }

    /**
     * The token that lets its holder pay an order.
     *
     * @param Order $order The order.
     * @return string
     */
    public function token_for( Order $order ): string {
        return self::PREFIX . (int) $order->id . '-' . substr( hash_hmac( 'sha256', 'vulocart_pay|' . (int) $order->id . '|' . $order->access_token, wp_salt() ), 0, 32 );
    }

    /**
     * Whether a cart token is a pay token.
     *
     * @param string $token Token from a request or the ledger.
     * @return bool
     */
    public function is_pay_token( string $token ): bool {
        return 1 === preg_match( '/^' . self::PREFIX . '\d+-[a-f0-9]{32}$/', $token );
    }

    /**
     * The order a pay token is for.
     *
     * @param string $token Pay token.
     * @return Order|null
     */
    private function order_for( string $token ): ?Order {
        if ( ! $this->is_pay_token( $token ) || ! isset( VuloCart()->order_service ) ) {
            return null;
        }

        $order = VuloCart()->order_service->get_order( (int) explode( '-', $token )[1] );

        return $order && hash_equals( $this->token_for( $order ), $token ) ? $order : null;
    }

    /**
     * Why an order cannot be paid online, or null when it can.
     *
     * @param Order $order The order.
     * @return string|null
     */
    private function problem( Order $order ): ?string {
        if ( in_array( $order->payment_status, array( PaymentStatus::PAID, PaymentStatus::REFUNDED ), true ) ) {
            return __( 'This order is already paid.', 'vulocart' );
        }

        // Held by the gateway until the store captures it, or a bank payment that is still clearing.
        if ( PaymentStatus::PENDING === $order->payment_status && $order->gateway_transaction_id ) {
            return __( 'A payment for this order is already being processed.', 'vulocart' );
        }

        // A draft is the store's own until it asks the customer to pay for it.
        $is_unsent_draft = FulfillmentStatus::DRAFT === $order->fulfillment_status && empty( $order->meta['payment_requests'] );

        return $is_unsent_draft || FulfillmentStatus::CANCELLED === $order->fulfillment_status || (float) $order->total <= 0
            ? __( 'This order cannot be paid.', 'vulocart' )
            : null;
    }

    /**
     * Every payment method that takes no money online, also those of modules.
     *
     * @return string[]
     */
    public static function offline_ids(): array {
        /**
         * `vulocart_offline_payment_methods` - the payment methods that take no money online, so an order that already
         * exists cannot be paid with them. A module adds its own.
         *
         * @param string[] $ids Payment method ids.
         */
        return (array) apply_filters( 'vulocart_offline_payment_methods', self::OFFLINE );
    }

    /**
     * The payment methods that take money online.
     *
     * @param Order $order The order to pay.
     * @return array<int, array{id: string, label: string, supports_recurring: bool}>
     */
    private function online_methods( Order $order ): array {
        $offline = self::offline_ids();

        return array_values( array_filter( $this->payments->get_available_methods( $order->currency ), static fn( $method ) => ! in_array( $method['id'], $offline, true ) ) );
    }

    /**
     * What the account page needs to take a payment for an order.
     *
     * @param Order $order The order.
     * @return array<string, mixed>|null Null when there is nothing to pay, or no way to pay it.
     */
    public function offer( Order $order ): ?array {
        if ( null !== $this->problem( $order ) ) {
            return null;
        }

        $settings     = wp_parse_args( get_option( \VuloCart\Utill::SETTINGS_KEY, array() ), \VuloCart\Utill::SETTINGS_DEFAULTS );
        $instructions = ! empty( $settings['enable_bank_transfer'] ) ? trim( (string) $settings['bank_transfer_instructions'] ) : '';

        /** This filter is documented in modules/Payment/Rest.php */
        $methods = array_values( (array) apply_filters( 'vulocart_checkout_payment_methods', $this->online_methods( $order ), null ) );

        if ( ! $methods && '' === $instructions ) {
            return null;
        }

        /**
         * `vulocart_order_payment_offer` - what the customer is shown when they pay for an existing order. Add a `note`
         * to tell them something first (that a renewal's card is kept for the next ones).
         *
         * @param array<string, mixed> $offer `token`, `amount`, `currency`, `methods`, `bank_transfer`, `note`.
         * @param Order                $order The order.
         */
        return (array) apply_filters(
            'vulocart_order_payment_offer',
            array(
                'token'         => $this->token_for( $order ),
                'amount'        => (float) $order->total,
                'currency'      => $order->currency,
                'methods'       => $methods,
                'bank_transfer' => $instructions,
                'note'          => '',
            ),
            $order
        );
    }

    /**
     * The link that opens an order ready to be paid.
     *
     * @param Order $order The order.
     * @return string Empty when the store has no account page or takes no online payments.
     */
    public function link( Order $order ): string {
        $url = $this->online_methods( $order ) ? \VuloCart\Notifications\OrderEmails::account_link( $order ) : '';

        return '' === $url ? '' : add_query_arg( 'pay', '1', $url );
    }

    /**
     * Starts or finishes a payment for an order: `POST /payment/intent` with a pay token.
     *
     * @param string               $token        Pay token.
     * @param string               $gateway_id   Gateway id.
     * @param array<string, mixed> $payment_data What the storefront sent for the gateway.
     * @return array<string, mixed>|\WP_Error The same answer as for a cart.
     */
    public function pay( string $token, string $gateway_id, array $payment_data ) {
        $lock = 'checkout_' . $token;

        // One payment at a time. The hourly job that returns unused payments waits for the same lock.
        if ( ! Lock::acquire( $lock ) ) {
            return new \WP_Error( 'vulocart_payment_in_progress', __( 'A payment for this order is already being made. Please wait a moment.', 'vulocart' ), array( 'status' => 409 ) );
        }

        try {
            return $this->pay_locked( $token, $gateway_id, $payment_data );
        } finally {
            Lock::release( $lock );
        }
    }

    /**
     * Pays while no other request does. See pay().
     *
     * @param string               $token        Pay token.
     * @param string               $gateway_id   Gateway id.
     * @param array<string, mixed> $payment_data What the storefront sent for the gateway.
     * @return array<string, mixed>|\WP_Error
     */
    private function pay_locked( string $token, string $gateway_id, array $payment_data ) {
        $order = $this->order_for( $token );

        if ( ! $order ) {
            return new \WP_Error( 'vulocart_order_not_found', __( 'Order not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        // The gateway's webhook finished this very payment before the browser came back to do it.
        if ( $order->gateway_transaction_id && PaymentStatus::FAILED !== $order->payment_status && in_array( $order->gateway_transaction_id, $payment_data, true ) ) {
            return $this->answer( $order->gateway_transaction_id, PaymentStatus::PAID === $order->payment_status ? PaymentResult::CAPTURED : PaymentResult::AUTHORIZED, (float) $order->total );
        }

        $started = $this->payments->find_started_intent( $gateway_id, $token, $payment_data );

        if ( is_wp_error( $started ) ) {
            return $started;
        }

        $problem = $this->problem( $order );

        if ( null !== $problem ) {
            return $this->refuse( $problem, $started ? (string) $started['gateway_transaction_id'] : '', $token );
        }

        if ( ! in_array( $gateway_id, array_column( $this->online_methods( $order ), 'id' ), true ) ) {
            return new \WP_Error( 'vulocart_unknown_payment_gateway', __( 'That payment method is not available.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $amount = $started ? (float) $started['amount'] : Currency::round( (float) $order->total, (string) $order->currency );
        $result = $this->payments->create_intent(
            $gateway_id,
            $token,
            $amount,
            (string) $order->currency,
            array(
                'order_id'       => (int) $order->id,
                'customer_email' => $order->customer_email,
                'customer_name'  => $order->customer_name,
                'payment_data'   => $payment_data,
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $refused = in_array( $result->status, array( PaymentResult::FAILED, PaymentResult::CANCELED ), true );
        $settled = in_array( $result->status, array( PaymentResult::CAPTURED, PaymentResult::AUTHORIZED ), true );

        // After the customer's part is done (the second request), a payment that is still clearing is the order's too.
        if ( ! $refused && $result->gateway_transaction_id && ( $settled || $started ) ) {
            $problem = $this->attach( $order, (string) $result->gateway_transaction_id, $token );

            if ( null !== $problem ) {
                return $this->refuse( $problem, (string) $result->gateway_transaction_id, $token );
            }
        }

        return $this->answer( $result->gateway_transaction_id, $result->status, $amount, $result->client_secret, $result->error_message );
    }

    /**
     * Gives a payment to its order, and records on the order what became of it.
     *
     * @param Order  $order      The order.
     * @param string $payment_id The gateway's payment id.
     * @param string $token      Pay token the payment was made with.
     * @return string|null Why the payment cannot pay for this order, or null.
     */
    private function attach( Order $order, string $payment_id, string $token ): ?string {
        $check = $this->payments->check_intent_for_order( $payment_id, $token, (float) $order->total, (string) $order->currency );

        if ( is_wp_error( $check ) ) {
            return $check->get_error_message();
        }

        $result = $this->payments->finalize_intent_for_order( (int) $order->id, $payment_id );

        if ( ! $result ) {
            return __( 'The payment was not completed. Please pay again.', 'vulocart' );
        }

        $order->payment_method         = $check['gateway'];
        $order->payment_status         = $result->to_order_payment_status();
        $order->gateway_transaction_id = $payment_id;
        $order->authorized_amount      = $result->authorized_amount;
        $order->captured_amount        = $result->captured_amount;

        // A draft the customer paid for is a real order.
        if ( FulfillmentStatus::DRAFT === $order->fulfillment_status ) {
            $order->fulfillment_status = FulfillmentStatus::PENDING;
        }

        VuloCart()->order_service->apply_payment_result( $order );

        return null;
    }

    /**
     * Pays an order from its gateway's webhook, when the customer paid and their browser never came back.
     *
     * @param string $payment_id The gateway's payment id.
     * @return bool|null Null when the payment was not made for an existing order; false when it is being recorded right
     *                   now, so the gateway must send the event again.
     */
    public function settle( string $payment_id ): ?bool {
        $token = (string) current( array_filter( array_column( $this->ledger->list_by_gateway_transaction_id( $payment_id ), 'cart_token' ) ) );

        if ( ! $this->is_pay_token( $token ) ) {
            return null;
        }

        // The order is read only once the lock is held: orders are cached for the request.
        if ( ! Lock::acquire( 'checkout_' . $token, 5 ) ) {
            return false;
        }

        try {
            if ( $this->payments->get_order_id_for_payment( $payment_id ) ) {
                return true;
            }

            $order = $this->order_for( $token );

            if ( ! $order || null !== $this->problem( $order ) || null !== $this->attach( $order, $payment_id, $token ) ) {
                $this->payments->return_unused_payment( $payment_id, $token, true );
            }

            return true;
        } finally {
            Lock::release( 'checkout_' . $token );
        }
    }

    /**
     * Refuses a payment, and returns it when it was already made.
     *
     * @param string $reason     Shown to the customer.
     * @param string $payment_id The payment, or empty when none was made.
     * @param string $token      Pay token.
     * @return \WP_Error
     */
    private function refuse( string $reason, string $payment_id, string $token ): \WP_Error {
        $outcome  = '' === $payment_id ? 'none' : $this->payments->return_unused_payment( $payment_id, $token, true );
        $messages = array(
            'refunded' => __( 'Your payment has been refunded.', 'vulocart' ),
            'released' => __( 'You have not been charged.', 'vulocart' ),
            /* translators: %s: payment reference. */
            'kept'     => sprintf( __( 'We could not return your payment automatically and have told the store. Payment reference: %s', 'vulocart' ), $payment_id ),
        );

        return new \WP_Error( 'vulocart_order_not_payable', trim( $reason . ' ' . ( $messages[ $outcome ] ?? '' ) ), array( 'status' => 409 ) );
    }

    /**
     * The answer the gateways' forms expect from `POST /payment/intent`.
     *
     * @param string|null $payment_id    The gateway's payment id.
     * @param string      $status        One of PaymentResult's statuses.
     * @param float       $amount        What is being paid.
     * @param string|null $client_secret For the form to finish the payment with.
     * @param string|null $error         Why it failed.
     * @return array<string, mixed>
     */
    private function answer( $payment_id, string $status, float $amount, $client_secret = null, $error = null ): array {
        return array(
            'gateway_transaction_id' => $payment_id,
            'status'                 => $status,
            'client_secret'          => $client_secret,
            'amount'                 => $amount,
            'error_message'          => $error,
        );
    }
}
