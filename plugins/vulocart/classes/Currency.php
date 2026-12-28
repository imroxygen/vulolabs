<?php
/**
 * Currency class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

use VuloCart\Domain\Product\Product;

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
 * It also converts between currencies, for stores that sell in more than one. Free has no exchange rates: without a
 * `vulocart_currency_rate` listener (VuloCart Pro's Multi-currency) every amount stays as it is. While a shopper uses
 * another currency, `scope()` holds it, and `ProductService` hands out products converted to it (`localize()`).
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
	 * A product's own amounts besides its prices, all in `meta.type_details`.
	 */
	const PRODUCT_AMOUNTS = array( 'sign_up_fee', 'deposit_amount', 'goal_amount', 'min_amount', 'max_amount', 'fee_fixed', 'bonus_amount', 'bonus_min_spend', 'preorder_fee' );

	/**
	 * Marks the meta of a converted product, so that it can never be saved as the product's own.
	 */
	const CONVERTED_KEY = '_converted_to';

	/**
	 * The currency the present shopper buys in; null outside the storefront.
	 *
	 * @var string|null
	 */
	private static $scope = null;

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
	 * A percentage of an amount, rounded to the currency's decimals.
	 *
	 * @param float       $amount   Amount.
	 * @param float       $percent  Percentage, from 0 to 100.
	 * @param string|null $currency ISO 4217 code; empty means the store currency.
	 * @return float
	 */
	public static function percent_of( float $amount, float $percent, $currency = null ): float {
		return self::round( $amount * $percent / 100, $currency );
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
			$settings = Utill::settings();
			$code     = strtoupper( (string) $settings['default_currency'] );
		}

		return $code;
	}

	/**
	 * The currency the present shopper buys in, or null when the request is not a shopper's (an admin screen, a cron
	 * job): products then keep their own prices.
	 *
	 * @return string|null
	 */
	public static function scope(): ?string {
		return self::$scope;
	}

	/**
	 * Sets the currency products are converted to from here on.
	 *
	 * @param string|null $currency ISO 4217 code; null to stop converting.
	 * @return string|null The one before it, to set back afterwards.
	 */
	public static function set_scope( ?string $currency ): ?string {
		$before      = self::$scope;
		self::$scope = null === $currency ? null : self::code( $currency );

		return $before;
	}

	/**
	 * The currency a shopper chose or is shown: the store's, unless a module lets shoppers use another one.
	 *
	 * @return string
	 */
	public static function of_shopper(): string {
		$store = self::code();

		/**
		 * `vulocart_shopper_currency` - the currency the present visitor buys in. Only a currency that has an exchange
		 * rate (`vulocart_currency_rate`) is used.
		 *
		 * @param string $currency The store currency.
		 */
		$chosen = self::code( (string) apply_filters( 'vulocart_shopper_currency', $store ) );

		return self::rate( $chosen ) > 0 ? $chosen : $store;
	}

	/**
	 * How much of a currency one unit of the store currency is worth.
	 *
	 * @param string|null $currency ISO 4217 code; empty means the store currency.
	 * @return float 1 for the store currency, 0 when there is no rate.
	 */
	public static function rate( $currency ): float {
		$code = self::code( $currency );

		if ( self::code() === $code ) {
			return 1.0;
		}

		/**
		 * `vulocart_currency_rate` - how much of a currency one unit of the store currency is worth; 0 when unknown.
		 *
		 * @param float  $rate 0.
		 * @param string $code ISO 4217 code, upper case.
		 */
		$rate = (float) apply_filters( 'vulocart_currency_rate', 0.0, $code );

		return $rate > 0 ? $rate : 0.0;
	}

	/**
	 * An amount in another currency, rounded to its decimals. Without a rate for both, it stays as it is.
	 *
	 * @param float       $amount Amount.
	 * @param string|null $from   Its currency; empty means the store currency.
	 * @param string|null $to     The wanted one; empty means the store currency.
	 * @return float
	 */
	public static function convert( float $amount, $from, $to ): float {
		$factor = self::factor( $from, $to );

		return null === $factor ? $amount : self::round( $amount * $factor, $to );
	}

	/**
	 * What to multiply an amount by to get it in another currency.
	 *
	 * @param string|null $from Its currency; empty means the store currency.
	 * @param string|null $to   The wanted one; empty means the store currency.
	 * @return float|null Null when both are the same, or one has no rate.
	 */
	private static function factor( $from, $to ): ?float {
		$from = self::code( $from );
		$to   = self::code( $to );

		if ( $from === $to ) {
			return null;
		}

		$from = self::rate( $from );
		$to   = self::rate( $to );

		return $from > 0 && $to > 0 ? $to / $from : null;
	}

	/**
	 * A price in another currency, also rounded the way the store wants its prices (to 0.99, for example).
	 *
	 * @param float       $amount Price.
	 * @param string|null $from   Its currency; empty means the store currency.
	 * @param string|null $to     The wanted one; empty means the store currency.
	 * @return float
	 */
	public static function convert_price( float $amount, $from, $to ): float {
		$factor = $amount > 0 ? self::factor( $from, $to ) : null;

		if ( null === $factor ) {
			return $amount;
		}

		/**
		 * `vulocart_converted_price` - a product price after its conversion to a shopper's currency, before it is
		 * rounded to the currency's decimals.
		 *
		 * @param float  $price    Converted price.
		 * @param string $currency Its currency.
		 */
		return self::round( max( 0.0, (float) apply_filters( 'vulocart_converted_price', $amount * $factor, self::code( $to ) ) ), $to );
	}

	/**
	 * An amount a module keeps for a product (a week's rent, a variant's price) in the currency this product object is in.
	 * Unchanged unless the product was converted, so it is safe to call always.
	 *
	 * @param float   $amount   Amount in the product's own currency.
	 * @param Product $product  Product, converted or not.
	 * @param bool    $is_price Whether it is a price, to be rounded like one.
	 * @return float
	 */
	public static function for_product( float $amount, $product, bool $is_price = false ): float {
		if ( ! $product || empty( $product->original ) ) {
			return $amount;
		}

		return $is_price
			? self::convert_price( $amount, $product->original->currency, $product->currency )
			: self::convert( $amount, $product->original->currency, $product->currency );
	}

	/**
	 * A copy of a product with its prices and other amounts in a currency; the product itself when nothing has to be
	 * converted. The copy is for showing and selling only.
	 *
	 * @param Product|null $product  Product, converted or not.
	 * @param string|null  $currency ISO 4217 code; null for the shopper's (`scope()`).
	 * @return Product|null
	 */
	public static function localize( $product, $currency = null ) {
		$to = null === $currency ? self::$scope : self::code( $currency );

		if ( ! $product || null === $to ) {
			return $product;
		}

		$own  = $product->original ? $product->original : $product;
		$from = self::code( $own->currency );

		if ( null === self::factor( $from, $to ) ) {
			return $own;
		}

		$copy           = clone $own;
		$copy->original = $own;
		$copy->currency = $to;
		$copy->price    = null === $own->price ? null : self::convert_price( (float) $own->price, $from, $to );
		$meta           = is_array( $own->meta ) ? $own->meta : array();

		if ( isset( $meta['sale_price'] ) && is_numeric( $meta['sale_price'] ) ) {
			$meta['sale_price'] = self::convert_price( (float) $meta['sale_price'], $from, $to );
		}

		foreach ( isset( $meta['prices'] ) && is_array( $meta['prices'] ) ? $meta['prices'] : array() as $index => $price ) {
			foreach ( array( 'amount', 'sale_amount' ) as $key ) {
				if ( isset( $price[ $key ] ) && is_numeric( $price[ $key ] ) ) {
					$meta['prices'][ $index ][ $key ] = self::convert_price( (float) $price[ $key ], $from, $to );
				}
			}
		}

		foreach ( self::PRODUCT_AMOUNTS as $key ) {
			if ( isset( $meta['type_details'][ $key ] ) && is_numeric( $meta['type_details'][ $key ] ) ) {
				$meta['type_details'][ $key ] = self::convert( (float) $meta['type_details'][ $key ], $from, $to );
			}
		}

		$meta[ self::CONVERTED_KEY ] = $to;

		/**
		 * `vulocart_product_in_currency` - the meta of a product converted to a shopper's currency, for a module that
		 * keeps more amounts there. Convert them with `Currency::convert()`.
		 *
		 * @param array<string, mixed> $meta Converted meta.
		 * @param Product              $own  The product in its own currency.
		 * @param string               $from Its currency.
		 * @param string               $to   The shopper's.
		 */
		$copy->meta = (array) apply_filters( 'vulocart_product_in_currency', $meta, $own, $from, $to );

		/**
		 * `vulocart_product_localized` - a product with its amounts in a shopper's currency, for a module that keeps
		 * prices of the store's own for that currency. Change the copy, never the original.
		 *
		 * @param Product $copy The converted copy (`original` is the product itself).
		 * @param string  $to   Its currency.
		 */
		$localized = apply_filters( 'vulocart_product_localized', $copy, $to );

		return $localized instanceof Product ? $localized : $copy;
	}

	/**
	 * Product meta that is about to be saved, with the product's own amounts back in place when it came from a converted
	 * copy.
	 *
	 * @param array<string, mixed> $meta   Meta to save.
	 * @param Product              $stored The product as it is stored.
	 * @return array<string, mixed>
	 */
	public static function own_amounts( array $meta, $stored ): array {
		if ( ! isset( $meta[ self::CONVERTED_KEY ] ) ) {
			return $meta;
		}

		$own = is_array( $stored->meta ) ? $stored->meta : array();

		unset( $meta[ self::CONVERTED_KEY ] );

		foreach ( array( 'prices', 'sale_price', 'type_details' ) as $key ) {
			unset( $meta[ $key ] );

			if ( array_key_exists( $key, $own ) ) {
				$meta[ $key ] = $own[ $key ];
			}
		}

		return $meta;
	}
}
