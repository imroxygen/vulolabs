<?php
/**
 * BankTransferGateway class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Gateways;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Payment BankTransferGateway.
 *
 * Distinct from ManualGateway even though both are offline: a bank
 * transfer always starts `AUTHORIZED` (never immediately `CAPTURED`,
 * regardless of the Payments tab's `default_payment_status`) since real
 * money hasn't moved yet - a merchant has to actually see the transfer
 * land before marking the order paid (Order\Rest's existing
 * payment-status route), so defaulting to "paid" here would be actively
 * misleading. The bank details and `bank_transfer_instructions` from Settings → Payments are shown to the buyer on the
 * thank-you page and in the order email (order_section()), and with an unpaid order in their account.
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

    /**
     * What the buyer needs to send the money, as `{ label, value? }` items: the bank details, the order number as the
     * payment reference, then each line of the store's own instructions. Empty when the store gave neither.
     *
     * @param object|null               $order    Order\Order, for the reference.
     * @param array<string, mixed>|null $settings The store's settings; read when null.
     * @return array<int, array{label: string, value?: string}>
     */
    public static function payment_items( $order = null, ?array $settings = null ): array {
        $settings = $settings ?? \VuloCart\Utill::settings();
        $labels   = array(
            'bank_transfer_account_name'   => __( 'Account name', 'vulocart' ),
            'bank_transfer_bank_name'      => __( 'Bank', 'vulocart' ),
            'bank_transfer_account_number' => __( 'Account number', 'vulocart' ),
            'bank_transfer_routing_number' => __( 'Sort code / routing number', 'vulocart' ),
            'bank_transfer_iban'           => __( 'IBAN', 'vulocart' ),
            'bank_transfer_bic'            => __( 'BIC / SWIFT', 'vulocart' ),
        );
        $items    = array();

        foreach ( $labels as $key => $label ) {
            $value = trim( (string) ( $settings[ $key ] ?? '' ) );

            if ( '' !== $value ) {
                $items[] = array(
                    'label' => $label,
                    'value' => $value,
                );
            }
        }

        $lines = array_filter( array_map( 'trim', (array) preg_split( '/\R/', (string) ( $settings['bank_transfer_instructions'] ?? '' ) ) ), 'strlen' );

        if ( ! $items && ! $lines ) {
            return array();
        }

        if ( $order && ! empty( $order->order_number ) ) {
            $items[] = array(
                'label' => __( 'Reference', 'vulocart' ),
                'value' => (string) $order->order_number,
            );
        }

        foreach ( $lines as $line ) {
            $items[] = array( 'label' => $line );
        }

        return $items;
    }

    /**
     * The items of payment_items() as plain text, one per line.
     *
     * @param array<int, array{label: string, value?: string}> $items Items.
     * @return string
     */
    public static function as_text( array $items ): string {
        $lines = array();

        foreach ( $items as $item ) {
            $lines[] = $item['label'] . ( ! empty( $item['value'] ) ? ': ' . $item['value'] : '' );
        }

        return implode( "\n", $lines );
    }

    /**
     * Listens to `vulocart_order_sections`: how to pay, first on the thank-you page and in the order email, while a
     * bank transfer order is unpaid. The account and tracking pages show it with their own Pay card instead.
     *
     * @param array<int, array<string, mixed>> $sections Sections so far.
     * @param object                           $order    Order\Order.
     * @param string                           $context  Where they are shown.
     * @return array<int, array<string, mixed>>
     */
    public static function order_section( $sections, $order, $context ) {
        if ( 'confirmation' !== $context || self::ID !== $order->payment_method || \VuloCart\Order\PaymentStatus::PENDING !== $order->payment_status ) {
            return $sections;
        }

        $items = self::payment_items( $order );

        if ( $items ) {
            array_unshift(
                $sections,
                array(
                    'id'    => 'bank-transfer',
                    'title' => __( 'Pay by bank transfer', 'vulocart' ),
                    'items' => $items,
                )
            );
        }

        return $sections;
    }
}
