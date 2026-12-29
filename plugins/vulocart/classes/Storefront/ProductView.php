<?php
/**
 * Storefront product view-model.
 *
 * @package VuloCart
 */

namespace VuloCart\Storefront;

use VuloCart\Product\PriceCatalog;
use VuloCart\Product\Product;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a domain Product into the flat array the storefront blocks print - one place decides what a shopper sees
 * (price, sale state, stock, call-to-action), so every block (image badge, price, add-to-cart) agrees.
 */
class ProductView {

	/**
	 * Types that can be added to the cart straight from a card when they have a single purchasable price. The rest
	 * (booking dates, donation amount, gift-card recipient, rental period) need the product page first.
	 */
	const QUICK_ADD_TYPES = array( 'physical', 'digital', 'subscription', 'membership', 'course', 'service' );

	/**
	 * Currency symbols for the common currencies; anything else prints its code after the amount.
	 */
	const SYMBOLS = array(
		'USD' => '$',
		'EUR' => '€',
		'GBP' => '£',
		'INR' => '₹',
		'JPY' => '¥',
		'CNY' => '¥',
		'AUD' => 'A$',
		'CAD' => 'C$',
		'NZD' => 'NZ$',
		'SGD' => 'S$',
		'HKD' => 'HK$',
		'CHF' => 'CHF ',
		'KRW' => '₩',
		'BRL' => 'R$',
		'MXN' => 'MX$',
		'ZAR' => 'R',
		'SEK' => 'kr ',
		'NOK' => 'kr ',
		'DKK' => 'kr ',
		'AED' => 'AED ',
		'BDT' => '৳',
	);

	/**
	 * Formats an amount for display: symbol, thousands separator and the currency's decimals, as Settings → General
	 * sets them (an empty setting follows the site language).
	 *
	 * @param float       $amount   Amount.
	 * @param string|null $currency ISO code; null uses the store default.
	 * @return string
	 */
	public static function money( $amount, $currency = null ) {
		global $wp_locale;

		$currency = strtoupper( (string) ( $currency ? $currency : self::default_currency() ) );
		$decimals = \VuloCart\Currency::decimals( $currency );
		$format   = self::price_format();

		if ( '' === $format['thousand'] && '' === $format['decimal'] ) {
			$number = number_format_i18n( abs( (float) $amount ), $decimals );
		} else {
			$locale = isset( $wp_locale ) ? $wp_locale->number_format : array();
			$number = number_format(
				abs( (float) $amount ),
				$decimals,
				'' !== $format['decimal'] ? $format['decimal'] : ( $locale['decimal_point'] ?? '.' ),
				'' !== $format['thousand'] ? $format['thousand'] : ( $locale['thousands_sep'] ?? ',' )
			);
		}

		$sign = (float) $amount < 0 && 0.0 !== round( (float) $amount, $decimals ) ? '-' : '';

		if ( '' === $format['position'] ) {
			return $sign . ( isset( self::SYMBOLS[ $currency ] ) ? self::SYMBOLS[ $currency ] . $number : $number . ' ' . $currency );
		}

		$symbol = isset( self::SYMBOLS[ $currency ] ) ? trim( self::SYMBOLS[ $currency ] ) : $currency;

		switch ( $format['position'] ) {
			case 'right':
				return $sign . $number . $symbol;
			case 'right_space':
				return $sign . $number . ' ' . $symbol;
			case 'left_space':
				return $sign . $symbol . ' ' . $number;
			default:
				return $sign . $symbol . $number;
		}
	}

	/**
	 * Where the currency symbol goes and the separators, from Settings → General; '' follows the site language. The
	 * storefront and admin scripts get the same (`priceFormat`) for src/blocks/shared/money.ts.
	 *
	 * @return array{position: string, thousand: string, decimal: string}
	 */
	public static function price_format(): array {
		$settings = \VuloCart\Utill::settings();
		$position = (string) $settings['currency_position'];

		return array(
			'position' => in_array( $position, array( 'left', 'right', 'left_space', 'right_space' ), true ) ? $position : '',
			'thousand' => (string) $settings['thousand_separator'],
			'decimal'  => (string) $settings['decimal_separator'],
		);
	}

	/**
	 * A product's price as the shop shows it: with or without tax (Settings → Tax → Display), as the Taxes module
	 * works it out; as entered while that module is off.
	 *
	 * @param float   $amount  The price as entered.
	 * @param Product $product The product.
	 * @return float
	 */
	public static function shown_price( float $amount, Product $product ): float {
		$tax = function_exists( 'VuloCart' ) && isset( VuloCart()->tax_service ) ? VuloCart()->tax_service : null;

		return $tax ? $tax->shown_price( $amount, (int) $product->id, 'shop', $product->currency ) : $amount;
	}

	/**
	 * The text shown after a price in the shop (Settings → Tax → Display), or ''. Only while the Taxes module is on.
	 *
	 * @return string
	 */
	public static function price_suffix(): string {
		return function_exists( 'VuloCart' ) && isset( VuloCart()->tax_service ) ? trim( (string) \VuloCart\Utill::settings()['price_display_suffix'] ) : '';
	}

	/**
	 * The store's default currency code.
	 *
	 * @return string
	 */
	public static function default_currency() {
		$settings = get_option( \VuloCart\Utill::SETTINGS_KEY, array() );

		return is_array( $settings ) && ! empty( $settings['default_currency'] ) ? (string) $settings['default_currency'] : 'USD';
	}

	/**
	 * The label of the call-to-action button, which reads like what is being sold.
	 *
	 * @param string $type Product type.
	 * @return string
	 */
	public static function cta_label( $type ) {
		switch ( $type ) {
			case 'booking':
				return __( 'Book now', 'vulocart' );
			case 'donation':
				return __( 'Donate', 'vulocart' );
			case 'course':
				return __( 'Enroll', 'vulocart' );
			case 'subscription':
			case 'membership':
				return __( 'Subscribe', 'vulocart' );
			case 'service':
				return __( 'Request this service', 'vulocart' );
			case 'rental':
				return __( 'Rent now', 'vulocart' );
			case 'gift_card':
				return __( 'Buy gift card', 'vulocart' );
			default:
				return __( 'Add to cart', 'vulocart' );
		}
	}

	/**
	 * Builds the view-model.
	 *
	 * @param Product $product  Product.
	 * @param string  $base_url Page the shop lives on; a product's page is `?product={id}` on it.
	 * @return array<string, mixed>
	 */
	public static function make( Product $product, $base_url ) {
		$meta     = is_array( $product->meta ) ? $product->meta : array();
		$currency = $product->currency ? $product->currency : self::default_currency();

		$buyable = array_values(
			array_filter(
				$product->prices(),
				static function ( $price ) {
					return PriceCatalog::is_purchasable( $price );
				}
			)
		);

		usort(
			$buyable,
			static function ( $a, $b ) {
				return (int) ! empty( $b['is_default'] ) - (int) ! empty( $a['is_default'] );
			}
		);

		$default = $buyable ? $buyable[0] : null;

		if ( $default ) {
			$regular = self::shown_price( (float) ( isset( $default['amount'] ) ? $default['amount'] : 0 ), $product );
			$current = self::shown_price( Product::price_amount( $default ), $product );
			$amounts = array_map( static fn( $price ) => self::shown_price( Product::price_amount( $price ), $product ), $buyable );
			$from    = count( array_unique( $amounts ) ) > 1;
			$lowest  = min( $amounts );
		} else {
			$regular = null === $product->price ? 0.0 : self::shown_price( (float) $product->price, $product );
			$current = $regular;
			$from    = false;
			$lowest  = $regular;
		}

		$has_price = $default ? true : null !== $product->price;
		$on_sale   = $has_price && ! $from && $regular > 0 && $current < $regular;
		$sold_out  = \VuloCart\Product\ProductStock::is_sold_out( $product );
		$image     = isset( $meta['featured_image'] ) && is_array( $meta['featured_image'] ) ? $meta['featured_image'] : null;

		$unavailable = null !== \VuloCart\RestAPI\Controllers\ProductTypes::purchase_block_reason( $product );

		// A recurring price reads "$9.00 / month".
		$per = '';
		if ( $default && ! empty( $default['interval'] ) && 'one_time' !== ( isset( $default['type'] ) ? $default['type'] : 'one_time' ) ) {
			$per = (string) $default['interval'];
		}

		$view = array(
			'id'        => (int) $product->id,
			'type'      => (string) $product->type,
			'title'     => (string) $product->title,
			'url'       => Permalinks::product_url( (int) $product->id, (string) $product->slug, $base_url ),
			'summary'   => isset( $meta['short_description'] ) ? wp_strip_all_tags( (string) $meta['short_description'] ) : '',
			'image_id'  => $image && ! empty( $image['id'] ) ? (int) $image['id'] : 0,
			'image_url' => $image && ! empty( $image['url'] ) ? (string) $image['url'] : '',
			'has_price' => $has_price,
			'on_sale'   => $on_sale,
			'discount'  => $on_sale ? (int) round( ( 1 - $current / $regular ) * 100 ) : 0,
			'regular'   => self::money( $regular, $currency ),
			'current'   => self::money( $from ? $lowest : $current, $currency ),
			'from'      => $from,
			// `current` as a number, for a module that takes something off it.
			'amount'    => $from ? $lowest : $current,
			'per'       => $per,
			// Settings → Tax → Display: text after the price, e.g. "incl. VAT".
			'suffix'    => self::price_suffix(),
			'sold_out'  => $sold_out,
			'featured'  => ! empty( $meta['featured'] ),
			'price_id'  => $default && isset( $default['id'] ) ? (string) $default['id'] : '',
			'quick_add' => ! $unavailable && 1 === count( $buyable ) && in_array( $product->type, self::QUICK_ADD_TYPES, true ),
			'cta'       => self::cta_label( (string) $product->type ),
			// Text of a card's link to the product when it cannot be added from there; '' for the usual one.
			'link_label' => '',
			// Shown but not sellable: its subtype needs a module that is off (ProductTypes::purchase_block_reason()).
			'unavailable' => $unavailable,
			// Said instead of "In stock" when a module has something better to say ("Pre-order").
			'availability' => '',
		);

		/**
		 * `vulocart_product_view` - how a product card and page show it. A module that prices a product some other
		 * way (Product Variants: "From $17") adjusts `current`, `amount`, `from`, `quick_add` and the rest here. Setting
		 * `stock_qty` replaces the count behind "Only 3 left"; null says nothing about it.
		 *
		 * @param array<string, mixed> $view    The card data.
		 * @param Product              $product The product.
		 */
		return (array) apply_filters( 'vulocart_product_view', $view, $product );
	}

	/**
	 * "every month", "every 3 weeks"; empty for a one-time price.
	 *
	 * @param string $interval day|week|month|year.
	 * @param int    $count    How many intervals.
	 * @return string
	 */
	public static function interval_text( $interval, $count ) {
		$n = max( 1, (int) $count );

		switch ( $interval ) {
			case 'day':
				/* translators: %d: number of days. */
				return 1 === $n ? __( 'every day', 'vulocart' ) : sprintf( __( 'every %d days', 'vulocart' ), $n );
			case 'week':
				/* translators: %d: number of weeks. */
				return 1 === $n ? __( 'every week', 'vulocart' ) : sprintf( __( 'every %d weeks', 'vulocart' ), $n );
			case 'month':
				/* translators: %d: number of months. */
				return 1 === $n ? __( 'every month', 'vulocart' ) : sprintf( __( 'every %d months', 'vulocart' ), $n );
			case 'year':
				/* translators: %d: number of years. */
				return 1 === $n ? __( 'every year', 'vulocart' ) : sprintf( __( 'every %d years', 'vulocart' ), $n );
			default:
				return '';
		}
	}

	/**
	 * The "how often" half of a price line: nothing for one-time, "every month (4 payments)" for a plan.
	 *
	 * @param array<string, mixed> $price One price.
	 * @return string
	 */
	public static function billing_text( $price ) {
		$every    = self::interval_text( isset( $price['interval'] ) ? (string) $price['interval'] : '', isset( $price['interval_count'] ) ? (int) $price['interval_count'] : 1 );
		$payments = isset( $price['payments'] ) ? (int) $price['payments'] : 0;

		if ( '' === $every ) {
			return '';
		}

		return $payments > 0
			/* translators: 1: "every month", 2: number of payments. */
			? sprintf( _n( '%1$s (%2$d payment)', '%1$s (%2$d payments)', $payments, 'vulocart' ), $every, $payments )
			: $every;
	}

	/**
	 * The product's weight in the unit the merchant works in, with that unit ("5 lb"). Stored in kg.
	 *
	 * @param array<string, mixed> $meta Product meta.
	 * @return string Empty when the product has no weight.
	 */
	private static function weight_text( array $meta ): string {
		if ( ! isset( $meta['weight'] ) || '' === (string) $meta['weight'] ) {
			return '';
		}

		if ( ! is_numeric( $meta['weight'] ) ) {
			return (string) $meta['weight'];
		}

		$per_kg = \VuloCart\Utill::KG_PER_WEIGHT_UNIT;
		$unit   = isset( $meta['weight_unit'] ) && isset( $per_kg[ $meta['weight_unit'] ] ) ? $meta['weight_unit'] : 'kg';

		return round( (float) $meta['weight'] / $per_kg[ $unit ], 3 ) . ' ' . $unit;
	}

	/**
	 * The view-model plus everything a product page shows: gallery, description, specifications, FAQs, stock and
	 * every price the shopper can pick.
	 *
	 * @param Product $product  Product.
	 * @param string  $base_url Shop page URL.
	 * @return array<string, mixed>
	 */
	public static function make_detail( Product $product, $base_url ) {
		$view     = self::make( $product, $base_url );
		$meta     = is_array( $product->meta ) ? $product->meta : array();
		$currency = $product->currency ? $product->currency : self::default_currency();

		$gallery = array();
		$seen    = array();
		$items   = array();

		if ( ! empty( $meta['featured_image'] ) && is_array( $meta['featured_image'] ) ) {
			$items[] = $meta['featured_image'];
		}
		if ( ! empty( $meta['gallery'] ) && is_array( $meta['gallery'] ) ) {
			$items = array_merge( $items, $meta['gallery'] );
		}

		foreach ( $items as $item ) {
			$id = isset( $item['id'] ) ? (int) $item['id'] : 0;

			if ( ! $id || isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$file        = get_attached_file( $id );

			// A photo whose file is gone is skipped rather than shown broken.
			if ( $file && file_exists( $file ) ) {
				$gallery[] = array(
					'id'    => $id,
					'large' => (string) wp_get_attachment_image_url( $id, 'large' ),
					'thumb' => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
					'full'  => (string) wp_get_attachment_image_url( $id, 'full' ),
				);
			}
		}

		$prices = array();
		foreach ( $product->prices() as $price ) {
			if ( ! PriceCatalog::is_purchasable( $price ) ) {
				continue;
			}

			$regular  = self::shown_price( (float) ( isset( $price['amount'] ) ? $price['amount'] : 0 ), $product );
			$current  = self::shown_price( Product::price_amount( $price ), $product );
			$row      = array(
				'id'      => (string) $price['id'],
				'label'   => ! empty( $price['label'] ) ? (string) $price['label'] : __( 'Standard', 'vulocart' ),
				'amount'  => self::money( $current, $currency ),
				'regular' => $current < $regular ? self::money( $regular, $currency ) : '',
				'billing' => self::billing_text( $price ),
				'default' => ! empty( $price['is_default'] ),
				// `amount` as a number, for a module that takes something off it.
				'value'   => $current,
			);

			/**
			 * `vulocart_product_price_row` - one of the prices a shopper chooses from on the product page, e.g. to
			 * show what a member pays.
			 *
			 * @param array<string, mixed> $row     `id`, `label`, `amount`, `regular` (crossed out, or ''), `billing`, `default`, `value` (`amount` as a number).
			 * @param array<string, mixed> $price   The stored price.
			 * @param Product              $product The product.
			 */
			$prices[] = (array) apply_filters( 'vulocart_product_price_row', $row, $price, $product );
		}
		usort(
			$prices,
			static function ( $a, $b ) {
				return (int) $b['default'] - (int) $a['default'];
			}
		);

		$specs = array();
		if ( ! empty( $meta['specifications'] ) && is_array( $meta['specifications'] ) ) {
			foreach ( $meta['specifications'] as $row ) {
				if ( ! empty( $row['key'] ) ) {
					$specs[] = array(
						'key'   => (string) $row['key'],
						'value' => isset( $row['value'] ) ? (string) $row['value'] : '',
					);
				}
			}
		}

		$faqs = array();
		if ( ! empty( $meta['faqs'] ) && is_array( $meta['faqs'] ) ) {
			foreach ( $meta['faqs'] as $row ) {
				if ( ! empty( $row['question'] ) ) {
					$faqs[] = array(
						'q' => (string) $row['question'],
						'a' => isset( $row['answer'] ) ? (string) $row['answer'] : '',
					);
				}
			}
		}

		$details = array();
		if ( ! empty( $meta['type_details'] ) && is_array( $meta['type_details'] ) ) {
			foreach ( $meta['type_details'] as $key => $value ) {
				// How a gift card is sold; its form on the page says what the shopper needs to know.
				if ( 'gift_card' === $product->type && 'expiry_days' !== $key ) {
					continue;
				}

				// These pages show their goal, contents and choices themselves (vulocart-pro's Donations and Bundles).
				if ( in_array( $product->type, array( 'donation', 'bundle' ), true ) ) {
					continue;
				}

				// Its discount and members-only products are told in words by vulocart-pro's Memberships.
				if ( 'membership' === $product->type && 'membership_duration_days' !== $key ) {
					continue;
				}

				// Everything else about a digital product is the store's: the file and access links are what is being sold.
				if ( 'digital' === $product->type && ! in_array( $key, array( 'download_limit', 'download_expiry_days' ), true ) ) {
					continue;
				}

				// vulocart-pro's Rentals tells the shopper the terms next to the calendar.
				if ( 'rental' === $product->type && 'capacity' !== $key ) {
					continue;
				}

				// vulocart-pro's Services and Subscriptions tell the shopper in words, above the button.
				if ( in_array( $product->type, array( 'service', 'subscription' ), true ) ) {
					continue;
				}

				// vulocart-pro's Courses shows the lessons, start date and places left itself.
				if ( 'course' === $product->type && ! in_array( $key, array( 'skill_level', 'duration_hours' ), true ) ) {
					continue;
				}

				// Pre-orders tells the shopper the release date or production time itself, and the limit is the store's.
				if ( 'physical' === $product->type ) {
					continue;
				}

				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$details[] = array(
						'key'   => ucfirst( str_replace( '_', ' ', (string) $key ) ),
						'value' => is_bool( $value ) ? ( $value ? __( 'Yes', 'vulocart' ) : __( 'No', 'vulocart' ) ) : (string) $value,
					);
				}
			}
		}

		$managed  = ! empty( $meta['stock_management'] );
		$quantity = $managed && isset( $meta['stock_quantity'] ) && is_numeric( $meta['stock_quantity'] ) ? (int) $meta['stock_quantity'] : null;

		return array_merge(
			$view,
			array(
				'gallery'     => $gallery,
				'description' => isset( $meta['full_description'] ) ? (string) $meta['full_description'] : '',
				'specs'       => $specs,
				'faqs'        => $faqs,
				'details'     => $details,
				'prices'      => $prices,
				'sku'         => (string) $product->sku,
				'stock_qty'   => array_key_exists( 'stock_qty', $view ) ? $view['stock_qty'] : $quantity,
				'brand'       => ! empty( $meta['brand'] ) ? ucwords( str_replace( '-', ' ', (string) $meta['brand'] ) ) : '',
				'collections' => isset( $meta['collections'] ) && is_array( $meta['collections'] ) ? array_map(
					static function ( $slug ) {
						return ucwords( str_replace( '-', ' ', (string) $slug ) );
					},
					$meta['collections']
				) : array(),
				'policies'    => array(
					'shipping'     => isset( $meta['shipping_policy'] ) ? (string) $meta['shipping_policy'] : '',
					'refund'       => isset( $meta['refund_policy'] ) ? (string) $meta['refund_policy'] : '',
					'cancellation' => isset( $meta['cancellation_policy'] ) ? (string) $meta['cancellation_policy'] : '',
				),
				'weight'      => self::weight_text( $meta ),
				'dimensions'  => array_filter( array( isset( $meta['length'] ) ? (string) $meta['length'] : '', isset( $meta['width'] ) ? (string) $meta['width'] : '', isset( $meta['height'] ) ? (string) $meta['height'] : '' ) ),
				'backorder'   => isset( $meta['stock_status'] ) && 'backorder' === $meta['stock_status'],
			)
		);
	}
}
