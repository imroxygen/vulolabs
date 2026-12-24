<?php
/**
 * OrderSections class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * What a buyer receives with an order, beyond the line items: download links, gift card codes, booking details,
 * license keys. Free's Downloads module and vulocart-pro's modules add to it through two filters, and every place a
 * buyer sees their order reads it from here: the order emails (OrderEmails), the checkout's confirmation step and the
 * confirmation route (`POST /orders`, `GET /confirmation/{number}`), order tracking and the customer account.
 *
 * A section is `{ id, title, items: [ { label, value?, url? } ] }`: a heading and a short list, where an item with a
 * `url` is a link (a download) and one with a `value` is a fact (a code, a date). Emails render the same sections as
 * plain text.
 *
 * @class       OrderSections class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderSections {

    /**
     * The sections for one order, cleaned to the shape above.
     *
     * @param object $order   Order\Domain\Order.
     * @param string $context Where they are shown: `confirmation` (thank-you page and order email), `account`,
     *                        `tracking`, `payment_status` or `fulfillment_status` (the status update emails).
     * @return array<int, array{id: string, title: string, items: array<int, array{label: string, value: string, url: string}>}>
     */
    public static function for_order( $order, string $context = 'confirmation' ): array {
        /**
         * `vulocart_order_sections` - what a buyer receives with an order, shown after its line items.
         *
         * @param array  $sections Sections so far.
         * @param object $order    Order\Domain\Order.
         * @param string $context  Where they are shown (see OrderSections::for_order()).
         */
        $sections = apply_filters( 'vulocart_order_sections', array(), $order, $context );
        $clean    = array();

        foreach ( is_array( $sections ) ? $sections : array() as $section ) {
            if ( ! is_array( $section ) || empty( $section['items'] ) || ! is_array( $section['items'] ) ) {
                continue;
            }

            $items = array();

            foreach ( $section['items'] as $item ) {
                if ( ! is_array( $item ) || ! isset( $item['label'] ) ) {
                    continue;
                }

                $items[] = array(
                    'label' => sanitize_text_field( (string) $item['label'] ),
                    'value' => isset( $item['value'] ) ? sanitize_text_field( (string) $item['value'] ) : '',
                    'url'   => isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '',
                );
            }

            if ( $items ) {
                $clean[] = array(
                    'id'    => sanitize_key( (string) ( $section['id'] ?? '' ) ),
                    'title' => sanitize_text_field( (string) ( $section['title'] ?? '' ) ),
                    'items' => $items,
                );
            }
        }

        return $clean;
    }

    /**
     * Extra lines shown under one line item (a booking's slot, a license key), for the emails.
     *
     * @param object $item    Order\Domain\OrderItem.
     * @param object $order   Order\Domain\Order.
     * @param string $context Same values as for_order().
     * @return string[]
     */
    public static function item_lines( $item, $order, string $context = 'confirmation' ): array {
        $lines = array();

        foreach ( \VuloCart\Cart\Rest::line_details( $item->meta ) as $detail ) {
            $lines[] = $detail['label'] . ': ' . $detail['value'];
        }

        /**
         * `vulocart_order_email_item_lines` - plain-text lines printed under one line item in the order emails.
         *
         * @param string[] $lines   Lines so far (the line's own details).
         * @param object   $item    Order\Domain\OrderItem.
         * @param object   $order   Order\Domain\Order.
         * @param string   $context Which email (see OrderSections::for_order()).
         */
        $lines = apply_filters( 'vulocart_order_email_item_lines', $lines, $item, $order, $context );

        return array_values( array_map( 'sanitize_text_field', array_filter( (array) $lines, 'is_scalar' ) ) );
    }

    /**
     * The sections as plain text for an email body; empty when there are none.
     *
     * @param object $order   Order\Domain\Order.
     * @param string $context Same values as for_order().
     * @return string
     */
    public static function as_text( $order, string $context ): string {
        $blocks = array();

        foreach ( self::for_order( $order, $context ) as $section ) {
            $lines = array( $section['title'] );

            foreach ( $section['items'] as $item ) {
                $text = '  - ' . $item['label'];

                if ( '' !== $item['value'] ) {
                    $text .= ': ' . $item['value'];
                }

                if ( '' !== $item['url'] ) {
                    $text .= "\n    " . $item['url'];
                }

                $lines[] = $text;
            }

            $blocks[] = implode( "\n", $lines );
        }

        return $blocks ? "\n\n" . implode( "\n\n", $blocks ) : '';
    }
}
