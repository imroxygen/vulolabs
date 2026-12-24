<?php
/**
 * EddMigrator class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

use VuloCart\Application\PriceCatalog;
use VuloCart\Domain\Term\Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Copies an Easy Digital Downloads store (3.0 and later, free or Pro) into VuloCart: categories, tags, products with
 * their files and price options, discount codes, customers and orders. EDD is only read, never changed.
 *
 * What needs VuloCart Pro (bundles, recurring prices) is migrated as it is, but stays a draft until the module that
 * sells it is on, so nobody can buy it at the wrong terms. Running subscriptions and license keys belong to EDD's paid
 * extensions and are not migrated: `reasons_to_keep()` tells the merchant before they switch EDD off.
 *
 * @class       EddMigrator
 * @version     1.0.0
 * @author      VuloLabs
 */
class EddMigrator extends AbstractMigrator {

	/**
	 * EDD's product statuses that are migrated; trash and auto-drafts are not.
	 */
	const PRODUCT_STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/**
	 * EDD order status => VuloCart payment status and fulfillment status.
	 */
	const ORDER_STATUSES = array(
		'pending'            => array( 'pending', 'pending' ),
		'processing'         => array( 'pending', 'pending' ),
		'complete'           => array( 'paid', 'completed' ),
		'publish'            => array( 'paid', 'completed' ),
		'edd_subscription'   => array( 'paid', 'completed' ),
		'partially_refunded' => array( 'paid', 'completed' ),
		'refunded'           => array( 'refunded', 'completed' ),
		// Paid, but the store took the files back, or the payment is disputed.
		'revoked'            => array( 'paid', 'cancelled' ),
		'on_hold'            => array( 'paid', 'processing' ),
		'failed'             => array( 'failed', 'cancelled' ),
		'cancelled'          => array( 'pending', 'cancelled' ),
	);

	/**
	 * EDD order statuses whose buyers may not download.
	 */
	const NO_DOWNLOADS = array( 'revoked', 'on_hold' );

	/**
	 * EDD gateway id => VuloCart gateway id. Anything else keeps EDD's id.
	 */
	const PAYMENT_METHODS = array(
		'stripe'           => 'stripe',
		'paypal'           => 'paypal',
		'paypal_commerce'  => 'paypal',
		'paypalexpress'    => 'paypal',
		'paypalpro'        => 'paypal',
		'manual'           => 'manual',
		'manual_purchases' => 'manual',
	);

	/**
	 * Billing period of EDD's Recurring Payments => VuloCart's interval and how many of them.
	 */
	const PERIODS = array(
		'day'       => array( 'day', 1 ),
		'week'      => array( 'week', 1 ),
		'month'     => array( 'month', 1 ),
		'quarter'   => array( 'month', 3 ),
		'semi-year' => array( 'month', 6 ),
		'year'      => array( 'year', 1 ),
	);

	/**
	 * Days in a unit of a free trial.
	 */
	const TRIAL_DAYS = array(
		'day'   => 1,
		'week'  => 7,
		'month' => 30,
		'year'  => 365,
	);

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'edd';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Easy Digital Downloads';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return function_exists( 'edd_get_orders' ) && function_exists( 'edd_get_download' ) && function_exists( 'edd_get_customers' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string[]
	 */
	public function plugin_files(): array {
		return array( 'easy-digital-downloads/easy-digital-downloads.php', 'easy-digital-downloads-pro/easy-digital-downloads.php' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	public function steps(): array {
		$modules = VuloCart()->modules;
		$steps   = array(
			'categories' => __( 'Categories', 'vulocart' ),
			'tags'       => __( 'Tags', 'vulocart' ),
			'products'   => __( 'Products', 'vulocart' ),
		);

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
	 * {@inheritDoc}
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	protected function term_steps(): array {
		return array(
			'categories' => array( 'download_category', Taxonomy::CATEGORY ),
			'tags'       => array( 'download_tag', Taxonomy::TAG ),
		);
	}

	/**
	 * Settings that differ between EDD and VuloCart, shown before anything is migrated.
	 *
	 * @return string[]
	 */
	public function notices(): array {
		return $this->is_active() ? $this->price_notices( (string) edd_get_currency(), edd_use_taxes() ? (bool) edd_prices_include_tax() : null ) : array();
	}

	/**
	 * What stops when EDD is deactivated, because VuloCart cannot take it over.
	 *
	 * @return string[]
	 */
	public function reasons_to_keep(): array {
		$reasons       = array();
		$subscriptions = $this->rows_of_extension( 'edd_subscriptions', array( 'active', 'trialling', 'failing' ) );
		$licenses      = $this->rows_of_extension( 'edd_licenses', array( 'active', 'inactive' ) );

		if ( $subscriptions ) {
			$reasons[] = sprintf(
				/* translators: %s: number of subscriptions. */
				_n( '%s subscription is still running in Easy Digital Downloads and cannot be moved. Keep the plugin active until it has ended, or its renewals are no longer recorded.', '%s subscriptions are still running in Easy Digital Downloads and cannot be moved. Keep the plugin active until they have ended, or their renewals are no longer recorded.', $subscriptions, 'vulocart' ),
				number_format_i18n( $subscriptions )
			);
		}

		if ( $licenses ) {
			$reasons[] = sprintf(
				/* translators: %s: number of license keys. */
				_n( '%s license key is checked by Easy Digital Downloads and cannot be moved. Without the plugin, the software of that customer gets no updates.', '%s license keys are checked by Easy Digital Downloads and cannot be moved. Without the plugin, the software of those customers gets no updates.', $licenses, 'vulocart' ),
				number_format_i18n( $licenses )
			);
		}

		return $reasons;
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
				$count = wp_count_terms( $this->term_query( $step ) );

				return is_wp_error( $count ) ? 0 : (int) $count;

			case 'products':
				return (int) ( new \WP_Query( $this->product_query( 1, 1 ) ) )->found_posts;

			case 'coupons':
				return (int) edd_get_discount_count( self::discount_query() );

			case 'customers':
				return (int) edd_count_customers();

			case 'orders':
				return (int) edd_count_orders( self::order_query() );
		}

		return 0;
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
		$batch = array(
			'fields'  => 'ids',
			'number'  => $per_page,
			'offset'  => ( $page - 1 ) * $per_page,
			'orderby' => 'id',
			'order'   => 'ASC',
		);

		switch ( $step ) {
			case 'categories':
			case 'tags':
				$ids = get_terms( $batch + $this->term_query( $step ) );
				break;

			case 'products':
				$ids = ( new \WP_Query( $this->product_query( $page, $per_page ) ) )->posts;
				break;

			case 'coupons':
				$ids = edd_get_discounts( $batch + self::discount_query() );
				break;

			case 'customers':
				$ids = edd_get_customers( $batch );
				break;

			case 'orders':
				$ids = edd_get_orders( $batch + self::order_query() );
				break;

			default:
				$ids = array();
		}

		return is_array( $ids ) ? array_map( 'intval', array_values( $ids ) ) : array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string     $step      One of `steps()`'s keys.
	 * @param int|string $source_id EDD id.
	 * @param string[]   $warnings  What could not be carried over exactly, by reference.
	 * @return int|null
	 * @throws \RuntimeException When the record could not be written.
	 */
	protected function migrate_record( string $step, $source_id, array &$warnings ): ?int {
		$source_id = (int) $source_id;

		switch ( $step ) {
			case 'categories':
			case 'tags':
				return $this->migrate_term( $step, $source_id );

			case 'products':
				return $this->migrate_product( $source_id, $warnings );

			case 'coupons':
				return $this->migrate_discount( $source_id, $warnings );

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
	 * `get_terms()` arguments for a term step.
	 *
	 * @param string $step 'categories' or 'tags'.
	 * @return array<string, mixed>
	 */
	private function term_query( string $step ): array {
		return array(
			'taxonomy'   => $this->term_steps()[ $step ][0],
			'hide_empty' => false,
			'orderby'    => 'term_id',
			'order'      => 'ASC',
		);
	}

	/**
	 * `WP_Query` arguments for products.
	 *
	 * @param int $page     Batch number.
	 * @param int $per_page Batch size.
	 * @return array<string, mixed>
	 */
	private function product_query( int $page, int $per_page ): array {
		return array(
			'post_type'      => 'download',
			'post_status'    => self::PRODUCT_STATUSES,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		);
	}

	/**
	 * Every discount code but archived ones.
	 *
	 * @return array<string, mixed>
	 */
	private static function discount_query(): array {
		return array( 'status__not_in' => array( 'archived' ) );
	}

	/**
	 * Every order made in live mode but refunds (read with their order), orders never paid that EDD gave up on, and
	 * those in the trash.
	 *
	 * @return array<string, mixed>
	 */
	private static function order_query(): array {
		return array(
			'type__not_in'   => array( 'refund' ),
			'status__not_in' => array( 'abandoned', 'trash' ),
			'mode'           => 'live',
		);
	}

	/**
	 * How many records of some statuses one of EDD's extensions keeps in its own table.
	 *
	 * @param string   $table    Table name without the prefix.
	 * @param string[] $statuses Statuses.
	 * @return int 0 when the extension was never there.
	 */
	private function rows_of_extension( string $table, array $statuses ): int {
		global $wpdb;

		$table = $wpdb->prefix . $table;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %s per status.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')', array_merge( array( $table ), $statuses ) ) );
		// phpcs:enable
	}

	/*
	|--------------------------------------------------------------------------
	| Products
	|--------------------------------------------------------------------------
	*/

	/**
	 * The VuloCart product an EDD product became. One that has not been migrated yet is migrated first.
	 *
	 * @param int      $source_id EDD product id.
	 * @param string[] $warnings  By reference.
	 * @return int 0 when there is none.
	 */
	private function product_of( int $source_id, array &$warnings ): int {
		$target = self::map_get( $this->get_id(), 'products', $source_id );

		if ( null === $target ) {
			$target = $source_id && in_array( get_post_status( $source_id ), self::PRODUCT_STATUSES, true ) && 'download' === get_post_type( $source_id )
				? $this->migrate_product( $source_id, $warnings )
				: 0;

			if ( $target ) {
				self::map_record( $this->get_id(), 'products', $source_id, $target );
			}
		}

		return (int) $target;
	}

	/**
	 * Copies one product: a digital product with its files and price options, or a bundle.
	 *
	 * @param int      $source_id EDD product id.
	 * @param string[] $warnings  By reference.
	 * @return int VuloCart product id.
	 * @throws \RuntimeException When the product cannot be read or saved.
	 */
	private function migrate_product( int $source_id, array &$warnings ): int {
		$download = edd_get_download( $source_id );
		$post     = get_post( $source_id );

		if ( ! $download || ! $post ) {
			/* translators: %d: product id. */
			throw new \RuntimeException( sprintf( esc_html__( 'Easy Digital Downloads product #%d could not be read.', 'vulocart' ), (int) $source_id ) );
		}

		$label  = $this->label( __( 'Product', 'vulocart' ), $post->post_title, $source_id );
		$prices = $this->prices( $download, $label, $warnings );
		$bundle = $download->is_bundled_download();
		$meta   = array(
			'subtype'            => $bundle ? 'fixed' : 'download',
			'short_description'  => self::text( (string) $post->post_excerpt ),
			'full_description'   => self::text( (string) $post->post_content ),
			'featured'           => (bool) get_post_meta( $source_id, 'edd_feature_download', true ),
			'catalog_visibility' => 'shop_and_search',
			'categories'         => $this->term_slugs( 'categories', self::terms_of( $source_id, 'download_category' ) ),
			'tags'               => $this->term_slugs( 'tags', self::terms_of( $source_id, 'download_tag' ) ),
			'stock_status'       => 'in_stock',
			'stock_management'   => false,
			'prices'             => $prices,
			'type_details'       => $bundle ? $this->bundle_details( $download, $label, $warnings ) : $this->file_details( $download, $label, $warnings ),
		);

		if ( preg_match( '/<(img|table|iframe|video)\b/i', (string) $post->post_content ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s: its description had images, tables or embeds, which VuloCart\'s plain-text description leaves out.', 'vulocart' ), $label );
		}

		if ( edd_download_is_tax_exclusive( $source_id ) ) {
			$meta['tax_status'] = 'none';
		}

		$image = self::media( (int) get_post_thumbnail_id( $source_id ) );

		if ( $image ) {
			$meta['featured_image'] = $image;
		}

		$data = array(
			'type'     => $bundle ? 'bundle' : 'digital',
			'title'    => wp_specialchars_decode( $post->post_title, ENT_QUOTES ),
			'slug'     => $post->post_name,
			'status'   => 'publish' === $post->post_status ? 'published' : 'draft',
			'price'    => (float) self::default_of( $prices )['amount'],
			'currency' => strtoupper( (string) edd_get_currency() ),
			'meta'     => $meta,
		);

		if ( 'private' === $post->post_status ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s was private and is a draft in VuloCart.', 'vulocart' ), $label );
		}

		$missing = $this->missing_modules( $bundle, $prices );

		if ( $missing && 'published' === $data['status'] ) {
			$data['status'] = 'draft';
			/* translators: 1: product, 2: module names, e.g. "Bundles". */
			$warnings[] = sprintf( __( '%1$s is a draft, because selling it needs %2$s from VuloCart Pro. Turn that on, then publish it.', 'vulocart' ), $label, implode( ', ', $missing ) );
		}

		$sku = (string) get_post_meta( $source_id, 'edd_sku', true );

		if ( '' !== $sku && '-' !== $sku ) {
			if ( $this->sku_taken( $sku ) ) {
				/* translators: 1: product, 2: SKU. */
				$warnings[] = sprintf( __( '%1$s was migrated without its SKU %2$s, which another VuloCart product already uses.', 'vulocart' ), $label, $sku );
			} else {
				$data['sku'] = $sku;
			}
		}

		if ( 'service' === $download->get_type() ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s is a service. VuloCart migrated it as a digital product without a file; change its type if you sell services with VuloCart Pro.', 'vulocart' ), $label );
		}

		if ( '' !== trim( (string) $download->get_notes() ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has notes for the receipt, which VuloCart does not have. Add them to the description if buyers need them.', 'vulocart' ), $label );
		}

		if ( get_post_meta( $source_id, '_edd_sl_enabled', true ) ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s sells license keys. It was migrated as a download without keys; VuloCart Pro\'s Software Licensing can give new buyers one.', 'vulocart' ), $label );
		}

		return (int) $this->rest( 'POST', '/products', $data )['id'];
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
	 * Ids of a product's terms.
	 *
	 * @param int    $source_id EDD product id.
	 * @param string $taxonomy  EDD taxonomy.
	 * @return int[]
	 */
	private static function terms_of( int $source_id, string $taxonomy ): array {
		$ids = wp_get_post_terms( $source_id, $taxonomy, array( 'fields' => 'ids' ) );

		return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
	}

	/**
	 * A product's prices in VuloCart's shape: one, or its price options.
	 *
	 * @param \EDD_Download $download EDD product.
	 * @param string        $label    The product, for warnings.
	 * @param string[]      $warnings By reference.
	 * @return array<int, array<string, mixed>>
	 */
	private function prices( $download, string $label, array &$warnings ): array {
		$options = $download->has_variable_prices() ? $download->get_prices() : array();

		if ( ! $options ) {
			$trial = (array) get_post_meta( $download->ID, 'edd_trial_period', true );

			return array(
				array(
					'id'         => 'default',
					'label'      => '',
					'amount'     => (float) edd_sanitize_amount( get_post_meta( $download->ID, 'edd_price', true ) ),
					'is_default' => true,
					'active'     => true,
				) + $this->billing(
					array(
						'recurring'      => get_post_meta( $download->ID, 'edd_recurring', true ),
						'period'         => get_post_meta( $download->ID, 'edd_period', true ),
						'times'          => get_post_meta( $download->ID, 'edd_times', true ),
						'signup_fee'     => get_post_meta( $download->ID, 'edd_signup_fee', true ),
						'trial-quantity' => $trial['quantity'] ?? 0,
						'trial-unit'     => $trial['unit'] ?? '',
					),
					$label,
					$warnings
				),
			);
		}

		if ( count( $options ) > PriceCatalog::MAX_PRICES ) {
			/* translators: 1: product, 2: number of price options, 3: the most VuloCart allows. */
			$warnings[] = sprintf( __( '%1$s has %2$d price options; the first %3$d were migrated.', 'vulocart' ), $label, count( $options ), PriceCatalog::MAX_PRICES );
			$options    = array_slice( $options, 0, PriceCatalog::MAX_PRICES, true );
		}

		$default = (int) get_post_meta( $download->ID, '_edd_default_price_id', true );
		$prices  = array();

		foreach ( $options as $id => $option ) {
			$prices[] = array(
				'id'         => self::price_id( $id ),
				'label'      => (string) $option['name'],
				'amount'     => (float) edd_sanitize_amount( $option['amount'] ),
				'is_default' => $default === (int) $id,
				'active'     => true,
			) + $this->billing( (array) $option, $label, $warnings );
		}

		if ( $download->is_single_price_mode() ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s lets buyers choose several price options at once; in VuloCart they add one at a time.', 'vulocart' ), $label );
		}

		return $prices;
	}

	/**
	 * How a price is billed: once, or as EDD's Recurring Payments has it.
	 *
	 * @param array<string, mixed> $source   `recurring`, `period`, `times`, `signup_fee`, `trial-quantity`, `trial-unit`.
	 * @param string               $label    The product, for warnings.
	 * @param string[]             $warnings By reference.
	 * @return array<string, mixed>
	 */
	private function billing( array $source, string $label, array &$warnings ): array {
		$period = self::PERIODS[ (string) ( $source['period'] ?? '' ) ] ?? null;

		if ( 'yes' !== ( $source['recurring'] ?? '' ) || ! $period ) {
			return array( 'type' => PriceCatalog::ONE_TIME );
		}

		$times = absint( $source['times'] ?? 0 );
		$trial = absint( $source['trial-quantity'] ?? 0 ) * ( self::TRIAL_DAYS[ (string) ( $source['trial-unit'] ?? '' ) ] ?? 0 );

		if ( (float) edd_sanitize_amount( $source['signup_fee'] ?? 0 ) > 0 ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has a sign-up fee, which was left out. Digital products have none in VuloCart; Subscription products do.', 'vulocart' ), $label );
		}

		if ( $trial && $times ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has a free trial, which was left out: it is billed a set number of times, and such a price has no trial in VuloCart.', 'vulocart' ), $label );
		}

		return array(
			'type'           => $times ? 'payment_plan' : 'subscription',
			'interval'       => $period[0],
			'interval_count' => $period[1],
			'payments'       => $times ? $times : null,
			'trial_days'     => $times ? 0 : $trial,
		);
	}

	/**
	 * VuloCart's id of an EDD price option.
	 *
	 * @param int|string $id EDD price id.
	 * @return string
	 */
	private static function price_id( $id ): string {
		return 'edd_' . (int) $id;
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
	 * A product's files and download limit.
	 *
	 * The first file every buyer gets becomes the product's own; the others, and those of certain price options, are
	 * delivered by VuloCart Pro's Digital Files.
	 *
	 * @param \EDD_Download $download EDD product.
	 * @param string        $label    The product, for warnings.
	 * @param string[]      $warnings By reference.
	 * @return array<string, mixed>
	 */
	private function file_details( $download, string $label, array &$warnings ): array {
		$limit   = (int) $download->get_file_download_limit();
		$details = array(
			'download_url'   => '',
			'download_limit' => $limit > 0 ? $limit : null,
		);
		$options = $download->has_variable_prices();
		$more    = array();
		$count   = 0;

		foreach ( array_filter( (array) $download->get_files(), 'is_array' ) as $key => $file ) {
			$ref  = $this->file_ref( $file );
			$name = trim( (string) preg_replace( '/[|\s]+/', ' ', wp_strip_all_tags( (string) ( $file['name'] ?? '' ) ) ) );

			if ( '' === $ref ) {
				if ( '' !== $name || ! empty( $file['file'] ) ) {
					/* translators: 1: product, 2: file name. */
					$warnings[] = sprintf( __( '%1$s: the file "%2$s" is not in a place VuloCart can read. Add it again in VuloCart.', 'vulocart' ), $label, '' !== $name ? $name : (string) $file['file'] );
				}

				continue;
			}

			++$count;

			$condition = (string) ( $file['condition'] ?? 'all' );
			$for_all   = ! $options || in_array( $condition, array( '', 'all' ), true );

			if ( $for_all && '' === $details['download_url'] ) {
				$details['download_url'] = $ref;
				continue;
			}

			// One per line: key | name | prices | file (vulocart-pro's modules/DigitalFiles/Files.php).
			$more[] = implode( ' | ', array( 'edd-' . sanitize_key( (string) $key ), $name, $for_all ? '' : self::price_id( $condition ), $ref ) );
		}

		if ( $more ) {
			$details['download_files'] = implode( "\n", $more );

			if ( ! VuloCart()->modules->is_active( 'digital-files' ) ) {
				$warnings[] = '' !== $details['download_url']
					/* translators: 1: product, 2: number of files. */
					? sprintf( __( '%1$s has %2$d files. All were migrated, but buyers get only the first unless VuloCart Pro\'s Digital Files module is on.', 'vulocart' ), $label, $count )
					/* translators: %s: product. */
					: sprintf( __( '%s has different files for its price options. They were migrated, but buyers get none unless VuloCart Pro\'s Digital Files module is on.', 'vulocart' ), $label );
			}
		} elseif ( '' === $details['download_url'] && 'service' !== $download->get_type() ) {
			/* translators: %s: product. */
			$warnings[] = sprintf( __( '%s has no file; add one in VuloCart.', 'vulocart' ), $label );
		}

		return $details;
	}

	/**
	 * Where a file is, as VuloCart keeps it. EDD's own protected folder is inside the uploads, from where VuloCart
	 * sends files itself without showing their address.
	 *
	 * @param array<string, mixed> $file EDD's entry: `file`, `attachment_id`.
	 * @return string Empty when VuloCart cannot read it.
	 */
	private function file_ref( array $file ): string {
		$ref = trim( (string) ( $file['file'] ?? '' ) );

		if ( '' === $ref ) {
			return (string) wp_get_attachment_url( absint( $file['attachment_id'] ?? 0 ) );
		}

		$uploads = wp_upload_dir( null, false );
		$path    = wp_normalize_path( $ref );
		$base    = trailingslashit( wp_normalize_path( $uploads['basedir'] ) );

		// EDD also accepts a path on the server.
		if ( 0 === strpos( $path, $base ) ) {
			return trailingslashit( $uploads['baseurl'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', substr( $path, strlen( $base ) ) ) ) );
		}

		return preg_match( '#^https?://#i', $ref ) ? $ref : '';
	}

	/**
	 * What is in a bundle.
	 *
	 * @param \EDD_Download $download EDD product.
	 * @param string        $label    The product, for warnings.
	 * @param string[]      $warnings By reference.
	 * @return array<string, mixed>
	 */
	private function bundle_details( $download, string $label, array &$warnings ): array {
		$ids     = array();
		$partly  = false;
		$missing = 0;

		foreach ( $download->get_bundled_downloads() as $entry ) {
			// "12", or "12_1" for price option 1 of product 12.
			$parts  = explode( '_', (string) $entry );
			$source = (int) $parts[0];
			$inside = $source && $source !== (int) $download->ID ? edd_get_download( $source ) : null;
			$target = $inside && ! $inside->is_bundled_download() ? $this->product_of( $source, $warnings ) : 0;

			if ( ! $target ) {
				++$missing;
				continue;
			}

			$ids[]  = $target;
			$partly = $partly || isset( $parts[1] );
		}

		if ( $partly ) {
			/* translators: %s: bundle. */
			$warnings[] = sprintf( __( '%s holds certain price options of products; in VuloCart a bundle gives what the default price gives.', 'vulocart' ), $label );
		}

		if ( $missing ) {
			/* translators: 1: bundle, 2: number of products. */
			$warnings[] = sprintf( _n( '%1$s: %2$d product in it was left out, because it is deleted or a bundle itself.', '%1$s: %2$d products in it were left out, because they are deleted or bundles themselves.', $missing, 'vulocart' ), $label, $missing );
		}

		if ( array_filter( (array) $download->get_bundle_pricing_variations(), static fn( $all ) => array_diff( (array) $all, array( 'all', '' ) ) ) ) {
			/* translators: %s: bundle. */
			$warnings[] = sprintf( __( '%s has different products for its price options; in VuloCart every buyer gets all of them.', 'vulocart' ), $label );
		}

		return array( 'bundle_items' => implode( ', ', array_unique( $ids ) ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Discount codes
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one discount code with its limits and how often it was used. A code VuloCart already has is kept as it is.
	 *
	 * @param int      $source_id EDD discount id.
	 * @param string[] $warnings  By reference.
	 * @return int VuloCart coupon id.
	 * @throws \RuntimeException When the code cannot be read or saved.
	 */
	private function migrate_discount( int $source_id, array &$warnings ): int {
		$discount = edd_get_discount( $source_id );

		if ( ! $discount ) {
			/* translators: %d: discount id. */
			throw new \RuntimeException( sprintf( esc_html__( 'Easy Digital Downloads discount #%d could not be read.', 'vulocart' ), (int) $source_id ) );
		}

		$code       = (string) $discount->get_code();
		$label      = $this->label( __( 'Discount code', 'vulocart' ), $code, $source_id );
		$repository = new \VuloCart\Coupons\CouponRepository();
		$existing   = $repository->find_by_code( $code );

		if ( $existing ) {
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s: VuloCart already has this code, so it was kept as it is.', 'vulocart' ), $label );

			return (int) $existing['id'];
		}

		$starts_later = self::is_date( $discount->get_start_date() ) && strtotime( $discount->get_start_date() . ' UTC' ) > time();
		$required     = array_filter( (array) $discount->get_product_reqs() );
		$products     = array();

		foreach ( $required as $product ) {
			// "12", or "12_1" for one price option.
			$products[] = (int) self::map_get( $this->get_id(), 'products', (int) $product );
		}

		$products   = array_values( array_unique( array_filter( $products ) ) );
		$categories = array_map( 'intval', (array) $discount->get_categories() );
		$excluding  = 'exclude' === $discount->get_term_condition();
		$slugs      = $excluding ? array() : $this->term_slugs( 'categories', $categories );
		$is_active  = 'active' === $discount->get_status() && ! $starts_later;

		// Limited to something that is gone: without the limit it would work for everything.
		if ( ( $required && ! $products ) || ( $categories && ! $excluding && ! $slugs ) ) {
			$is_active = false;
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s was turned off: the products or categories it is for are not in VuloCart.', 'vulocart' ), $label );
		}

		$min     = (float) $discount->get_min_price();
		$created = $this->rest(
			'POST',
			'/coupons',
			array(
				'code'           => $code,
				'amount_type'    => 'percent' === $discount->get_type() ? 'percentage' : 'fixed',
				'amount'         => (float) $discount->get_amount(),
				'min_subtotal'   => $min > 0 ? $min : null,
				'usage_limit'    => (int) $discount->get_max_uses() > 0 ? (int) $discount->get_max_uses() : null,
				'expires_at'     => self::is_date( $discount->get_expiration() ) ? (string) $discount->get_expiration() : null,
				'is_active'      => $is_active,
				'individual_use' => ! edd_multiple_discounts_allowed(),
				'product_ids'    => $products,
				'categories'     => $slugs,
			)
		);

		$id = (int) $created['id'];

		if ( (int) $discount->get_uses() > 0 ) {
			$repository->update( $id, array( 'times_used' => (int) $discount->get_uses() ) );
		}

		if ( $starts_later ) {
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s starts on a later date, which VuloCart coupons do not have. It is turned off; turn it on when it should start.', 'vulocart' ), $label );
		}

		if ( $products && 'global' === $discount->get_scope() ) {
			/* translators: %s: coupon. */
			$warnings[] = sprintf( __( '%s applied to the whole cart once certain products were in it; in VuloCart it applies to those products only.', 'vulocart' ), $label );
		}

		$unsupported = array_filter(
			array(
				__( 'excluded products', 'vulocart' )   => (bool) array_filter( (array) $discount->get_excluded_products() ),
				__( 'excluded categories', 'vulocart' ) => $excluding && $categories,
				__( 'once per customer', 'vulocart' )   => (bool) $discount->get_once_per_customer(),
			)
		);

		if ( $unsupported ) {
			/* translators: 1: coupon, 2: list of coupon rules, e.g. "excluded products, once per customer". */
			$warnings[] = sprintf( __( '%1$s was migrated without these rules, which VuloCart coupons do not have: %2$s.', 'vulocart' ), $label, implode( ', ', array_keys( $unsupported ) ) );
		}

		return $id;
	}

	/**
	 * Whether EDD has a date here; an empty one can be stored as zeros.
	 *
	 * @param mixed $date Date.
	 * @return bool
	 */
	private static function is_date( $date ): bool {
		return is_string( $date ) && '' !== $date && 0 !== strpos( $date, '0000' );
	}

	/*
	|--------------------------------------------------------------------------
	| Customers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Copies one customer with their addresses. A customer VuloCart already has (same email) is reused, and gets the
	 * addresses only if they have none yet.
	 *
	 * @param int $source_id EDD customer id.
	 * @return int|null VuloCart customer id, or null for a customer without an email.
	 */
	private function migrate_customer( int $source_id ): ?int {
		$source = edd_get_customer( $source_id );

		if ( ! $source || ! is_email( $source->email ) ) {
			return null;
		}

		$service  = VuloCart()->customer_service;
		$name     = trim( (string) $source->name );
		$customer = $service->find_or_create_by_email( $source->email, '' !== $name ? $name : null, null, $source->user_id ? (int) $source->user_id : null );

		if ( $service->list_addresses( (int) $customer->id ) ) {
			return (int) $customer->id;
		}

		$addresses = array();

		foreach ( edd_get_customer_addresses(
			array(
				'customer_id' => $source_id,
				'number'      => 20,
				'orderby'     => 'id',
				'order'       => 'ASC',
			)
		) as $entry ) {
			$address = self::address( $entry, $name );

			// Checkouts that ask only for a country leave entries nothing can be sent to.
			if ( ! $address || '' === $address['address_1'] ) {
				continue;
			}

			unset( $address['company'] );

			foreach ( $addresses as $known ) {
				if ( self::same_address( $known, $address ) ) {
					continue 2;
				}
			}

			$addresses[] = $address;
			$service->add_address( (int) $customer->id, $address + ( $entry->is_primary || 1 === count( $addresses ) ? array( 'is_default_billing' => 1 ) : array() ) );
		}

		return (int) $customer->id;
	}

	/**
	 * An EDD address in VuloCart's shape.
	 *
	 * @param object $source EDD order or customer address.
	 * @param string $name   The person, when the address has no name.
	 * @return array<string, string>|null Null when it is empty.
	 */
	private static function address( $source, string $name ): ?array {
		$get = static fn( string $field ): string => trim( (string) ( $source->$field ?? '' ) );

		$address = array(
			'full_name' => '' !== $get( 'name' ) ? $get( 'name' ) : $name,
			'company'   => '',
			'phone'     => '',
			'address_1' => $get( 'address' ),
			'address_2' => $get( 'address2' ),
			'city'      => $get( 'city' ),
			'state'     => $get( 'region' ),
			'postcode'  => $get( 'postal_code' ),
			'country'   => strtoupper( $get( 'country' ) ),
		);

		return '' === $address['address_1'] . $address['city'] . $address['postcode'] . $address['country'] ? null : $address;
	}

	/*
	|--------------------------------------------------------------------------
	| Orders
	|--------------------------------------------------------------------------
	*/

	/**
	 * What the buyer of a bundle got: products whose files go with the order line, whether or not VuloCart can sell
	 * bundles.
	 *
	 * @param int      $source_id EDD product id.
	 * @param int|null $price_id  Price option bought; an EDD bundle can hold different products for each.
	 * @return int[] VuloCart product ids; empty when it was not a bundle.
	 */
	private function bought_in_bundle( int $source_id, ?int $price_id ): array {
		$download = $source_id ? edd_get_download( $source_id ) : null;

		if ( ! $download || ! $download->is_bundled_download() ) {
			return array();
		}

		$ids = array();

		foreach ( $download->get_variable_priced_bundled_downloads( $price_id ) as $entry ) {
			// "12", or "12_1" for price option 1 of product 12.
			$ids[] = (int) self::map_get( $this->get_id(), 'products', (int) $entry );
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Copies one order with its lines, fees, discounts and refunds, keeping its date and amounts as EDD charged them.
	 *
	 * @param int      $source_id EDD order id.
	 * @param string[] $warnings  By reference.
	 * @return int VuloCart order id.
	 * @throws \RuntimeException When the order cannot be read.
	 */
	private function migrate_order( int $source_id, array &$warnings ): int {
		$source = edd_get_order( $source_id );

		if ( ! $source ) {
			/* translators: %d: order id. */
			throw new \RuntimeException( sprintf( esc_html__( 'Easy Digital Downloads order #%d could not be read.', 'vulocart' ), (int) $source_id ) );
		}

		$label  = $this->label( __( 'Order', 'vulocart' ), '#' . $source->get_number(), $source_id );
		$status = (string) $source->status;

		if ( ! isset( self::ORDER_STATUSES[ $status ] ) ) {
			/* translators: 1: order, 2: order status in the old plugin. */
			$warnings[] = sprintf( __( '%1$s has the status "%2$s", which VuloCart does not have; it was migrated as pending.', 'vulocart' ), $label, $status );
		}

		list( $payment_status, $fulfillment_status ) = self::ORDER_STATUSES[ $status ] ?? array( 'pending', 'pending' );

		$items    = array();
		$subtotal = 0.0;

		foreach ( $source->get_items() as $line ) {
			$quantity   = max( 1, (int) $line->quantity );
			$amount     = (float) $line->subtotal;
			$has_option = null !== $line->price_id && '' !== $line->price_id;
			$inside     = $this->bought_in_bundle( (int) $line->product_id, $has_option ? (int) $line->price_id : null );
			$subtotal  += $amount;
			$items[]    = array(
				'product_id' => (int) self::map_get( $this->get_id(), 'products', (int) $line->product_id ),
				'title'      => wp_specialchars_decode( wp_strip_all_tags( (string) $line->product_name ), ENT_QUOTES ),
				'quantity'   => $quantity,
				'unit_price' => $amount / $quantity,
				'refunded'   => 'refunded' === $line->status,
				'meta'       => array( 'edd_item_id' => (int) $line->id ) + ( $has_option ? array( 'price_id' => self::price_id( $line->price_id ) ) : array() ) + ( $inside ? array( 'delivers' => $inside ) : array() ),
			);
		}

		foreach ( array(
			'fee'    => $source->get_fees(),
			'credit' => $source->get_credits(),
		) as $type => $adjustments ) {
			foreach ( $adjustments as $adjustment ) {
				$amount    = 'credit' === $type ? -abs( (float) $adjustment->subtotal ) : (float) $adjustment->subtotal;
				$subtotal += $amount;
				$items[]   = array(
					'product_id' => 0,
					'title'      => '' !== (string) $adjustment->description ? wp_specialchars_decode( (string) $adjustment->description, ENT_QUOTES ) : __( 'Fee', 'vulocart' ),
					'quantity'   => 1,
					'unit_price' => $amount,
					'meta'       => array( 'fee' => true ),
				);
			}
		}

		$coupons = array();

		foreach ( $source->get_discounts() as $discount ) {
			$coupons[] = array(
				'code'     => strtoupper( (string) $discount->description ),
				'discount' => abs( (float) $discount->subtotal ),
			);
		}

		$refunded = array_sum( array_map( static fn( $refund ) => abs( (float) $refund->total ), (array) edd_get_order_refunds( $source_id ) ) );
		$customer = $source->customer_id ? edd_get_customer( (int) $source->customer_id ) : null;
		$address  = $source->get_address();
		$name     = '' !== trim( (string) ( $address->name ?? '' ) ) ? trim( (string) $address->name ) : trim( (string) ( $customer->name ?? '' ) );
		$gateway  = (string) $source->gateway;

		return (int) $this->write_order(
			array(
				'label'              => $label,
				'source_id'          => $source_id,
				'number'             => $source->get_number(),
				'email'              => (string) $source->email,
				'name'               => $name,
				'user_id'            => (int) $source->user_id,
				'payment_status'     => $payment_status,
				'fulfillment_status' => $fulfillment_status,
				'currency'           => strtoupper( (string) $source->currency ),
				// How much of the order's currency one unit of the store's was, as in VuloCart; 1 says nothing.
				'exchange_rate'      => 1.0 !== (float) $source->rate ? (float) $source->rate : 0.0,
				'subtotal'           => $subtotal,
				'tax'                => (float) $source->tax,
				'total'              => (float) $source->total,
				'refunded'           => 'refunded' === $status && ! $refunded ? (float) $source->total : $refunded,
				'payment_method'     => self::PAYMENT_METHODS[ $gateway ] ?? sanitize_key( $gateway ),
				'transaction_id'     => wp_specialchars_decode( (string) $source->get_transaction_id(), ENT_QUOTES ),
				'billing'            => $address ? self::address( $address, $name ) : null,
				'meta'               => $coupons ? array( 'coupons' => $coupons ) : array(),
				'created'            => self::is_date( $source->date_created ) ? (string) $source->date_created : '',
				'modified'           => self::is_date( $source->date_modified ) ? (string) $source->date_modified : '',
				'no_downloads'       => in_array( $status, self::NO_DOWNLOADS, true ),
			),
			$items,
			$warnings
		)->id;
	}
}
