<?php
/**
 * AbandonedPayments class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Application;

use VuloCart\Payment\Infrastructure\WPDBTransactionLedger;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the money of shoppers who paid and never got an order: the page was closed, or the connection dropped, between
 * the payment and the order. An hourly `wp_cron` event looks for such payments.
 *
 * @class       AbandonedPayments class
 * @version     1.0.0
 * @author      VuloLabs
 */
class AbandonedPayments {

    /**
     * The cron hook.
     *
     * @var string
     */
    const CRON_HOOK = 'vulocart_return_abandoned_payments';

    /**
     * The newest ledger row when this store got this feature. Older payments are left alone: the store may have
     * settled them by hand.
     *
     * @var string
     */
    const SINCE_OPTION = 'vulocart_abandoned_payments_since';

    /**
     * Payments handled per run, so a run stays short.
     *
     * @var int
     */
    const BATCH = 20;

    /**
     * Returns payments.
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
     * AbandonedPayments constructor.
     *
     * @param PaymentService        $payments Returns payments.
     * @param WPDBTransactionLedger $ledger   Knows every payment.
     */
    public function __construct( PaymentService $payments, WPDBTransactionLedger $ledger ) {
        $this->payments = $payments;
        $this->ledger   = $ledger;

        add_action( 'init', array( $this, 'maybe_schedule' ) );
        add_action( self::CRON_HOOK, array( $this, 'run' ) );
        add_action( 'vulocart_deactivated_module_payment', array( $this, 'unschedule' ) );
    }

    /**
     * Schedules the hourly event if it isn't already.
     *
     * @return void
     */
    public function maybe_schedule(): void {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            add_option( self::SINCE_OPTION, $this->ledger->last_id(), '', false );
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
        }
    }

    /**
     * Clears the event when the Payment module is deactivated.
     *
     * @return void
     */
    public function unschedule(): void {
        wp_clear_scheduled_hook( self::CRON_HOOK );
    }

    /**
     * Returns payments that went through more than an hour ago, and ends those not finished within a day. Each is
     * tried once: when the gateway refuses, the store is emailed.
     *
     * @return void
     */
    public function run(): void {
        $since = get_option( self::SINCE_OPTION );

        if ( false === $since ) {
            return;
        }

        foreach ( $this->ledger->list_without_order( (int) $since, 1, DAY_IN_SECONDS / HOUR_IN_SECONDS, self::BATCH ) as $payment ) {
            $this->payments->return_abandoned_payment( (string) $payment['gateway_transaction_id'], (string) $payment['cart_token'] );
        }
    }
}
