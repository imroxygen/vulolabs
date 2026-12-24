<?php
/**
 * PaymentService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Application;

use VuloCart\Infrastructure\Lock;
use VuloCart\Payment\Domain\PaymentContext;
use VuloCart\Payment\Domain\PaymentResult;
use VuloCart\Payment\Infrastructure\WPDBTransactionLedger;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Payment module PaymentService.
 *
 * The Payment Framework's own orchestrator - the only class that talks
 * to both `GatewayRegistry` (resolve which gateway) and
 * `WPDBTransactionLedger` (record what happened). Deliberately has no
 * `use VuloCart\Order\...` anywhere in this file: `Order\Application\
 * OrderService` calls into this class (via `VuloCart()->payment_service`,
 * resolved optionally - PaymentService.php's own docblock history) and
 * applies the resulting `PaymentResult` onto its own Order object itself
 * - this class only ever returns plain results/ints/floats, never
 * mutates an order.
 *
 * Two charge paths, matching `PaymentGatewayInterface`'s own docblock:
 * - **Inline** (`authorize_for_order()`): offline gateways with nothing
 *   to confirm client-side. Order already exists; charge happens in the
 *   same request that created it.
 * - **Intent-first** (`create_intent()` + `finalize_intent_for_order()`):
 *   real gateways. The storefront calls `POST /payment/intent` against
 *   the cart *before* placing the order, gets back a `client_secret`
 *   (or equivalent) to finish confirming directly with the gateway's own
 *   JS SDK, then places the order referencing that intent's
 *   `gateway_transaction_id` - `check_intent_for_order()` first makes sure
 *   the payment is this cart's, unused and large enough, and
 *   `finalize_intent_for_order()` then gives it to the new order.
 *
 * @class       PaymentService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class PaymentService {

    /**
     * The `payment_data` fields that name a payment already started: Stripe's, PayPal's and Razorpay's.
     *
     * @var string[]
     */
    const STARTED_INTENT_KEYS = array( 'payment_intent_id', 'order_id', 'razorpay_order_id' );

    /**
     * Resolves which gateway a payment method id refers to.
     *
     * @var GatewayRegistry
     */
    private $registry;

    /**
     * Records every gateway call.
     *
     * @var WPDBTransactionLedger
     */
    private $ledger;

    /**
     * PaymentService constructor.
     *
     * @param GatewayRegistry       $registry Resolves which gateway a payment method id refers to.
     * @param WPDBTransactionLedger $ledger   Records every gateway call.
     */
    public function __construct( GatewayRegistry $registry, WPDBTransactionLedger $ledger ) {
        $this->registry = $registry;
        $this->ledger   = $ledger;
    }

    /**
     * Reads the stored settings option, defaults filled in.
     *
     * @return array Stored settings, defaults filled in for any never-saved key.
     */
    private function get_settings(): array {
        return wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );
    }

    /**
     * Every currently-usable payment method - backs `GET /payment/methods`,
     * the checkout wizard's own Payment step. A gateway with a `supports_currency()` method is left out for a currency
     * it cannot charge.
     *
     * @param string|null $currency What is paid in; null for the shopper's currency, or else the store's.
     * @return array<int, array{id: string, label: string, supports_recurring: bool}>
     */
    public function get_available_methods( ?string $currency = null ): array {
        $currency = \VuloCart\Currency::code( $currency ? $currency : \VuloCart\Currency::scope() );
        $gateways = array_filter(
            $this->registry->get_active(),
            static fn( $gateway ) => ! method_exists( $gateway, 'supports_currency' ) || $gateway->supports_currency( $currency )
        );

        return array_map(
            fn( $gateway ) => array(
                'id'                 => $gateway->get_id(),
                'label'              => $gateway->get_label(),
                'supports_recurring' => $gateway->supports_recurring(),
            ),
            array_values( $gateways )
        );
    }

    /**
     * Whether a given method id is currently offered.
     *
     * @param string $method_id A candidate method id.
     * @return bool
     */
    public function is_valid_method( string $method_id ): bool {
        foreach ( $this->get_available_methods() as $method ) {
            if ( $method['id'] === $method_id ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The payment status a new order starts at when no gateway ends up
     * running at all (Payment module inactive from the order's
     * perspective, or no payment method chosen) - the Payments tab's own
     * `default_payment_status`, same fallback `Order\Application\
     * OrderService::create_from_cart()` always had before this Framework
     * existed.
     *
     * @return string
     */
    public function get_initial_payment_status(): string {
        return (string) $this->get_settings()['default_payment_status'];
    }

    /**
     * Builds a `PaymentContext` shape shared by every entrypoint below.
     *
     * @param float                $amount   Amount to charge.
     * @param string               $currency ISO 4217 currency code.
     * @param array<string, mixed> $extra    Any of PaymentContext's other constructor args, keyed by name.
     * @return PaymentContext
     */
    private function build_context( float $amount, string $currency, array $extra = array() ): PaymentContext {
        /**
         * `vulocart_payment_context_extra` - adjust what a gateway is told before it charges, for example ask it to
         * keep the card for later off-session charges when the cart holds a subscription. `$extra` carries
         * `cart_token` (intent-first checkout) or `order_id` (inline checkout, renewals).
         *
         * @param array<string, mixed> $extra    PaymentContext fields, keyed by constructor arg name.
         * @param float                $amount   Amount to charge.
         * @param string               $currency ISO 4217 currency code.
         */
        $extra = (array) apply_filters( 'vulocart_payment_context_extra', $extra, $amount, $currency );

        return new PaymentContext(
            $amount,
            $currency,
            isset( $extra['cart_token'] ) ? $extra['cart_token'] : null,
            isset( $extra['order_id'] ) ? $extra['order_id'] : null,
            isset( $extra['customer_email'] ) ? $extra['customer_email'] : null,
            isset( $extra['customer_name'] ) ? $extra['customer_name'] : null,
            isset( $extra['description'] ) ? $extra['description'] : '',
            isset( $extra['capture_immediately'] ) ? $extra['capture_immediately'] : ( 'immediate' === $this->get_settings()['payment_capture_mode'] ),
            isset( $extra['save_payment_method'] ) ? $extra['save_payment_method'] : false,
            isset( $extra['saved_payment_method_ref'] ) ? $extra['saved_payment_method_ref'] : null,
            isset( $extra['payment_data'] ) ? $extra['payment_data'] : array(),
            isset( $extra['metadata'] ) ? $extra['metadata'] : array()
        );
    }

    /**
     * Creates (and, for gateways with nothing left to confirm, finishes)
     * a payment intent against a cart - the entrypoint behind
     * `POST /payment/intent`, called before an order exists. Records a
     * `type: 'intent'` ledger row with `order_id` still null.
     *
     * @param string               $gateway_id     A registered gateway's own id.
     * @param string               $cart_token     The cart this intent prices against.
     * @param float                $amount         Amount to authorize/capture.
     * @param string               $currency       ISO 4217 currency code.
     * @param array<string, mixed> $context_extra  Any other PaymentContext fields (customer_email, payment_data, etc.).
     * @return PaymentResult|\WP_Error
     */
    public function create_intent( string $gateway_id, string $cart_token, float $amount, string $currency, array $context_extra = array() ) {
        $gateway = $this->registry->get( $gateway_id );

        if ( ! $gateway || ! $gateway->is_configured() ) {
            return new \WP_Error( 'vulocart_unknown_payment_gateway', __( 'That payment method is not available.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $context_extra['cart_token'] = $cart_token;
        $context                     = $this->build_context( $amount, $currency, $context_extra );
        $result                      = $gateway->authorize( $context );

        $this->ledger->record(
            array(
                'cart_token'             => $cart_token,
                'gateway'                => $gateway_id,
                'type'                   => 'intent',
                'gateway_transaction_id' => $result->gateway_transaction_id,
                'status'                 => $result->status,
                // What the gateway took or holds, once it did: an order is checked against this.
                'amount'                 => $result->captured_amount ? $result->captured_amount : ( $result->authorized_amount ? $result->authorized_amount : $amount ),
                'currency'               => $currency,
                'raw_response'           => $result->raw,
            )
        );

        return $result;
    }

    /**
     * The payment a checkout is finishing (after 3-D Secure, or PayPal's window), when `payment_data` names one. Only a
     * payment this store started for the same cart, and no order has used, may be finished: anything else could be a
     * smaller payment, or one made elsewhere on the same gateway account.
     *
     * @param string               $gateway_id   A registered gateway's own id.
     * @param string               $cart_token   The cart being paid.
     * @param array<string, mixed> $payment_data What the storefront sent for the gateway.
     * @return array<string, mixed>|\WP_Error|null The payment's first ledger row; null when this starts a new payment.
     */
    public function find_started_intent( string $gateway_id, string $cart_token, array $payment_data ) {
        $row = null;

        foreach ( self::STARTED_INTENT_KEYS as $key ) {
            if ( empty( $payment_data[ $key ] ) ) {
                continue;
            }

            $rows = is_scalar( $payment_data[ $key ] ) ? $this->ledger->list_by_gateway_transaction_id( (string) $payment_data[ $key ] ) : array();

            if ( ! $rows || $gateway_id !== $rows[0]['gateway'] || ! $this->belongs_to_cart( $rows, $cart_token ) ) {
                return $this->unknown_payment();
            }

            $row = $this->first_request( $rows );
        }

        return $row;
    }

    /**
     * Checks that a payment may pay for the order about to be placed: made for this cart, not used by another order,
     * not failed or returned, in the same currency, and not smaller than the order. The cart, the address or a coupon
     * may have changed since it was made. A larger payment is accepted: the amount taken is kept on the order.
     *
     * @param string $gateway_transaction_id The payment id the storefront places the order with.
     * @param string $cart_token             The cart being ordered.
     * @param float  $total                  The order's total.
     * @param string $currency               The order's currency; empty when the cart has none.
     * @return array{gateway: string, settled: bool}|\WP_Error `settled` is false while the gateway or the bank is not done.
     */
    public function check_intent_for_order( string $gateway_transaction_id, string $cart_token, float $total, string $currency ) {
        $rows = $this->ledger->list_by_gateway_transaction_id( $gateway_transaction_id );

        if ( ! $rows || ! $this->belongs_to_cart( $rows, $cart_token ) ) {
            return $this->unknown_payment();
        }

        $state = $this->current_state( $rows );

        if ( in_array( $state['status'], array( PaymentResult::FAILED, PaymentResult::CANCELED, PaymentResult::REFUNDED ), true ) ) {
            return new \WP_Error( 'vulocart_payment_not_completed', __( 'The payment was not completed. Please pay again.', 'vulocart' ), array( 'status' => 409 ) );
        }

        $paid_currency = strtoupper( (string) $state['currency'] );

        if ( '' !== $currency && '' !== $paid_currency && strtoupper( $currency ) !== $paid_currency ) {
            return $this->unknown_payment();
        }

        // Gateways round some currencies: PayPal takes whole forints and Taiwan dollars, Stripe hundredths of a dinar.
        $rounding = in_array( $paid_currency, array( 'HUF', 'TWD' ), true ) ? 0.5 : 0.005;

        if ( $total - (float) $state['amount'] > $rounding + 0.0001 ) {
            return new \WP_Error(
                'vulocart_payment_too_small',
                __( 'Your order changed after you paid, and the payment no longer covers it.', 'vulocart' ),
                array( 'status' => 409 )
            );
        }

        return array(
            'gateway' => (string) $rows[0]['gateway'],
            'settled' => in_array( $state['status'], array( PaymentResult::CAPTURED, PaymentResult::AUTHORIZED ), true ),
        );
    }

    /**
     * Gives a payment to a just-placed order and reports the payment's state from the ledger, which a webhook may have
     * advanced past what `create_intent()` returned. Checkout runs check_intent_for_order() first.
     *
     * @param int    $order_id                Newly-inserted order id.
     * @param string $gateway_transaction_id  The payment id.
     * @return PaymentResult|null Null if the payment is unknown or another order already has it.
     */
    public function finalize_intent_for_order( int $order_id, string $gateway_transaction_id ) {
        $rows = $this->ledger->list_by_gateway_transaction_id( $gateway_transaction_id );

        if ( ! $rows ) {
            return null;
        }

        if ( (int) $rows[0]['order_id'] !== $order_id && ! $this->ledger->claim_for_order( (int) $rows[0]['id'], $gateway_transaction_id, $order_id ) ) {
            return null;
        }

        // Read again: a webhook may have been recorded just before the payment was claimed.
        return $this->row_to_result( $this->current_state( $this->ledger->list_by_gateway_transaction_id( $gateway_transaction_id ) ) );
    }

    /**
     * Gives back a payment that will not get an order: refunds money that was taken, releases money that is held. Only
     * a payment made for this cart that no order has used; the caller holds the cart's `checkout_` lock.
     *
     * @param string $gateway_transaction_id The payment id.
     * @param string $cart_token             The cart it was made for.
     * @param bool   $abandoned              The shopper is gone. A payment that looks unfinished may have gone through
     *                                       without the store hearing of it, so one that cannot be cancelled is refunded.
     * @return string 'none' (not this cart's, used, or nothing to give back), 'refunded', 'released', 'pending' (the
     *                gateway is not done, so there is nothing to return yet) or 'kept' (the gateway refused; the store
     *                is emailed).
     */
    public function return_unused_payment( string $gateway_transaction_id, string $cart_token, bool $abandoned = false ): string {
        $rows = $this->ledger->list_by_gateway_transaction_id( $gateway_transaction_id );

        if ( ! $rows || ! $this->belongs_to_cart( $rows, $cart_token ) ) {
            return 'none';
        }

        $state = $this->current_state( $rows );

        if ( in_array( $state['status'], array( PaymentResult::FAILED, PaymentResult::CANCELED, PaymentResult::REFUNDED ), true ) ) {
            return 'none';
        }

        $taken    = PaymentResult::CAPTURED === $state['status'];
        $type     = $taken ? 'refund' : 'cancel';
        $gateway  = $this->registry->get( (string) $rows[0]['gateway'] );
        $context  = $this->build_context( (float) $state['amount'], (string) $state['currency'], array( 'cart_token' => $cart_token ) );
        $result   = PaymentResult::failed( 'The payment method is switched off.' );
        $returned = false;

        if ( $gateway ) {
            $result   = $taken ? $gateway->refund( $gateway_transaction_id, null, $context ) : $gateway->cancel( $gateway_transaction_id, $context );
            $returned = $result->success && ( $taken ? PaymentResult::REFUNDED : PaymentResult::CANCELED ) === $result->status;

            if ( ! $returned && $abandoned && PaymentResult::REQUIRES_ACTION === $state['status'] ) {
                $refund = $gateway->refund( $gateway_transaction_id, null, $context );

                if ( $refund->success && PaymentResult::REFUNDED === $refund->status ) {
                    $result   = $refund;
                    $returned = true;
                    $taken    = true;
                    $type     = 'refund';
                }
            }
        }

        $this->ledger->record(
            array(
                'cart_token'             => $cart_token,
                'gateway'                => $rows[0]['gateway'],
                'type'                   => $type,
                'gateway_transaction_id' => $gateway_transaction_id,
                // Not returned: the payment is still where it was, and may pay for this cart after all.
                'status'                 => $returned ? $result->status : $state['status'],
                'amount'                 => (float) $state['amount'],
                'currency'               => $state['currency'],
                'raw_response'           => $result->raw,
            )
        );

        if ( $returned ) {
            return $taken ? 'refunded' : 'released';
        }

        if ( ! $taken ) {
            return PaymentResult::AUTHORIZED === $state['status'] ? 'kept' : 'pending';
        }

        if ( ! in_array( 'refund', array_column( $rows, 'type' ), true ) ) {
            $this->email_store_about_payment( $gateway_transaction_id, $state, (string) $result->error_message );
        }

        return 'kept';
    }

    /**
     * Returns a payment that went through only after its order had been refused. For webhooks.
     *
     * @param string $gateway_transaction_id The payment id.
     * @return void
     */
    public function return_late_payment( string $gateway_transaction_id ): void {
        $rows = $this->ledger->list_by_gateway_transaction_id( $gateway_transaction_id );

        // Returned once already, or tried to: the order was refused. Otherwise checkout may still be placing it.
        if ( ! array_intersect( array( 'refund', 'cancel' ), array_column( $rows, 'type' ) ) ) {
            return;
        }

        $cart_token = (string) current( array_filter( array_column( $rows, 'cart_token' ) ) );

        if ( Lock::acquire( 'checkout_' . $cart_token ) ) {
            try {
                $this->return_unused_payment( $gateway_transaction_id, $cart_token );
            } finally {
                Lock::release( 'checkout_' . $cart_token );
            }
        }
    }

    /**
     * Returns a payment whose checkout was left before the order was placed. For the hourly job.
     *
     * @param string $gateway_transaction_id The payment id.
     * @param string $cart_token             The cart it was made for.
     * @return void
     */
    public function return_abandoned_payment( string $gateway_transaction_id, string $cart_token ): void {
        // Checkout is using the cart right now: leave it for the next run.
        if ( ! Lock::acquire( 'checkout_' . $cart_token, 0 ) ) {
            return;
        }

        try {
            $this->return_unused_payment( $gateway_transaction_id, $cart_token, true );
        } finally {
            Lock::release( 'checkout_' . $cart_token );
        }
    }

    /**
     * Tells the store that a shopper paid, got no order, and has to be refunded by hand.
     *
     * @param string               $gateway_transaction_id The payment id.
     * @param array<string, mixed> $state                  Its ledger row.
     * @param string               $reason                 Why the gateway did not refund it.
     * @return void
     */
    private function email_store_about_payment( string $gateway_transaction_id, array $state, string $reason ): void {
        \VuloCart\Notifications\Mailer::to_store(
            __( 'A payment needs to be refunded by hand', 'vulocart' ),
            sprintf(
                /* translators: 1: amount, 2: currency code, 3: payment gateway id, 4: payment reference, 5: the gateway's reason. */
                __( "A customer paid, but their order could not be placed, and the payment could not be returned automatically.\n\nAmount: %1\$s %2\$s\nPaid with: %3\$s\nPayment reference: %4\$s\nReason: %5\$s\n\nPlease refund it in your payment provider's dashboard, unless the customer has placed the order since.", 'vulocart' ),
                number_format_i18n( (float) $state['amount'], 2 ),
                $state['currency'],
                $state['gateway'],
                $gateway_transaction_id,
                $reason
            )
        );
    }

    /**
     * The order a payment belongs to.
     *
     * @param string $gateway_transaction_id The gateway's own id.
     * @return int 0 when no order has it.
     */
    public function get_order_id_for_payment( string $gateway_transaction_id ): int {
        return (int) current( array_filter( array_column( $this->ledger->list_by_gateway_transaction_id( $gateway_transaction_id ), 'order_id' ) ) );
    }

    /**
     * Whether a payment was made for this cart and no order has used it.
     *
     * @param array<int, array<string, mixed>> $rows       The payment's ledger rows.
     * @param string                           $cart_token The cart.
     * @return bool
     */
    private function belongs_to_cart( array $rows, string $cart_token ): bool {
        $tokens = array_unique( array_filter( array_column( $rows, 'cart_token' ) ) );

        return ! array_filter( array_column( $rows, 'order_id' ) ) && array( $cart_token ) === array_values( $tokens );
    }

    /**
     * Where a payment stands. Webhooks can arrive late or out of order, so the row furthest along counts, not the last
     * one written. Until money is taken or held, the amount is the one asked for.
     *
     * @param array<int, array<string, mixed>> $rows The payment's ledger rows, oldest first.
     * @return array<string, mixed> A row.
     */
    private function current_state( array $rows ): array {
        $state = end( $rows );

        foreach ( array( PaymentResult::REFUNDED, PaymentResult::CANCELED, PaymentResult::CAPTURED, PaymentResult::AUTHORIZED ) as $status ) {
            $matches = array_filter( $rows, static fn( $row ) => $status === $row['status'] );

            if ( $matches ) {
                $state = end( $matches );
                break;
            }
        }

        if ( ! in_array( $state['status'], array( PaymentResult::CAPTURED, PaymentResult::AUTHORIZED ), true ) ) {
            $state['amount'] = $this->first_request( $rows )['amount'];
        }

        // A webhook that beat our own record has no currency.
        $state['currency'] = $state['currency'] ? $state['currency'] : (string) current( array_filter( array_column( $rows, 'currency' ) ) );

        return $state;
    }

    /**
     * The row written when the payment was started, which holds the amount asked for. A webhook can be recorded before it.
     *
     * @param array<int, array<string, mixed>> $rows The payment's ledger rows, oldest first.
     * @return array<string, mixed>
     */
    private function first_request( array $rows ): array {
        $requests = array_filter( $rows, static fn( $row ) => 'webhook' !== $row['type'] );

        return $requests ? reset( $requests ) : $rows[0];
    }

    /**
     * The refusal for a payment that is not this cart's. It does not say why.
     *
     * @return \WP_Error
     */
    private function unknown_payment(): \WP_Error {
        return new \WP_Error( 'vulocart_unknown_payment', __( 'This payment does not belong to this order. Please pay again.', 'vulocart' ), array( 'status' => 409 ) );
    }

    /**
     * Charges a previously-saved payment method with no cart/order
     * involved at all - the entrypoint a recurring-billing engine
     * (`vulocart-pro`'s Subscriptions module) uses, off-session, on its
     * own schedule. Records a `type: 'authorize'` ledger row with both
     * `order_id` and `cart_token` null; the caller links it to whatever
     * order it creates from the result via `finalize_intent_for_order()`,
     * same as the cart-based intent path.
     *
     * @param string               $gateway_id    A registered gateway's own id - must report `supports_recurring(): true`.
     * @param string               $currency      ISO 4217 currency code.
     * @param float                $amount        Amount to charge.
     * @param array<string, mixed> $context_extra Any other PaymentContext fields (customer_email, saved_payment_method_ref, payment_data, etc.).
     * @return PaymentResult|null Null if `$gateway_id` doesn't resolve to a configured, recurring-capable gateway.
     */
    public function charge_off_session( string $gateway_id, string $currency, float $amount, array $context_extra = array() ) {
        $gateway = $this->registry->get( $gateway_id );

        if ( ! $gateway || ! $gateway->is_configured() || ! $gateway->supports_recurring() ) {
            return null;
        }

        $context_extra['capture_immediately'] = true;
        $context                              = $this->build_context( $amount, $currency, $context_extra );
        $result                               = $gateway->authorize( $context );

        $this->ledger->record(
            array(
                'gateway'                => $gateway_id,
                'type'                   => 'authorize',
                'gateway_transaction_id' => $result->gateway_transaction_id,
                'status'                 => $result->status,
                'amount'                 => $amount,
                'currency'               => $currency,
                'raw_response'           => $result->raw,
            )
        );

        return $result;
    }

    /**
     * The inline charge path - an order already exists, its own
     * `payment_method` resolves to an offline gateway with nothing to
     * confirm client-side, so authorization happens synchronously in the
     * same request that created the order.
     *
     * @param string               $payment_method Order's own `payment_method` value.
     * @param int                  $order_id       Order id, already persisted.
     * @param float                $amount         Order's own total.
     * @param string               $currency       ISO 4217 currency code.
     * @param array<string, mixed> $context_extra  Any other PaymentContext fields.
     * @return PaymentResult|null Null if `$payment_method` doesn't resolve to a configured gateway.
     */
    public function authorize_for_order( string $payment_method, int $order_id, float $amount, string $currency, array $context_extra = array() ) {
        $gateway = $this->registry->get( $payment_method );

        if ( ! $gateway || ! $gateway->is_configured() ) {
            return null;
        }

        $context_extra['order_id'] = $order_id;
        $context                   = $this->build_context( $amount, $currency, $context_extra );
        $result                    = $gateway->authorize( $context );

        $this->ledger->record(
            array(
                'order_id'               => $order_id,
                'gateway'                => $payment_method,
                'type'                   => 'authorize',
                'gateway_transaction_id' => $result->gateway_transaction_id,
                'status'                 => $result->status,
                'amount'                 => $amount,
                'currency'               => $currency,
                'raw_response'           => $result->raw,
            )
        );

        return $result;
    }

    /**
     * Captures a previously-authorized order payment, in full or in part
     * - the entrypoint behind an admin-triggered "Capture payment"
     * action. Returns null (not a failed PaymentResult) when the order
     * has no gateway to call - same "nothing to do" shape as an order
     * placed before the Payment Framework existed, or one created with
     * no payment method at all.
     *
     * @param string      $payment_method          Order's own `payment_method` value.
     * @param string|null $gateway_transaction_id  Order's own `gateway_transaction_id`.
     * @param int         $order_id                Order id.
     * @param float|null  $amount                  Amount to capture; null = capture $reference_amount in full.
     * @param string      $currency                ISO 4217 currency code.
     * @param float       $reference_amount        The order's own currently-authorized amount - what `$context->amount` carries when `$amount` is null, so a gateway that reads `$context->amount` as its own "capture in full" default (the three offline gateways all do) doesn't fall back to 0.0.
     * @return PaymentResult|null
     */
    public function capture_for_order( $payment_method, $gateway_transaction_id, int $order_id, $amount, string $currency, float $reference_amount = 0.0 ) {
        $gateway = $payment_method ? $this->registry->get( $payment_method ) : null;

        if ( ! $gateway ) {
            return null;
        }

        $context = $this->build_context( null === $amount ? $reference_amount : (float) $amount, $currency, array( 'order_id' => $order_id ) );
        $result  = $gateway->capture( (string) $gateway_transaction_id, $amount, $context );

        $this->ledger->record(
            array(
                'order_id'               => $order_id,
                'gateway'                => $payment_method,
                'type'                   => 'capture',
                'gateway_transaction_id' => $gateway_transaction_id,
                'status'                 => $result->status,
                'amount'                 => null === $amount ? $result->captured_amount : (float) $amount,
                'currency'               => $currency,
                'raw_response'           => $result->raw,
            )
        );

        return $result;
    }

    /**
     * Refunds a previously-captured order payment, in full or in part.
     *
     * @param string      $payment_method          Order's own `payment_method` value.
     * @param string|null $gateway_transaction_id  Order's own `gateway_transaction_id`.
     * @param int         $order_id                Order id.
     * @param float|null  $amount                  Amount to refund; null = refund $reference_amount in full.
     * @param string      $currency                ISO 4217 currency code.
     * @param float       $reference_amount        The order's own currently-captured amount - same "what `$context->amount` carries when `$amount` is null" reasoning `capture_for_order()`'s own docblock explains.
     * @return PaymentResult|null
     */
    public function refund_for_order( $payment_method, $gateway_transaction_id, int $order_id, $amount, string $currency, float $reference_amount = 0.0 ) {
        $gateway = $payment_method ? $this->registry->get( $payment_method ) : null;

        if ( ! $gateway ) {
            return null;
        }

        $context = $this->build_context( null === $amount ? $reference_amount : (float) $amount, $currency, array( 'order_id' => $order_id ) );
        $result  = $gateway->refund( (string) $gateway_transaction_id, $amount, $context );

        $this->ledger->record(
            array(
                'order_id'               => $order_id,
                'gateway'                => $payment_method,
                'type'                   => 'refund',
                'gateway_transaction_id' => $gateway_transaction_id,
                'status'                 => $result->status,
                'amount'                 => null === $amount ? $result->refunded_amount : (float) $amount,
                'currency'               => $currency,
                'raw_response'           => $result->raw,
            )
        );

        return $result;
    }

    /**
     * Voids an authorized-but-not-yet-captured order payment.
     *
     * @param string      $payment_method          Order's own `payment_method` value.
     * @param string|null $gateway_transaction_id  Order's own `gateway_transaction_id`.
     * @param int         $order_id                Order id.
     * @param string      $currency                ISO 4217 currency code.
     * @return PaymentResult|null
     */
    public function cancel_for_order( $payment_method, $gateway_transaction_id, int $order_id, string $currency ) {
        $gateway = $payment_method ? $this->registry->get( $payment_method ) : null;

        if ( ! $gateway ) {
            return null;
        }

        $context = $this->build_context( 0.0, $currency, array( 'order_id' => $order_id ) );
        $result  = $gateway->cancel( (string) $gateway_transaction_id, $context );

        $this->ledger->record(
            array(
                'order_id'               => $order_id,
                'gateway'                => $payment_method,
                'type'                   => 'cancel',
                'gateway_transaction_id' => $gateway_transaction_id,
                'status'                 => $result->status,
                'currency'               => $currency,
                'raw_response'           => $result->raw,
            )
        );

        return $result;
    }

    /**
     * Handles an inbound webhook - resolves the gateway by the route's
     * own `{gateway}` segment, lets it verify+parse the payload, records
     * the resulting state as a new `type: 'webhook'` ledger row (against
     * whichever order that gateway_transaction_id is already linked to,
     * when it is), and returns the result so `Rest::handle_webhook()`
     * can reply 200 (acknowledge - stop retrying) or an error status.
     *
     * @param string            $gateway_id A registered gateway's own id, from the route.
     * @param \WP_REST_Request  $request    The raw inbound webhook request.
     * @return PaymentResult
     */
    public function handle_webhook( string $gateway_id, \WP_REST_Request $request ): PaymentResult {
        $gateway = $this->registry->get( $gateway_id );

        if ( ! $gateway ) {
            return PaymentResult::failed( 'Unknown gateway.' );
        }

        $result = $gateway->handle_webhook( $request );

        if ( ! $result->gateway_transaction_id ) {
            return $result;
        }

        $existing = $this->ledger->find_by_gateway_transaction_id( $result->gateway_transaction_id );

        // Razorpay's payment has its own id and names the payment checkout started in `order_id`: that one knows the cart.
        if ( ! $existing && ! empty( $result->raw['order_id'] ) && is_string( $result->raw['order_id'] ) ) {
            $started  = $this->ledger->find_by_gateway_transaction_id( $result->raw['order_id'] );
            $existing = $started && $gateway_id === $started['gateway'] ? $started : null;
        }

        $amount = max( $result->captured_amount, $result->authorized_amount );

        // An event about a payment that took nothing yet: keep the amount asked for.
        if ( $amount <= 0 && $existing ) {
            $amount = (float) $existing['amount'];
        }

        $this->ledger->record(
            array(
                'order_id'               => $existing && ! empty( $existing['order_id'] ) ? (int) $existing['order_id'] : null,
                'cart_token'             => $existing ? $existing['cart_token'] : null,
                'gateway'                => $gateway_id,
                'type'                   => 'webhook',
                'gateway_transaction_id' => $result->gateway_transaction_id,
                'status'                 => $result->status,
                'amount'                 => $amount,
                'currency'               => $existing ? $existing['currency'] : null,
                'raw_response'           => $result->raw,
            )
        );

        return $result;
    }

    /**
     * The full transaction history for an order - backs the admin order
     * detail screen's "payment history" panel.
     *
     * @param int $order_id Order id.
     * @return array<int, array<string, mixed>>
     */
    public function get_transaction_history( int $order_id ): array {
        return $this->ledger->list_for_order( $order_id );
    }

    /**
     * Converts a raw ledger row into a `PaymentResult` - used wherever
     * this service reports back "the current state of a transaction"
     * from a stored row rather than a fresh gateway call.
     *
     * @param array<string, mixed> $row A raw `vulocart_payment_transactions` row.
     * @return PaymentResult
     */
    private function row_to_result( array $row ): PaymentResult {
        $status          = (string) $row['status'];
        $amount          = (float) $row['amount'];
        $captured        = PaymentResult::CAPTURED === $status ? $amount : 0.0;
        $authorized      = PaymentResult::AUTHORIZED === $status ? $amount : 0.0;
        $refunded        = PaymentResult::REFUNDED === $status ? $amount : 0.0;

        return new PaymentResult(
            true,
            $status,
            isset( $row['gateway_transaction_id'] ) ? $row['gateway_transaction_id'] : null,
            $authorized,
            $captured,
            $refunded
        );
    }
}
