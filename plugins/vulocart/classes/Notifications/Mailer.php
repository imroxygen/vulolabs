<?php
/**
 * Mailer class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Notifications;

use VuloCart\Integrations\VuloMail\Integration;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Sends VuloCart's emails. Those to a customer can be changed in two places: the merchant's words come from VuloMail
 * when that is active (Integrations\VuloMail\Integration), and the `vulocart_email` filter can change anything.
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
        $email = Integration::change(
            array(
                'to'          => $to,
                'subject'     => $subject,
                'text'        => $text,
                'html'        => (string) ( $args['html'] ?? '' ),
                'from_name'   => '',
                'from_email'  => self::from_email(),
                'attachments' => (array) ( $args['attachments'] ?? array() ),
            ),
            $id,
            $args
        );

        if ( null === $email ) {
            return true;
        }

        /**
         * `vulocart_email` - an email to a customer, before it is sent.
         *
         * @param array{to: string, subject: string, text: string, html: string, from_name: string, from_email: string, attachments: string[]}|null $email
         *        The email; return null to not send it. With `html` empty it is sent as plain text. An `html` that
         *        is not a whole page gets a simple frame.
         * @param string               $id   Which email.
         * @param array<string, mixed> $args What the email is about: `order`, `name`, `product`, `link`.
         */
        $email = apply_filters( 'vulocart_email', $email, $id, $args );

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
     * Sends an email to the store itself, always in VuloCart's own words.
     *
     * @param string $subject Subject.
     * @param string $text    Plain text, paragraphs separated by an empty line.
     * @param string $to      A team member's address, instead of the store's.
     * @return bool Whether it was handed over.
     */
    public static function to_store( string $subject, string $text, string $to = '' ): bool {
        return self::hand_over(
            array(
                'to'          => is_email( $to ) ? $to : (string) get_option( 'admin_email' ),
                'subject'     => $subject,
                'text'        => $text,
                'html'        => '',
                'from_name'   => '',
                'from_email'  => self::from_email(),
                'attachments' => array(),
            )
        );
    }

    /**
     * The sender's address from Settings → Integrations, or '' for WordPress's own. WordPress sends from
     * `wordpress@` the site's host, which is no address on a host like `localhost`, and then every email fails:
     * the site's admin email is used instead.
     *
     * @return string
     */
    public static function from_email(): string {
        $settings = Utill::settings();
        $from     = sanitize_email( (string) $settings['notification_from_email'] );

        if ( '' !== $from ) {
            return $from;
        }

        $host = strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );

        if ( is_email( 'wordpress@' . preg_replace( '/^www\./', '', $host ) ) ) {
            return '';
        }

        return sanitize_email( (string) get_option( 'admin_email' ) );
    }

    /**
     * Gives a finished email to VuloMail, or to `wp_mail()` without it.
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

        $body = $is_html ? $email['html'] : $email['text'];

        if ( $is_html && false === stripos( $body, '<html' ) ) {
            $body = '<div style="font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#111827;max-width:480px;">' . $body . '</div>';
        }

        $sent = Integration::deliver( (string) $email['to'], (string) $email['subject'], $body, $headers, $email['attachments'] );

        remove_filter( 'wp_mail_from_name', $from_name );
        remove_action( 'phpmailer_init', $plain );

        // wp_mail() keeps one mailer per request; the next email must not carry this one's text.
        if ( $is_html && isset( $GLOBALS['phpmailer'] ) && is_object( $GLOBALS['phpmailer'] ) ) {
            $GLOBALS['phpmailer']->AltBody = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
        }

        return $sent;
    }
}
