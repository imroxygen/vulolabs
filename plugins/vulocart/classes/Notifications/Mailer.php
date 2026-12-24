<?php
/**
 * Mailer class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Notifications;

use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Sends every email to a customer, so they share one sender address and one place to change them: the
 * `vulocart_email` filter. Emails to the store itself go straight to `wp_mail()`.
 *
 * @class       Mailer class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Mailer {

    /**
     * Look of a button in an email. Whoever restyles emails finds the buttons by this exact text.
     */
    const BUTTON_STYLE = 'display:inline-block;padding:12px 20px;background:#111827;color:#ffffff;text-decoration:none;border-radius:6px;';

    /**
     * Sends an email to a customer.
     *
     * @param string               $id      Which email, e.g. `order_confirmation`.
     * @param string               $to      Recipient.
     * @param string               $subject Subject.
     * @param string               $text    The email as plain text, paragraphs separated by an empty line.
     * @param array<string, mixed> $args    Optional. `html`: the same as HTML, without a frame around it; `order`: the order it is
     *                                      about; `name`: who gets it, when that is not the order's customer; `product`: a product's
     *                                      name; `link`: where the customer goes next, when that is not the last link in
     *                                      the text; `attachments`: file paths.
     * @return bool Whether it was handed over. Also true when it is switched off, so nobody tries again.
     */
    public static function send( string $id, string $to, string $subject, string $text, array $args = array() ): bool {
        $settings = wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );
        $html     = (string) ( $args['html'] ?? '' );

        /**
         * `vulocart_email` - an email to a customer, before it is sent.
         *
         * @param array{to: string, subject: string, text: string, html: string, from_name: string, from_email: string, attachments: string[]}|null $email
         *        The email; return null to not send it. With `html` empty it is sent as plain text.
         * @param string               $id   Which email.
         * @param array<string, mixed> $args What the email is about: `order`, `name`, `product`, `link`.
         */
        $email = apply_filters(
            'vulocart_email',
            array(
                'to'          => $to,
                'subject'     => $subject,
                'text'        => $text,
                'html'        => '' === $html ? '' : '<div style="font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#111827;max-width:480px;">' . $html . '</div>',
                'from_name'   => '',
                'from_email'  => sanitize_email( (string) $settings['notification_from_email'] ),
                'attachments' => (array) ( $args['attachments'] ?? array() ),
            ),
            $id,
            $args
        );

        return is_array( $email ) ? self::hand_over( $email ) : true;
    }

    /**
     * A button for the `html` of an email.
     *
     * @param string $label Text on it.
     * @param string $url   Where it goes.
     * @return string
     */
    public static function button( string $label, string $url ): string {
        return '<p style="margin:24px 0;"><a href="' . esc_url( $url ) . '" style="' . self::BUTTON_STYLE . '">' . esc_html( $label ) . '</a></p>';
    }

    /**
     * Gives a finished email to `wp_mail()`.
     *
     * @param array<string, mixed> $email See the `vulocart_email` filter.
     * @return bool
     */
    public static function hand_over( array $email ): bool {
        $headers = array();
        $is_html = '' !== $email['html'];
        $name    = trim( str_replace( array( '"', '<', '>', "\r", "\n" ), '', (string) $email['from_name'] ) );

        if ( $is_html ) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        }

        if ( '' !== $email['from_email'] ) {
            $headers[] = 'From: ' . ( '' === $name ? $email['from_email'] : $name . ' <' . $email['from_email'] . '>' );
        }

        // Without an address of its own, only the name differs from what WordPress uses.
        $from_name = static fn( $current ) => '' === $name ? $current : $name;
        $plain     = static function ( $mailer ) use ( $email ) {
            $mailer->AltBody = $email['text']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
        };

        add_filter( 'wp_mail_from_name', $from_name );

        if ( $is_html ) {
            add_action( 'phpmailer_init', $plain );
        }

        $sent = (bool) wp_mail( $email['to'], $email['subject'], $is_html ? $email['html'] : $email['text'], $headers, $email['attachments'] );

        remove_filter( 'wp_mail_from_name', $from_name );
        remove_action( 'phpmailer_init', $plain );

        // wp_mail() keeps one mailer per request; the next email must not carry this one's text.
        if ( $is_html && isset( $GLOBALS['phpmailer'] ) && is_object( $GLOBALS['phpmailer'] ) ) {
            $GLOBALS['phpmailer']->AltBody = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
        }

        return $sent;
    }
}
