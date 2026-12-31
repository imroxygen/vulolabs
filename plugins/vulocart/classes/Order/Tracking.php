<?php
/**
 * Tracking class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order;

defined( 'ABSPATH' ) || exit;

/**
 * The carrier, tracking number and tracking link a shipped order went out with, kept in the order's `meta` under
 * `tracking`. The admin enters them when marking the order shipped (OrderEdit.tsx); the customer sees them in the
 * status emails, the account and order tracking, through `vulocart_order_sections`.
 *
 * @class       Tracking class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Tracking {

    /**
     * Order meta key.
     *
     * @var string
     */
    const META = 'tracking';

    /**
     * Fulfillment statuses the customer is shown tracking for.
     *
     * @var string[]
     */
    const STATUSES = array( FulfillmentStatus::SHIPPED, FulfillmentStatus::COMPLETED );

    /**
     * Tracking details cleaned to `{ carrier, number, url }`, or null when none is filled in.
     *
     * @param mixed $value Raw value.
     * @return array{carrier: string, number: string, url: string}|null
     */
    public static function clean( $value ) {
        if ( ! is_array( $value ) ) {
            return null;
        }

        $tracking = array(
            'carrier' => sanitize_text_field( (string) ( $value['carrier'] ?? '' ) ),
            'number'  => sanitize_text_field( (string) ( $value['number'] ?? '' ) ),
            'url'     => esc_url_raw( trim( (string) ( $value['url'] ?? '' ) ), array( 'http', 'https' ) ),
        );

        return '' === implode( '', $tracking ) ? null : $tracking;
    }

    /**
     * An order's tracking details, or null.
     *
     * @param object $order Order\Order.
     * @return array{carrier: string, number: string, url: string}|null
     */
    public static function of_order( $order ) {
        return is_array( $order->meta ) ? self::clean( $order->meta[ self::META ] ?? null ) : null;
    }

    /**
     * `vulocart_order_sections`: the tracking details, once the order is shipped.
     *
     * @param array  $sections Sections so far.
     * @param object $order    Order\Order.
     * @return array
     */
    public static function order_section( $sections, $order ) {
        $tracking = self::of_order( $order );

        if ( ! $tracking || ! in_array( $order->fulfillment_status, self::STATUSES, true ) ) {
            return $sections;
        }

        $items = array();

        if ( '' !== $tracking['carrier'] ) {
            $items[] = array(
                'label' => __( 'Carrier', 'vulocart' ),
                'value' => $tracking['carrier'],
            );
        }

        if ( '' !== $tracking['number'] ) {
            $items[] = array(
                'label' => __( 'Tracking number', 'vulocart' ),
                'value' => $tracking['number'],
            );
        }

        if ( '' !== $tracking['url'] ) {
            $items[] = array(
                'label' => __( 'Track your package', 'vulocart' ),
                'url'   => $tracking['url'],
            );
        }

        $sections[] = array(
            'id'    => 'tracking',
            'title' => __( 'Shipment tracking', 'vulocart' ),
            'items' => $items,
        );

        return $sections;
    }
}
