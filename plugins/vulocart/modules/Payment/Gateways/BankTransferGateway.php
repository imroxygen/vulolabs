<?php
/**
 * BankTransferGateway class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Gateways;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Payment module BankTransferGateway.
 *
 * Distinct from ManualGateway even though both are offline: a bank
 * transfer always starts `AUTHORIZED` (never immediately `CAPTURED`,
 * regardless of the Payments tab's `default_payment_status`) since real
 * money hasn't moved yet - a merchant has to actually see the transfer
 * land before marking the order paid (Order\Rest's existing
 * payment-status route), so defaulting to "paid" here would be actively
 * misleading. `bank_transfer_instructions` is shown to the buyer on the
 * order confirmation screen (Confirmation module's own extension point).
 *
 * @class       BankTransferGateway class
 * @version     1.0.0
 * @author      VuloLabs
 */
class BankTransferGateway extends OfflineGateway {

    const ID      = 'bank-transfer';
    const SETTING = 'enable_bank_transfer';

    /**
     * {@inheritDoc}
     */
    public function get_label(): string {
        return __( 'Bank transfer', 'vulocart' );
    }
}
