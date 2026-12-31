<?php
/**
 * OrderEmails class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Notifications;

use VuloCart\Storefront\ProductView;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the order emails: a confirmation when an order is created, and a status update when its payment or
 * fulfillment status changes.
 *
 * It only listens to the events the Order module dispatches (`vulocart_order_created`,
 * `vulocart_order_payment_status_changed`, `vulocart_order_fulfillment_status_changed`) and holds no order logic. It
 * is registered whether or not the Order module is active; the events simply never fire without it.
 *
 * Settings → Email controls whether each email is sent (`send_order_confirmation_email`, `send_status_update_email`).
 * They are read on every send, not cached. Mailer sends them.
 *
 * @class       OrderEmails class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderEmails {

    /**
     * OrderEmails constructor.
     */
    public function __construct() {
        add_action( 'vulocart_order_created', array( $this, 'send_order_confirmation' ) );
        add_action( 'vulocart_order_fulfillment_status_changed', array( $this, 'send_fulfillment_status_update' ) );
        add_action( 'vulocart_order_payment_status_changed', array( $this, 'send_payment_status_update' ) );
        add_action( 'vulocart_order_tracking_changed', array( $this, 'send_tracking_update' ) );
    }

    /**
     * Renders a line-item list as plain text for the email body, each line followed by what modules print under it
     * (`vulocart_order_email_item_lines`, OrderSections::item_lines()).
     *
     * @param object $order   Order\Order.
     * @param string $context Which email (OrderSections::for_order()).
     * @return string
     */
    private function format_items( $order, string $context = 'confirmation' ): string {
        $lines = array();

        foreach ( $order->items as $item ) {
            $lines[] = sprintf(
                '  - %s x%d (%s)',
                $item->title,
                $item->quantity,
                ProductView::money( (float) $item->unit_price * $item->quantity, $item->currency )
            );

            foreach ( OrderSections::item_lines( $item, $order, $context ) as $extra ) {
                $lines[] = '      ' . $extra;
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * The link to the order on the customer account page, which works for guests too (order number and access
     * token in the link), or '' when the store has no account page yet.
     *
     * @param object $order Order\Order.
     * @return string
     */
    public static function account_link( $order ): string {
        $url = '';

        try {
            $url = (string) VuloCart()->storefront->url_for_block( 'vulocart/account' );
        } catch ( \Exception $e ) {
            unset( $e );
        }

        if ( '' === $url || empty( $order->order_number ) || empty( $order->access_token ) ) {
            return '';
        }

        return add_query_arg(
            array(
                'vc_order' => rawurlencode( (string) $order->order_number ),
                'vc_token' => rawurlencode( (string) $order->access_token ),
            ),
            $url
        );
    }

    /**
     * What every order email ends with: the modules' sections (downloads, codes, bookings), the order number and
     * access token a guest looks the order up with, and the account link.
     *
     * @param object $order   Order\Order.
     * @param string $context Which email (OrderSections::for_order()).
     * @return string
     */
    private function footer( $order, string $context ): string {
        $text = OrderSections::as_text( $order, $context );
        $link = self::account_link( $order );

        // The confirmation gives them in its own words; a guest may keep only a later email, so those repeat them.
        if ( 'confirmation' !== $context && ! empty( $order->access_token ) ) {
            $text .= "\n\n" . sprintf(
                /* translators: 1: order number, 2: access token. */
                __( "To look this order up as a guest:\nOrder number: %1\$s\nAccess token: %2\$s", 'vulocart' ),
                $order->order_number,
                $order->access_token
            );
        }

        if ( '' !== $link ) {
            /* translators: %s: link to the order on the customer account page. */
            $text .= "\n\n" . sprintf( __( 'View your order: %s', 'vulocart' ), $link );
        }

        return $text;
    }

    /**
     * Where and when to collect an order the customer picks up (Settings → Shipping & Tax → Local pickup), or ''.
     *
     * @param object $order Order\Order.
     * @return string
     */
    private static function pickup_text( $order ): string {
        $details = trim( (string) Utill::settings()['local_pickup_details'] );

        if ( 'local_pickup' !== $order->shipping_method || '' === $details ) {
            return '';
        }

        /* translators: %s: where and when to collect the order. */
        return "\n\n" . sprintf( __( "Collecting your order:\n%s", 'vulocart' ), $details );
    }

    /**
     * Sends the buyer a confirmation email right after an order is placed.
     * Silently does nothing for orders with no email on file - a cart
     * checked out with no customer_email is a valid, real state
     * (Rest::create_item()'s `customer_email` param is optional), not an
     * error to log.
     *
     * @param array{order: object} $payload Order\Order under the 'order' key.
     * @return void
     */
    public function send_order_confirmation( $payload ) {
        $order = $payload['order'];

        if ( empty( $order->customer_email ) ) {
            return;
        }

        $settings = Utill::settings();

        if ( empty( $settings['send_order_confirmation_email'] ) ) {
            return;
        }

        $subject = sprintf(
        /* translators: %s: order number, e.g. VC-000042. */
            __( 'Order %s confirmed', 'vulocart' ),
            $order->order_number
        );

        $body = sprintf(
            /* translators: 1: customer name or "there", 2: order number, 3: line items, 4: total amount with its currency, 5: currency code (not shown), 6: order number (repeated for tracking), 7: access token. */
            __(
                "Hi %1\$s,\n\nThanks for your order! Here's what you ordered:\n\n%3\$s\n\nTotal: %4\$s\n\nYour order is currently pending review. You can check on its status any time using your order number and access token below:\n\nOrder number: %6\$s\nAccess token: %7\$s",
                'vulocart'
            ),
            $order->customer_name ? $order->customer_name : __( 'there', 'vulocart' ),
            $order->order_number,
            $this->format_items( $order, 'confirmation' ),
            ProductView::money( (float) $order->total, $order->currency ),
            $order->currency,
            $order->order_number,
            $order->access_token
        ) . self::pickup_text( $order ) . $this->footer( $order, 'confirmation' );

        Mailer::send( 'order_confirmation', (string) $order->customer_email, $subject, $body, array( 'order' => $order ) );
    }

    /**
     * Sends the buyer a notice whenever an admin changes their order's
     * fulfillment status (Rest::update_item()/bulk_update_fulfillment_status())
     * - never fires for the initial pending status, since
     * create_from_cart() sets that directly rather than going through
     * update_fulfillment_status().
     *
     * @param array{order: object} $payload Order\Order under the 'order' key.
     * @return void
     */
    public function send_fulfillment_status_update( $payload ) {
        $this->send_status_update_email(
            $payload['order'],
            /* translators: 1: customer name or "there", 2: order number, 3: new fulfillment status. */
            __( "Hi %1\$s,\n\nYour order %2\$s fulfillment status is now: %3\$s.", 'vulocart' ),
            $payload['order']->fulfillment_status,
            'fulfillment_status'
        );
    }

    /**
     * Sends the buyer the tracking details an admin added or changed on an order already shipped
     * (OrderService::set_tracking()); the details themselves come from the `tracking` order section.
     *
     * @param array{order: object} $payload Order\Order under the 'order' key.
     * @return void
     */
    public function send_tracking_update( $payload ) {
        $this->send_status_update_email(
            $payload['order'],
            /* translators: 1: customer name or "there", 2: order number. */
            __( "Hi %1\$s,\n\nYour order %2\$s is on its way. You can follow it with the tracking details below.", 'vulocart' ),
            $payload['order']->fulfillment_status,
            'fulfillment_status'
        );
    }

    /**
     * Sends the buyer a notice whenever an admin changes their order's
     * payment status (Rest::update_item()/bulk_update_payment_status()/
     * refund_item()) - never fires for the initial pending status.
     *
     * @param array{order: object} $payload Order\Order under the 'order' key.
     * @return void
     */
    public function send_payment_status_update( $payload ) {
        $this->send_status_update_email(
            $payload['order'],
            /* translators: 1: customer name or "there", 2: order number, 3: new payment status. */
            __( "Hi %1\$s,\n\nYour order %2\$s payment status is now: %3\$s.", 'vulocart' ),
            $payload['order']->payment_status,
            'payment_status'
        );
    }

    /**
     * Shared body for send_fulfillment_status_update()/
     * send_payment_status_update() - same settings gate, same
     * silent-no-op-without-an-email rule, only the (already fully
     * translated, %1$s/%2$s/%3$s-placeholdered) body sentence and status
     * word differ.
     *
     * @param object $order         Order\Order.
     * @param string $body_template Translated body string with %1$s/%2$s/%3$s placeholders for name/order number/status.
     * @param string $status        The new status value to report.
     * @param string $context       `payment_status` or `fulfillment_status`, passed to the sections filters.
     * @return void
     */
    private function send_status_update_email( $order, string $body_template, string $status, string $context ): void {
        if ( empty( $order->customer_email ) ) {
            return;
        }

        $settings = Utill::settings();

        if ( empty( $settings['send_status_update_email'] ) ) {
            return;
        }

        $subject = sprintf(
        /* translators: %s: order number, e.g. VC-000042. */
            __( 'Update on your order %s', 'vulocart' ),
            $order->order_number
        );

        $body = sprintf(
            $body_template,
            $order->customer_name ? $order->customer_name : __( 'there', 'vulocart' ),
            $order->order_number,
            $status
        ) . $this->footer( $order, $context );

        Mailer::send( 'order_status', (string) $order->customer_email, $subject, $body, array( 'order' => $order ) );
    }

    /**
     * Emails the customer a request to pay what is still owed on an order: what they bought, the amount due, a link
     * to pay it online and, when bank transfer is switched on, the transfer instructions. Static so the admin REST route can call it
     * without a second instance of this class (the constructor registers the order listeners).
     *
     * @param object $order Order\Order.
     * @return bool Whether the mail was handed to wp_mail() successfully.
     */
    public static function send_payment_request( $order ): bool {
        if ( empty( $order->customer_email ) ) {
            return false;
        }

        $settings = Utill::settings();

        $lines = array();

        foreach ( $order->items as $item ) {
            $lines[] = sprintf( '- %1$s x %2$d', $item->title, $item->quantity );
        }

        $body = sprintf(
            /* translators: 1: customer name, 2: order number, 3: amount due with currency. */
            __( "Hi %1\$s,\n\nThis is a request for payment on order %2\$s.\n\nAmount due: %3\$s\n\n", 'vulocart' ),
            $order->customer_name ? $order->customer_name : __( 'there', 'vulocart' ),
            $order->order_number,
            ProductView::money( (float) $order->total, $order->currency )
        ) . implode( "\n", $lines ) . "\n\n";

        $link = isset( VuloCart()->order_payments ) ? VuloCart()->order_payments->link( $order ) : '';

        if ( '' !== $link ) {
            /* translators: %s: link to the page where the order can be paid. */
            $body .= sprintf( __( 'Pay online: %s', 'vulocart' ), $link ) . "\n\n";
        }

        $bank = ! empty( $settings['enable_bank_transfer'] ) ? \VuloCart\Payment\Gateways\BankTransferGateway::as_text( \VuloCart\Payment\Gateways\BankTransferGateway::payment_items( $order, $settings ) ) : '';

        if ( '' !== $bank ) {
            $body .= __( 'How to pay (bank transfer):', 'vulocart' ) . "\n" . $bank . "\n\n";
        }

        $body .= __( 'Reply to this email if you have any questions.', 'vulocart' ) . "\n" . get_bloginfo( 'name' );

        return Mailer::send(
            'payment_request',
            (string) $order->customer_email,
            /* translators: %s: order number. */
            sprintf( __( 'Payment request for order %s', 'vulocart' ), $order->order_number ),
            $body,
            array( 'order' => $order )
        );
    }
}
