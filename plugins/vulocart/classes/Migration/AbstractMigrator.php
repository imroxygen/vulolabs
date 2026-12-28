<?php
/**
 * AbstractMigrator class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

use VuloCart\Currency;
use VuloCart\Infrastructure\Database\Schema;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * What every store migrator does the same way: remember which source record became which VuloCart record, skip what
 * was migrated before, report each record's problem without stopping the batch, and write terms and orders into
 * VuloCart. A subclass supplies only what differs: reading the source plugin.
 *
 * The mapping lives in its own table (`{prefix}vulocart_migration_map`), not an option as in VuloForm, because a store
 * can have tens of thousands of orders. A record the migrator leaves out on purpose (a product type VuloCart has no
 * equivalent for) is recorded with target 0, so it counts as handled and is not offered again.
 *
 * @class       AbstractMigrator
 * @version     1.0.0
 * @author      VuloLabs
 */
abstract class AbstractMigrator implements MigratorInterface {

	/**
	 * Schema version of the mapping table.
	 */
	const MAP_VERSION = '1.0.0';

	/**
	 * Option holding the mapping table's installed schema version.
	 */
	const MAP_VERSION_OPTION = 'vulocart_migration_map_version';

	/**
	 * Records one batch reads, unless a step says otherwise.
	 */
	const BATCH_SIZE = 25;

	/**
	 * Whether a migrator is calling one of VuloCart's routes right now.
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * Whether a migrator is calling one of VuloCart's routes right now. The products route then accepts a type that
	 * needs VuloCart Pro as a draft: it cannot be sold without Pro (`ProductTypes::is_type_sellable()`), and is there
	 * when Pro is.
	 *
	 * @return bool
	 */
	public static function is_writing(): bool {
		return self::$writing;
	}

	/**
	 * VuloCart slug of each migrated term, by VuloCart term id, for this request.
	 *
	 * @var array<int, string>
	 */
	private array $term_slugs = array();

	/**
	 * Source ids of one batch of one step.
	 *
	 * @param string $step     One of `steps()`'s keys.
	 * @param int    $page     Batch number, from 1.
	 * @param int    $per_page Batch size.
	 * @return array<int, int|string>
	 */
	abstract protected function source_ids( string $step, int $page, int $per_page ): array;

	/**
	 * Writes one source record into VuloCart.
	 *
	 * @param string     $step      One of `steps()`'s keys.
	 * @param int|string $source_id The source plugin's own id.
	 * @param string[]   $warnings  What could not be carried over exactly, by reference.
	 * @return int|null The new VuloCart id; null when the record is left out on purpose (say why in `$warnings`).
	 * @throws \RuntimeException When the record could not be written; the message is reported.
	 */
	abstract protected function migrate_record( string $step, $source_id, array &$warnings ): ?int;

	/**
	 * Records one batch of a step reads.
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @return int
	 */
	protected function batch_size( string $step ): int {
		unset( $step );

		return self::BATCH_SIZE;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @param int    $page Batch number, from 1.
	 * @return array{migrated: int, skipped: int, warnings: string[], errors: string[], done: bool, next_page: int|null}
	 */
	public function migrate_batch( string $step, int $page ): array {
		$result = array(
			'migrated'  => 0,
			'skipped'   => 0,
			'warnings'  => array(),
			'errors'    => array(),
			'done'      => true,
			'next_page' => null,
		);

		if ( ! $this->is_active() ) {
			/* translators: %s: source plugin name. */
			$result['errors'][] = sprintf( __( '%s is not active, so there is nothing to migrate.', 'vulocart' ), $this->get_label() );

			return $result;
		}

		if ( ! isset( $this->steps()[ $step ] ) ) {
			$result['errors'][] = __( 'Unknown migration step.', 'vulocart' );

			return $result;
		}

		// A big batch writes many rows; give it the time a slow host needs.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- some hosts refuse it with a warning.
		}

		$page     = max( 1, $page );
		$per_page = $this->batch_size( $step );
		$ids      = $this->source_ids( $step, $page, $per_page );

		foreach ( $ids as $source_id ) {
			if ( null !== self::map_get( $this->get_id(), $step, $source_id ) ) {
				++$result['skipped'];
				continue;
			}

			try {
				$target_id = $this->migrate_record( $step, $source_id, $result['warnings'] );

				self::map_record( $this->get_id(), $step, $source_id, (int) $target_id );

				if ( null === $target_id ) {
					++$result['skipped'];
				} else {
					++$result['migrated'];
				}
			} catch ( \Throwable $e ) {
				$result['errors'][] = $e->getMessage();
			}
		}

		if ( count( $ids ) >= $per_page ) {
			$result['done']      = false;
			$result['next_page'] = $page + 1;
		}

		return $result;
	}

	/**
	 * Every step with how many records the source has and how many are already handled: the migration screen's list.
	 *
	 * @return array<int, array{id: string, label: string, total: int, migrated: int}>
	 */
	public function summary(): array {
		$steps = array();

		foreach ( $this->steps() as $id => $label ) {
			$steps[] = array(
				'id'       => $id,
				'label'    => $label,
				'total'    => $this->is_active() ? $this->count( $id ) : 0,
				'migrated' => self::map_count( $this->get_id(), $id ),
			);
		}

		return $steps;
	}

	/**
	 * The steps that copy WordPress terms, for a source that keeps its categories as such.
	 *
	 * @return array<string, array{0: string, 1: string}> Step id => [the source's taxonomy, VuloCart's taxonomy].
	 */
	protected function term_steps(): array {
		return array();
	}

	/**
	 * Copies one category, tag or brand; a category's parent is copied first. A VuloCart term with the same slug is
	 * reused, so a store that already set up its categories does not get them twice.
	 *
	 * @param string $step      One of `term_steps()`'s keys.
	 * @param int    $source_id The source plugin's term id.
	 * @return int VuloCart term id.
	 * @throws \RuntimeException When the term cannot be read.
	 */
	protected function migrate_term( string $step, int $source_id ): int {
		list( $source_taxonomy, $taxonomy ) = $this->term_steps()[ $step ];

		$term = get_term( $source_id, $source_taxonomy );

		if ( ! $term instanceof \WP_Term ) {
			/* translators: 1: source plugin, e.g. WooCommerce, 2: term id. */
			throw new \RuntimeException( sprintf( esc_html__( '%1$s term #%2$d could not be read.', 'vulocart' ), esc_html( $this->get_label() ), (int) $source_id ) );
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
	 * VuloCart slugs of the source terms given, for those already migrated.
	 *
	 * @param string $step One of `term_steps()`'s keys.
	 * @param int[]  $ids  The source plugin's term ids.
	 * @return string[]
	 */
	protected function term_slugs( string $step, array $ids ): array {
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

	/**
	 * Settings that differ between the two plugins and change what migrated prices mean.
	 *
	 * @param string    $currency           The source's currency.
	 * @param bool|null $prices_include_tax Whether its prices include tax; null when it charges none.
	 * @return string[]
	 */
	protected function price_notices( string $currency, ?bool $prices_include_tax ): array {
		$notices  = array();
		$currency = strtoupper( $currency );

		if ( '' !== $currency && Currency::code() !== $currency ) {
			$notices[] = sprintf(
				/* translators: 1: source plugin, e.g. WooCommerce, 2: its currency, 3: VuloCart's currency. */
				__( '%1$s sells in %2$s and VuloCart in %3$s. Products are migrated with their %2$s prices, so set VuloCart\'s currency to %2$s in Settings first.', 'vulocart' ),
				$this->get_label(),
				$currency,
				Currency::code()
			);
		}

		$tax_service = VuloCart()->modules->is_active( 'taxes' ) ? VuloCart()->tax_service : null;

		if ( null !== $prices_include_tax && $tax_service && $prices_include_tax !== $tax_service->prices_include_tax() ) {
			$notices[] = sprintf(
				$prices_include_tax
					/* translators: %s: source plugin, e.g. WooCommerce. */
					? __( '%s prices include tax, but VuloCart adds tax on top of prices. Turn on "Prices include tax" in VuloCart\'s tax settings first, or tax will be charged twice.', 'vulocart' )
					/* translators: %s: source plugin, e.g. WooCommerce. */
					: __( '%s adds tax on top of prices, but VuloCart prices include tax. Turn off "Prices include tax" in VuloCart\'s tax settings first.', 'vulocart' ),
				$this->get_label()
			);
		}

		return $notices;
	}

	/**
	 * Writes an order as it was in the source: without the events a checkout fires, so it sends no email and runs no
	 * automation. Links it to its customer, and gives a paid order's buyer their download links.
	 *
	 * @param array<string, mixed>             $data     `label` (for warnings), `source_id`, `number`, `email`, `name`, `phone`, `user_id`,
	 *                                                   `payment_status`, `fulfillment_status`, `currency`, `exchange_rate`, `subtotal`,
	 *                                                   `shipping_method`, `shipping_cost`, `tax`, `total`, `refunded`, `payment_method`,
	 *                                                   `transaction_id`, `billing`, `shipping`, `meta`, `created` and `modified` (GMT), and
	 *                                                   `no_downloads` when the buyer must not get their files.
	 * @param array<int, array<string, mixed>> $items    Lines: `product_id` (0 when not in VuloCart), `title`, `quantity`, `unit_price`, `meta`,
	 *                                                   and `refunded` for a line whose files the buyer lost.
	 * @param string[]                         $warnings By reference.
	 * @return \VuloCart\Order\Domain\Order
	 */
	protected function write_order( array $data, array $items, array &$warnings ) {
		global $wpdb;

		$data += array(
			'email'           => '',
			'name'            => '',
			'phone'           => '',
			'user_id'         => 0,
			'exchange_rate'   => 0.0,
			'shipping_method' => '',
			'shipping_cost'   => 0.0,
			'tax'             => 0.0,
			'refunded'        => 0.0,
			'payment_method'  => '',
			'transaction_id'  => '',
			'billing'         => null,
			'shipping'        => null,
			'meta'            => array(),
			'created'         => '',
			'modified'        => '',
			'no_downloads'    => false,
		);

		$source = $this->get_id();
		$paid   = in_array( $data['payment_status'], array( 'paid', 'refunded' ), true );
		$total  = (float) $data['total'];

		$order = new \VuloCart\Order\Domain\Order(
			null,
			null,
			wp_generate_uuid4(),
			$source . '-' . $data['source_id'],
			(string) $data['email'],
			'' !== $data['name'] ? $data['name'] : null,
			$data['payment_status'],
			$data['fulfillment_status'],
			$data['currency'],
			Currency::round( (float) $data['subtotal'], $data['currency'] ),
			$total,
			null,
			array(),
			array(
				'migrated_from'           => $source,
				$source . '_order_id'     => $data['source_id'],
				$source . '_order_number' => (string) $data['number'],
			) + $data['meta'],
			null,
			null,
			'' !== $data['phone'] ? $data['phone'] : null,
			$data['user_id'] ? (int) $data['user_id'] : null,
			$data['billing'],
			$data['shipping'],
			'' !== $data['shipping_method'] ? $data['shipping_method'] : null,
			(float) $data['shipping_cost'],
			(float) $data['tax'],
			'' !== $data['payment_method'] ? $data['payment_method'] : null,
			'' !== $data['transaction_id'] ? $data['transaction_id'] : null,
			$paid ? $total : null,
			$paid ? $total : null
		);

		// The source's own rate of that day; else today's, which is nearer than counting another currency one to one.
		$rate                 = (float) $data['exchange_rate'] > 0 ? (float) $data['exchange_rate'] : Currency::rate( $data['currency'] );
		$order->exchange_rate = $rate > 0 ? $rate : 1.0;

		$repository = VuloCart()->service_container->make( \VuloCart\Order\Domain\OrderRepositoryInterface::class );
		$order      = $repository->insert( $order );

		$refunded = array();

		foreach ( $items as $item ) {
			$line = $repository->insert_item( new \VuloCart\Order\Domain\OrderItem( null, $order->id, (int) $item['product_id'], $item['title'], $item['quantity'], $item['unit_price'], $data['currency'], $item['meta'] ) );

			if ( ! empty( $item['refunded'] ) ) {
				$refunded[] = (int) $line->id;
			}
		}

		// insert() leaves out the date and the refunds; set them as the source has them.
		$changes = array( 'refunded_amount' => (float) $data['refunded'] > 0 ? (float) $data['refunded'] : null );

		if ( '' !== $data['created'] ) {
			$changes['created_at'] = $data['created'];
			$changes['updated_at'] = '' !== $data['modified'] ? $data['modified'] : $data['created'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->prefix . Utill::TABLES['orders'], $changes, array( 'id' => (int) $order->id ) );

		$order = $repository->find( (int) $order->id );

		if ( '' !== $data['email'] && VuloCart()->modules->is_active( 'customer' ) ) {
			VuloCart()->customer_service->record_order( $order );
		}

		// Not for a refunded order: a refund takes the links away.
		if ( 'paid' === $data['payment_status'] && ! $data['no_downloads'] && VuloCart()->modules->is_active( 'downloads' ) ) {
			VuloCart()->download_service->grant_order( $order );
			VuloCart()->download_service->revoke_lines( $refunded );
		}

		if ( '' === $data['email'] ) {
			/* translators: %s: order. */
			$warnings[] = sprintf( __( '%s has no email address, so it is not linked to a customer.', 'vulocart' ), $data['label'] );
		}

		foreach ( $items as $item ) {
			if ( ! $item['product_id'] && empty( $item['meta']['fee'] ) ) {
				/* translators: 1: order, 2: line title. */
				$warnings[] = sprintf( __( '%1$s: "%2$s" is not a VuloCart product (it was deleted or left out), so the line keeps only its title and price.', 'vulocart' ), $data['label'], $item['title'] );
			}
		}

		return $order;
	}

	/**
	 * Calls one of VuloCart's own REST routes as the current user.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route after the namespace, e.g. '/products'.
	 * @param array<string, mixed> $body   Body parameters.
	 * @return array<string, mixed> Response data.
	 * @throws \RuntimeException With the route's error message when it refuses.
	 */
	protected function rest( string $method, string $route, array $body = array() ): array {
		$request = new \WP_REST_Request( $method, '/' . VuloCart()->rest_namespace . $route );

		if ( $body ) {
			$request->set_body_params( $body );
		}

		self::$writing = true;

		try {
			$response = rest_do_request( $request );
		} finally {
			self::$writing = false;
		}

		if ( $response->is_error() ) {
			throw new \RuntimeException( esc_html( wp_specialchars_decode( $response->as_error()->get_error_message(), ENT_QUOTES ) ) );
		}

		$data = $response->get_data();

		return is_array( $data ) ? $data : array();
	}

	/**
	 * "Product "Hoodie" (WooCommerce #12)": how a warning names a record.
	 *
	 * @param string     $kind Translated record kind, e.g. "Product".
	 * @param string     $name Its name.
	 * @param int|string $id   The source plugin's own id.
	 * @return string
	 */
	protected function label( string $kind, string $name, $id ): string {
		/* translators: 1: record kind, e.g. "Product", 2: its name, 3: the plugin it comes from, 4: its id there. */
		return sprintf( __( '%1$s "%2$s" (%3$s #%4$s)', 'vulocart' ), $kind, wp_specialchars_decode( $name, ENT_QUOTES ), $this->get_label(), $id );
	}

	/**
	 * Whether a VuloCart product or variant already uses a SKU.
	 *
	 * @param string $sku SKU.
	 * @return bool
	 */
	protected function sku_taken( string $sku ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE sku = %s', $wpdb->prefix . \VuloCart\Utill::TABLES['products'], $sku ) );
	}

	/**
	 * A media library image as VuloCart stores it.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return array{id: int, url: string}|null
	 */
	protected static function media( int $attachment_id ): ?array {
		$url = $attachment_id ? wp_get_attachment_url( $attachment_id ) : false;

		return $url ? array(
			'id'  => $attachment_id,
			'url' => $url,
		) : null;
	}

	/**
	 * Whether two addresses are the same place for the same person.
	 *
	 * @param array<string, string> $first  Address.
	 * @param array<string, string> $second Address.
	 * @return bool
	 */
	protected static function same_address( array $first, array $second ): bool {
		foreach ( array( 'full_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $field ) {
			if ( strtolower( $first[ $field ] ) !== strtolower( $second[ $field ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * HTML descriptions as the plain text VuloCart keeps, with paragraphs, line breaks and list items
	 * kept as lines. Shortcodes are removed.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	protected static function text( string $html ): string {
		$html = strip_shortcodes( $html );
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#<li[^>]*>#i', '- ', $html );
		$html = preg_replace( '#</(p|div|li|h[1-6]|ul|ol|blockquote)>#i', "\n\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( (string) $text );
	}

	/**
	 * The VuloCart id a source record became.
	 *
	 * @param string     $source    Migrator id, e.g. 'woocommerce'.
	 * @param string     $entity    Step id, e.g. 'products'.
	 * @param int|string $source_id The source plugin's own id.
	 * @return int|null Null when not migrated yet; 0 when it was left out on purpose.
	 */
	public static function map_get( string $source, string $entity, $source_id ): ?int {
		global $wpdb;

		self::install_map();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$target = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT target_id FROM %i WHERE source = %s AND entity = %s AND source_id = %s',
				self::map_table(),
				$source,
				$entity,
				(string) $source_id
			)
		);

		return null === $target ? null : (int) $target;
	}

	/**
	 * Remembers which VuloCart record a source record became.
	 *
	 * @param string     $source    Migrator id.
	 * @param string     $entity    Step id.
	 * @param int|string $source_id The source plugin's own id.
	 * @param int        $target_id The VuloCart id, or 0 when the record was left out on purpose.
	 * @return void
	 */
	protected static function map_record( string $source, string $entity, $source_id, int $target_id ): void {
		global $wpdb;

		self::install_map();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, written once per record.
		$wpdb->replace(
			self::map_table(),
			array(
				'source'     => $source,
				'entity'     => $entity,
				'source_id'  => (string) $source_id,
				'target_id'  => $target_id,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * How many records of one step are handled.
	 *
	 * @param string $source Migrator id.
	 * @param string $entity Step id.
	 * @return int
	 */
	protected static function map_count( string $source, string $entity ): int {
		global $wpdb;

		self::install_map();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s AND entity = %s', self::map_table(), $source, $entity ) );
	}

	/**
	 * The mapping table's name.
	 *
	 * @return string
	 */
	public static function map_table(): string {
		global $wpdb;

		return $wpdb->prefix . Utill::TABLES['migration_map'];
	}

	/**
	 * Creates or upgrades the mapping table, once per schema version. Only a store that migrates gets it.
	 *
	 * @return void
	 */
	public static function install_map(): void {
		static $checked = false;

		if ( $checked ) {
			return;
		}

		$checked = true;

		if ( ! Schema::is_behind( self::MAP_VERSION_OPTION, self::MAP_VERSION ) ) {
			return;
		}

		global $wpdb;

		$table   = self::map_table();
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(32) NOT NULL,
			entity varchar(32) NOT NULL,
			source_id varchar(64) NOT NULL,
			target_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_record (source,entity,source_id),
			KEY target (source,entity,target_id)
			) {$collate};"
		);

		update_option( self::MAP_VERSION_OPTION, self::MAP_VERSION );
	}

	/**
	 * VuloCart Pro modules a product needs before it can be bought.
	 *
	 * @param bool                             $bundle Whether it is a bundle.
	 * @param array<int, array<string, mixed>> $prices Its prices.
	 * @return string[] Names of those that are off.
	 */
	protected function missing_modules( bool $bundle, array $prices ): array {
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
	 * The default price of a list.
	 *
	 * @param array<int, array<string, mixed>> $prices Prices.
	 * @return array<string, mixed>
	 */
	protected static function default_of( array $prices ): array {
		foreach ( $prices as $price ) {
			if ( $price['is_default'] ) {
				return $price;
			}
		}

		return $prices[0];
	}
}
