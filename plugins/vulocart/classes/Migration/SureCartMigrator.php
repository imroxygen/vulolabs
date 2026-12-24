<?php
/**
 * SureCartMigrator class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

use VuloCart\Application\PriceCatalog;
use VuloCart\Domain\Term\Taxonomy;
use VuloCart\Downloads\Application\PrivateFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Copies a SureCart store into VuloCart: collections, products with their prices, variants, images and files,
 * discount codes, customers and orders.
 *
 * SureCart keeps its data on its own servers; the plugin on the site reads it over the internet with the store's key.
 * So does this migrator, through the plugin's own `\SureCart::request()`, only ever with GET. Files and images are
 * downloaded to this site, because their addresses stop working after some minutes, or when the SureCart account ends.
 *
 * What needs VuloCart Pro (bundles, recurring prices) stays a draft until the module that sells it is on. Running
 * subscriptions and license keys stay with SureCart: `reasons_to_keep()` says so.
 *
 * @class       SureCartMigrator
 * @version     1.0.0
 * @author      VuloLabs
 */
class SureCartMigrator extends AbstractMigrator {

	/**
	 * SureCart order status => VuloCart payment status and fulfillment status. Drafts (carts) are not migrated.
	 */
	const ORDER_STATUSES = array(
		'paid'              => array( 'paid', 'completed' ),
		'processing'        => array( 'pending', 'pending' ),
		'requires_approval' => array( 'pending', 'pending' ),
		'payment_failed'    => array( 'failed', 'cancelled' ),
		'void'              => array( 'pending', 'cancelled' ),
		'canceled'          => array( 'pending', 'cancelled' ),
	);

	/**
	 * Shipment statuses of a paid order that still has to be sent.
	 */
	const NOT_SENT = array( 'unshipped', 'partially_shipped', 'label_purchased' );

	/**
	 * How long the number of records is remembered, so the Dashboard does not ask SureCart's servers on every visit.
	 */
	const COUNT_SECONDS = 600;

	/**
	 * Transient with the number of records of each step.
	 */
	const COUNT_TRANSIENT = 'vulocart_surecart_counts';

	/**
	 * Most files of one product that are fetched.
	 */
	const MAX_FILES = 50;

	/**
	 * Weight units in kilograms.
	 */
	const KILOGRAMS = array(
		'g'  => 0.001,
		'kg' => 1.0,
		'oz' => 0.028349523125,
		'lb' => 0.45359237,
	);

	/**
	 * Records of the batch being migrated, by SureCart id.
	 *
	 * @var array<string, object>
	 */
	private array $records = array();

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'surecart';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'SureCart';
	}

	/**
	 * SureCart is there and connected to an account; without one there is no store to read.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return class_exists( '\SureCart' ) && class_exists( '\SureCart\Models\ApiToken' ) && '' !== (string) \SureCart\Models\ApiToken::get();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string[]
	 */
	public function plugin_files(): array {
		return array( 'surecart/surecart.php' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	public function steps(): array {
		$modules = VuloCart()->modules;
		$steps   = array(
			'categories' => __( 'Collections', 'vulocart' ),
			'products'   => __( 'Products', 'vulocart' ),
		);

		// Before the orders, whose buyers get links to them.
		if ( $modules->is_active( 'downloads' ) ) {
			$steps['files'] = __( 'Product files', 'vulocart' );
		}

		if ( $modules->is_active( 'coupons' ) ) {
			$steps['coupons'] = __( 'Discount codes', 'vulocart' );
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
	 * Products bring their images along, and one product's files can be big.
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @return int
	 */
	protected function batch_size( string $step ): int {
		$sizes = array(
			'products' => 5,
			'files'    => 1,
		);

		return $sizes[ $step ] ?? parent::batch_size( $step );
	}

	/**
	 * Settings that differ between SureCart and VuloCart, shown before anything is migrated.
	 *
	 * @return string[]
	 */
	public function notices(): array {
		$account = $this->is_active() ? \SureCart::account() : null;

		if ( ! $account || is_wp_error( $account ) ) {
			return array();
		}

		$tax = $account->tax_protocol ?? null;

		return $this->price_notices( (string) ( $account->currency ?? '' ), ! empty( $tax->tax_enabled ) ? 'inclusive' === ( $tax->tax_behavior ?? '' ) : null );
	}

	/**
	 * What stops when SureCart is deactivated, because VuloCart cannot take it over.
	 *
	 * @return string[]
	 */
	public function reasons_to_keep(): array {
		$reasons       = array();
		$subscriptions = $this->count( 'subscriptions' );
		$licenses      = $this->count( 'licenses' );

		if ( $subscriptions ) {
			$reasons[] = sprintf(
				/* translators: %s: number of subscriptions. */
				_n( '%s subscription is still running in SureCart and cannot be moved. SureCart goes on charging it. Keep the plugin active until it has ended, so the customer can manage it.', '%s subscriptions are still running in SureCart and cannot be moved. SureCart goes on charging them. Keep the plugin active until they have ended, so customers can manage them.', $subscriptions, 'vulocart' ),
				number_format_i18n( $subscriptions )
			);
		}

		if ( $licenses ) {
			$reasons[] = sprintf(
				/* translators: %s: number of license keys. */
				_n( '%s license key is checked by SureCart and cannot be moved. Keep your SureCart account for as long as your software uses it.', '%s license keys are checked by SureCart and cannot be moved. Keep your SureCart account for as long as your software uses them.', $licenses, 'vulocart' ),
				number_format_i18n( $licenses )
			);
		}

		return $reasons;
	}

	/*
	|--------------------------------------------------------------------------
	| Reading SureCart
	|--------------------------------------------------------------------------
	*/

	/**
	 * The list a step reads: SureCart's endpoint, its filters, and the related records to send along.
	 *
	 * @param string $step One of `steps()`'s keys, or 'subscriptions' or 'licenses' (counted only).
	 * @return array{0: string, 1: array<string, mixed>, 2: string[]}|null
	 */
	private static function source( string $step ): ?array {
		$live  = array( 'live_mode' => true );
		$lists = array(
			'categories'    => array( 'product_collections', array(), array() ),
			'products'      => array( 'products', array(), array( 'prices', 'product_medias', 'product_media.media', 'variants', 'variant_options', 'bundle_items', 'product_collections' ) ),
			'files'         => array( 'products', array(), array( 'prices', 'variants', 'downloads', 'download.media', 'variant.downloads' ) ),
			'coupons'       => array( 'promotions', array( 'archived' => false ), array( 'coupon' ) ),
			'customers'     => array( 'customers', $live, array( 'shipping_address', 'billing_address' ) ),
			'orders'        => array(
				'orders',
				$live + array( 'status' => array_keys( self::ORDER_STATUSES ) ),
				array( 'checkout', 'checkout.line_items', 'line_item.price', 'price.product', 'line_item.variant', 'line_item.component_line_items', 'checkout.purchases', 'checkout.checkout_fees', 'checkout.shipping_fees', 'checkout.discount', 'discount.promotion', 'checkout.charge', 'checkout.payment_method', 'checkout.manual_payment_method', 'checkout.shipping_address', 'checkout.billing_address', 'checkout.selected_shipping_choice', 'shipping_choice.shipping_method' ),
			),
			'subscriptions' => array( 'subscriptions', $live + array( 'status' => array( 'active', 'trialing', 'past_due' ) ), array() ),
			'licenses'      => array( 'licenses', array( 'status' => array( 'active', 'inactive' ) ), array() ),
		);

		return $lists[ $step ] ?? null;
	}

	/**
	 * Asks SureCart's servers for something.
	 *
	 * @param string               $endpoint Endpoint, e.g. 'products'.
	 * @param array<string, mixed> $query    Query.
	 * @return object
	 * @throws \RuntimeException When they do not answer, or refuse.
	 */
	private function request( string $endpoint, array $query ) {
		$answer = \SureCart::request( $endpoint, array( 'query' => $query ) );

		if ( is_wp_error( $answer ) || ! is_object( $answer ) ) {
			/* translators: %s: error message. */
			throw new \RuntimeException( sprintf( esc_html__( 'SureCart\'s servers did not send your store\'s data: %s Try again in a few minutes.', 'vulocart' ), esc_html( is_wp_error( $answer ) ? rtrim( $answer->get_error_message(), '.' ) . '.' : '' ) ) );
		}

		return $answer;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $step One of `steps()`'s keys, or 'subscriptions' or 'licenses'.
	 * @return int 0 while SureCart cannot be reached.
	 */
	public function count( string $step ): int {
		$source = self::source( $step );
		$counts = get_transient( self::COUNT_TRANSIENT );
		$counts = is_array( $counts ) ? $counts : array();

		if ( ! $source || ! $this->is_active() ) {
			return 0;
		}

		// Files are counted by the products they belong to.
		$key = 'files' === $step ? 'products' : $step;

		if ( isset( $counts[ $key ] ) ) {
			return (int) $counts[ $key ];
		}

		// SureCart did not answer a moment ago: do not make the Dashboard wait for every step.
		if ( ! empty( $counts['failed'] ) ) {
			return 0;
		}

		try {
			$answer         = $this->request( $source[0], $source[1] + array( 'limit' => 1 ) );
			$counts[ $key ] = (int) ( $answer->pagination->count ?? 0 );
		} catch ( \RuntimeException $e ) {
			$counts['failed'] = true;
		}

		set_transient( self::COUNT_TRANSIENT, $counts, empty( $counts['failed'] ) ? self::COUNT_SECONDS : MINUTE_IN_SECONDS );

		return (int) ( $counts[ $key ] ?? 0 );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $step     One of `steps()`'s keys.
	 * @param int    $page     Batch number, from 1.
	 * @param int    $per_page Batch size.
	 * @return array<int, string>
	 * @throws \RuntimeException When SureCart does not answer.
	 */
	protected function source_ids( string $step, int $page, int $per_page ): array {
		$source = self::source( $step );

		if ( ! $source ) {
			return array();
		}

		if ( 1 === $page ) {
			delete_transient( self::COUNT_TRANSIENT );
		}

		$answer = $this->request(
			$source[0],
			$source[1] + array(
				'page'   => $page,
				'limit'  => $per_page,
				'expand' => $source[2],
			)
		);

		$this->records = array();

		foreach ( self::rows( $answer ) as $record ) {
			$this->records[ (string) $record->id ] = $record;
		}

		return array_map( 'strval', array_keys( $this->records ) );
	}

	/**
	 * One record: from the batch, or asked for when another record needs it first.
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @param string $id   SureCart id.
	 * @return object
	 */
	private function record( string $step, string $id ) {
		if ( ! isset( $this->records[ $id ] ) ) {
			list( $endpoint, , $expand ) = self::source( $step );

			$this->records[ $id ] = $this->request( $endpoint . '/' . rawurlencode( $id ), array( 'expand' => $expand ) );
		}

		return $this->records[ $id ];
	}

	/**
	 * The records of a list as SureCart sends it: `{ data: [...] }`.
	 *
	 * @param mixed $collection The list; anything else is an empty one.
	 * @return object[]
	 */
	private static function rows( $collection ): array {
		$rows = is_object( $collection ) ? ( $collection->data ?? array() ) : $collection;

		return is_array( $rows ) ? array_values( array_filter( $rows, static fn( $row ) => is_object( $row ) && ! empty( $row->id ) ) ) : array();
	}

	/**
	 * The id of a related record, which SureCart sends as its id or in full.
	 *
	 * @param mixed $related Id or record.
	 * @return string
	 */
	private static function id_of( $related ): string {
		return is_object( $related ) ? (string) ( $related->id ?? '' ) : ( is_string( $related ) ? $related : '' );
	}

	/**
	 * An amount in whole units; SureCart counts in cents, but for currencies without them.
	 *
	 * @param mixed  $amount   Amount.
	 * @param string $currency Its currency.
	 * @return float
	 */
	private static function amount( $amount, string $currency ): float {
		return is_numeric( $amount ) ? (float) \SureCart\Support\Currency::maybeConvertAmount( (float) $amount, $currency ) : 0.0;
	}

	/**
	 * A moment as VuloCart stores it.
	 *
	 * @param mixed $timestamp Unix time.
	 * @return string GMT; empty when there is none.
	 */
	private static function date( $timestamp ): string {
		return is_numeric( $timestamp ) && $timestamp > 0 ? gmdate( 'Y-m-d H:i:s', (int) $timestamp ) : '';
	}

	/**
	 * VuloCart's id of a SureCart price or variant.
	 *
	 * @param string $id SureCart id.
	 * @return string
	 */
	private static function price_id( string $id ): string {
		return 'sc_' . substr( sanitize_key( str_replace( '-', '', $id ) ), 0, 16 );
	}

	/**
	 * How a warning names a record. SureCart's ids are too long to help anyone.
	 *
	 * @param string     $kind Translated record kind, e.g. "Product".
	 * @param string     $name Its name.
	 * @param int|string $id   SureCart's id.
	 * @return string
	 */
	protected function label( string $kind, string $name, $id ): string {
		unset( $id );

		/* translators: 1: record kind, e.g. "Product", 2: its name. */
		return sprintf( __( '%1$s "%2$s"', 'vulocart' ), $kind, wp_specialchars_decode( $name, ENT_QUOTES ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string     $step      One of `steps()`'s keys.
	 * @param int|string $source_id SureCart id.
	 * @param string[]   $warnings  What could not be carried over exactly, by reference.
	 * @return int|null
	 * @throws \RuntimeException When the record could not be written.
	 */
	protected function migrate_record( string $step, $source_id, array &$warnings ): ?int {
		$record = $this->record( $step, (string) $source_id );

		switch ( $step ) {
			case 'categories':
				return $this->migrate_collection( $record );

			case 'products':
				return $this->migrate_product( $record, $warnings );

			case 'files':
				return $this->migrate_files( $record, $warnings );

			case 'coupons':
				return $this->migrate_promotion( $record, $warnings );

			case 'customers':
				return $this->migrate_customer( $record );

			case 'orders':
				return $this->migrate_order( $record, $warnings );
		}

		return null;
	}

	/*
	|--------------------------------------------------------------------------
	| Products
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies a collection as a category. A category VuloCart already has (same slug) is reused.
	 *
	 * @param object $collection SureCart product collection.
	 * @return int VuloCart term id.
	 */
	private function migrate_collection( $collection ): int {
		$name = (string) ( $collection->name ?? '' );
		$slug = sanitize_title( (string) ( $collection->slug ?? '' ) );
		$slug = '' !== $slug ? $slug : sanitize_title( $name );

		foreach ( VuloCart()->term_service->list_terms( Taxonomy::CATEGORY ) as $existing ) {
			if ( $existing->slug === $slug ) {
				return (int) $existing->id;
			}
		}

		return (int) VuloCart()->term_service->create_term(
			array_filter(
				array(
					'taxonomy'    => Taxonomy::CATEGORY,
					'name'        => wp_specialchars_decode( $name, ENT_QUOTES ),
					'slug'        => $slug,
					'description' => self::text( (string) ( $collection->description ?? '' ) ),
				)
			)
		)->id;
	}

	/**
	 * The VuloCart product a SureCart product became. One that has not been migrated yet is migrated first.
	 *
	 * @param string   $id       SureCart product id.
	 * @param string[] $warnings By reference.
	 * @return int 0 when there is none.
	 */
	private function product_of( string $id, array &$warnings ): int {
		if ( '' === $id ) {
			return 0;
		}

		$target = self::map_get( $this->get_id(), 'products', $id );

		if ( null === $target ) {
			$target = $this->migrate_product( $this->record( 'products', $id ), $warnings );
			self::map_record( $this->get_id(), 'products', $id, $target );
		}

		return $target;
	}

	/**
	 * Copies one product with its prices, variants and images. Its files follow in their own step.
	 *
	 * @param object   $source   SureCart product.
	 * @param string[] $warnings By reference.
	 * @return int VuloCart product id.
	 */
	private function migrate_product( $source, array &$warnings ): int {
		$name     = (string) ( $source->name ?? '' );
		$label    = $this->label( __( 'Product', 'vulocart' ), $name, $source->id );
		$bundle   = ! empty( $source->bundle );
		$physical = ! $bundle && ! empty( $source->shipping_enabled );
		$prices   = $this->prices( $source, $label, $warnings );
		$setup    = $physical ? $this->variant_setup( $source, $prices, $label, $warnings ) : null;

		if ( ! $bundle && ! $physical ) {
			$prices = $this->prices_of_variants( $source, $prices, $label, $warnings );
		}

		$html = (string) ( $source->description ?? '' );
		$meta = array(
			'full_description'   => self::text( $html ),
			'featured'           => ! empty( $source->featured ),
			'catalog_visibility' => 'shop_and_search',
			'categories'         => $this->collection_slugs( $source ),
			'stock_status'       => 'in_stock',
			'stock_management'   => false,
			'prices'             => $prices,
		);

		if ( $setup ) {
			$meta['subtype'] = 'variable';
		} elseif ( ! $physical ) {
			$meta['subtype']      = $bundle ? 'fixed' : 'download';
			$meta['type_details'] = $bundle ? $this->bundle_details( $source, $label, $warnings ) : array();
		}

		if ( preg_match( '/<(img|table|iframe|video)\b/i', $html ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s: its description had images, tables or embeds, which VuloCart\'s plain-text description leaves out.', 'vulocart' ), $label );
		}

		if ( isset( $source->tax_enabled ) && ! $source->tax_enabled ) {
			$meta['tax_status'] = 'none';
		}

		// With variants, each counts its own.
		if ( ! empty( $source->stock_enabled ) && empty( $source->allow_out_of_stock_purchases ) && ! self::rows( $source->variants ?? null ) ) {
			$meta['stock_management'] = true;
			$meta['stock_quantity']   = max( 0, (int) ( $source->available_stock ?? $source->stock ?? 0 ) );
			$meta['stock_status']     = $meta['stock_quantity'] ? 'in_stock' : 'out_of_stock';
		}

		$weight = self::weight( $source->weight ?? null, (string) ( $source->weight_unit ?? '' ) );

		if ( $physical && null !== $weight ) {
			$meta['weight'] = (string) $weight;
		}

		$images = $this->images( $source, $label, $warnings );

		if ( $images ) {
			$meta['featured_image'] = array_shift( $images );
			$meta['gallery']        = $images;
		}

		$published = empty( $source->archived ) && 'draft' !== ( $source->status ?? 'published' );
		$missing   = $this->missing_modules( $bundle, $prices );
		$data      = array(
			'type'     => $bundle ? 'bundle' : ( $physical ? 'physical' : 'digital' ),
			'title'    => wp_specialchars_decode( $name, ENT_QUOTES ),
			'slug'     => (string) ( $source->slug ?? '' ),
			'status'   => $published && ! $missing ? 'published' : 'draft',
			'price'    => $setup ? $setup['price'] : (float) self::default_of( $prices )['amount'],
			'currency' => $this->currency(),
			'meta'     => $meta,
		);

		if ( $published && $missing ) {
			/* translators: 1: product, 2: module names, e.g. "Bundles". */
			$warnings[] = sprintf( __( '%1$s is a draft, because selling it needs %2$s from VuloCart Pro. Turn that on, then publish it.', 'vulocart' ), $label, implode( ', ', $missing ) );
		} elseif ( $published && ! $setup && 0.0 === $data['price'] && $this->has_open_price( $source ) ) {
			$data['status'] = 'draft';
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s is a draft: buyers chose their own price, and without one it would be free. Set a price, then publish it.', 'vulocart' ), $label );
		}

		$sku = (string) ( $source->sku ?? '' );

		if ( '' !== $sku ) {
			if ( $this->sku_taken( $sku ) ) {
				/* translators: 1: product, 2: SKU. */
				$warnings[] = sprintf( __( '%1$s was migrated without its SKU %2$s, which another VuloCart product already uses.', 'vulocart' ), $label, $sku );
			} else {
				$data['sku'] = $sku;
			}
		}

		if ( ! empty( $source->licensing_enabled ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s sells license keys. It was migrated as a download without keys; VuloCart Pro\'s Software Licensing can give new buyers one.', 'vulocart' ), $label );
		}

		$id = (int) $this->rest( 'POST', '/products', $data )['id'];

		if ( $setup ) {
			$this->rest( 'PUT', '/products/' . $id . '/variant-setup', array( 'variants_config' => $setup['config'] ) );
		}

		return $id;
	}

	/**
	 * SureCart's currency, in which every product is priced.
	 *
	 * @return string
	 */
	private function currency(): string {
		return strtoupper( (string) ( \SureCart::account()->currency ?? '' ) );
	}

	/**
	 * VuloCart Pro modules a product needs before it can be bought.
	 *
	 * @param bool                             $bundle Whether it is a bundle.
	 * @param array<int, array<string, mixed>> $prices Its prices.
	 * @return string[] Names of those that are off.
	 */
	private function missing_modules( bool $bundle, array $prices ): array {
		$missing = array();

		if ( $bundle && ! VuloCart()->modules->is_active( 'bundles' ) ) {
			$missing[] = __( 'Bundles', 'vulocart' );
		}

		if ( array_diff( array_column( $prices, 'type' ), PriceCatalog::purchasable_types() ) ) {
			$missing[] = __( 'Recurring Billing', 'vulocart' );
		}

		return $missing;
	}

	/**
	 * Slugs of the categories a product is in.
	 *
	 * @param object $source SureCart product.
	 * @return string[]
	 */
	private function collection_slugs( $source ): array {
		$slugs = array();

		foreach ( self::rows( $source->product_collections ?? null ) as $collection ) {
			$target = self::map_get( $this->get_id(), 'categories', (string) $collection->id );
			$term   = $target ? VuloCart()->term_service->get_term( $target ) : null;

			if ( $term ) {
				$slugs[] = (string) $term->slug;
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Prices a shopper can still choose, in SureCart's order.
	 *
	 * @param object $source SureCart product.
	 * @return object[]
	 */
	private static function open_prices( $source ): array {
		$prices = array_values( array_filter( self::rows( $source->prices ?? null ), static fn( $price ) => empty( $price->archived ) ) );

		usort( $prices, static fn( $a, $b ) => (int) ( $a->position ?? 0 ) <=> (int) ( $b->position ?? 0 ) );

		return $prices;
	}

	/**
	 * Whether buyers type the price themselves.
	 *
	 * @param object $source SureCart product.
	 * @return bool
	 */
	private function has_open_price( $source ): bool {
		return (bool) array_filter( self::open_prices( $source ), static fn( $price ) => ! empty( $price->ad_hoc ) );
	}

	/**
	 * A product's prices in VuloCart's shape. The first is the default one, as in SureCart.
	 *
	 * @param object   $source   SureCart product.
	 * @param string   $label    The product, for warnings.
	 * @param string[] $warnings By reference.
	 * @return array<int, array<string, mixed>>
	 */
	private function prices( $source, string $label, array &$warnings ): array {
		$sources = self::open_prices( $source );
		$prices  = array();

		if ( count( $sources ) > PriceCatalog::MAX_PRICES ) {
			/* translators: 1: product, 2: number of prices, 3: the most VuloCart allows. */
			$warnings[] = sprintf( __( '%1$s has %2$d prices; the first %3$d were migrated.', 'vulocart' ), $label, count( $sources ), PriceCatalog::MAX_PRICES );
			$sources    = array_slice( $sources, 0, PriceCatalog::MAX_PRICES );
		}

		foreach ( $sources as $index => $price ) {
			$currency = (string) ( $price->currency ?? $this->currency() );
			$amount   = self::amount( $price->amount ?? 0, $currency );
			$before   = self::amount( $price->scratch_amount ?? 0, $currency );
			$prices[] = array(
				'id'          => self::price_id( (string) $price->id ),
				'label'       => (string) ( $price->name ?? '' ),
				// SureCart has the price to pay and the one struck through; VuloCart the regular price and the sale price.
				'amount'      => $before > $amount ? $before : $amount,
				'sale_amount' => $before > $amount && $amount > 0 ? $amount : null,
				'is_default'  => 0 === $index,
				'active'      => true,
			) + $this->billing( $price, $label, $warnings );
		}

		if ( $this->has_open_price( $source ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s lets buyers choose what they pay. In VuloCart it has the suggested price; to let them choose, make it a Donation with VuloCart Pro.', 'vulocart' ), $label );
		}

		if ( ! $prices ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has no price in SureCart. Set one in VuloCart before you sell it.', 'vulocart' ), $label );
			$prices[]   = array(
				'id'         => 'default',
				'label'      => '',
				'amount'     => 0.0,
				'is_default' => true,
				'active'     => true,
				'type'       => PriceCatalog::ONE_TIME,
			);
		}

		return $prices;
	}

	/**
	 * How a price is billed: once, for good, or a number of times.
	 *
	 * @param object   $price    SureCart price.
	 * @param string   $label    The product, for warnings.
	 * @param string[] $warnings By reference.
	 * @return array<string, mixed>
	 */
	private function billing( $price, string $label, array &$warnings ): array {
		if ( ! empty( $price->setup_fee_enabled ) && ! empty( $price->setup_fee_amount ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has a setup fee, which was left out. Only Subscription products have one in VuloCart.', 'vulocart' ), $label );
		}

		$interval = (string) ( $price->recurring_interval ?? '' );

		if ( ! in_array( $interval, PriceCatalog::INTERVALS, true ) ) {
			return array( 'type' => PriceCatalog::ONE_TIME );
		}

		$times = absint( $price->recurring_period_count ?? 0 );
		$trial = absint( $price->trial_duration_days ?? 0 );

		if ( $trial && $times ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has a free trial, which was left out: it is billed a set number of times, and such a price has no trial in VuloCart.', 'vulocart' ), $label );
		}

		return array(
			'type'           => $times ? 'payment_plan' : 'subscription',
			'interval'       => $interval,
			'interval_count' => max( 1, absint( $price->recurring_interval_count ?? 1 ) ),
			'payments'       => $times ? $times : null,
			'trial_days'     => $times ? 0 : $trial,
		);
	}

	/**
	 * The default price of a list.
	 *
	 * @param array<int, array<string, mixed>> $prices Prices.
	 * @return array<string, mixed>
	 */
	private static function default_of( array $prices ): array {
		foreach ( $prices as $price ) {
			if ( $price['is_default'] ) {
				return $price;
			}
		}

		return $prices[0];
	}

	/**
	 * What a variant is called: "Blue / XL".
	 *
	 * @param object $variant SureCart variant.
	 * @return string
	 */
	private static function variant_name( $variant ): string {
		return implode( ' / ', array_filter( array( (string) ( $variant->option_1 ?? '' ), (string) ( $variant->option_2 ?? '' ), (string) ( $variant->option_3 ?? '' ) ), 'strlen' ) );
	}

	/**
	 * A digital product's variants become its prices: VuloCart has variants for physical products only, and a price
	 * can have files of its own.
	 *
	 * @param object                           $source   SureCart product.
	 * @param array<int, array<string, mixed>> $prices   Its prices in VuloCart's shape.
	 * @param string                           $label    The product, for warnings.
	 * @param string[]                         $warnings By reference.
	 * @return array<int, array<string, mixed>>
	 */
	private function prices_of_variants( $source, array $prices, string $label, array &$warnings ): array {
		$variants = self::rows( $source->variants ?? null );

		if ( ! $variants ) {
			return $prices;
		}

		$base   = self::default_of( $prices );
		$result = array();

		foreach ( array_slice( $variants, 0, PriceCatalog::MAX_PRICES ) as $index => $variant ) {
			$amount   = isset( $variant->amount ) ? self::amount( $variant->amount, (string) ( $variant->currency ?? $this->currency() ) ) : null;
			$result[] = array(
				'id'          => self::price_id( (string) $variant->id ),
				'label'       => self::variant_name( $variant ),
				'amount'      => null === $amount ? $base['amount'] : $amount,
				'sale_amount' => null === $amount ? ( $base['sale_amount'] ?? null ) : null,
				'is_default'  => 0 === $index,
			) + $base;
		}

		if ( count( $variants ) > PriceCatalog::MAX_PRICES || count( $prices ) > 1 ) {
			/* translators: 1: product, 2: the most prices VuloCart allows. */
			$warnings[] = sprintf( __( '%1$s has variants, which became its prices in VuloCart: up to %2$d, each at the product\'s first price. Check them.', 'vulocart' ), $label, PriceCatalog::MAX_PRICES );
		}

		return $result;
	}

	/**
	 * A physical product's options and variants in `PUT /products/{id}/variant-setup`'s shape, or null when it has
	 * none, or has to be migrated without them.
	 *
	 * @param object                           $source   SureCart product.
	 * @param array<int, array<string, mixed>> $prices   Its prices in VuloCart's shape.
	 * @param string                           $label    The product, for warnings.
	 * @param string[]                         $warnings By reference.
	 * @return array{config: array<string, mixed>, price: float}|null
	 */
	private function variant_setup( $source, array $prices, string $label, array &$warnings ): ?array {
		$variants = self::rows( $source->variants ?? null );

		if ( ! $variants ) {
			return null;
		}

		if ( ! VuloCart()->modules->is_active( 'product-variants' ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s was migrated without its options, because the Product Variants module is off.', 'vulocart' ), $label );

			return null;
		}

		$names = self::rows( $source->variant_options ?? null );
		usort( $names, static fn( $a, $b ) => (int) ( $a->position ?? 0 ) <=> (int) ( $b->position ?? 0 ) );

		$options = array();
		$ids     = array();

		foreach ( array( 1, 2, 3 ) as $number ) {
			$values = array_values( array_unique( array_filter( array_map( static fn( $variant ) => (string) ( $variant->{'option_' . $number} ?? '' ), $variants ), 'strlen' ) ) );

			if ( ! $values ) {
				continue;
			}

			$option = array(
				'id'      => 'o' . $number,
				/* translators: %d: number of the option, from 1. */
				'name'    => (string) ( $names[ $number - 1 ]->name ?? sprintf( __( 'Option %d', 'vulocart' ), $number ) ),
				'show_as' => 'button',
				'values'  => array(),
			);

			foreach ( $values as $index => $value ) {
				$ids[ $number ][ $value ] = 'o' . $number . 'v' . ( $index + 1 );
				$option['values'][]       = array(
					'id'    => $ids[ $number ][ $value ],
					'label' => $value,
				);
			}

			$options[] = $option;
		}

		$limits = '\VuloCart\ProductVariants\Util';
		$total  = array_product( array_map( static fn( $option ) => count( $option['values'] ), $options ) );

		if ( ! $options || count( $options ) > $limits::MAX_OPTIONS || $total > $limits::MAX_VARIANTS ) {
			/* translators: 1: product, 2: most options, 3: most variants. */
			$warnings[] = sprintf( __( '%1$s was migrated without its options: VuloCart allows up to %2$d options and %3$d variants per product.', 'vulocart' ), $label, $limits::MAX_OPTIONS, $limits::MAX_VARIANTS );

			return null;
		}

		$base    = self::default_of( $prices );
		$counted = ! empty( $source->stock_enabled ) && empty( $source->allow_out_of_stock_purchases );
		$rows    = array();
		$amounts = array();

		foreach ( $variants as $variant ) {
			$key = array();

			foreach ( $ids as $number => $values ) {
				$key[] = $values[ (string) ( $variant->{'option_' . $number} ?? '' ) ] ?? '';
			}

			// A variant without a value for one of the options cannot be chosen.
			if ( in_array( '', $key, true ) ) {
				continue;
			}

			$key          = implode( '|', $key );
			$own          = isset( $variant->amount ) ? self::amount( $variant->amount, (string) ( $variant->currency ?? $this->currency() ) ) : null;
			$amounts[]    = null === $own ? (float) $base['amount'] : $own;
			$rows[ $key ] = array(
				'key'        => $key,
				'enabled'    => true,
				'price'      => end( $amounts ),
				'sale_price' => null === $own ? ( $base['sale_amount'] ?? null ) : null,
				'stock'      => $counted ? max( 0, (int) ( $variant->available_stock ?? $variant->stock ?? 0 ) ) : null,
				'sku'        => (string) ( $variant->sku ?? '' ),
				'weight'     => null,
			);
		}

		foreach ( self::combinations( $options ) as $key ) {
			$rows += array(
				$key => array(
					'key'     => $key,
					'enabled' => false,
				),
			);
		}

		if ( ! $amounts ) {
			return null;
		}

		if ( count( $prices ) > 1 ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has several prices as well as options; its variants were migrated with the first price.', 'vulocart' ), $label );
		}

		return array(
			'config' => array(
				'swatch_shape'    => 'round',
				'options'         => $options,
				'variants'        => array_values( $rows ),
				'default_variant' => (string) array_key_first( $rows ),
			),
			'price'  => min( $amounts ),
		);
	}

	/**
	 * Keys of every combination of the options' values.
	 *
	 * @param array<int, array<string, mixed>> $options Options.
	 * @return string[]
	 */
	private static function combinations( array $options ): array {
		$keys = array( '' );

		foreach ( $options as $option ) {
			$next = array();

			foreach ( $keys as $key ) {
				foreach ( $option['values'] as $value ) {
					$next[] = ( '' === $key ? '' : $key . '|' ) . $value['id'];
				}
			}

			$keys = $next;
		}

		return $keys;
	}

	/**
	 * A weight in kilograms, VuloCart's unit.
	 *
	 * @param mixed  $weight Weight.
	 * @param string $unit   Its unit.
	 * @return float|null
	 */
	private static function weight( $weight, string $unit ): ?float {
		return is_numeric( $weight ) && $weight > 0 ? round( (float) $weight * ( self::KILOGRAMS[ $unit ] ?? 1.0 ), 4 ) : null;
	}

	/**
	 * What is in a bundle, as VuloCart Pro's Bundles reads it: "12x2, 15".
	 *
	 * @param object   $source   SureCart product.
	 * @param string   $label    The product, for warnings.
	 * @param string[] $warnings By reference.
	 * @return array<string, mixed>
	 */
	private function bundle_details( $source, string $label, array &$warnings ): array {
		$parts   = array();
		$missing = 0;

		foreach ( self::rows( $source->bundle_items ?? null ) as $item ) {
			$inside = self::id_of( $item->component_product ?? null );
			$target = $inside !== (string) $source->id ? $this->product_of( $inside, $warnings ) : 0;

			if ( ! $target ) {
				++$missing;
				continue;
			}

			$quantity = max( 1, (int) ( $item->quantity ?? 1 ) );
			$parts[]  = $target . ( $quantity > 1 ? 'x' . $quantity : '' );
		}

		if ( $missing ) {
			/* translators: 1: bundle, 2: number of products. */
			$warnings[] = sprintf( _n( '%1$s: %2$d product in it could not be found and was left out.', '%1$s: %2$d products in it could not be found and were left out.', $missing, 'vulocart' ), $label, $missing );
		}

		return array( 'bundle_items' => implode( ', ', $parts ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Images and files
	|--------------------------------------------------------------------------
	*/

	/**
	 * A product's images in the media library, in order. SureCart uses images of the media library as they are; those
	 * it keeps on its own servers are downloaded.
	 *
	 * @param object   $source   SureCart product.
	 * @param string   $label    The product, for warnings.
	 * @param string[] $warnings By reference.
	 * @return array<int, array{id: int, url: string}>
	 */
	private function images( $source, string $label, array &$warnings ): array {
		$hosted = array();

		foreach ( self::rows( $source->product_medias ?? null ) as $row ) {
			$hosted[ (string) $row->id ] = $row;
		}

		uasort( $hosted, static fn( $a, $b ) => (int) ( $a->position ?? 0 ) <=> (int) ( $b->position ?? 0 ) );

		$gallery = $source->metadata->gallery_ids ?? null;
		$gallery = is_string( $gallery ) ? json_decode( str_replace( ' => ', ': ', $gallery ), true ) : $gallery;
		$gallery = is_array( $gallery ) && $gallery ? $gallery : array_keys( $hosted );
		$images  = array();
		$failed  = 0;

		foreach ( $gallery as $entry ) {
			$entry = (array) $entry;
			$id    = (string) ( $entry['id'] ?? $entry[0] ?? '' );

			if ( ctype_digit( $id ) ) {
				$images[] = self::media( (int) $id );
			} elseif ( isset( $hosted[ $id ] ) ) {
				$image    = $this->hosted_image( $hosted[ $id ], (string) ( $source->name ?? '' ) );
				$failed  += $image ? 0 : 1;
				$images[] = $image;
			}
		}

		if ( $failed ) {
			/* translators: 1: product, 2: number of images. */
			$warnings[] = sprintf( _n( '%1$s: %2$d image could not be downloaded. Add it in VuloCart.', '%1$s: %2$d images could not be downloaded. Add them in VuloCart.', $failed, 'vulocart' ), $label, $failed );
		}

		return array_values( array_filter( $images ) );
	}

	/**
	 * Copies an image from SureCart's servers to the media library, once.
	 *
	 * @param object $row  SureCart product media.
	 * @param string $name The product's name, for an image without a description.
	 * @return array{id: int, url: string}|null
	 */
	private function hosted_image( $row, string $name ): ?array {
		$media = is_object( $row->media ?? null ) ? $row->media : null;
		$url   = (string) ( $media->url ?? $row->url ?? '' );
		$key   = $media ? (string) $media->id : (string) $row->id;
		$known = self::map_get( $this->get_id(), 'images', $key );

		if ( $known && self::media( $known ) ) {
			return self::media( $known );
		}

		if ( '' === $url ) {
			return null;
		}

		$path = $this->fetch( $url );

		if ( is_wp_error( $path ) ) {
			return null;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$id = media_handle_sideload(
			array(
				'name'     => self::file_name( $media, $url ),
				'tmp_name' => $path,
			),
			0
		);

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $path );

			return null;
		}

		$alt = (string) ( $media->alt ?? '' );
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( '' !== $alt ? $alt : $name ) );
		self::map_record( $this->get_id(), 'images', $key, (int) $id );

		return self::media( (int) $id );
	}

	/**
	 * Downloads something to a temporary file.
	 *
	 * @param string $url Address.
	 * @return string|\WP_Error Path.
	 */
	private function fetch( string $url ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		return download_url( $url, 300 );
	}

	/**
	 * What a hosted file is called.
	 *
	 * @param object|null $media SureCart media.
	 * @param string      $url   Its address.
	 * @return string
	 */
	private static function file_name( $media, string $url ): string {
		$name      = (string) ( $media->filename ?? '' );
		$name      = '' !== $name ? $name : wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$extension = (string) ( $media->extension ?? '' );

		return '' === (string) pathinfo( $name, PATHINFO_EXTENSION ) && '' !== $extension ? $name . '.' . $extension : $name;
	}

	/**
	 * Copies a product's files into VuloCart's private folder.
	 *
	 * The first file every buyer gets becomes the product's own; the others, and those of certain variants, are
	 * delivered by VuloCart Pro's Digital Files. Each is saved as soon as it is there, so a run that stops halfway
	 * goes on with the next file.
	 *
	 * @param object   $source   SureCart product with its downloads.
	 * @param string[] $warnings By reference.
	 * @return int|null VuloCart product id, or null for a product without files.
	 * @throws \RuntimeException When a file did not arrive; the step can be run again.
	 */
	private function migrate_files( $source, array &$warnings ): ?int {
		$files   = $this->files_of( $source );
		$product = $files ? VuloCart()->product_service->get_product( $this->product_of( (string) $source->id, $warnings ) ) : null;

		if ( ! $product ) {
			return null;
		}

		$label = $this->label( __( 'Product', 'vulocart' ), (string) $product->title, $source->id );

		if ( 'digital' !== $product->type ) {
			/* translators: 1: product, 2: number of files. */
			$warnings[] = sprintf( _n( '%1$s has %2$d file, which was left out: only digital products deliver files in VuloCart.', '%1$s has %2$d files, which were left out: only digital products deliver files in VuloCart.', count( $files ), 'vulocart' ), $label, count( $files ) );

			return null;
		}

		foreach ( $files as $file ) {
			$this->migrate_file( (int) $product->id, $file, $label, $warnings );
		}

		$details = VuloCart()->product_service->get_product( (int) $product->id )->meta['type_details'] ?? array();

		if ( ! empty( $details['download_files'] ) && ! VuloCart()->modules->is_active( 'digital-files' ) ) {
			$warnings[] = ! empty( $details['download_url'] )
				/* translators: 1: product, 2: number of files. */
				? sprintf( __( '%1$s has %2$d files. All were migrated, but buyers get only the first unless VuloCart Pro\'s Digital Files module is on.', 'vulocart' ), $label, count( $files ) )
				/* translators: %s: product. */
				: sprintf( __( '%s has different files for its price options. They were migrated, but buyers get none unless VuloCart Pro\'s Digital Files module is on.', 'vulocart' ), $label );
		}

		return (int) $product->id;
	}

	/**
	 * A product's files that buyers still get, each with the variants it is for.
	 *
	 * @param object $source SureCart product with its downloads.
	 * @return array<string, array{key: string, name: string, prices: string[], download: object}> By SureCart id.
	 */
	private function files_of( $source ): array {
		$files = array();
		$lists = array( '' => $source->downloads ?? null );
		$count = 0;

		foreach ( self::rows( $source->variants ?? null ) as $variant ) {
			++$count;

			if ( ! empty( $variant->downloads_enabled ) ) {
				$lists[ self::price_id( (string) $variant->id ) ] = $variant->downloads ?? null;
			}
		}

		foreach ( $lists as $price => $downloads ) {
			foreach ( self::rows( $downloads ) as $download ) {
				if ( ! empty( $download->archived ) ) {
					continue;
				}

				$id           = (string) $download->id;
				$files[ $id ] = $files[ $id ] ?? array(
					'key'      => 'sc-' . substr( sanitize_key( str_replace( '-', '', $id ) ), 0, 32 ),
					'name'     => trim( (string) preg_replace( '/[|\s]+/', ' ', wp_strip_all_tags( (string) ( $download->name ?? $download->media->title ?? '' ) ) ) ),
					'prices'   => array(),
					'download' => $download,
				);

				if ( '' !== (string) $price && $count <= PriceCatalog::MAX_PRICES ) {
					$files[ $id ]['prices'][] = (string) $price;
				}
			}
		}

		// Files for everyone first: the first of them is the product's own.
		uasort( $files, static fn( $a, $b ) => count( $a['prices'] ) <=> count( $b['prices'] ) );

		return array_slice( $files, 0, self::MAX_FILES, true );
	}

	/**
	 * Copies one file and writes it on the product, unless the product has it.
	 *
	 * @param int                  $product_id VuloCart product id.
	 * @param array<string, mixed> $file       One of files_of().
	 * @param string               $label      The product, for warnings.
	 * @param string[]             $warnings   By reference.
	 * @return void
	 * @throws \RuntimeException When the file did not arrive.
	 */
	private function migrate_file( int $product_id, array $file, string $label, array &$warnings ): void {
		$download = $file['download'];
		$media    = is_object( $download->media ?? null ) ? $download->media : null;
		$known    = 'file:' . $download->id;

		// Read again for each file: the one before changed it.
		$meta    = (array) VuloCart()->product_service->get_product( $product_id )->meta;
		$details = isset( $meta['type_details'] ) && is_array( $meta['type_details'] ) ? $meta['type_details'] : array();
		$lines   = (string) ( $details['download_files'] ?? '' );

		if ( null !== self::map_get( $this->get_id(), 'stored', $known ) || false !== strpos( $lines, $file['key'] . ' |' ) ) {
			return;
		}

		if ( ! $media && ! empty( $download->url ) ) {
			// A file the store keeps somewhere else.
			$ref = esc_url_raw( (string) $download->url );
		} else {
			$ref = $this->store( $media ? (string) $media->id : self::id_of( $download->media ?? null ), $media, $label, $warnings );
		}

		if ( '' !== $ref ) {
			if ( ! $file['prices'] && empty( $details['download_url'] ) ) {
				$details['download_url'] = $ref;
			} else {
				// One per line: key | name | prices | file (vulocart-pro's modules/DigitalFiles/Files.php).
				$name                      = '' !== $file['name'] ? $file['name'] : self::file_name( $media, $ref );
				$details['download_files'] = ltrim( $lines . "\n" . implode( ' | ', array( $file['key'], $name, implode( ',', $file['prices'] ), $ref ) ) );
			}

			$meta['type_details'] = $details;
			VuloCart()->product_service->update_product( $product_id, array( 'meta' => $meta ) );
		}

		self::map_record( $this->get_id(), 'stored', $known, $product_id );
	}

	/**
	 * Downloads a file from SureCart into the private folder.
	 *
	 * @param string      $media_id SureCart media id.
	 * @param object|null $media    The media, when it was sent along.
	 * @param string      $label    The product, for warnings.
	 * @param string[]    $warnings By reference.
	 * @return string Its reference; empty when this site cannot keep it, which a second try would not change.
	 * @throws \RuntimeException When it did not arrive.
	 */
	private function store( string $media_id, $media, string $label, array &$warnings ): string {
		// Files are private: SureCart gives out an address that works for some minutes.
		$media = '' !== $media_id ? $this->request( 'medias/' . rawurlencode( $media_id ), array( 'expose_for' => 60 ) ) : $media;
		$url   = (string) ( $media->url ?? '' );
		$name  = self::file_name( $media, $url );
		$path  = '' !== $url ? $this->fetch( $url ) : new \WP_Error( 'no_url', __( 'SureCart gave no address for it.', 'vulocart' ) );
		$size  = (int) ( $media->byte_size ?? 0 );

		if ( ! is_wp_error( $path ) && $size && (int) filesize( $path ) !== $size ) {
			wp_delete_file( $path );
			$path = new \WP_Error( 'incomplete', __( 'Only a part of it arrived.', 'vulocart' ) );
		}

		if ( is_wp_error( $path ) ) {
			/* translators: 1: product, 2: file name, 3: reason. */
			throw new \RuntimeException( esc_html( sprintf( __( '%1$s: the file "%2$s" could not be downloaded. %3$s Click Migrate now to try again. Orders with this product wait for it.', 'vulocart' ), $label, $name, $path->get_error_message() ) ) );
		}

		$stored = PrivateFiles::store_file( $path, $name );

		if ( ! is_wp_error( $stored ) ) {
			return $stored['ref'];
		}

		wp_delete_file( $path );

		if ( 'vulocart_upload_type' !== $stored->get_error_code() ) {
			throw new \RuntimeException( esc_html( $label . ': ' . $stored->get_error_message() ) );
		}

		/* translators: 1: product, 2: file name. */
		$warnings[] = sprintf( __( '%1$s: this site does not allow the type of the file "%2$s". Put it in a ZIP file and add it in VuloCart.', 'vulocart' ), $label, $name );

		return '';
	}

	/*
	|--------------------------------------------------------------------------
	| Discount codes and customers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one discount code. SureCart keeps the discount (coupon) and its codes (promotions) apart; in VuloCart
	 * each code is a coupon. A code VuloCart already has is kept as it is.
	 *
	 * @param object   $source   SureCart promotion with its coupon.
	 * @param string[] $warnings By reference.
	 * @return int|null VuloCart coupon id, or null for a code without a discount.
	 */
	private function migrate_promotion( $source, array &$warnings ): ?int {
		$coupon = is_object( $source->coupon ?? null ) ? $source->coupon : null;
		$code   = (string) ( $source->code ?? '' );

		if ( ! $coupon || '' === $code ) {
			return null;
		}

		$label      = $this->label( __( 'Discount code', 'vulocart' ), $code, $source->id );
		$repository = new \VuloCart\Coupons\CouponRepository();
		$existing   = $repository->find_by_code( $code );

		if ( $existing ) {
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s: VuloCart already has this code, so it was kept as it is.', 'vulocart' ), $label );

			return (int) $existing['id'];
		}

		$currency = (string) ( $coupon->currency ?? $this->currency() );
		$percent  = (float) ( $coupon->percent_off ?? 0 );
		$min      = self::amount( $coupon->min_subtotal_amount ?? 0, $currency );
		$required = isset( $coupon->product_ids ) && is_array( $coupon->product_ids ) ? $coupon->product_ids : array_map( array( __CLASS__, 'id_of' ), self::rows( $coupon->products ?? null ) );
		$products = array();

		foreach ( $required as $id ) {
			$products[] = (int) self::map_get( $this->get_id(), 'products', (string) $id );
		}

		$products = array_values( array_unique( array_filter( $products ) ) );
		$active   = empty( $source->expired ) && empty( $coupon->expired ) && empty( $coupon->archived );

		if ( $required && ! $products ) {
			// Without the limit it would work for everything.
			$active = false;
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s was turned off: the products or categories it is for are not in VuloCart.', 'vulocart' ), $label );
		}

		if ( ! empty( $source->customer ) ) {
			$active = false;
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s was for one customer only. VuloCart coupons work for everyone, so it was turned off.', 'vulocart' ), $label );
		}

		// Both the discount and its code can have a limit and an end; the smaller one counts.
		$limits = array_filter( array( (int) ( $source->max_redemptions ?? 0 ), (int) ( $coupon->max_redemptions ?? 0 ) ) );
		$ends   = array_filter( array( (int) ( $source->redeem_by ?? 0 ), (int) ( $coupon->redeem_by ?? 0 ) ) );
		$used   = (int) ( $source->times_redeemed ?? 0 );
		$id     = (int) $this->rest(
			'POST',
			'/coupons',
			array(
				'code'           => $code,
				'amount_type'    => $percent > 0 ? 'percentage' : 'fixed',
				'amount'         => $percent > 0 ? $percent : self::amount( $coupon->amount_off ?? 0, $currency ),
				'min_subtotal'   => $min > 0 ? $min : null,
				'usage_limit'    => $limits ? min( $limits ) : null,
				'expires_at'     => $ends ? self::date( min( $ends ) ) : null,
				'is_active'      => $active,
				'individual_use' => true,
				'product_ids'    => $products,
				'categories'     => array(),
			)
		)['id'];

		if ( $used > 0 ) {
			$repository->update( $id, array( 'times_used' => $used ) );
		}

		$unsupported = array_filter(
			array(
				__( 'a maximum spend', 'vulocart' )      => ! empty( $coupon->max_subtotal_amount ),
				__( 'a limit per customer', 'vulocart' ) => ! empty( $coupon->max_redemptions_per_customer ),
				__( 'a number of months', 'vulocart' )   => 'repeating' === ( $coupon->duration ?? '' ),
			)
		);

		if ( $unsupported ) {
			/* translators: 1: coupon, 2: list of coupon rules, e.g. "a maximum spend, a limit per customer". */
			$warnings[] = sprintf( __( '%1$s was migrated without these rules, which VuloCart coupons do not have: %2$s.', 'vulocart' ), $label, implode( ', ', array_keys( $unsupported ) ) );
		}

		return $id;
	}

	/**
	 * An address as VuloCart keeps it.
	 *
	 * @param mixed  $source SureCart address.
	 * @param string $name   The customer's name, for an address without one.
	 * @param string $phone  The customer's phone number.
	 * @return array<string, string>|null
	 */
	private static function address( $source, string $name, string $phone = '' ): ?array {
		$get     = static fn( string $field ): string => is_object( $source ) && is_scalar( $source->$field ?? null ) ? trim( (string) $source->$field ) : '';
		$address = array(
			'full_name' => '' !== $get( 'name' ) ? $get( 'name' ) : $name,
			'company'   => '',
			'phone'     => $phone,
			'address_1' => $get( 'line_1' ),
			'address_2' => $get( 'line_2' ),
			'city'      => $get( 'city' ),
			'state'     => $get( 'state' ),
			'postcode'  => $get( 'postal_code' ),
			'country'   => strtoupper( $get( 'country' ) ),
		);

		return '' === $address['address_1'] . $address['city'] . $address['postcode'] . $address['country'] ? null : $address;
	}

	/**
	 * The WordPress account of a customer.
	 *
	 * @param string $customer_id SureCart customer id.
	 * @param string $email       Email.
	 * @return int 0 when there is none.
	 */
	private static function user_of( string $customer_id, string $email ): int {
		$user = '' !== $customer_id ? \SureCart\Models\User::findByCustomerId( $customer_id ) : null;
		$user = $user ? $user->getWPUser() : get_user_by( 'email', $email );

		return $user ? (int) $user->ID : 0;
	}

	/**
	 * Copies one customer with their addresses. A customer VuloCart already has (same email) is reused, and gets the
	 * addresses only if they have none yet.
	 *
	 * @param object $source SureCart customer.
	 * @return int|null VuloCart customer id, or null for a customer without an email.
	 */
	private function migrate_customer( $source ): ?int {
		$email = (string) ( $source->email ?? '' );

		if ( ! is_email( $email ) ) {
			return null;
		}

		$service  = VuloCart()->customer_service;
		$name     = self::name_of( $source );
		$phone    = (string) ( $source->phone ?? '' );
		$user_id  = self::user_of( (string) $source->id, $email );
		$customer = $service->find_or_create_by_email( $email, '' !== $name ? $name : null, '' !== $phone ? $phone : null, $user_id ? $user_id : null );
		$id       = (int) $customer->id;

		if ( $service->list_addresses( $id ) ) {
			return $id;
		}

		$shipping = self::address( $source->shipping_address ?? null, $name, $phone );
		$billing  = empty( $source->billing_matches_shipping ) ? self::address( $source->billing_address ?? null, $name, $phone ) : $shipping;

		// Checkouts that ask only for a country leave addresses nothing can be sent to.
		$shipping = $shipping && '' !== $shipping['address_1'] ? array_diff_key( $shipping, array( 'company' => true ) ) : null;
		$billing  = $billing && '' !== $billing['address_1'] ? array_diff_key( $billing, array( 'company' => true ) ) : null;
		$same     = $shipping && $billing && self::same_address( $shipping, $billing );

		if ( $shipping ) {
			$service->add_address( $id, $shipping + array( 'is_default_shipping' => 1 ) + ( $same ? array( 'is_default_billing' => 1 ) : array() ) );
		}

		if ( $billing && ! $same ) {
			$service->add_address( $id, $billing + array( 'is_default_billing' => 1 ) );
		}

		return $id;
	}

	/**
	 * The name of a customer or a checkout.
	 *
	 * @param object $source SureCart customer or checkout.
	 * @return string
	 */
	private static function name_of( $source ): string {
		$name = trim( (string) ( $source->name ?? '' ) );

		return '' !== $name ? $name : trim( ( $source->first_name ?? '' ) . ' ' . ( $source->last_name ?? '' ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Orders
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one order with its lines, fees, discount and refunds, keeping its date and amounts as SureCart charged
	 * them.
	 *
	 * @param object   $source   SureCart order with its checkout.
	 * @param string[] $warnings By reference.
	 * @return int VuloCart order id.
	 * @throws \RuntimeException When the order cannot be read, or a file its buyer needs is not there yet.
	 */
	private function migrate_order( $source, array &$warnings ): int {
		$number   = (string) ( $source->number ?? '' );
		$label    = $this->label( __( 'Order', 'vulocart' ), '#' . $number, $source->id );
		$checkout = is_object( $source->checkout ?? null ) ? $source->checkout : null;

		if ( ! $checkout ) {
			/* translators: %s: order. */
			throw new \RuntimeException( esc_html( sprintf( __( '%s could not be read.', 'vulocart' ), $label ) ) );
		}

		list( $payment_status, $fulfillment_status ) = self::ORDER_STATUSES[ (string) ( $source->status ?? '' ) ] ?? array( 'pending', 'pending' );

		$currency = strtoupper( (string) ( $checkout->currency ?? $this->currency() ) );
		$total    = self::amount( $checkout->total_amount ?? 0, $currency );
		$charge   = is_object( $checkout->charge ?? null ) ? $checkout->charge : null;
		$refunded = self::amount( $checkout->refunded_amount ?? $charge->refunded_amount ?? 0, $currency );

		if ( 'paid' === $payment_status ) {
			if ( $refunded > 0 && ( $refunded >= $total || ! empty( $charge->fully_refunded ) ) ) {
				$payment_status = 'refunded';
			} elseif ( in_array( (string) ( $source->shipment_status ?? '' ), self::NOT_SENT, true ) ) {
				$fulfillment_status = 'processing';
			}
		}

		$items    = $this->order_lines( $checkout, $currency, $label );
		$name     = self::name_of( $checkout );
		$email    = (string) ( $checkout->email ?? $checkout->inherited_email ?? '' );
		$phone    = (string) ( $checkout->phone ?? '' );
		$shipping = self::address( $checkout->shipping_address ?? null, $name, $phone );
		$billing  = empty( $checkout->billing_matches_shipping ) ? self::address( $checkout->billing_address ?? null, $name, $phone ) : $shipping;
		$discount = is_object( $checkout->discount ?? null ) ? $checkout->discount : null;
		$method   = is_object( $checkout->selected_shipping_choice ?? null ) ? ( $checkout->selected_shipping_choice->shipping_method ?? null ) : null;
		$manual   = $checkout->manual_payment_method ?? null;
		$payment  = $checkout->payment_method ?? null;

		return (int) $this->write_order(
			array(
				'label'              => $label,
				'source_id'          => (string) $source->id,
				'number'             => $number,
				'email'              => $email,
				'name'               => $name,
				'phone'              => $phone,
				'user_id'            => self::user_of( self::id_of( $checkout->customer ?? null ), $email ),
				'payment_status'     => $payment_status,
				'fulfillment_status' => $fulfillment_status,
				'currency'           => $currency,
				'subtotal'           => array_sum( array_map( static fn( $item ) => $item['unit_price'] * $item['quantity'], $items ) ),
				'shipping_method'    => is_object( $method ) ? (string) ( $method->name ?? '' ) : '',
				'shipping_cost'      => self::amount( $checkout->shipping_amount ?? 0, $currency ),
				'tax'                => self::amount( $checkout->tax_amount ?? 0, $currency ),
				'total'              => $total,
				'refunded'           => $refunded,
				'payment_method'     => ! empty( $manual ) ? 'manual' : ( is_object( $payment ) ? sanitize_key( (string) ( $payment->processor_type ?? '' ) ) : '' ),
				'transaction_id'     => $charge ? (string) ( $charge->external_charge_id ?? '' ) : '',
				'billing'            => $billing,
				'shipping'           => $shipping,
				'meta'               => is_object( $discount->promotion ?? null ) && ! empty( $discount->promotion->code ) ? array(
					'coupons' => array(
						array(
							'code'     => strtoupper( (string) $discount->promotion->code ),
							'discount' => abs( self::amount( $checkout->discount_amount ?? 0, $currency ) ),
						),
					),
				) : array(),
				'created'            => self::date( $source->created_at ?? 0 ),
				'modified'           => self::date( $source->updated_at ?? 0 ),
			),
			$items,
			$warnings
		)->id;
	}

	/**
	 * An order's lines and fees.
	 *
	 * @param object $checkout SureCart checkout.
	 * @param string $currency Its currency.
	 * @param string $label    The order, for messages.
	 * @return array<int, array<string, mixed>>
	 * @throws \RuntimeException When a product's files are not here yet: the buyer would get no link to them.
	 */
	private function order_lines( $checkout, string $currency, string $label ): array {
		// Products whose files the buyer lost, after a refund or by hand.
		$revoked = array();

		foreach ( self::rows( $checkout->purchases ?? null ) as $purchase ) {
			$revoked[ self::id_of( $purchase->product ?? null ) ] = ! empty( $purchase->revoked );
		}

		$items = array();

		foreach ( self::rows( $checkout->line_items ?? null ) as $line ) {
			// What is in a bundle comes with the bundle's line.
			if ( ! empty( $line->bundle_line_item ) || ! empty( $line->component_line_item ) ) {
				continue;
			}

			$price     = is_object( $line->price ?? null ) ? $line->price : null;
			$source_id = self::id_of( $price->product ?? $line->product ?? null );
			$product   = is_object( $price->product ?? null ) ? $price->product : null;
			$inside    = array();

			foreach ( self::rows( $line->component_line_items ?? null ) as $component ) {
				$inside[] = self::id_of( $component->product ?? $component->price->product ?? null );
			}

			foreach ( array_filter( array_merge( array( $source_id ), $inside ) ) as $id ) {
				if ( isset( $this->steps()['files'] ) && self::map_get( $this->get_id(), 'products', $id ) && null === self::map_get( $this->get_id(), 'files', $id ) ) {
					/* translators: %s: order. */
					throw new \RuntimeException( esc_html( sprintf( __( '%s waits for a file of one of its products, so its buyer gets it. Click Migrate now to try again.', 'vulocart' ), $label ) ) );
				}
			}

			$quantity = max( 1, (int) ( $line->quantity ?? 1 ) );
			$amount   = self::amount( $line->subtotal_amount ?? 0, $currency );
			$options  = array_filter( array_map( 'strval', (array) ( $line->variant_options ?? array() ) ), 'strlen' );
			$variant  = is_object( $line->variant ?? null ) ? $line->variant : null;
			$inside   = array_values( array_filter( array_map( fn( $id ) => (int) self::map_get( $this->get_id(), 'products', $id ), array_filter( $inside ) ) ) );
			$meta     = array( 'surecart_item_id' => (string) $line->id );

			if ( $price ) {
				$meta['price_id'] = self::price_id( $variant ? (string) $variant->id : (string) $price->id );
			}

			if ( $options ) {
				$meta['details'] = array(
					array(
						'label' => __( 'Options', 'vulocart' ),
						'value' => implode( ' / ', $options ),
					),
				);
			}

			if ( ! empty( $variant->sku ) ) {
				$meta['variant_sku'] = (string) $variant->sku;
			}

			if ( $inside ) {
				$meta['delivers'] = $inside;
			}

			$items[] = array(
				'product_id' => (int) self::map_get( $this->get_id(), 'products', $source_id ),
				'title'      => wp_specialchars_decode( (string) ( $product->name ?? $line->name ?? __( 'Product', 'vulocart' ) ), ENT_QUOTES ),
				'quantity'   => $quantity,
				'unit_price' => $amount / $quantity,
				'meta'       => $meta,
				'refunded'   => $revoked[ $source_id ] ?? false,
			);
		}

		foreach ( array_merge( self::rows( $checkout->checkout_fees ?? null ), self::rows( $checkout->shipping_fees ?? null ) ) as $fee ) {
			$items[] = array(
				'product_id' => 0,
				'title'      => ! empty( $fee->description ) ? wp_specialchars_decode( (string) $fee->description, ENT_QUOTES ) : __( 'Fee', 'vulocart' ),
				'quantity'   => 1,
				'unit_price' => self::amount( $fee->amount ?? 0, $currency ),
				'meta'       => array( 'fee' => true ),
			);
		}

		return $items;
	}
}
