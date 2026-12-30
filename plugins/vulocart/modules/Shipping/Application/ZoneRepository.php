<?php
/**
 * ZoneRepository class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Shipping\Application;

use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the shipping zones (`vulocart_shipping_zones`) and their rates (`vulocart_shipping_rates`), and
 * finds the zone an address falls in.
 *
 * @class       ZoneRepository class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ZoneRepository {

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- this module's own tables; every query is prepared.

    /**
     * The fully-prefixed `vulocart_shipping_zones` table name.
     *
     * @return string
     */
    private static function zones_table(): string {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['shipping_zones'];
    }

    /**
     * The fully-prefixed `vulocart_shipping_rates` table name.
     *
     * @return string
     */
    private static function rates_table(): string {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['shipping_rates'];
    }

    /**
     * Every zone, highest priority first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list_zones(): array {
        global $wpdb;

        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY priority DESC, name ASC', self::zones_table() ), ARRAY_A );

        return array_map( array( $this, 'decode_zone' ), $rows );
    }

    /**
     * One zone.
     *
     * @param int $id Zone id.
     * @return array<string, mixed>|null
     */
    public function find_zone( int $id ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::zones_table(), $id ), ARRAY_A );

        return $row ? $this->decode_zone( $row ) : null;
    }

    /**
     * The highest-priority zone an address falls in, or null. A zone with regions matches only those states of its
     * countries; a zone without them matches the whole country.
     *
     * @param string      $country ISO 3166-1 alpha-2 country code.
     * @param string|null $state   State code, when known.
     * @return array<string, mixed>|null
     */
    public function zone_for( string $country, $state = null ): ?array {
        $country = strtoupper( $country );
        $state   = $state ? strtoupper( (string) $state ) : '';

        foreach ( $this->list_zones() as $zone ) {
            if ( ! in_array( $country, $zone['countries'], true ) ) {
                continue;
            }

            // Regions only narrow the countries they name: a zone of "US, CA" with regions "US:NY" matches New York
            // and all of Canada.
            $narrowed = array_filter( $zone['regions'], fn( $region ) => 0 === strpos( $region, $country . ':' ) );

            if ( ! $narrowed || ( '' !== $state && in_array( $country . ':' . $state, $narrowed, true ) ) ) {
                return $zone;
            }
        }

        return null;
    }

    /**
     * Creates a zone.
     *
     * @param array<string, mixed> $data Sanitized fields; `countries` and `regions` as arrays.
     * @return array<string, mixed>|null
     */
    public function insert_zone( array $data ): ?array {
        global $wpdb;

        $wpdb->insert( self::zones_table(), $this->encode_zone( $data ) );

        return $this->find_zone( (int) $wpdb->insert_id );
    }

    /**
     * Updates a zone.
     *
     * @param int                  $id   Zone id.
     * @param array<string, mixed> $data Sanitized fields to change.
     * @return array<string, mixed>|null Null when there is no such zone.
     */
    public function update_zone( int $id, array $data ): ?array {
        global $wpdb;

        if ( ! $this->find_zone( $id ) ) {
            return null;
        }

        if ( $data ) {
            $wpdb->update( self::zones_table(), $this->encode_zone( $data ), array( 'id' => $id ) );
        }

        return $this->find_zone( $id );
    }

    /**
     * Deletes a zone and its rates.
     *
     * @param int $id Zone id.
     * @return bool Whether a zone was deleted.
     */
    public function delete_zone( int $id ): bool {
        global $wpdb;

        $wpdb->delete( self::rates_table(), array( 'zone_id' => $id ) );

        return (bool) $wpdb->delete( self::zones_table(), array( 'id' => $id ) );
    }

    /**
     * Every rate, by zone and then weight band; or the rates of one zone.
     *
     * @param int|null $zone_id Only this zone's rates.
     * @return array<int, array<string, mixed>>
     */
    public function list_rates( ?int $zone_id = null ): array {
        global $wpdb;

        $rows = null === $zone_id
            ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY zone_id ASC, min_weight ASC, id ASC', self::rates_table() ), ARRAY_A )
            : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE zone_id = %d ORDER BY min_weight ASC, id ASC', self::rates_table(), $zone_id ), ARRAY_A );

        return array_map( array( $this, 'decode_rate' ), (array) $rows );
    }

    /**
     * One rate.
     *
     * @param int $id Rate id.
     * @return array<string, mixed>|null
     */
    public function find_rate( int $id ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::rates_table(), $id ), ARRAY_A );

        return $row ? $this->decode_rate( $row ) : null;
    }

    /**
     * Creates a rate.
     *
     * @param array<string, mixed> $data Sanitized fields.
     * @return array<string, mixed>|null
     */
    public function insert_rate( array $data ): ?array {
        global $wpdb;

        $wpdb->insert( self::rates_table(), $data );

        return $this->find_rate( (int) $wpdb->insert_id );
    }

    /**
     * Updates a rate.
     *
     * @param int                  $id   Rate id.
     * @param array<string, mixed> $data Sanitized fields to change.
     * @return array<string, mixed>|null Null when there is no such rate.
     */
    public function update_rate( int $id, array $data ): ?array {
        global $wpdb;

        if ( ! $this->find_rate( $id ) ) {
            return null;
        }

        if ( $data ) {
            $wpdb->update( self::rates_table(), $data, array( 'id' => $id ) );
        }

        return $this->find_rate( $id );
    }

    /**
     * Deletes a rate.
     *
     * @param int $id Rate id.
     * @return bool Whether a rate was deleted.
     */
    public function delete_rate( int $id ): bool {
        global $wpdb;

        return (bool) $wpdb->delete( self::rates_table(), array( 'id' => $id ) );
    }

    // phpcs:enable

    /**
     * A zone row with its lists decoded.
     *
     * @param array<string, mixed> $row Zone row.
     * @return array<string, mixed>
     */
    private function decode_zone( array $row ): array {
        $countries = json_decode( (string) $row['countries'], true );
        $regions   = $row['regions'] ? json_decode( (string) $row['regions'], true ) : array();

        return array(
            'id'        => (int) $row['id'],
            'name'      => (string) $row['name'],
            'countries' => is_array( $countries ) ? array_values( array_map( 'strval', $countries ) ) : array(),
            'regions'   => is_array( $regions ) ? array_values( array_map( 'strval', $regions ) ) : array(),
            'priority'  => (int) $row['priority'],
        );
    }

    /**
     * A zone's lists encoded for storage.
     *
     * @param array<string, mixed> $data Zone fields.
     * @return array<string, mixed>
     */
    private function encode_zone( array $data ): array {
        if ( array_key_exists( 'countries', $data ) ) {
            $data['countries'] = wp_json_encode( array_values( (array) $data['countries'] ) );
        }

        if ( array_key_exists( 'regions', $data ) ) {
            $data['regions'] = empty( $data['regions'] ) ? null : wp_json_encode( array_values( (array) $data['regions'] ) );
        }

        return $data;
    }

    /**
     * A rate row with its numbers typed.
     *
     * @param array<string, mixed> $row Rate row.
     * @return array<string, mixed>
     */
    private function decode_rate( array $row ): array {
        return array(
            'id'                      => (int) $row['id'],
            'zone_id'                 => (int) $row['zone_id'],
            'label'                   => (string) $row['label'],
            'base_cost'               => (float) $row['base_cost'],
            'min_weight'              => (float) $row['min_weight'],
            'max_weight'              => null === $row['max_weight'] ? null : (float) $row['max_weight'],
            'cost_per_weight_unit'    => (float) $row['cost_per_weight_unit'],
            'free_shipping_threshold' => null === $row['free_shipping_threshold'] ? null : (float) $row['free_shipping_threshold'],
        );
    }
}
