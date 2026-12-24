<?php
/**
 * Html class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the text of an email into HTML and back. Mail programs read little CSS, so every style is inline.
 *
 * @class       Html class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Html {

    /**
     * A web address in a text.
     */
    const URL = 'https?://[^\s<>"]+';

    /**
     * Look of a link. Whoever restyles emails finds the links by this exact text.
     */
    const LINK_STYLE = 'color:#111827;word-break:break-word;';

    /**
     * Plain text as HTML: paragraphs, line breaks and links. The first "Label: address" on its own becomes a button.
     * A text can hold what a customer typed, so only addresses on this site get a button or hide behind a label.
     *
     * @param string $text Text, paragraphs separated by an empty line.
     * @return string
     */
    public static function from_text( string $text ): string {
        $html       = '';
        $has_button = false;

        foreach ( (array) preg_split( '/\n\s*\n/', str_replace( "\r", '', $text ) ) as $paragraph ) {
            $paragraph = trim( (string) $paragraph, "\n" );

            if ( '' === trim( $paragraph ) ) {
                continue;
            }

            $button     = $has_button ? '' : self::with_button( trim( $paragraph ) );
            $has_button = $has_button || '' !== $button;
            $html      .= '' === $button ? '<p style="margin:0 0 16px;">' . self::lines( $paragraph ) . '</p>' : $button;
        }

        return $html;
    }

    /**
     * A paragraph that ends in ": address", with a button instead of the address; '' for any other paragraph.
     *
     * @param string $paragraph Paragraph.
     * @return string
     */
    private static function with_button( string $paragraph ): string {
        if ( ! preg_match( '~^([^\n]+?)\s*[:：]\s+(' . self::URL . ')$~u', $paragraph, $found ) || preg_match( '~' . self::URL . '~', $found[1] ) || ! self::is_this_site( $found[2] ) ) {
            return '';
        }

        // A long label is a sentence: it stays above the button.
        if ( mb_strlen( $found[1] ) > 40 ) {
            return '<p style="margin:0 0 16px;">' . self::line( $found[1] . ':' ) . '</p>' . Mailer::button( __( 'Open the page', 'vulocart' ), $found[2] );
        }

        return Mailer::button( $found[1], $found[2] );
    }

    /**
     * The lines of a paragraph. An address under a label ("- Album", then its link) becomes a link on the label.
     *
     * @param string $paragraph Paragraph.
     * @return string
     */
    private static function lines( string $paragraph ): string {
        $lines = explode( "\n", $paragraph );
        $html  = array();
        $count = count( $lines );

        for ( $at = 0; $at < $count; $at++ ) {
            $line  = trim( $lines[ $at ] );
            $next  = trim( $lines[ $at + 1 ] ?? '' );
            $is_li = 0 === strpos( $line, '- ' );
            $space = ! $is_li && preg_match( '/^\s{4,}/', $lines[ $at ] ) ? '&nbsp;&nbsp;&nbsp;&nbsp;' : '';

            if ( $is_li ) {
                $line  = substr( $line, 2 );
                $space = '&bull; ';
            }

            if ( ( $is_li || 2 === $count ) && preg_match( '~^' . self::URL . '$~', $next ) && ! preg_match( '~' . self::URL . '~', $line ) && self::is_this_site( $next ) ) {
                $html[] = $space . self::link( $next, $line );
                ++$at;
                continue;
            }

            $html[] = $space . self::line( $line );
        }

        return implode( '<br />', $html );
    }

    /**
     * One line, escaped, its addresses as links.
     *
     * @param string $line Line.
     * @return string
     */
    private static function line( string $line ): string {
        $html = '';

        foreach ( (array) preg_split( '~(' . self::URL . ')~', $line, -1, PREG_SPLIT_DELIM_CAPTURE ) as $at => $part ) {
            if ( 0 === $at % 2 ) {
                $html .= esc_html( $part );
                continue;
            }

            // The full stop after an address is not part of it.
            $url   = rtrim( $part, '.,;:!?)' );
            $html .= self::link( $url, $url ) . esc_html( substr( $part, strlen( $url ) ) );
        }

        return $html;
    }

    /**
     * A link.
     *
     * @param string $url  Address.
     * @param string $text Text.
     * @return string
     */
    private static function link( string $url, string $text ): string {
        return '<a href="' . esc_url( $url ) . '" style="' . self::LINK_STYLE . '">' . esc_html( $text ) . '</a>';
    }

    /**
     * Whether an address is on this site.
     *
     * @param string $url Address.
     * @return bool
     */
    public static function is_this_site( string $url ): bool {
        return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    }

    /**
     * HTML as plain text, for the version of an email without a look. A link becomes "label: address".
     *
     * @param string $html HTML.
     * @return string
     */
    public static function to_text( string $html ): string {
        $html = preg_replace_callback(
            '~<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)</a>~is',
            static function ( $link ) {
                $label = trim( wp_strip_all_tags( $link[3] ) );

                return '' === $label || $label === $link[2] ? $link[2] : $label . ': ' . $link[2];
            },
            $html
        );
        $html = preg_replace( array( '~\s+~', '~<br\s*/?>~i', '~</(?:p|div|h[1-6]|li|tr|table)>|<hr[^>]*>~i' ), array( ' ', "\n", "\n\n" ), $html );
        $text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );

        return trim( preg_replace( array( '~[ \t]*\n[ \t]*~', '~\n{3,}~' ), array( "\n", "\n\n" ), $text ) );
    }

    /**
     * A text or HTML without its first paragraph, when that is a greeting: short, with a comma or exclamation mark at the end.
     *
     * @param string $text Text or HTML.
     * @return string
     */
    public static function without_greeting( string $text ): string {
        $is_greeting = preg_match( '~^\s*(?:<p[^>]*>(.{1,120}?)</p>|([^\n]{1,120})\n\s*\n)~u', $text, $found )
            && preg_match( '~[,،、，!！]\s*$~u', $found[2] ?? $found[1] );

        return $is_greeting ? ltrim( substr( $text, strlen( $found[0] ) ), "\n" ) : $text;
    }

    /**
     * A text without the store's name at the end.
     *
     * @param string $text Text.
     * @return string
     */
    public static function without_signature( string $text ): string {
        $end = "\n\n" . self::store_name();

        return substr( $text, -strlen( $end ) ) === $end ? substr( $text, 0, -strlen( $end ) ) : $text;
    }

    /**
     * The store's name.
     *
     * @return string
     */
    public static function store_name(): string {
        return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    }
}
