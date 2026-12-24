<?php
/**
 * Integration class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Integrations\VuloMail;

use VuloCart\Notifications\Html;
use VuloCart\Notifications\Mailer;
use VuloCart\Notifications\OrderEmails;
use VuloCart\Storefront\ProductView;
use VuloLabs\Integrations\VuloMailIntegration;

defined( 'ABSPATH' ) || exit;

/**
 * Uses VuloMail when it is active: the merchant's version of an email, and the delivery with its log. Without it, emails
 * keep VuloCart's words and go through `wp_mail()`. VuloCart never installs VuloMail itself.
 *
 * Unlike other plugins, VuloCart does not use the shared `send()`: its emails are written by the code that sends them,
 * and a merchant's template is put around that text.
 *
 * @class       Integration class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Integration extends VuloMailIntegration {

    /**
     * Tags that VuloMail's editor offers in every email and that mean nothing in VuloCart's: they are left out.
     */
    const OTHER_TAGS = array( '[period_start]', '[period_end]', '[total_orders]', '[total_sales]', '[store_earnings]', '[commission_rate]', '[commission_amount]', '[total_refunds]', '[net_earnings]' );

    /**
     * Registers the templates.
     */
    public function __construct() {
        new Templates();
    }

    /**
     * VuloCart's templates.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function templates() {
        return Templates::defaults();
    }

    /**
     * Name of the sender in VuloMail's log.
     *
     * @return string
     */
    protected static function source() {
        return 'vulocart';
    }

    /**
     * What the admin pages need to know: whether VuloMail is there, and where to get it or edit the emails.
     *
     * @return array{installed: bool, plugin_url: string, can_activate: bool, templates_url: string}
     */
    public static function get_admin_localize_data(): array {
        return self::build_install_state() + array( 'templates_url' => admin_url( 'admin.php?page=vulomail#&tab=email-templates' ) );
    }

    /**
     * Hands an email over for delivery.
     *
     * @param string   $to          Recipient.
     * @param string   $subject     Subject.
     * @param string   $message     Text or HTML.
     * @param string[] $headers     Headers.
     * @param string[] $attachments File paths.
     * @return bool Whether it was accepted.
     */
    public static function deliver( string $to, string $subject, string $message, array $headers = array(), array $attachments = array() ): bool {
        if ( ! function_exists( 'vulomail_send_email' ) ) {
            return (bool) wp_mail( $to, $subject, $message, $headers, $attachments );
        }

        return true === vulomail_send_email(
            array(
                'to'          => $to,
                'subject'     => $subject,
                'message'     => $message,
                'headers'     => $headers,
                'attachments' => $attachments,
                'source'      => self::source(),
            )
        );
    }

    /**
     * An email with the merchant's words from VuloMail. One nobody changed there comes back as it is, so it stays translated.
     *
     * @param array<string, mixed> $email `subject`, `text` and `html`, see the `vulocart_email` filter.
     * @param string               $id    Which email.
     * @param array<string, mixed> $args  What it is about, see Mailer::send().
     * @return array<string, mixed>|null Null when the merchant switched it off.
     */
    public static function change( array $email, string $id, array $args ): ?array {
        $entry = class_exists( '\VuloMail\Templates\Registry' ) ? ( Templates::emails()[ $id ] ?? null ) : null;

        if ( ! $entry ) {
            return $email;
        }

        $name = Templates::CATEGORY . '/' . $id;

        if ( ! \VuloMail\Templates\Registry::is_enabled( $name ) ) {
            return null;
        }

        $own     = (array) \VuloMail\Templates\Registry::load( $name );
        $default = (array) \VuloMail\Templates\Registry::defaults( $name );
        $content = trim( (string) ( $own['content'] ?? '' ) );
        $subject = trim( (string) ( $own['subject'] ?? '' ) );
        $values  = self::values( $email, $args );

        if ( '' !== $subject && $subject !== $default['subject'] ) {
            $email['subject'] = trim( self::substitute_tags( $subject, $values, true ) );
        }

        if ( '' === $content || $content === $default['content'] ) {
            return $email;
        }

        $has_text = false !== stripos( $content, '{text}' );

        // The customer cannot do without this, whatever the merchant deleted.
        if ( ! $has_text && ( 'text' === $entry['keep'] || ( 'link' === $entry['keep'] && false === stripos( $content, '{link}' ) ) ) ) {
            $content .= '{text}';
        }

        return self::fill( $email, $content, $values );
    }

    /**
     * Fills in the merchant's template, as HTML and as plain text.
     *
     * @param array<string, mixed>  $email   The email.
     * @param string                $content The template.
     * @param array<string, string> $values  Values by tag.
     * @return array<string, mixed>
     */
    private static function fill( array $email, string $content, array $values ): array {
        // A button or link that leads nowhere in this email is left out.
        foreach ( array( '{link}', '{order_link}' ) as $link ) {
            if ( '' === ( $values[ $link ] ?? '' ) ) {
                $anchor  = '<a\b[^>]*\bhref=["\']' . preg_quote( $link, '~' ) . '["\'][^>]*>.*?</a>';
                $content = preg_replace( '~<p\b[^>]*>\s*' . $anchor . '\s*</p>|' . $anchor . '~is', '', $content );
            }
        }

        $content = self::restyle( $content );

        // The text has paragraphs of its own, and those cannot stand inside one.
        $content = preg_replace( '~<(p|h[1-6])\b[^>]*>\s*(\{text\})\s*</\1>~i', '<div>$2</div>', $content );
        $text    = Html::without_signature( Html::without_greeting( $email['text'] ) );
        $safe    = array_map( static fn( $value ) => nl2br( esc_html( $value ) ), $values );

        foreach ( array( '{link}', '{order_link}' ) as $link ) {
            $safe[ $link ] = esc_url( $values[ $link ] ?? '' );
        }

        // Last, so words in curly brackets that a customer typed are not filled in.
        $safe['{text}']   = '' === $email['html'] ? Html::from_text( $text ) : Html::without_greeting( $email['html'] );
        $values['{text}'] = $text;

        $email['html'] = self::substitute_tags( $content, $safe );
        $email['text'] = self::substitute_tags( Html::to_text( $content ), $values );

        return $email;
    }

    /**
     * Gives the buttons and pictures from VuloMail's editor a look. Of a button it saves the colour (as the colour of the
     * text), the side and the size of the letters; the rest is VuloCart's.
     *
     * @param string $content The template.
     * @return string
     */
    private static function restyle( string $content ): string {
        $content = preg_replace_callback(
            '~<p\b[^>]*>\s*<a\b([^>]*)>((?:(?!</?a\b).)*)</a>\s*</p>~is',
            static function ( $button ) {
                $url   = preg_match( '~\bhref=(["\'])(.*?)\1~is', $button[1], $found ) ? trim( $found[2] ) : '';
                $style = preg_match( '~\bstyle=(["\'])(.*?)\1~is', $button[1], $found ) ? $found[2] : '';

                if ( '' === $url ) {
                    return '';
                }

                $look = Mailer::BUTTON_STYLE;

                // Black is what a new button starts with: that one keeps the store's colour.
                if ( preg_match( '~(?:^|;)\s*color:\s*(#[0-9a-f]{6})\b~i', $style, $colour ) && '#000000' !== $colour[1] ) {
                    list( $red, $green, $blue ) = sscanf( $colour[1], '#%02x%02x%02x' );

                    $text = $red * 0.299 + $green * 0.587 + $blue * 0.114 > 150 ? '#111827' : '#ffffff';
                    $look = str_replace( array( 'background:#111827', 'color:#ffffff' ), array( 'background:' . $colour[1], 'color:' . $text ), $look );
                }

                preg_match_all( '~(?:^|;)\s*(font-(?:size|weight):\s*[0-9.]+(?:px)?)~i', $style, $fonts );

                $side = preg_match( '~text-align:\s*(left|center|right)~i', $style, $found ) ? 'text-align:' . $found[1] . ';' : '';

                return '<p style="margin:24px 0;' . $side . '"><a href="' . $url . '" style="' . $look . implode( ';', $fonts[1] ) . '">' . $button[2] . '</a></p>';
            },
            $content
        );

        // A large picture would be wider than the email.
        return preg_replace( '~<img\b(?![^>]*\bstyle=)~i', '<img style="max-width:100%;height:auto;"', preg_replace( '~(<img\b[^>]*\bstyle=["\'])~i', '$1max-width:100%;height:auto;', $content ) );
    }

    /**
     * What the tags stand for in an email. What a customer typed comes last, see fill().
     *
     * @param array<string, mixed> $email The email.
     * @param array<string, mixed> $args  What it is about.
     * @return array<string, string>
     */
    private static function values( array $email, array $args ): array {
        $order = $args['order'] ?? null;
        $name  = (string) ( $args['name'] ?? ( $order ? $order->customer_name : '' ) );

        $store = Html::store_name();
        $name  = '' === $name ? __( 'there', 'vulocart' ) : $name;

        // Those in square brackets are the ones VuloMail's editor offers.
        return array_fill_keys( self::OTHER_TAGS, '' ) + array(
            '{store_name}'    => $store,
            '[store_name]'    => $store,
            '[site_name]'     => $store,
            '[store_email]'   => '' === $email['from_email'] ? (string) get_option( 'admin_email' ) : $email['from_email'],
            '[date]'          => wp_date( (string) get_option( 'date_format' ) ),
            '{link}'          => (string) ( $args['link'] ?? self::last_link( $email['text'] ) ),
            '{order_number}'  => $order ? (string) $order->order_number : '',
            '{order_total}'   => $order ? html_entity_decode( ProductView::money( (float) $order->total, $order->currency ), ENT_QUOTES ) : '',
            '{order_items}'   => $order ? implode( "\n", array_map( static fn( $item ) => '- ' . $item->title . ' × ' . $item->quantity, (array) $order->items ) ) : '',
            '{order_link}'    => $order ? OrderEmails::account_link( $order ) : '',
            '{product}'       => (string) ( $args['product'] ?? '' ),
            '{subject}'       => $email['subject'],
            '[user_email]'    => $email['to'],
            '{customer_name}' => $name,
            '[user_name]'     => $name,
        );
    }

    /**
     * The last link to this site in a text: that is where VuloCart's emails put the next step.
     *
     * @param string $text Text.
     * @return string Address, or ''.
     */
    private static function last_link( string $text ): string {
        preg_match_all( '~' . Html::URL . '~', $text, $found );

        $links = array_filter( $found[0], array( Html::class, 'is_this_site' ) );

        return $links ? rtrim( (string) end( $links ), '.,;:!?)' ) : '';
    }
}
