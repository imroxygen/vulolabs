<?php
/**
 * AddressService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Address\Application;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Address module AddressService.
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
     * The countries where the state is required, and those where the postcode is not. The checkout reads the same lists.
     *
     * @return array{state: string[], no_postcode: string[]}
     */
    public static function country_rules(): array {
        /**
         * `vulocart_address_country_rules` - which countries need a state and which have no postcodes.
         *
         * @param array{state: string[], no_postcode: string[]} $rules Two-letter country codes.
         */
        $rules = (array) apply_filters(
            'vulocart_address_country_rules',
            array(
                'state'       => self::STATE_COUNTRIES,
                'no_postcode' => self::NO_POSTCODE_COUNTRIES,
            )
        );

        return array(
            'state'       => array_values( (array) ( $rules['state'] ?? array() ) ),
            'no_postcode' => array_values( (array) ( $rules['no_postcode'] ?? array() ) ),
        );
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
     * Checks whether every required field is present and non-empty.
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

        return true;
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
