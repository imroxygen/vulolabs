<?php
/**
 * AddressService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Checkout;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Address AddressService.
 *
 * Where Address business logic lives - Rest calls only this class, same
 * as every other module's own Application service. An address here is a
 * plain, open-shape bag (full_name/phone/address_1/address_2/city/state/
 * postcode/country) snapshotted directly onto an Order, not a separate
 * persisted entity of its own.
 *
 * @class       AddressService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class AddressService {

    /**
     * Every field an address bag may carry, in a stable order - sanitize()
     * always returns exactly this key set (missing input becomes '') so a
     * caller never has to guess which keys are present.
     *
     * @var string[]
     */
    const FIELDS = array( 'full_name', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'company', 'tax_id' );

    /**
     * Countries whose addresses need a state, province or prefecture. Anywhere else the field may stay empty.
     *
     * @var string[]
     */
    const STATE_COUNTRIES = array( 'AE', 'AU', 'BR', 'CA', 'CN', 'ES', 'ID', 'IN', 'IT', 'JP', 'MX', 'MY', 'US', 'ZA' );

    /**
     * Countries that have no postcodes, or where people often don't know theirs.
     *
     * @var string[]
     */
    const NO_POSTCODE_COUNTRIES = array( 'AE', 'AG', 'AO', 'AW', 'BF', 'BI', 'BJ', 'BO', 'BS', 'BW', 'BZ', 'CD', 'CF', 'CG', 'CI', 'CK', 'CM', 'CW', 'DJ', 'DM', 'ER', 'FJ', 'GA', 'GD', 'GH', 'GM', 'GQ', 'GY', 'HK', 'IE', 'JM', 'KI', 'KM', 'KN', 'KP', 'LY', 'ML', 'MO', 'MR', 'MW', 'NR', 'NU', 'QA', 'RW', 'SB', 'SC', 'SL', 'SR', 'ST', 'SX', 'SY', 'TD', 'TG', 'TK', 'TL', 'TO', 'TV', 'UG', 'VU', 'YE', 'ZW' );

    /**
     * Postcode formats and the countries that use them. Each is a regular expression that PHP and the checkout's
     * JavaScript both read, matched against normalize_postcode(). A country not listed accepts any postcode.
     *
     * @var array<string, string[]>
     */
    const POSTCODE_FORMATS = array(
        '^\d{3}$'                      => array( 'IS', 'OM' ),
        '^\d{4}$'                      => array( 'AL', 'AM', 'AT', 'AU', 'BD', 'BE', 'BG', 'CH', 'CY', 'GE', 'GL', 'HU', 'LI', 'MK', 'NO', 'NZ', 'PH', 'SI', 'TN', 'ZA' ),
        '^\d{5}$'                      => array( 'BA', 'BL', 'CR', 'DE', 'DO', 'DZ', 'EE', 'EG', 'ES', 'FI', 'FR', 'GF', 'GP', 'GT', 'HR', 'ID', 'IQ', 'IT', 'JO', 'KE', 'KR', 'KW', 'LK', 'MA', 'MC', 'ME', 'MF', 'MQ', 'MX', 'MY', 'NC', 'NP', 'PE', 'PF', 'PK', 'PM', 'RE', 'RS', 'SM', 'TH', 'TR', 'UA', 'UY', 'VA', 'WF', 'YT' ),
        '^\d{6}$'                      => array( 'BY', 'CN', 'CO', 'EC', 'KG', 'NG', 'RO', 'RU', 'SG', 'TJ', 'TM', 'UZ' ),
        '^\d{5}([ -]?\d{4})?$'         => array( 'AS', 'FM', 'GU', 'MH', 'MP', 'PR', 'PW', 'SA', 'US', 'VI' ),
        '^\d{3} ?\d{2}$'               => array( 'CZ', 'GR', 'SE', 'SK' ),
        '^\d{2}[ -]?\d{3}$'            => array( 'PL' ),
        '^\d{3}[ -]?\d{4}$'            => array( 'CL', 'JP' ),
        '^\d{4}[ -]?\d{3}$'            => array( 'PT' ),
        '^\d{5}[ -]?\d{3}$'            => array( 'BR' ),
        '^\d{5}(\d{2})?$'              => array( 'IL' ),
        '^\d{5,6}$'                    => array( 'VN' ),
        '^\d{3}(\d{2,3})?$'            => array( 'TW' ),
        '^[1-9]\d{2} ?\d{3}$'          => array( 'IN' ),
        '^[1-9]\d{3} ?[A-Z]{2}$'       => array( 'NL' ),
        '^[A-Z]\d[A-Z][ -]?\d[A-Z]\d$' => array( 'CA' ),
        '^([A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}|GIR ?0AA|BFPO ?\d{1,4})$' => array( 'GB', 'GG', 'IM', 'JE' ),
        '^([A-Z]\d{4}[A-Z]{3}|\d{4})$' => array( 'AR' ),
        '^[A-Z]{3} ?\d{2,4}$'          => array( 'MT' ),
        '^(AD[ -]?)?\d{3}$'            => array( 'AD' ),
        '^(AX[ -]?)?\d{5}$'            => array( 'AX' ),
        '^(AZ[ -]?)?\d{4}$'            => array( 'AZ' ),
        '^(DK[ -]?)?\d{4}$'            => array( 'DK' ),
        '^(L[ -]?)?\d{4}$'             => array( 'LU' ),
        '^(LT[ -]?)?\d{5}$'            => array( 'LT' ),
        '^(LV[ -]?)?\d{4}$'            => array( 'LV' ),
        '^(MD[ -]?)?\d{4}$'            => array( 'MD' ),
    );

    /**
     * Fields validate() treats as required, besides the state and postcode in the countries that use them (see
     * required_fields()) - `address_2` (apartment/suite,
     * genuinely optional) and `phone` (Customer's own field, already
     * captured at the wizard's Customer step) are deliberately excluded.
     *
     * @var string[]
     */
    const REQUIRED_FIELDS = array( 'full_name', 'address_1', 'city', 'country' );

    /**
     * Fields required of a billing address when nothing in the order is shipped (downloads, online access): only
     * the country, which tax is worked out from. The checkout then asks for country, region and postcode only.
     *
     * @var string[]
     */
    const BILLING_ONLY_REQUIRED_FIELDS = array( 'country' );

    /**
     * The countries an address may be in (Settings → General → Where you sell): `only` lists them, or is null for
     * any country but those in `except`. A billing address follows the selling countries, a shipping address the
     * shipping ones. An empty "specific countries" list means every country, so a half-filled setting never closes
     * the checkout.
     *
     * @param string $kind `billing` or `shipping`.
     * @return array{only: string[]|null, except: string[]}
     */
    public static function allowed_countries( string $kind ): array {
        $settings = \VuloCart\Utill::settings();
        $codes    = static fn( $chosen ) => array_values( array_unique( array_filter( array_map( static fn( $code ) => strtoupper( sanitize_key( (string) $code ) ), (array) $chosen ) ) ) );
        $selling  = array(
            'only'   => null,
            'except' => array(),
        );

        if ( 'specific' === $settings['selling_locations'] && $codes( $settings['selling_countries'] ) ) {
            $selling['only'] = $codes( $settings['selling_countries'] );
        } elseif ( 'all_except' === $settings['selling_locations'] ) {
            $selling['except'] = $codes( $settings['selling_countries_except'] );
        }

        if ( 'shipping' !== $kind || 'selling' === $settings['shipping_locations'] ) {
            return $selling;
        }

        return array(
            'only'   => 'specific' === $settings['shipping_locations'] && $codes( $settings['shipping_countries'] ) ? $codes( $settings['shipping_countries'] ) : null,
            'except' => array(),
        );
    }

    /**
     * Whether an address may be in this country, see allowed_countries(). An address without a country is left to
     * the required-field check.
     *
     * @param string $country Two-letter country code.
     * @param string $kind    `billing` or `shipping`.
     * @return bool
     */
    public static function country_allowed( string $country, string $kind ): bool {
        $country = strtoupper( $country );

        if ( '' === $country ) {
            return true;
        }

        $allowed = self::allowed_countries( $kind );

        return null === $allowed['only'] ? ! in_array( $country, $allowed['except'], true ) : in_array( $country, $allowed['only'], true );
    }

    /**
     * The countries where the state is required, those where the postcode is not, and the postcode format of each
     * country that has one. The checkout reads the same rules.
     *
     * @return array{state: string[], no_postcode: string[], postcode: array<string, string>}
     */
    public static function country_rules(): array {
        $formats = array();

        foreach ( self::POSTCODE_FORMATS as $pattern => $countries ) {
            foreach ( $countries as $country ) {
                $formats[ $country ] = $pattern;
            }
        }

        /**
         * `vulocart_address_country_rules` - which countries need a state, which have no postcodes, and the postcode
         * format of a country (a regular expression without delimiters, for PHP and JavaScript alike).
         *
         * @param array{state: string[], no_postcode: string[], postcode: array<string, string>} $rules Keyed by two-letter country code.
         */
        $rules = (array) apply_filters(
            'vulocart_address_country_rules',
            array(
                'state'       => self::STATE_COUNTRIES,
                'no_postcode' => self::NO_POSTCODE_COUNTRIES,
                'postcode'    => $formats,
            )
        );

        return array(
            'state'       => array_values( (array) ( $rules['state'] ?? array() ) ),
            'no_postcode' => array_values( (array) ( $rules['no_postcode'] ?? array() ) ),
            'postcode'    => array_filter( array_map( 'strval', (array) ( $rules['postcode'] ?? array() ) ) ),
        );
    }

    /**
     * A postcode the way its format is checked: in capitals, single-spaced, with full-width characters (East Asian
     * keyboards) and Arabic-Indic digits written in ASCII. The address keeps the postcode as typed.
     *
     * @param string $postcode Postcode as typed.
     * @return string
     */
    public static function normalize_postcode( string $postcode ): string {
        static $characters = null;

        if ( null === $characters ) {
            $char       = static function ( int $code ): string {
                return html_entity_decode( '&#' . $code . ';', ENT_QUOTES, 'UTF-8' );
            };
            $characters = array(
                $char( 0x2212 ) => '-',
                $char( 0x30FC ) => '-',
            );

            foreach ( range( 0x2010, 0x2015 ) as $code ) {
                $characters[ $char( $code ) ] = '-';
            }

            foreach ( range( 0xFF01, 0xFF5E ) as $code ) {
                $characters[ $char( $code ) ] = chr( $code - 0xFEE0 );
            }

            foreach ( range( 0, 9 ) as $digit ) {
                $characters[ $char( 0x0660 + $digit ) ] = (string) $digit;
                $characters[ $char( 0x06F0 + $digit ) ] = (string) $digit;
            }
        }

        // Every space JavaScript's `\s` matches, so the checkout and this check agree.
        return strtoupper( trim( (string) preg_replace( '/[\s\p{Zs}\x{2028}\x{2029}\x{FEFF}]+/u', ' ', strtr( $postcode, $characters ) ) ) );
    }

    /**
     * Whether a postcode fits its country's format. An empty postcode passes, and so does any postcode of a country
     * without a format: whether one is needed at all is required_fields()' rule.
     *
     * @param string $postcode Postcode as typed.
     * @param string $country  Two-letter country code.
     * @return bool
     */
    public static function is_valid_postcode( string $postcode, string $country ): bool {
        $pattern  = self::country_rules()['postcode'][ strtoupper( $country ) ] ?? '';
        $postcode = self::normalize_postcode( $postcode );

        if ( '' === $pattern || '' === $postcode ) {
            return true;
        }

        // A pattern a filter broke refuses nobody.
        return 0 !== preg_match( '#' . str_replace( '#', '\#', $pattern ) . '#', $postcode );
    }

    /**
     * The fields a complete address in this country must have.
     *
     * @param string $country Two-letter country code.
     * @return string[]
     */
    public static function required_fields( string $country ): array {
        $country = strtoupper( $country );
        $rules   = self::country_rules();
        $fields  = self::REQUIRED_FIELDS;

        if ( in_array( $country, $rules['state'], true ) ) {
            $fields[] = 'state';
        }

        if ( ! in_array( $country, $rules['no_postcode'], true ) ) {
            $fields[] = 'postcode';
        }

        return $fields;
    }

    /**
     * Sanitizes a raw address bag into the full, stable FIELDS shape.
     *
     * @param array<string, mixed> $data Raw posted address fields.
     * @return array<string, string>
     */
    public function sanitize( array $data ): array {
        $sanitized = array();

        foreach ( self::FIELDS as $field ) {
            $sanitized[ $field ] = isset( $data[ $field ] ) ? sanitize_text_field( (string) $data[ $field ] ) : '';
        }

        return $sanitized;
    }

    /**
     * Checks whether every required field is present and non-empty, and that a postcode, when given, fits the country.
     *
     * @param array<string, string> $address  A sanitize()d address bag.
     * @param string[]|null         $required Fields that must be filled; the ones its country needs when null.
     * @return bool
     */
    public function validate( array $address, ?array $required = null ): bool {
        foreach ( null === $required ? self::required_fields( (string) ( $address['country'] ?? '' ) ) : $required as $field ) {
            if ( empty( $address[ $field ] ) ) {
                return false;
            }
        }

        return self::is_valid_postcode( (string) ( $address['postcode'] ?? '' ), (string) ( $address['country'] ?? '' ) );
    }

    /**
     * Whether every field in a sanitize()d address bag is blank - used by
     * callers deciding whether "no address given" and "an address with
     * every field empty" should be treated the same way.
     *
     * @param array<string, string> $address A sanitize()d address bag.
     * @return bool
     */
    public function is_empty( array $address ): bool {
        foreach ( $address as $value ) {
            if ( '' !== $value ) {
                return false;
            }
        }

        return true;
    }
}
