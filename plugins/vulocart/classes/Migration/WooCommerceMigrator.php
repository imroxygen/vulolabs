<?php
/**
 * WooCommerceMigrator class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

use VuloCart\Domain\Term\Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Copies a WooCommerce store into VuloCart: categories, tags, brands, products (with their variations), coupons,
 * customers with their addresses, and orders. WooCommerce is only read, never changed.
 *
 * WooCommerce is read through its own API (`wc_get_products()`, `wc_get_orders()`, `WC_Coupon`, `WC_Customer`), so it
 * works with either order storage (posts or HPOS tables). Products and coupons are written through VuloCart's own REST
 * routes (`rest_do_request()`), so they are checked and cleaned exactly as when they are saved in the editor. Orders
 * and customers are written straight to their repositories, without the events a checkout fires: a migrated order
 * sends no email and runs no automation.
 *
 * What does not carry over is reported as a warning on the record it concerns; see `docs/user/MIGRATE-FROM-WOOCOMMERCE.md`.
 *
 * @class       WooCommerceMigrator
 * @version     1.0.0
 * @author      VuloLabs
 */
class WooCommerceMigrator extends AbstractMigrator {

	/**
	 * WooCommerce's product statuses that are migrated; trash and auto-drafts are not.
	 */
	const PRODUCT_STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/**
	 * WooCommerce order status => VuloCart payment status and fulfillment status.
	 */
	const ORDER_STATUSES = array(
		'pending'    => array( 'pending', 'pending' ),
		'on-hold'    => array( 'pending', 'pending' ),
		'processing' => array( 'paid', 'processing' ),
		'completed'  => array( 'paid', 'completed' ),
		'cancelled'  => array( 'pending', 'cancelled' ),
		'refunded'   => array( 'refunded', 'completed' ),
		'failed'     => array( 'failed', 'cancelled' ),
	);

	/**
	 * WooCommerce payment method id => VuloCart gateway id. Anything else keeps WooCommerce's id.
	 */
	const PAYMENT_METHODS = array(
		'stripe'               => 'stripe',
		'stripe_cc'            => 'stripe',
		'woocommerce_payments' => 'stripe',
		'ppcp-gateway'         => 'paypal',
		'ppec_paypal'          => 'paypal',
		'paypal'               => 'paypal',
		'cod'                  => 'cash-on-delivery',
		'bacs'                 => 'bank-transfer',
		'cheque'               => 'manual',
	);

	/**
	 * WooCommerce stock status => VuloCart stock status.
	 */
	const STOCK_STATUSES = array(
		'instock'     => 'in_stock',
		'outofstock'  => 'out_of_stock',
		'onbackorder' => 'backorder',
	);

	/**
	 * WooCommerce catalog visibility => VuloCart catalog visibility.
	 */
	const VISIBILITY = array(
		'visible' => 'shop_and_search',
		'catalog' => 'shop_only',
		'search'  => 'search_only',
		'hidden'  => 'hidden',
	);

	/**
	 * Term steps => [WooCommerce taxonomy, VuloCart taxonomy].
	 */
	const TERM_STEPS = array(
		'categories' => array( 'product_cat', Taxonomy::CATEGORY ),
		'tags'       => array( 'product_tag', Taxonomy::TAG ),
		'brands'     => array( 'product_brand', Taxonomy::BRAND ),
	);

	/**
	 * VuloCart slug of each migrated term, by VuloCart term id, for this request.
	 *
	 * @var array<int, string>
	 */
	private array $term_slugs = array();

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'WooCommerce';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return function_exists( 'wc_get_products' ) && function_exists( 'wc_get_orders' ) && class_exists( '\WC_Coupon' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string[]
	 */
	public function plugin_files(): array {
		return array( 'woocommerce/woocommerce.php' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Coupons, customers and orders are steps only while the VuloCart module that keeps them is on; brands only when
	 * WooCommerce has its Brands taxonomy (WooCommerce 9.6 and later).
	 *
	 * @return array<string, string>
	 */
	public function steps(): array {
		$modules = VuloCart()->modules;
		$steps   = array(
			'categories' => __( 'Categories', 'vulocart' ),
			'tags'       => __( 'Tags', 'vulocart' ),
		);

		if ( taxonomy_exists( 'product_brand' ) ) {
			$steps['brands'] = __( 'Brands', 'vulocart' );
		}

		$steps['products'] = __( 'Products', 'vulocart' );

		if ( $modules->is_active( 'coupons' ) ) {
			$steps['coupons'] = __( 'Coupons', 'vulocart' );
		}

		if ( $modules->is_active( 'customer' ) ) {
			$steps['customers'] = __( 'Customers', 'vulocart' );
		}

		if ( $modules->is_active( 'order' ) ) {
			$steps['orders'] = __( 'Orders', 'vulocart' );
		}

		return $steps;
	}

	/**
	 * Store settings that differ between WooCommerce and VuloCart and change what migrated prices mean. Shown on the
	 * migration screen before anything is migrated.
	 *
	 * @return string[]
	 */
	public function notices(): array {
		if ( ! $this->is_active() ) {
			return array();
		}

		$notices  = array();
		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';

		if ( '' !== $currency && \VuloCart\Currency::code() !== strtoupper( $currency ) ) {
			$notices[] = sprintf(
				/* translators: 1: WooCommerce's currency, 2: VuloCart's currency. */
				__( 'WooCommerce sells in %1$s and VuloCart in %2$s. Products are migrated with their %1$s prices, so set VuloCart\'s currency to %1$s in Settings first.', 'vulocart' ),
				strtoupper( $currency ),
				\VuloCart\Currency::code()
			);
		}

		$tax_service = VuloCart()->modules->is_active( 'taxes' ) ? VuloCart()->tax_service : null;

		if ( function_exists( 'wc_prices_include_tax' ) && function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() && $tax_service && wc_prices_include_tax() !== $tax_service->prices_include_tax() ) {
			$notices[] = wc_prices_include_tax()
				? __( 'WooCommerce prices include tax, but VuloCart adds tax on top of prices. Turn on "Prices include tax" in VuloCart\'s tax settings first, or tax will be charged twice.', 'vulocart' )
				: __( 'WooCommerce adds tax on top of prices, but VuloCart prices include tax. Turn off "Prices include tax" in VuloCart\'s tax settings first.', 'vulocart' );
		}

		return $notices;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @return int
	 */
	public function count( string $step ): int {
		switch ( $step ) {
			case 'categories':
			case 'tags':
			case 'brands':
				$count = wp_count_terms( $this->term_query( $step ) );

				return is_wp_error( $count ) ? 0 : (int) $count;

			case 'products':
				return (int) wc_get_products( $this->product_query( 1, 1 ) + array( 'paginate' => true ) )->total;

			case 'coupons':
				$query = new \WP_Query( $this->coupon_query( 1, 1 ) );

				return (int) $query->found_posts;

			case 'customers':
				$query = new \WP_User_Query( $this->customer_query( 1, 1 ) + array( 'count_total' => true ) );

				return (int) $query->get_total();

			case 'orders':
				return (int) wc_get_orders( $this->order_query( 1, 1 ) + array( 'paginate' => true ) )->total;
		}

		return 0;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @return int
	 */
	protected function batch_size( string $step ): int {
		return in_array( $step, array( 'categories', 'tags', 'brands' ), true ) ? 100 : self::BATCH_SIZE;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $step     One of `steps()`'s keys.
	 * @param int    $page     Batch number, from 1.
	 * @param int    $per_page Batch size.
	 * @return array<int, int>
	 */
	protected function source_ids( string $step, int $page, int $per_page ): array {
		switch ( $step ) {
			case 'categories':
			case 'tags':
			case 'brands':
				$ids = get_terms(
					$this->term_query( $step ) + array(
						'fields' => 'ids',
						'number' => $per_page,
						'offset' => ( $page - 1 ) * $per_page,
					)
				);

				return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );

			case 'products':
				return array_map( 'intval', wc_get_products( $this->product_query( $page, $per_page ) ) );

			case 'coupons':
				return array_map( 'intval', ( new \WP_Query( $this->coupon_query( $page, $per_page ) ) )->posts );

			case 'customers':
				return array_map( 'intval', ( new \WP_User_Query( $this->customer_query( $page, $per_page ) ) )->get_results() );

			case 'orders':
				return array_map( 'intval', wc_get_orders( $this->order_query( $page, $per_page ) ) );
		}

		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string     $step      One of `steps()`'s keys.
	 * @param int|string $source_id WooCommerce id.
	 * @param string[]   $warnings  What could not be carried over exactly, by reference.
	 * @return int|null
	 * @throws \RuntimeException When the record could not be written.
	 */
	protected function migrate_record( string $step, $source_id, array &$warnings ): ?int {
		$source_id = (int) $source_id;

		switch ( $step ) {
			case 'categories':
			case 'tags':
			case 'brands':
				return $this->migrate_term( $step, $source_id );

			case 'products':
				return $this->migrate_product( $source_id, $warnings );

			case 'coupons':
				return $this->migrate_coupon( $source_id, $warnings );

			case 'customers':
				return $this->migrate_customer( $source_id );

			case 'orders':
				return $this->migrate_order( $source_id, $warnings );
		}

		return null;
	}

	/*
	|--------------------------------------------------------------------------
	| Queries
	|--------------------------------------------------------------------------
	*/

	/**
	 * `get_terms()` arguments for a term step. WooCommerce's own "Uncategorized" category is left out.
	 *
	 * @param string $step 'categories', 'tags' or 'brands'.
	 * @return array<string, mixed>
	 */
	private function term_query( string $step ): array {
		$query = array(
			'taxonomy'   => self::TERM_STEPS[ $step ][0],
			'hide_empty' => false,
			'orderby'    => 'term_id',
			'order'      => 'ASC',
		);

		$default = (int) get_option( 'default_product_cat', 0 );

		if ( 'categories' === $step && $default ) {
			$query['exclude'] = array( $default );
		}

		return $query;
	}

	/**
	 * `wc_get_products()` arguments: every product type, so a type VuloCart has no equivalent for is reported rather
	 * than silently missed. Variations are read with their parent.
	 *
	 * @param int $page     Batch number.
	 * @param int $per_page Batch size.
	 * @return array<string, mixed>
	 */
	private function product_query( int $page, int $per_page ): array {
		return array(
			'type'    => array_keys( wc_get_product_types() ),
			'status'  => self::PRODUCT_STATUSES,
			'limit'   => $per_page,
			'page'    => $page,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'ids',
		);
	}

	/**
	 * `WP_Query` arguments for coupons.
	 *
	 * @param int $page     Batch number.
	 * @param int $per_page Batch size.
	 * @return array<string, mixed>
	 */
	private function coupon_query( int $page, int $per_page ): array {
		return array(
			'post_type'      => 'shop_coupon',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		);
	}

	/**
	 * `WP_User_Query` arguments for registered customers. Guests become VuloCart customers with their orders.
	 *
	 * @param int $page     Batch number.
	 * @param int $per_page Batch size.
	 * @return array<string, mixed>
	 */
	private function customer_query( int $page, int $per_page ): array {
		return array(
			'role__in' => array( 'customer' ),
			'number'   => $per_page,
			'paged'    => $page,
			'orderby'  => 'ID',
			'order'    => 'ASC',
			'fields'   => 'ID',
		);
	}

	/**
	 * `wc_get_orders()` arguments: every order but checkout drafts (a basket the shopper never placed) and refunds
	 * (read with their order).
	 *
	 * @param int $page     Batch number.
	 * @param int $per_page Batch size.
	 * @return array<string, mixed>
	 */
	private function order_query( int $page, int $per_page ): array {
		$statuses = array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) );

		return array(
			'type'    => 'shop_order',
			'status'  => array_values( $statuses ),
			'limit'   => $per_page,
			'page'    => $page,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'ids',
		);
	}

	/*
	|--------------------------------------------------------------------------
	| Terms
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one category, tag or brand; a category's parent is copied first. A VuloCart term with the same slug is
	 * reused, so a store that already set up its categories does not get them twice.
	 *
	 * @param string $step      'categories', 'tags' or 'brands'.
	 * @param int    $source_id WooCommerce term id.
	 * @return int VuloCart term id.
	 * @throws \RuntimeException When the term cannot be read.
	 */
	private function migrate_term( string $step, int $source_id ): int {
		list( $wc_taxonomy, $taxonomy ) = self::TERM_STEPS[ $step ];

		$term = get_term( $source_id, $wc_taxonomy );

		if ( ! $term instanceof \WP_Term ) {
			/* translators: %d: WooCommerce term id. */
			throw new \RuntimeException( sprintf( esc_html__( 'WooCommerce term #%d could not be read.', 'vulocart' ), (int) $source_id ) );
		}

		foreach ( VuloCart()->term_service->list_terms( $taxonomy ) as $existing ) {
			if ( $existing->slug === $term->slug ) {
				return (int) $existing->id;
			}
		}

		$parent_id = null;

		if ( $term->parent && 'categories' === $step ) {
			$parent_id = self::map_get( $this->get_id(), $step, $term->parent );

			if ( null === $parent_id ) {
				$parent_id = $this->migrate_term( $step, (int) $term->parent );
				self::map_record( $this->get_id(), $step, (int) $term->parent, $parent_id );
			}
		}

		$data = array(
			'taxonomy' => $taxonomy,
			'name'     => wp_specialchars_decode( $term->name, ENT_QUOTES ),
			'slug'     => $term->slug,
		);

		if ( $parent_id ) {
			$data['parent_id'] = $parent_id;
		}

		if ( '' !== trim( (string) $term->description ) ) {
			$data['description'] = self::text( (string) $term->description );
		}

		return (int) VuloCart()->term_service->create_term( $data )->id;
	}

	/**
	 * VuloCart slugs of the WooCommerce terms given, for those already migrated.
	 *
	 * @param string $step 'categories', 'tags' or 'brands'.
	 * @param int[]  $ids  WooCommerce term ids.
	 * @return string[]
	 */
	private function term_slugs( string $step, array $ids ): array {
		$slugs = array();

		foreach ( $ids as $id ) {
			$target = self::map_get( $this->get_id(), $step, (int) $id );

			if ( ! $target ) {
				continue;
			}

			if ( ! isset( $this->term_slugs[ $target ] ) ) {
				$term                        = VuloCart()->term_service->get_term( $target );
				$this->term_slugs[ $target ] = $term ? (string) $term->slug : '';
			}

			if ( '' !== $this->term_slugs[ $target ] ) {
				$slugs[] = $this->term_slugs[ $target ];
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Products
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one product. Simple products become physical products, downloadable ones digital downloads, variable
	 * ones physical products with options (Product Variants). Grouped and external products, and product types other
	 * plugins add, are left out.
	 *
	 * @param int      $source_id WooCommerce product id.
	 * @param string[] $warnings  By reference.
	 * @return int|null VuloCart product id, or null when left out.
	 * @throws \RuntimeException When the product cannot be read or saved.
	 */
	private function migrate_product( int $source_id, array &$warnings ): ?int {
		$product = wc_get_product( $source_id );

		if ( ! $product ) {
			/* translators: %d: WooCommerce product id. */
			throw new \RuntimeException( sprintf( esc_html__( 'WooCommerce product #%d could not be read.', 'vulocart' ), (int) $source_id ) );
		}

		$label = self::label( __( 'Product', 'vulocart' ), $product->get_name(), $source_id );
		$type  = $product->get_type();

		if ( ! in_array( $type, array( 'simple', 'variable' ), true ) ) {
			/* translators: 1: product, e.g. 'Product "Hoodie" (#12)', 2: WooCommerce product type, e.g. 'grouped'. */
			$warnings[] = sprintf( __( '%1$s was left out: VuloCart has no %2$s products.', 'vulocart' ), $label, $type );

			return null;
		}

		$variable = 'variable' === $type;
		$digital  = ! $variable && $product->is_downloadable();
		$meta     = $this->product_meta( $product, $label, $warnings );
		$data     = array(
			'type'     => $digital ? 'digital' : 'physical',
			'title'    => wp_specialchars_decode( $product->get_name(), ENT_QUOTES ),
			'slug'     => $product->get_slug(),
			'status'   => 'publish' === $product->get_status() ? 'published' : 'draft',
			'currency' => strtoupper( (string) get_woocommerce_currency() ),
		);

		if ( 'private' === $product->get_status() ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s was private in WooCommerce and is a draft in VuloCart.', 'vulocart' ), $label );
		}

		$sku = (string) $product->get_sku();

		if ( '' !== $sku ) {
			if ( $this->sku_taken( $sku ) ) {
				/* translators: 1: product, 2: SKU. */
				$warnings[] = sprintf( __( '%1$s was migrated without its SKU %2$s, which another VuloCart product already uses.', 'vulocart' ), $label, $sku );
			} else {
				$data['sku'] = $sku;
			}
		}

		$setup = null;

		if ( $variable ) {
			$setup = $this->variant_setup( $product, $label, $warnings );
		}

		if ( $digital ) {
			$meta['subtype']      = 'download';
			$meta['type_details'] = $this->download_details( $product, $label, $warnings );
			unset( $meta['weight'], $meta['length'], $meta['width'], $meta['height'], $meta['shipping_class'] );
		} elseif ( $setup ) {
			$meta['subtype']          = 'variable';
			$meta['stock_management'] = false;
			unset( $meta['stock_quantity'], $meta['sale_price'] );
		} else {
			$meta['subtype'] = 'standard';

			if ( $product->is_virtual() ) {
				/* translators: %s: product. */
				$warnings[] = sprintf( __( '%s is virtual in WooCommerce. VuloCart migrated it as a physical product, so checkout asks for shipping; change its type if it is not shipped.', 'vulocart' ), $label );
			}
		}

		if ( $variable && ! $setup ) {
			// Migrated without its options: one price, the lowest variation's.
			$data['price'] = (float) $product->get_variation_regular_price( 'min' );
		} elseif ( $setup ) {
			$data['price'] = $setup['price'];
		} else {
			$data['price'] = (float) $product->get_regular_price( 'edit' );
		}

		$data['meta'] = $meta;
		$created      = $this->rest( 'POST', '/products', $data );
		$id           = (int) $created['id'];

		if ( $setup ) {
			try {
				$this->save_variants( $id, $setup['config'] );
			} catch ( \RuntimeException $e ) {
				// A variant SKU another product uses is the likeliest refusal: try once more without SKUs.
				$config = $setup['config'];

				foreach ( $config['variants'] as $index => $variant ) {
					$config['variants'][ $index ]['sku'] = '';
				}

				try {
					$this->save_variants( $id, $config );
					/* translators: 1: product, 2: error message. */
					$warnings[] = sprintf( __( '%1$s was migrated without its variation SKUs: %2$s', 'vulocart' ), $label, $e->getMessage() );
				} catch ( \RuntimeException $again ) {
					$this->rest( 'DELETE', '/products/' . $id );

					/* translators: 1: product, 2: error message. */
					throw new \RuntimeException( esc_html( sprintf( __( '%1$s: its variations could not be saved: %2$s', 'vulocart' ), $label, $again->getMessage() ) ) );
				}
			}
		}

		return $id;
	}

	/**
	 * A product's details in VuloCart's meta shape.
	 *
	 * @param \WC_Product $product  WooCommerce product.
	 * @param string      $label    The product, for warnings.
	 * @param string[]    $warnings By reference.
	 * @return array<string, mixed>
	 */
	private function product_meta( \WC_Product $product, string $label, array &$warnings ): array {
		$description = (string) $product->get_description( 'edit' );
		$meta        = array(
			'short_description'  => self::text( (string) $product->get_short_description( 'edit' ) ),
			'full_description'   => self::text( $description ),
			'featured'           => (bool) $product->get_featured(),
			'catalog_visibility' => self::VISIBILITY[ $product->get_catalog_visibility() ] ?? 'shop_and_search',
			'categories'         => $this->term_slugs( 'categories', $product->get_category_ids() ),
			'tags'               => $this->term_slugs( 'tags', $product->get_tag_ids() ),
			'stock_status'       => self::STOCK_STATUSES[ $product->get_stock_status() ] ?? 'in_stock',
			'stock_management'   => true === $product->get_manage_stock(),
		);

		if ( preg_match( '/<(img|table|iframe|video)\b/i', $description ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s: its description had images, tables or embeds, which VuloCart\'s plain-text description leaves out.', 'vulocart' ), $label );
		}

		if ( $meta['stock_management'] ) {
			$meta['stock_quantity'] = max( 0, (int) $product->get_stock_quantity() );
		}

		$sale = $this->sale_price( $product, $label, $warnings );

		if ( null !== $sale ) {
			$meta['sale_price'] = $sale;
		}

		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands = wp_get_post_terms( $product->get_id(), 'product_brand', array( 'fields' => 'ids' ) );
			$brands = is_wp_error( $brands ) ? array() : $this->term_slugs( 'brands', $brands );

			if ( $brands ) {
				$meta['brand'] = $brands[0];
			}
		}

		$image = self::media( (int) $product->get_image_id() );

		if ( $image ) {
			$meta['featured_image'] = $image;
		}

		$gallery = array_values( array_filter( array_map( array( __CLASS__, 'media' ), array_map( 'intval', $product->get_gallery_image_ids() ) ) ) );

		if ( $gallery ) {
			$meta['gallery'] = $gallery;
		}

		foreach ( array( 'weight', 'length', 'width', 'height' ) as $field ) {
			$value = (string) $product->{'get_' . $field}( 'edit' );

			if ( '' !== $value ) {
				$meta[ $field ] = $value;
			}
		}

		if ( '' !== (string) $product->get_shipping_class() ) {
			$meta['shipping_class'] = (string) $product->get_shipping_class();
		}

		if ( 'none' === $product->get_tax_status() ) {
			$meta['tax_status'] = 'none';
		} else {
			$class = $this->tax_class( (string) $product->get_tax_class( 'edit' ) );

			if ( false === $class ) {
				/* translators: 1: product, 2: tax class. */
				$warnings[] = sprintf( __( '%1$s uses the tax class "%2$s", which VuloCart does not have; it was given the standard rate.', 'vulocart' ), $label, $product->get_tax_class( 'edit' ) );
			} elseif ( '' !== $class ) {
				$meta['tax_class'] = $class;
			}
		}

		return $meta;
	}

	/**
	 * A product's sale price when it is on sale now or with no end date; a sale that starts later is left out.
	 *
	 * @param \WC_Product $product  WooCommerce product or variation.
	 * @param string      $label    The product, for warnings.
	 * @param string[]    $warnings By reference.
	 * @return float|null
	 */
	private function sale_price( \WC_Product $product, string $label, array &$warnings ): ?float {
		$sale = (string) $product->get_sale_price( 'edit' );

		if ( '' === $sale ) {
			return null;
		}

		$from = $product->get_date_on_sale_from( 'edit' );
		$to   = $product->get_date_on_sale_to( 'edit' );
		$now  = time();

		if ( $to && $to->getTimestamp() < $now ) {
			return null;
		}

		if ( $from && $from->getTimestamp() > $now ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has a sale that has not started yet; VuloCart has no scheduled sales, so it was left out.', 'vulocart' ), $label );

			return null;
		}

		if ( $to ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s is on sale until a set date; VuloCart has no end dates for sales, so remove the sale price by hand when it ends.', 'vulocart' ), $label );
		}

		return (float) $sale;
	}

	/**
	 * A downloadable product's file and limits.
	 *
	 * @param \WC_Product $product  WooCommerce product.
	 * @param string      $label    The product, for warnings.
	 * @param string[]    $warnings By reference.
	 * @return array<string, mixed>
	 */
	private function download_details( \WC_Product $product, string $label, array &$warnings ): array {
		$files   = array_values( $product->get_downloads() );
		$details = array(
			'download_url'         => $files ? (string) $files[0]->get_file() : '',
			'download_limit'       => $product->get_download_limit() > 0 ? (int) $product->get_download_limit() : null,
			'download_expiry_days' => $product->get_download_expiry() > 0 ? (int) $product->get_download_expiry() : null,
		);

		if ( count( $files ) > 1 ) {
			/* translators: 1: product, 2: number of files. */
			$warnings[] = sprintf( __( '%1$s has %2$d files. All were migrated, but buyers get only the first unless VuloCart Pro\'s Digital Files module is on.', 'vulocart' ), $label, count( $files ) );

			// One per line: key | name | prices | file (vulocart-pro's modules/DigitalFiles/Files.php).
			$details['download_files'] = implode(
				"\n",
				array_map(
					static function ( $file ) {
						return implode( ' | ', array( substr( sanitize_key( $file->get_id() ), 0, 40 ), trim( preg_replace( '/[|\s]+/', ' ', $file->get_name() ) ), '', $file->get_file() ) );
					},
					array_slice( $files, 1 )
				)
			);
		}

		if ( ! $files ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s is downloadable but has no file; add one in VuloCart.', 'vulocart' ), $label );
		}

		return $details;
	}

	/**
	 * VuloCart's tax class for a WooCommerce one: '' for the standard rate, false when VuloCart has no such class.
	 *
	 * @param string $wc_class WooCommerce tax class slug ('' is standard).
	 * @return string|false
	 */
	private function tax_class( string $wc_class ) {
		if ( '' === $wc_class || 'standard' === $wc_class ) {
			return '';
		}

		$classes = VuloCart()->modules->is_active( 'taxes' ) ? VuloCart()->tax_service->rates()->classes() : array();
		$names   = array(
			$wc_class,
			sanitize_key( preg_replace( '/-rate$/', '', $wc_class ) ),
		);

		foreach ( $names as $name ) {
			if ( isset( $classes[ $name ] ) ) {
				return $name;
			}
		}

		return false;
	}

	/**
	 * A variable product's options and variants in `PUT /products/{id}/variant-setup`'s shape, or null when it has
	 * to be migrated without them (Product Variants is off, or it has more options or variants than VuloCart allows).
	 *
	 * A WooCommerce variation set to "any" value of an option fills every combination with that value that has no
	 * variation of its own. A combination no variation covers is turned off.
	 *
	 * @param \WC_Product_Variable $product  WooCommerce product.
	 * @param string               $label    The product, for warnings.
	 * @param string[]             $warnings By reference.
	 * @return array{config: array<string, mixed>, price: float}|null
	 */
	private function variant_setup( \WC_Product_Variable $product, string $label, array &$warnings ): ?array {
		if ( ! VuloCart()->modules->is_active( 'product-variants' ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s was migrated without its options, at its lowest price, because the Product Variants module is off.', 'vulocart' ), $label );

			return null;
		}

		$options = array();
		$index   = 0;

		foreach ( $product->get_variation_attributes() as $name => $values ) {
			++$index;
			$taxonomy = taxonomy_exists( $name ) ? $name : '';
			$option   = array(
				'id'      => 'o' . $index,
				'name'    => wc_attribute_label( $name, $product ),
				'show_as' => 'button',
				'values'  => array(),
				'match'   => sanitize_title( $name ),
			);

			$position = 0;

			foreach ( array_values( (array) $values ) as $value ) {
				++$position;
				$term = $taxonomy ? get_term_by( 'slug', $value, $taxonomy ) : null;

				$option['values'][] = array(
					'id'    => 'o' . $index . 'v' . $position,
					'label' => $term ? wp_specialchars_decode( $term->name, ENT_QUOTES ) : (string) $value,
					'match' => sanitize_title( (string) $value ),
				);
			}

			if ( $option['values'] ) {
				$options[] = $option;
			}
		}

		$combinations = array( array() );

		foreach ( $options as $option ) {
			$next = array();

			foreach ( $combinations as $combination ) {
				foreach ( $option['values'] as $value ) {
					$next[] = array_merge( $combination, array( $value ) );
				}
			}

			$combinations = $next;
		}

		$limits = '\VuloCart\ProductVariants\Util';

		if ( ! $options || count( $options ) > $limits::MAX_OPTIONS || count( $combinations ) > $limits::MAX_VARIANTS ) {
			$warnings[] = sprintf(
				/* translators: 1: product, 2: most options, 3: most variants. */
				__( '%1$s was migrated without its options, at its lowest price: VuloCart allows up to %2$d options and %3$d variants per product.', 'vulocart' ),
				$label,
				$limits::MAX_OPTIONS,
				$limits::MAX_VARIANTS
			);

			return null;
		}

		$variations = array();

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );

			if ( $variation instanceof \WC_Product_Variation && 'trash' !== $variation->get_status() ) {
				$variations[] = $variation;
			}
		}

		$variants      = array();
		$prices        = array();
		$parent_stock  = false;
		$defaults      = array();
		$default_attrs = array();

		foreach ( $product->get_default_attributes() as $name => $value ) {
			$default_attrs[ sanitize_title( $name ) ] = sanitize_title( (string) $value );
		}

		foreach ( $combinations as $combination ) {
			$key   = implode( '|', wp_list_pluck( $combination, 'id' ) );
			$match = null;

			foreach ( $variations as $variation ) {
				if ( $this->variation_matches( $variation, $options, $combination ) ) {
					$match = $variation;
					break;
				}
			}

			$is_default = true;

			foreach ( $options as $position => $option ) {
				$is_default = $is_default && ( $default_attrs[ $option['match'] ] ?? null ) === $combination[ $position ]['match'];
			}

			if ( $is_default ) {
				$defaults[] = $key;
			}

			if ( ! $match ) {
				$variants[] = array(
					'key'     => $key,
					'enabled' => false,
				);
				continue;
			}

			$price   = (string) $match->get_regular_price( 'edit' );
			$enabled = 'publish' === $match->get_status() && '' !== $price;
			$stock   = null;

			if ( true === $match->get_manage_stock() ) {
				$stock = max( 0, (int) $match->get_stock_quantity() );
			} elseif ( 'parent' === $match->get_manage_stock() ) {
				$parent_stock = true;
			} elseif ( 'outofstock' === $match->get_stock_status() ) {
				$stock = 0;
			}

			$sale    = $this->sale_price( $match, $label, $warnings );
			$variant = array(
				'key'        => $key,
				'enabled'    => $enabled,
				'price'      => '' === $price ? null : (float) $price,
				'sale_price' => $sale,
				'stock'      => $stock,
				'sku'        => (string) $match->get_sku( 'edit' ),
				'weight'     => '' === (string) $match->get_weight( 'edit' ) ? null : (float) $match->get_weight( 'edit' ),
			);

			if ( $match->get_image_id( 'edit' ) ) {
				$variant['image_id'] = (int) $match->get_image_id( 'edit' );
			}

			if ( $enabled ) {
				$prices[] = (float) $price;
			}

			$variants[] = $variant;
		}

		if ( ! $prices ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has no variation with a price, so it was migrated without its options.', 'vulocart' ), $label );

			return null;
		}

		if ( $parent_stock ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s counts stock for all its variations together; VuloCart counts it per variant, so set each variant\'s stock.', 'vulocart' ), $label );
		}

		foreach ( $options as $position => $option ) {
			unset( $options[ $position ]['match'] );

			foreach ( $option['values'] as $value_position => $value ) {
				unset( $options[ $position ]['values'][ $value_position ]['match'] );
			}
		}

		return array(
			'config' => array(
				'swatch_shape'    => 'round',
				'options'         => $options,
				'variants'        => $variants,
				'default_variant' => $defaults ? $defaults[0] : null,
			),
			'price'  => min( $prices ),
		);
	}

	/**
	 * Whether a WooCommerce variation covers one combination of values. An empty value on the variation means "any".
	 *
	 * @param \WC_Product_Variation             $variation   WooCommerce variation.
	 * @param array<int, array<string, mixed>>  $options     Options, with `match` keys.
	 * @param array<int, array<string, string>> $combination One value per option, with `match` keys.
	 * @return bool
	 */
	private function variation_matches( \WC_Product_Variation $variation, array $options, array $combination ): bool {
		$attributes = array();

		foreach ( $variation->get_attributes( 'edit' ) as $name => $value ) {
			$attributes[ sanitize_title( $name ) ] = sanitize_title( (string) $value );
		}

		foreach ( $options as $position => $option ) {
			$value = $attributes[ $option['match'] ] ?? '';

			if ( '' !== $value && $value !== $combination[ $position ]['match'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Saves a product's options and variants.
	 *
	 * @param int                  $product_id VuloCart product id.
	 * @param array<string, mixed> $config     `variants_config`.
	 * @return void
	 * @throws \RuntimeException When VuloCart refuses them.
	 */
	private function save_variants( int $product_id, array $config ): void {
		$this->rest( 'PUT', '/products/' . $product_id . '/variant-setup', array( 'variants_config' => $config ) );
	}

	/**
	 * Whether a VuloCart product or variant already uses a SKU.
	 *
	 * @param string $sku SKU.
	 * @return bool
	 */
	private function sku_taken( string $sku ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE sku = %s', $wpdb->prefix . \VuloCart\Utill::TABLES['product'], $sku ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Coupons
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one coupon with its limits and how often it was used. A code VuloCart already has is kept as it is.
	 *
	 * @param int      $source_id WooCommerce coupon id.
	 * @param string[] $warnings  By reference.
	 * @return int VuloCart coupon id.
	 * @throws \RuntimeException When the coupon cannot be saved.
	 */
	private function migrate_coupon( int $source_id, array &$warnings ): int {
		$coupon     = new \WC_Coupon( $source_id );
		$code       = (string) $coupon->get_code( 'edit' );
		$label      = self::label( __( 'Coupon', 'vulocart' ), strtoupper( $code ), $source_id );
		$repository = new \VuloCart\Coupons\CouponRepository();
		$existing   = $repository->find_by_code( $code );

		if ( $existing ) {
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s: VuloCart already has this code, so it was kept as it is.', 'vulocart' ), $label );

			return (int) $existing['id'];
		}

		$type = $coupon->get_discount_type( 'edit' );

		if ( 'fixed_product' === $type ) {
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s took its amount off each product in WooCommerce; in VuloCart it takes it off once per order.', 'vulocart' ), $label );
		} elseif ( ! in_array( $type, array( 'percent', 'fixed_cart' ), true ) ) {
			/* translators: 1: coupon, 2: discount type. */
			$warnings[] = sprintf( __( '%1$s has the discount type "%2$s", which VuloCart does not have; it was migrated as a fixed amount.', 'vulocart' ), $label, $type );
		}

		$product_ids = array();

		foreach ( $coupon->get_product_ids( 'edit' ) as $wc_product_id ) {
			$parent = wp_get_post_parent_id( (int) $wc_product_id );
			$target = self::map_get( $this->get_id(), 'products', $parent ? $parent : (int) $wc_product_id );

			if ( $target ) {
				$product_ids[] = $target;
			}
		}

		$expires = $coupon->get_date_expires( 'edit' );
		$data    = array(
			'code'           => $code,
			'amount_type'    => 'percent' === $type ? 'percentage' : 'fixed',
			'amount'         => (float) $coupon->get_amount( 'edit' ),
			'min_subtotal'   => (float) $coupon->get_minimum_amount( 'edit' ) > 0 ? (float) $coupon->get_minimum_amount( 'edit' ) : null,
			'usage_limit'    => $coupon->get_usage_limit( 'edit' ) > 0 ? (int) $coupon->get_usage_limit( 'edit' ) : null,
			'expires_at'     => $expires ? gmdate( 'Y-m-d H:i:s', $expires->getTimestamp() ) : null,
			'is_active'      => 'publish' === get_post_status( $source_id ),
			'individual_use' => (bool) $coupon->get_individual_use( 'edit' ),
			'product_ids'    => array_values( array_unique( $product_ids ) ),
			'categories'     => $this->term_slugs( 'categories', $coupon->get_product_categories( 'edit' ) ),
		);

		$unsupported = array_filter(
			array(
				__( 'excluded products', 'vulocart' )    => (bool) $coupon->get_excluded_product_ids( 'edit' ),
				__( 'excluded categories', 'vulocart' )  => (bool) $coupon->get_excluded_product_categories( 'edit' ),
				__( 'a maximum spend', 'vulocart' )      => (float) $coupon->get_maximum_amount( 'edit' ) > 0,
				__( 'free shipping', 'vulocart' )        => (bool) $coupon->get_free_shipping( 'edit' ),
				__( 'allowed emails', 'vulocart' )       => (bool) $coupon->get_email_restrictions( 'edit' ),
				__( 'a limit per customer', 'vulocart' ) => $coupon->get_usage_limit_per_user( 'edit' ) > 0,
				__( 'a limit of items', 'vulocart' )     => $coupon->get_limit_usage_to_x_items( 'edit' ) > 0,
				__( 'excluding sale items', 'vulocart' ) => (bool) $coupon->get_exclude_sale_items( 'edit' ),
			)
		);

		if ( $unsupported ) {
			/* translators: 1: coupon, 2: list of coupon rules, e.g. "free shipping, a maximum spend". */
			$warnings[] = sprintf( __( '%1$s was migrated without these rules, which VuloCart coupons do not have: %2$s.', 'vulocart' ), $label, implode( ', ', array_keys( $unsupported ) ) );
		}

		$created = $this->rest( 'POST', '/coupons', $data );
		$id      = (int) $created['id'];

		if ( $coupon->get_usage_count( 'edit' ) > 0 ) {
			$repository->update( $id, array( 'times_used' => (int) $coupon->get_usage_count( 'edit' ) ) );
		}

		return $id;
	}

	/*
	|--------------------------------------------------------------------------
	| Customers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one registered customer with their billing and shipping addresses. A customer VuloCart already has (same
	 * email) is reused, and gets the addresses only if they have none yet.
	 *
	 * @param int $user_id WordPress user id.
	 * @return int|null VuloCart customer id, or null for a customer with no email.
	 */
	private function migrate_customer( int $user_id ): ?int {
		$wc_customer = new \WC_Customer( $user_id );
		$email       = (string) $wc_customer->get_email();

		if ( '' === $email ) {
			return null;
		}

		$name = trim( $wc_customer->get_first_name() . ' ' . $wc_customer->get_last_name() );

		if ( '' === $name ) {
			$name = trim( $wc_customer->get_billing_first_name() . ' ' . $wc_customer->get_billing_last_name() );
		}

		$service  = VuloCart()->customer_service;
		$phone    = (string) $wc_customer->get_billing_phone();
		$customer = $service->find_or_create_by_email( $email, '' !== $name ? $name : null, '' !== $phone ? $phone : null, $user_id );

		if ( $service->list_addresses( (int) $customer->id ) ) {
			return (int) $customer->id;
		}

		// The address book has no company field (an order's address does).
		$billing  = self::address( $wc_customer, 'billing' );
		$shipping = self::address( $wc_customer, 'shipping' );
		$billing  = $billing ? array_diff_key( $billing, array( 'company' => true ) ) : null;
		$shipping = $shipping ? array_diff_key( $shipping, array( 'company' => true ) ) : null;

		if ( $billing && $shipping && self::same_address( $billing, $shipping ) ) {
			$service->add_address(
				(int) $customer->id,
				$billing + array(
					'is_default_billing'  => 1,
					'is_default_shipping' => 1,
				)
			);

			return (int) $customer->id;
		}

		if ( $billing ) {
			$service->add_address(
                (int) $customer->id,
                $billing + array(
					'label'              => __( 'Billing', 'vulocart' ),
					'is_default_billing' => 1,
                )
            );
		}

		if ( $shipping ) {
			$service->add_address(
                (int) $customer->id,
                $shipping + array(
					'label'               => __( 'Shipping', 'vulocart' ),
					'is_default_shipping' => 1,
                )
            );
		}

		return (int) $customer->id;
	}

	/*
	|--------------------------------------------------------------------------
	| Orders
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one order with its lines, fees, coupons and refunds, keeping its date and amounts as WooCommerce charged
	 * them. VuloCart gives it its own order number; WooCommerce's is kept in the order's details.
	 *
	 * @param int      $source_id WooCommerce order id.
	 * @param string[] $warnings  By reference.
	 * @return int VuloCart order id.
	 * @throws \RuntimeException When the order cannot be read.
	 */
	private function migrate_order( int $source_id, array &$warnings ): int {
		global $wpdb;

		$wc_order = wc_get_order( $source_id );

		if ( ! $wc_order instanceof \WC_Order ) {
			/* translators: %d: WooCommerce order id. */
			throw new \RuntimeException( sprintf( esc_html__( 'WooCommerce order #%d could not be read.', 'vulocart' ), (int) $source_id ) );
		}

		$label  = self::label( __( 'Order', 'vulocart' ), '#' . $wc_order->get_order_number(), $source_id );
		$status = $wc_order->get_status();

		if ( isset( self::ORDER_STATUSES[ $status ] ) ) {
			list( $payment_status, $fulfillment_status ) = self::ORDER_STATUSES[ $status ];
		} else {
			list( $payment_status, $fulfillment_status ) = $wc_order->is_paid() ? array( 'paid', 'processing' ) : array( 'pending', 'pending' );
			/* translators: 1: order, 2: WooCommerce order status, 3: VuloCart fulfillment status. */
			$warnings[] = sprintf( __( '%1$s has the status "%2$s", which VuloCart does not have; it was migrated as %3$s.', 'vulocart' ), $label, wc_get_order_status_name( $status ), $fulfillment_status );
		}

		$currency = strtoupper( (string) $wc_order->get_currency() );
		$items    = array();
		$subtotal = 0.0;

		foreach ( $wc_order->get_items( 'line_item' ) as $line ) {
			$quantity = max( 1, (int) $line->get_quantity() );
			$amount   = (float) $line->get_subtotal();
			$target   = self::map_get( $this->get_id(), 'products', (int) $line->get_product_id() );
			$details  = array();

			foreach ( $line->get_formatted_meta_data( '' ) as $detail ) {
				$details[] = array(
					'label' => wp_strip_all_tags( (string) $detail->display_key ),
					'value' => trim( wp_strip_all_tags( (string) $detail->display_value ) ),
				);
			}

			$meta = array( 'woocommerce_item_id' => (int) $line->get_id() );

			if ( $details ) {
				$meta['details'] = $details;
			}

			if ( $line->get_variation_id() && '' !== (string) ( $line->get_product() ? $line->get_product()->get_sku() : '' ) ) {
				$meta['variant_sku'] = (string) $line->get_product()->get_sku();
			}

			$items[]   = array( (int) $target, wp_specialchars_decode( $line->get_name(), ENT_QUOTES ), $quantity, $amount / $quantity, $meta );
			$subtotal += $amount;
		}

		foreach ( $wc_order->get_items( 'fee' ) as $fee ) {
			$amount    = (float) $fee->get_total();
			$items[]   = array( 0, wp_specialchars_decode( $fee->get_name(), ENT_QUOTES ), 1, $amount, array( 'fee' => true ) );
			$subtotal += $amount;
		}

		$coupons = array();

		foreach ( $wc_order->get_coupons() as $coupon ) {
			$coupons[] = array(
				'code'     => strtoupper( (string) $coupon->get_code() ),
				'discount' => (float) $coupon->get_discount(),
			);
		}

		$email = (string) $wc_order->get_billing_email();
		$name  = trim( $wc_order->get_billing_first_name() . ' ' . $wc_order->get_billing_last_name() );
		$phone = (string) $wc_order->get_billing_phone();
		$total = (float) $wc_order->get_total();
		$paid  = in_array( $payment_status, array( 'paid', 'refunded' ), true );
		$meta  = array(
			'migrated_from'            => 'woocommerce',
			'woocommerce_order_id'     => $source_id,
			'woocommerce_order_number' => (string) $wc_order->get_order_number(),
		);

		if ( $coupons ) {
			$meta['coupons'] = $coupons;
		}

		if ( '' !== trim( (string) $wc_order->get_customer_note() ) ) {
			$meta['customer_note'] = sanitize_textarea_field( (string) $wc_order->get_customer_note() );
		}

		$method  = (string) $wc_order->get_payment_method();
		$billing = self::address( $wc_order, 'billing' );

		$order = new \VuloCart\Order\Domain\Order(
			null,
			null,
			wp_generate_uuid4(),
			'woocommerce-' . $source_id,
			$email,
			'' !== $name ? $name : null,
			$payment_status,
			$fulfillment_status,
			$currency,
			\VuloCart\Currency::round( $subtotal, $currency ),
			$total,
			null,
			array(),
			$meta,
			null,
			null,
			'' !== $phone ? $phone : null,
			$wc_order->get_customer_id() ? (int) $wc_order->get_customer_id() : null,
			$billing,
			$wc_order->has_shipping_address() ? self::address( $wc_order, 'shipping' ) : null,
			'' !== $wc_order->get_shipping_method() ? (string) $wc_order->get_shipping_method() : null,
			(float) $wc_order->get_shipping_total(),
			(float) $wc_order->get_total_tax(),
			'' !== $method ? ( self::PAYMENT_METHODS[ $method ] ?? sanitize_key( $method ) ) : null,
			'' !== (string) $wc_order->get_transaction_id() ? (string) $wc_order->get_transaction_id() : null,
			$paid ? $total : null,
			$paid ? $total : null
		);

		$repository = VuloCart()->service_container->make( \VuloCart\Order\Domain\OrderRepositoryInterface::class );
		$order      = $repository->insert( $order );

		foreach ( $items as $item ) {
			list( $product_id, $title, $quantity, $unit_price, $item_meta ) = $item;

			$repository->insert_item( new \VuloCart\Order\Domain\OrderItem( null, $order->id, $product_id, $title, $quantity, $unit_price, $currency, $item_meta ) );
		}

		// insert() leaves out the date and the refunds; set them as WooCommerce has them.
		$created  = $wc_order->get_date_created();
		$modified = $wc_order->get_date_modified();
		$changes  = array( 'refunded_amount' => (float) $wc_order->get_total_refunded() > 0 ? (float) $wc_order->get_total_refunded() : null );

		if ( $created ) {
			$changes['created_at'] = gmdate( 'Y-m-d H:i:s', $created->getTimestamp() );
			$changes['updated_at'] = gmdate( 'Y-m-d H:i:s', $modified ? $modified->getTimestamp() : $created->getTimestamp() );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->prefix . 'vulocart_orders', $changes, array( 'id' => (int) $order->id ) );

		$order = $repository->find( (int) $order->id );

		if ( '' !== $email && VuloCart()->modules->is_active( 'customer' ) ) {
			VuloCart()->customer_service->record_order( $order );
		}

		if ( $paid && VuloCart()->modules->is_active( 'downloads' ) ) {
			VuloCart()->download_service->grant_order( $order );
		}

		if ( '' === $email ) {
			/* translators: %s: order. */
			$warnings[] = sprintf( __( '%s has no email address, so it is not linked to a customer.', 'vulocart' ), $label );
		}

		foreach ( $items as $item ) {
			if ( ! $item[0] && empty( $item[4]['fee'] ) ) {
				/* translators: 1: order, 2: line title. */
				$warnings[] = sprintf( __( '%1$s: "%2$s" is not a VuloCart product (it was deleted or left out), so the line keeps only its title and price.', 'vulocart' ), $label, $item[1] );
			}
		}

		return (int) $order->id;
	}

	/*
	|--------------------------------------------------------------------------
	| Helpers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Calls one of VuloCart's own REST routes as the current user.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route after the namespace, e.g. '/products'.
	 * @param array<string, mixed> $body   Body parameters.
	 * @return array<string, mixed> Response data.
	 * @throws \RuntimeException With the route's error message when it refuses.
	 */
	private function rest( string $method, string $route, array $body = array() ): array {
		$request = new \WP_REST_Request( $method, '/' . VuloCart()->rest_namespace . $route );

		if ( $body ) {
			$request->set_body_params( $body );
		}

		$response = rest_do_request( $request );

		if ( $response->is_error() ) {
			throw new \RuntimeException( esc_html( wp_specialchars_decode( $response->as_error()->get_error_message(), ENT_QUOTES ) ) );
		}

		$data = $response->get_data();

		return is_array( $data ) ? $data : array();
	}

	/**
	 * "Product “Hoodie” (WooCommerce #12)": how a warning names a record.
	 *
	 * @param string     $kind Translated record kind, e.g. "Product".
	 * @param string     $name Its name.
	 * @param int|string $id   WooCommerce id.
	 * @return string
	 */
	private static function label( string $kind, string $name, $id ): string {
		/* translators: 1: record kind, e.g. "Product", 2: its name, 3: its WooCommerce id. */
		return sprintf( __( '%1$s "%2$s" (WooCommerce #%3$s)', 'vulocart' ), $kind, wp_specialchars_decode( $name, ENT_QUOTES ), $id );
	}

	/**
	 * A media library image as VuloCart stores it.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return array{id: int, url: string}|null
	 */
	private static function media( int $attachment_id ): ?array {
		$url = $attachment_id ? wp_get_attachment_url( $attachment_id ) : false;

		return $url ? array(
			'id'  => $attachment_id,
			'url' => $url,
		) : null;
	}

	/**
	 * A WooCommerce customer's or order's billing or shipping address in VuloCart's shape.
	 *
	 * @param \WC_Customer|\WC_Order $source WooCommerce customer or order.
	 * @param string                 $type   'billing' or 'shipping'.
	 * @return array<string, string>|null Null when it has no street address.
	 */
	private static function address( $source, string $type ): ?array {
		$get = static function ( string $field ) use ( $source, $type ): string {
			$method = 'get_' . $type . '_' . $field;

			return method_exists( $source, $method ) ? trim( (string) $source->$method() ) : '';
		};

		$address = array(
			'full_name' => trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ),
			'company'   => $get( 'company' ),
			'phone'     => $get( 'phone' ),
			'address_1' => $get( 'address_1' ),
			'address_2' => $get( 'address_2' ),
			'city'      => $get( 'city' ),
			'state'     => $get( 'state' ),
			'postcode'  => $get( 'postcode' ),
			'country'   => $get( 'country' ),
		);

		if ( '' === $address['address_1'] && '' === $address['city'] ) {
			return null;
		}

		return $address;
	}

	/**
	 * Whether two addresses are the same place for the same person.
	 *
	 * @param array<string, string> $first  Address.
	 * @param array<string, string> $second Address.
	 * @return bool
	 */
	private static function same_address( array $first, array $second ): bool {
		foreach ( array( 'full_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $field ) {
			if ( strtolower( $first[ $field ] ) !== strtolower( $second[ $field ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * WooCommerce's HTML descriptions as the plain text VuloCart keeps, with paragraphs, line breaks and list items
	 * kept as lines. Shortcodes are removed.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function text( string $html ): string {
		$html = strip_shortcodes( $html );
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#<li[^>]*>#i', '- ', $html );
		$html = preg_replace( '#</(p|div|li|h[1-6]|ul|ol|blockquote)>#i', "\n\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( (string) $text );
	}
}
