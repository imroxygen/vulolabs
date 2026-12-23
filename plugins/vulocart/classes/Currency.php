<?php
/**
 * Currency class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * How many decimals a currency has, and rounding to them.
 *
 * Amounts are kept in the currency's normal unit (12.50 USD, 1500 JPY, 1.250 KWD). Most currencies have two decimals;
 * the yen, the won and others have none, and a few dinars have three (ISO 4217). Every total a buyer is charged is
 * rounded to its currency's decimals with `round()`, so a 10% coupon on 999 JPY takes off 100, not 99.90. A payment
 * gateway converts to its own smallest unit itself, because providers have their own exceptions (Stripe takes ISK and
 * UGX in hundredths although they have no decimals).
 *
 * @class       Currency class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Currency {

	/**
	 * Currencies with no decimals.
	 */
	const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/**
	 * Currencies with three decimals.
	 */
	const THREE_DECIMAL = array( 'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' );

	/**
	 * How many decimals a currency has: 0, 2 or 3.
	 *
	 * @param string|null $currency ISO 4217 code; empty means the store currency.
	 * @return int
	 */
	public static function decimals( $currency = null ): int {
		$code     = self::code( $currency );
		$decimals = in_array( $code, self::ZERO_DECIMAL, true ) ? 0 : ( in_array( $code, self::THREE_DECIMAL, true ) ? 3 : 2 );

		/**
		 * The number of decimals of a currency.
		 *
		 * @param int    $decimals 0, 2 or 3.
		 * @param string $code     ISO 4217 code, upper case.
		 */
		return max( 0, min( 4, (int) apply_filters( 'vulocart_currency_decimals', $decimals, $code ) ) );
	}

	/**
	 * Rounds an amount to the currency's decimals.
	 *
	 * @param float       $amount   Amount.
	 * @param string|null $currency ISO 4217 code; empty means the store currency.
	 * @return float
	 */
	public static function round( float $amount, $currency = null ): float {
		return round( $amount, self::decimals( $currency ) );
	}

	/**
	 * The upper-case code, or the store currency when none is given.
	 *
	 * @param string|null $currency ISO 4217 code.
	 * @return string
	 */
	public static function code( $currency = null ): string {
		$code = strtoupper( trim( (string) $currency ) );

		if ( '' === $code ) {
			$settings = wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );
			$code     = strtoupper( (string) $settings['default_currency'] );
		}

		return $code;
	}
}
