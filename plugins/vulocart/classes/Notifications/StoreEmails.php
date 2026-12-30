<?php
/**
 * StoreEmails class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Notifications;

use VuloCart\Storefront\ProductView;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Emails to the store itself: a new order, and a product (or variant) that runs low or sells out after a sale.
 *
 * Settings → Integrations → Email: `store_emails` says which are on, `store_email_recipient` where they go (one or
 * more addresses, comma-separated; the site's admin email when empty). They are sent in VuloCart's own words through
 * Mailer::to_store(), once per address.
 *
 * @class       StoreEmails class
 * @version     1.0.0
 * @author      VuloLabs
 */
class StoreEmails {

    /**
     * StoreEmails constructor.
     */
    public function __construct() {
        add_action( 'vulocart_order_created', array( $this, 'new_order' ) );
        add_action( 'vulocart_product_stock_changed', array( $this, 'product_stock' ), 10, 3 );
        add_action( 'vulocart_variant_stock_changed', array( $this, 'variant_stock' ), 10, 3 );
    }

    /**
     * Whether one of the store emails is switched on.
     *
     * @param string $id new_order, low_stock or out_of_stock.
     * @return bool
     */
    public static function is_on( string $id ): bool {
        return in_array( $id, (array) Utill::settings()['store_emails'], true );
    }

    /**
     * The addresses store emails go to.
     *
     * @return string[]
     */
    public static function recipients(): array {
        $listed = array_filter( array_map( 'trim', explode( ',', (string) Utill::settings()['store_email_recipient'] ) ), 'is_email' );

        return $listed ? array_values( array_unique( $listed ) ) : array( (string) get_option( 'admin_email' ) );
    }

    /**
     * Sends one store email to every recipient.
     *
     * @param string $subject Subject.
     * @param string $text    Plain text.
     * @return void
     */
    private function send( string $subject, string $text ): void {
        foreach ( self::recipients() as $to ) {
            Mailer::to_store( $subject, $text, $to );
        }
    }

    /**
     * Tells the store about an order a customer placed. A draft an admin is still building is not one.
     *
     * @param array{order: object} $payload Order\Order under the 'order' key.
     * @return void
     */
    public function new_order( $payload ): void {
        $order = $payload['order'] ?? null;

        if ( ! $order || ! self::is_on( 'new_order' ) || \VuloCart\Order\FulfillmentStatus::DRAFT === $order->fulfillment_status ) {
            return;
        }

        $lines = array();

        foreach ( (array) $order->items as $item ) {
            $lines[] = sprintf( '  - %s x%d (%s)', $item->title, $item->quantity, ProductView::money( (float) $item->unit_price * $item->quantity, $item->currency ) );
        }

        $who = trim( (string) $order->customer_name . ( $order->customer_email ? ' <' . $order->customer_email . '>' : '' ) );

        $text = sprintf(
            /* translators: 1: order number, 2: customer name and email, 3: line items, 4: order total, 5: payment status, 6: payment method. */
            __( "You have a new order: %1\$s\n\nCustomer: %2\$s\n\n%3\$s\n\nTotal: %4\$s\nPayment: %5\$s (%6\$s)", 'vulocart' ),
            $order->order_number,
            '' !== $who ? $who : __( 'Guest', 'vulocart' ),
            implode( "\n", $lines ),
            ProductView::money( (float) $order->total, $order->currency ),
            $order->payment_status,
            $order->payment_method ? $order->payment_method : __( 'none', 'vulocart' )
        );

        if ( ! empty( $order->shipping_method ) ) {
            /* translators: %s: shipping method. */
            $text .= "\n" . sprintf( __( 'Shipping: %s', 'vulocart' ), $order->shipping_label() );
        }

        /* translators: %s: link to the order in wp-admin. */
        $text .= "\n\n" . sprintf( __( 'Open the order: %s', 'vulocart' ), admin_url( 'admin.php?page=orders&action=edit&id=' . (int) $order->id ) );

        /* translators: 1: site name, 2: order number. */
        $this->send( sprintf( __( '[%1$s] New order %2$s', 'vulocart' ), get_bloginfo( 'name' ), $order->order_number ), $text );
    }

    /**
     * A product's own stock went down: low or out.
     *
     * @param \VuloCart\Product\Product $product The product.
     * @param int                       $before  Units before.
     * @param int                       $after   Units now.
     * @return void
     */
    public function product_stock( $product, int $before, int $after ): void {
        $name = (string) $product->title . ( $product->sku ? ' (' . $product->sku . ')' : '' );

        $this->stock( $name, (int) $product->id, $before, $after );
    }

    /**
     * A variant's stock went down: low or out.
     *
     * @param array<string, mixed> $variant The variant: `id`, `product_id`, `sku`.
     * @param int                  $before  Units before.
     * @param int                  $after   Units now.
     * @return void
     */
    public function variant_stock( $variant, int $before, int $after ): void {
        $product = VuloCart()->product_service->get_product( (int) $variant['product_id'] );
        $title   = $product ? (string) $product->title : '#' . (int) $variant['product_id'];
        /* translators: 1: product name, 2: variant SKU or number. */
        $name = sprintf( __( '%1$s, option %2$s', 'vulocart' ), $title, ! empty( $variant['sku'] ) ? (string) $variant['sku'] : '#' . (int) $variant['id'] );

        $this->stock( $name, (int) $variant['product_id'], $before, $after );
    }

    /**
     * Sends the low-stock or out-of-stock email when the count just crossed the line.
     *
     * @param string $name       What ran low.
     * @param int    $product_id The product.
     * @param int    $before     Units before.
     * @param int    $after      Units now.
     * @return void
     */
    private function stock( string $name, int $product_id, int $before, int $after ): void {
        if ( $after >= $before ) {
            return;
        }

        $link      = admin_url( 'admin.php?page=products&action=edit&id=' . $product_id );
        $threshold = max( 0, (int) Utill::settings()['low_stock_threshold'] );

        if ( 0 === $after && $before > 0 && self::is_on( 'out_of_stock' ) ) {
            $this->send(
                /* translators: 1: site name, 2: product name. */
                sprintf( __( '[%1$s] %2$s is out of stock', 'vulocart' ), get_bloginfo( 'name' ), $name ),
                /* translators: 1: product name, 2: link to the product in wp-admin. */
                sprintf( __( "%1\$s has sold out.\n\nRestock it: %2\$s", 'vulocart' ), $name, $link )
            );

            return;
        }

        if ( $after > 0 && $after <= $threshold && $before > $threshold && self::is_on( 'low_stock' ) ) {
            $this->send(
                /* translators: 1: site name, 2: product name. */
                sprintf( __( '[%1$s] %2$s is low in stock', 'vulocart' ), get_bloginfo( 'name' ), $name ),
                /* translators: 1: product name, 2: units left, 3: link to the product in wp-admin. */
                sprintf( _n( "%1\$s has %2\$d unit left.\n\nRestock it: %3\$s", "%1\$s has %2\$d units left.\n\nRestock it: %3\$s", $after, 'vulocart' ), $name, $after, $link )
            );
        }
    }
}
