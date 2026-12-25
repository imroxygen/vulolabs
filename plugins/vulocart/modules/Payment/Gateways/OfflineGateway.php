<?php
/**
 * OfflineGateway class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Gateways;

use VuloCart\Payment\Domain\PaymentContext;
use VuloCart\Payment\Domain\PaymentGatewayInterface;
use VuloCart\Payment\Domain\PaymentResult;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * A payment method that moves no money itself: the customer pays the store directly, and the store marks the order as
 * paid. So nothing here calls out, and every step only says that it is done.
 *
 * An order starts as authorized (still to be paid), whatever the Payments tab's `default_payment_status` says. A method
 * that starts another way has its own authorize().
 *
 * @class       OfflineGateway class
 * @version     1.0.0
 * @author      VuloLabs
 */
abstract class OfflineGateway implements PaymentGatewayInterface {

    /**
     * The payment method's id.
     *
     * @var string
     */
    const ID = '';

    /**
     * Key of the setting that switches it on.
     *
     * @var string
     */
    const SETTING = '';

    /**
     * {@inheritDoc}
     */
    public function get_id(): string {
        return static::ID;
    }

    /**
     * {@inheritDoc}
     */
    public function is_configured(): bool {
        return ! empty( Utill::settings()[ static::SETTING ] );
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
     * {@inheritDoc}
     */
    public function authorize( PaymentContext $context ): PaymentResult {
        return new PaymentResult( true, PaymentResult::AUTHORIZED, null, $context->amount, 0.0 );
    }

    /**
     * {@inheritDoc}
     */
    public function capture( string $gateway_transaction_id, $amount, PaymentContext $context ): PaymentResult {
        return new PaymentResult( true, PaymentResult::CAPTURED, null, 0.0, null === $amount ? $context->amount : (float) $amount );
    }

    /**
     * {@inheritDoc}
     */
    public function refund( string $gateway_transaction_id, $amount, PaymentContext $context ): PaymentResult {
        return new PaymentResult( true, PaymentResult::REFUNDED, null, 0.0, 0.0, null === $amount ? $context->amount : (float) $amount );
    }

    /**
     * {@inheritDoc}
     */
    public function cancel( string $gateway_transaction_id, PaymentContext $context ): PaymentResult { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return new PaymentResult( true, PaymentResult::CANCELED );
    }

    /**
     * {@inheritDoc}
     */
    public function handle_webhook( \WP_REST_Request $request ): PaymentResult { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return PaymentResult::failed( 'This payment method has no webhook.' );
    }
}
