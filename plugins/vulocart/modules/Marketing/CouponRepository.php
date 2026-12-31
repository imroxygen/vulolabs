<?php
/**
 * CouponRepository class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Marketing;

use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes `vulocart_coupons`, and holds the rules of a code: whether it can be used on a cart, and how much it
 * takes off. Codes are stored and matched upper-case, so "save10" and "SAVE10" are the same code.
 *
 * @class       CouponRepository class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CouponRepository {

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- this module's own table; every query is prepared.

    /**
     * The fully-prefixed `vulocart_coupons` table name.
     *
     * @return string
     */
    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . Utill::TABLES['coupons'];
    }

    /**
     * Every coupon, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list_all(): array {
        global $wpdb;

        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', self::table() ), ARRAY_A );
    }

    /**
     * One coupon by id.
     *
     * @param int $id Coupon id.
     * @return array<string, mixed>|null
     */
    public function find( int $id ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );

        return $row ? $row : null;
    }

    /**
     * One coupon by code, in any letter case.
     *
     * @param string $code Coupon code.
     * @return array<string, mixed>|null
     */
    public function find_by_code( string $code ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code = %s', self::table(), self::normalize( $code ) ), ARRAY_A );

        return $row ? $row : null;
    }

    /**
     * Creates a coupon.
     *
     * @param array<string, mixed> $data Sanitized fields.
     * @return array<string, mixed>|null The new row.
     */
    public function insert( array $data ): ?array {
        global $wpdb;

        if ( isset( $data['code'] ) ) {
            $data['code'] = self::normalize( (string) $data['code'] );
        }

        $wpdb->insert( self::table(), $data );

        return $this->find( (int) $wpdb->insert_id );
    }

    /**
     * Updates a coupon.
     *
     * @param int                  $id   Coupon id.
     * @param array<string, mixed> $data Sanitized fields to change.
     * @return array<string, mixed>|null Null when there is no such coupon.
     */
    public function update( int $id, array $data ): ?array {
        global $wpdb;

        if ( ! $this->find( $id ) ) {
            return null;
        }

        if ( isset( $data['code'] ) ) {
            $data['code'] = self::normalize( (string) $data['code'] );
        }

        if ( $data ) {
            $wpdb->update( self::table(), $data, array( 'id' => $id ) );
        }

        return $this->find( $id );
    }

    /**
     * Deletes a coupon. Orders that used it keep their discount and its code.
     *
     * @param int $id Coupon id.
     * @return bool Whether a coupon was deleted.
     */
    public function delete( int $id ): bool {
        global $wpdb;

        return (bool) $wpdb->delete( self::table(), array( 'id' => $id ) );
    }

    /**
     * Counts one more use of a coupon.
     *
     * @param int $id Coupon id.
     * @return void
     */
    public function increment_usage( int $id ): void {
        global $wpdb;

        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET times_used = times_used + 1 WHERE id = %d', self::table(), $id ) );
    }

    // phpcs:enable

    /**
     * Why a coupon cannot be used on a cart with this subtotal, or null when it can.
     *
     * @param array<string, mixed> $row      Coupon row.
     * @param float|null           $subtotal Cart subtotal; null skips the minimum-order check.
     * @param string|null          $currency What the subtotal and the coupon's amounts are in; null means the store currency.
     * @return string|null A message for the shopper.
     */
    public function problem( array $row, ?float $subtotal = null, $currency = null ): ?string {
        if ( empty( $row['is_active'] ) ) {
            return __( 'This coupon code is not valid.', 'vulocart' );
        }

        if ( ! empty( $row['expires_at'] ) && (string) $row['expires_at'] < current_time( 'mysql' ) ) {
            return __( 'This coupon code has expired.', 'vulocart' );
        }

        if ( null !== $row['usage_limit'] && '' !== $row['usage_limit'] && (int) $row['times_used'] >= (int) $row['usage_limit'] ) {
            return __( 'This coupon code has been used up.', 'vulocart' );
        }

        if ( null !== $subtotal && null !== $row['min_subtotal'] && '' !== $row['min_subtotal'] && $subtotal < (float) $row['min_subtotal'] ) {
            return sprintf(
                /* translators: %s: the minimum order amount. */
                __( 'This coupon needs an order of at least %s.', 'vulocart' ),
                html_entity_decode( \VuloCart\Storefront\ProductView::money( (float) $row['min_subtotal'], $currency ), ENT_QUOTES )
            );
        }

        return null;
    }

    /**
     * How much a coupon takes off a subtotal: a percentage of it, or a fixed amount, never more than the subtotal.
     *
     * @param array<string, mixed> $row      Coupon row.
     * @param float                $subtotal Cart subtotal.
     * @return float
     */
    public static function discount( array $row, float $subtotal ): float {
        $subtotal = max( 0.0, $subtotal );
        $amount   = max( 0.0, (float) $row['amount'] );
        $off      = 'percentage' === $row['amount_type'] ? $subtotal * min( 100.0, $amount ) / 100 : $amount;

        return round( min( $subtotal, $off ), 2 );
    }

    /**
     * A JSON list column (`product_ids`, `categories`) as an array; empty when there is no limit.
     *
     * @param mixed $value Column value: a JSON string, an array or null.
     * @return array<int, int|string>
     */
    public static function list_field( $value ): array {
        if ( is_string( $value ) && '' !== $value ) {
            $value = json_decode( $value, true );
        }

        if ( ! is_array( $value ) ) {
            return array();
        }

        return array_values(
            array_filter(
                $value,
                static function ( $item ) {
                    return '' !== $item && null !== $item && 0 !== $item;
                }
            )
        );
    }

    /**
     * The stored form of a code: trimmed and upper-case.
     *
     * @param string $code Code as typed.
     * @return string
     */
    public static function normalize( string $code ): string {
        return strtoupper( trim( $code ) );
    }
}
