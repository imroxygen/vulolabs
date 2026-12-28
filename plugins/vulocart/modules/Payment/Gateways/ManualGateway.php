<?php
/**
 * ManualGateway class file.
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
 * VuloCart Payment module ManualGateway.
 *
 * The original (pre-Payment-Framework) `manual` method, now expressed as
 * a real `PaymentGatewayInterface` implementation instead of a hardcoded
 * array entry - same settings key (`enable_manual_payment`), same
 * behavior (`authorize()` never calls out anywhere; the resulting status
 * is whatever the Payments tab's `default_payment_status` says, exactly
 * `PaymentService::get_initial_payment_status()`'s old return value).
 * `capture()`/`refund()`/`cancel()` are all no-ops that just acknowledge
 * - the actual money movement (pay on delivery, a bank transfer the
 * merchant reconciles by hand) happens outside this software; this
 * gateway's job is only to let the admin's own manual
 * fulfillment/payment-status change on the order (Order\Rest's existing
 * routes) reflect that.
 *
 * @class       ManualGateway class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ManualGateway extends OfflineGateway {

    const ID      = 'manual';
    const SETTING = 'enable_manual_payment';

    /**
     * {@inheritDoc}
     */
    public function get_label(): string {
        return __( 'Manual / offline payment (pay on delivery, bank transfer, etc.)', 'vulocart' );
    }

    /**
     * {@inheritDoc}
     */
    public function authorize( PaymentContext $context ): PaymentResult {
        $settings = Utill::settings();
        $status   = (string) $settings['default_payment_status'];

        $is_paid = 'paid' === $status;

        return new PaymentResult(
            true,
            $is_paid ? PaymentResult::CAPTURED : PaymentResult::AUTHORIZED,
            null,
            $is_paid ? 0.0 : $context->amount,
            $is_paid ? $context->amount : 0.0
        );
    }
}
