<?php
/**
 * CashOnDeliveryGateway class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Gateways;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Payment module CashOnDeliveryGateway.
 *
 * Same "no external call, merchant confirms by hand" shape as
 * BankTransferGateway - kept as its own gateway (rather than folding
 * into ManualGateway) so it has its own settings toggle
 * (`enable_cash_on_delivery`) and label, letting a merchant offer "pay on
 * delivery" and "any other offline settlement" as two visibly distinct
 * checkout options.
 *
 * @class       CashOnDeliveryGateway class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CashOnDeliveryGateway extends OfflineGateway {

    const ID      = 'cash-on-delivery';
    const SETTING = 'enable_cash_on_delivery';

    /**
     * {@inheritDoc}
     */
    public function get_label(): string {
        return __( 'Cash on delivery', 'vulocart' );
    }
}
