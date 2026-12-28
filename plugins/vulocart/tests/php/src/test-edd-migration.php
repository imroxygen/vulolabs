<?php
/**
 * Moving an Easy Digital Downloads store into VuloCart (classes/Migration/EddMigrator.php).
 *
 * Needs EDD: run with VULOCART_TESTS_EDD set to its main file (see tests/php/bootstrap.php and
 * docs/developer/TESTING.md). Skipped otherwise.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Migration\EddMigrator;
use VuloCart\Migration\MigrationManager;

/**
 * A small EDD store, migrated.
 */
class Test_Edd_Migration extends TestCase {

	/**
	 * EDD ids of the store `store()` builds.
	 *
	 * @var array<string, int>
	 */
	private array $edd = array();

	/**
	 * Skips without EDD; signs in as an administrator, as the migration screen needs.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'edd_get_orders' ) ) {
			$this->markTestSkipped( 'Easy Digital Downloads is not loaded; set VULOCART_TESTS_EDD to run these tests.' );
		}

		edd_update_option( 'currency', 'USD' );
		edd_update_option( 'enable_sequential', '1' );
		$this->as_admin();
	}

	/**
	 * A product in EDD.
	 *
	 * @param string               $title Title.
	 * @param array<string, mixed> $meta  Post meta.
	 * @param array<string, mixed> $post  Other post fields.
	 * @return int
	 */
	private function download( string $title, array $meta, array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'   => 'download',
				'post_title'  => $title,
				'post_status' => 'publish',
				'meta_input'  => $meta,
			)
		);
	}

	/**
	 * An order in EDD.
	 *
	 * @param array<string, mixed>             $order Order fields.
	 * @param array<int, array<string, mixed>> $items Lines.
	 * @return int
	 */
	private function order( array $order, array $items ): int {
		$id = edd_add_order(
			$order + array(
				'status'       => 'complete',
				'type'         => 'sale',
				'mode'         => 'live',
				'currency'     => 'USD',
				'gateway'      => 'stripe',
				'email'        => 'grace@example.com',
				'payment_key'  => wp_generate_password( 12, false ),
				'date_created' => '2025-03-05 10:00:00',
			)
		);

		foreach ( $items as $item ) {
			edd_add_order_item(
				$item + array(
					'order_id' => $id,
					'quantity' => 1,
					'status'   => 'complete',
					'amount'   => $item['subtotal'],
					'total'    => $item['subtotal'],
				)
			);
		}

		return $id;
	}

	/**
	 * Builds the store: a category inside another, a tag, products with one file, several files, price options, a
	 * bundle made before what is in it, a subscription; discount codes, a customer and orders.
	 *
	 * @return void
	 */
	private function store(): void {
		$plugins = wp_insert_term( 'Plugins', 'download_category' );
		$seo     = wp_insert_term( 'SEO', 'download_category', array( 'parent' => $plugins['term_id'] ) );
		$gifts   = wp_insert_term( 'New', 'download_tag' );
		$uploads = wp_upload_dir( null, false );

		$bundle = $this->download(
			'Everything',
			array(
				'edd_price'         => '50.00',
				'_edd_product_type' => 'bundle',
			)
		);

		$guide = $this->download(
			'Ada\'s guide',
			array(
				'edd_price'                   => '19.50',
				'edd_sku'                     => 'GUIDE-1',
				'_edd_download_limit'         => 5,
				'_edd_download_tax_exclusive' => 1,
				'edd_download_files'          => array(
					array(
						'name' => 'Guide',
						'file' => $uploads['baseurl'] . '/edd/2025/03/guide.pdf',
					),
					array(
						'name'      => 'Work | book',
						'file'      => $uploads['basedir'] . '/edd/work book.pdf',
						'condition' => 'all',
					),
					array(
						'name' => 'In a bucket',
						'file' => 'my-bucket/guide.zip',
					),
				),
			),
			array(
				'post_name'    => 'adas-guide',
				'post_excerpt' => 'Short',
				'post_content' => '<p>Line one</p><p>Line <strong>two</strong> &amp; more</p>',
			)
		);
		wp_set_object_terms( $guide, array( (int) $seo['term_id'] ), 'download_category' );
		wp_set_object_terms( $guide, array( (int) $gifts['term_id'] ), 'download_tag' );

		$theme = $this->download(
			'Theme',
			array(
				'_variable_pricing'     => 1,
				'_edd_default_price_id' => 2,
				'edd_variable_prices'   => array(
					1 => array(
						'name'   => 'One site',
						'amount' => '40.00',
					),
					2 => array(
						'name'   => 'Agency',
						'amount' => '90.00',
					),
				),
				'edd_download_files'    => array(
					1 => array(
						'name'      => 'Theme',
						'file'      => 'https://example.com/theme.zip',
						'condition' => 'all',
					),
					2 => array(
						'name'      => 'Sources',
						'file'      => 'https://example.com/sources.zip',
						'condition' => '2',
					),
				),
			)
		);

		$club = $this->download(
			'Club',
			array(
				'edd_price'          => '9.00',
				'edd_recurring'      => 'yes',
				'edd_period'         => 'quarter',
				'edd_times'          => 0,
				'edd_signup_fee'     => 5,
				'edd_trial_period'   => array(
					'quantity' => 2,
					'unit'     => 'week',
				),
				'edd_download_files' => array( array( 'file' => 'https://example.com/club.zip' ) ),
			)
		);

		update_post_meta( $bundle, '_edd_bundled_products', array( 1 => (string) $guide, 2 => $theme . '_1' ) );

		$save10 = edd_add_discount(
			array(
				'name'              => 'Save',
				'code'              => 'save10',
				'status'            => 'active',
				'type'              => 'discount',
				'amount'            => 10,
				'amount_type'       => 'percent',
				'use_count'         => 4,
				'max_uses'          => 100,
				'end_date'          => '2030-01-31 22:59:59',
				'min_charge_amount' => 15,
				'once_per_customer' => 1,
				'scope'             => 'not_global',
				'product_reqs'      => array( $guide ),
			)
		);
		$later  = edd_add_discount(
			array(
				'name'         => 'Later',
				'code'         => 'LATER',
				'status'       => 'active',
				'type'         => 'discount',
				'amount'       => 5,
				'amount_type'  => 'flat',
				'start_date'   => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
				'scope'        => 'global',
				'product_reqs' => array(),
			)
		);
		$gone   = edd_add_discount(
			array(
				'name'         => 'Gone',
				'code'         => 'GONE',
				'status'       => 'active',
				'type'         => 'discount',
				'amount'       => 5,
				'amount_type'  => 'flat',
				'scope'        => 'not_global',
				'product_reqs' => array( 999999 ),
			)
		);

		$user     = self::factory()->user->create( array( 'user_email' => 'grace@example.com' ) );
		$customer = edd_add_customer(
			array(
				'email'   => 'grace@example.com',
				'name'    => 'Grace Hopper',
				'user_id' => $user,
			)
		);

		foreach ( array( '1 Main St', '' ) as $street ) {
			edd_add_customer_address(
				array(
					'customer_id' => $customer,
					'type'        => 'billing',
					'name'        => 'Grace Hopper',
					'address'     => $street,
					'city'        => 'Austin',
					'region'      => 'TX',
					'postal_code' => '78701',
					'country'     => 'US',
				)
			);
		}

		$who  = array(
			'customer_id' => $customer,
			'user_id'     => $user,
		);
		$sale = $this->order(
			$who + array(
				'order_number' => 'EDD-7',
				'subtotal'     => 109.5,
				'discount'     => 9,
				'tax'          => 8.04,
				'total'        => 110.54,
				'gateway'      => 'paypal_commerce',
			),
			array(
				array(
					'product_id'   => $guide,
					'product_name' => 'Ada\'s guide',
					'subtotal'     => 19.5,
				),
				array(
					'product_id'   => $theme,
					'product_name' => 'Theme — Agency',
					'price_id'     => 2,
					'subtotal'     => 90,
				),
			)
		);
		edd_add_order_adjustment(
			array(
				'object_id'   => $sale,
				'object_type' => 'order',
				'type'        => 'discount',
				'description' => 'save10',
				'subtotal'    => 9,
				'total'       => 9,
			)
		);
		edd_add_order_adjustment(
			array(
				'object_id'   => $sale,
				'object_type' => 'order',
				'type'        => 'fee',
				'description' => 'Handling',
				'subtotal'    => 2,
				'total'       => 2,
			)
		);
		edd_add_order_address(
			array(
				'order_id'    => $sale,
				'name'        => 'Grace Hopper',
				'country'     => 'US',
				'postal_code' => '78701',
			)
		);
		edd_add_order_transaction(
			array(
				'object_id'      => $sale,
				'object_type'    => 'order',
				'transaction_id' => 'PAY-123',
				'gateway'        => 'paypal_commerce',
				'status'         => 'complete',
				'total'          => 110.54,
			)
		);

		$euros = $this->order(
			$who + array(
				'currency' => 'EUR',
				'rate'     => 0.8,
				'subtotal' => 16,
				'total'    => 16,
			),
			array(
				array(
					'product_id'   => 999999,
					'product_name' => 'Old thing',
					'subtotal'     => 16,
				),
			)
		);
		$two   = $this->order(
			$who + array(
				'subtotal' => 109.5,
				'total'    => 109.5,
			),
			array(
				array(
					'product_id'   => $guide,
					'product_name' => 'Ada\'s guide',
					'subtotal'     => 19.5,
				),
				array(
					'product_id'   => $theme,
					'product_name' => 'Theme',
					'price_id'     => 1,
					'subtotal'     => 90,
				),
			)
		);
		$parts = edd_get_order( $two )->get_items();
		$back  = edd_refund_order(
			$two,
			array(
				array(
					'order_item_id' => $parts[0]->id,
					'quantity'      => 1,
					'subtotal'      => $parts[0]->subtotal,
					'tax'           => 0,
					'total'         => $parts[0]->total,
				),
			),
			array()
		);
		$this->assertIsInt( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );

		$line    = array(
			array(
				'product_id'   => $guide,
				'product_name' => 'Ada\'s guide',
				'subtotal'     => 19.5,
			),
		);
		$amounts = $who + array(
			'subtotal' => 19.5,
			'total'    => 19.5,
		);
		$revoked = $this->order( array( 'status' => 'revoked' ) + $amounts, $line );
		$refunded = $this->order( array( 'status' => 'refunded' ) + $amounts, $line );
		$this->order( array( 'status' => 'abandoned' ) + $amounts, $line );
		$this->order( array( 'mode' => 'test' ) + $amounts, $line );

		$this->edd = compact( 'bundle', 'guide', 'theme', 'club', 'save10', 'later', 'gone', 'customer', 'sale', 'euros', 'two', 'revoked', 'refunded' ) + array( 'seo' => (int) $seo['term_id'] );
	}

	/**
	 * Runs every step to the end, as the migration screen does.
	 *
	 * @return array{migrated: int, skipped: int, warnings: string[], errors: string[]}
	 */
	private function migrate(): array {
		$total = array(
			'migrated' => 0,
			'skipped'  => 0,
			'warnings' => array(),
			'errors'   => array(),
		);

		foreach ( array_keys( ( new EddMigrator() )->steps() ) as $step ) {
			$page = 1;

			while ( $page ) {
				$batch = ( new EddMigrator() )->migrate_batch( $step, $page );

				$total['migrated'] += $batch['migrated'];
				$total['skipped']  += $batch['skipped'];
				$total['warnings']  = array_merge( $total['warnings'], $batch['warnings'] );
				$total['errors']    = array_merge( $total['errors'], $batch['errors'] );
				$page               = $batch['done'] ? 0 : (int) $batch['next_page'];
			}
		}

		$this->assertSame( array(), $total['errors'] );

		return $total;
	}

	/**
	 * The VuloCart id an EDD record became.
	 *
	 * @param string $entity Step id.
	 * @param string $name   Name in `$this->edd`.
	 * @return int|null
	 */
	private function target( string $entity, string $name ): ?int {
		return EddMigrator::map_get( 'edd', $entity, $this->edd[ $name ] );
	}

	/**
	 * The VuloCart product an EDD one became.
	 *
	 * @param string $name Name in `$this->edd`.
	 * @return \VuloCart\Domain\Product\Product
	 */
	private function product_of( string $name ) {
		return VuloCart()->product_service->get_product( $this->target( 'products', $name ) );
	}

	/**
	 * The VuloCart order an EDD one became.
	 *
	 * @param string $name Name in `$this->edd`.
	 * @return \VuloCart\Order\Domain\Order
	 */
	private function order_of( string $name ) {
		return VuloCart()->service_container->make( \VuloCart\Order\Domain\OrderRepositoryInterface::class )->find( $this->target( 'orders', $name ) );
	}

	/**
	 * Whether a warning says something about a record.
	 *
	 * @param string $pattern Regular expression.
	 * @param array  $result  What migrate() answered.
	 * @return void
	 */
	private function assertWarns( string $pattern, array $result ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit's way of naming assertions.
		$this->assertNotEmpty( preg_grep( $pattern, $result['warnings'] ), $pattern . "\n" . implode( "\n", $result['warnings'] ) );
	}

	/**
	 * A product with its text, terms, files and limit.
	 */
	public function test_product() {
		$this->store();
		$result = $this->migrate();
		$guide  = $this->product_of( 'guide' );
		$base   = wp_upload_dir( null, false )['baseurl'];

		$this->assertSame( array( 'digital', 'published', 'adas-guide', 'GUIDE-1' ), array( $guide->type, $guide->status, $guide->slug, $guide->sku ) );
		$this->assertSame( 'Ada\'s guide', $guide->title );
		$this->assertSame( 19.5, $guide->current_price() );
		$this->assertSame( 'download', $guide->meta['subtype'] );
		$this->assertSame( "Line one\n\nLine two & more", $guide->meta['full_description'] );
		$this->assertSame( array( 'seo' ), $guide->meta['categories'] );
		$this->assertSame( array( 'new' ), $guide->meta['tags'] );
		$this->assertSame( 'none', $guide->meta['tax_status'] );
		$this->assertSame( 5, $guide->meta['type_details']['download_limit'] );
		$this->assertSame( $base . '/edd/2025/03/guide.pdf', $guide->meta['type_details']['download_url'] );
		$this->assertSame( 'edd-1 | Work book |  | ' . $base . '/edd/work%20book.pdf', $guide->meta['type_details']['download_files'] );
		$this->assertWarns( '/guide.*In a bucket.*cannot|guide.*In a bucket.*not in a place/', $result );
		$this->assertWarns( '/guide.*has 2 files/', $result );

		$seo = VuloCart()->term_service->get_term( $this->target( 'categories', 'seo' ) );
		$this->assertSame( 'plugins', VuloCart()->term_service->get_term( $seo->parent_id )->slug );
	}

	/**
	 * Price options keep their names, amounts, default and files.
	 */
	public function test_price_options() {
		$this->store();
		$this->migrate();
		$theme  = $this->product_of( 'theme' );
		$prices = $theme->prices();

		$this->assertSame( array( 'edd_1', 'edd_2' ), array_column( $prices, 'id' ) );
		$this->assertSame( array( 'One site', 'Agency' ), array_column( $prices, 'label' ) );
		$this->assertSame( array( 40.0, 90.0 ), array_map( 'floatval', array_column( $prices, 'amount' ) ) );
		$this->assertSame( 90.0, $theme->current_price() );
		$this->assertSame( 'published', $theme->status );
		$this->assertSame( 'https://example.com/theme.zip', $theme->meta['type_details']['download_url'] );
		$this->assertSame( 'edd-2 | Sources | edd_2 | https://example.com/sources.zip', $theme->meta['type_details']['download_files'] );
	}

	/**
	 * What Free cannot sell comes over whole, as a draft.
	 */
	public function test_bundle_and_subscription_wait_for_pro() {
		$this->store();
		$result = $this->migrate();
		$bundle = $this->product_of( 'bundle' );
		$club   = $this->product_of( 'club' );

		$this->assertSame( array( 'bundle', 'draft' ), array( $bundle->type, $bundle->status ) );
		$this->assertSame( $this->target( 'products', 'guide' ) . ', ' . $this->target( 'products', 'theme' ), $bundle->meta['type_details']['bundle_items'] );
		$this->assertWarns( '/Everything.*needs Bundles/', $result );
		$this->assertWarns( '/Everything.*certain price options/', $result );

		$price = $club->prices()[0];
		$this->assertSame( array( 'digital', 'draft' ), array( $club->type, $club->status ) );
		$this->assertSame( array( 'subscription', 9.0, 'month', 3, 14, null ), array( $price['type'], (float) $price['amount'], $price['interval'], $price['interval_count'], $price['trial_days'], $price['payments'] ) );
		$this->assertWarns( '/Club.*needs Recurring Billing/', $result );
		$this->assertWarns( '/Club.*sign-up fee/', $result );
	}

	/**
	 * Discount codes keep their limits; one that would be wrong now is turned off.
	 */
	public function test_discount_codes() {
		$this->store();
		$result  = $this->migrate();
		$coupons = new \VuloCart\Coupons\CouponRepository();
		$save10  = $coupons->find_by_code( 'SAVE10' );

		$this->assertSame( array( 'percentage', 10.0, 15.0 ), array( $save10['amount_type'], (float) $save10['amount'], (float) $save10['min_subtotal'] ) );
		$this->assertSame( array( 100, 4, 1 ), array( (int) $save10['usage_limit'], (int) $save10['times_used'], (int) $save10['is_active'] ) );
		$this->assertSame( '2030-01-31 22:59:59', $save10['expires_at'] );
		$this->assertSame( array( $this->target( 'products', 'guide' ) ), array_map( 'intval', json_decode( $save10['product_ids'], true ) ) );
		$this->assertWarns( '/save10.*once per customer/i', $result );

		$later = $coupons->find_by_code( 'LATER' );
		$this->assertSame( array( 'fixed', 0 ), array( $later['amount_type'], (int) $later['is_active'] ) );
		$this->assertWarns( '/LATER.*later date/', $result );

		$this->assertSame( 0, (int) $coupons->find_by_code( 'GONE' )['is_active'] );
		$this->assertWarns( '/GONE.*turned off/', $result );
	}

	/**
	 * An order keeps its date, amounts, lines, codes and payment; its buyer gets their files again.
	 */
	public function test_order() {
		$this->store();
		$this->migrate();
		$order = $this->order_of( 'sale' );

		$this->assertSame( array( 'paid', 'completed', 'paypal', 'PAY-123' ), array( $order->payment_status, $order->fulfillment_status, $order->payment_method, $order->gateway_transaction_id ) );
		$this->assertSame( '2025-03-05 10:00:00', $order->created_at );
		$this->assertSame( array( 111.5, 8.04, 110.54, 'USD' ), array( (float) $order->subtotal, (float) $order->tax_amount, (float) $order->total, $order->currency ) );
		$this->assertSame( array( 'Ada\'s guide', 'Theme — Agency', 'Handling' ), wp_list_pluck( $order->items, 'title' ) );
		$this->assertSame( 'edd_2', $order->items[1]->meta['price_id'] );
		$this->assertSame( 'SAVE10', $order->meta['coupons'][0]['code'] );
		$this->assertSame( 9.0, (float) $order->meta['coupons'][0]['discount'] );
		$this->assertSame( array( 'US', '78701', 'Grace Hopper' ), array( $order->billing_address['country'], $order->billing_address['postcode'], $order->billing_address['full_name'] ) );
		$this->assertCount( 2, VuloCart()->download_service->for_order( (int) $order->id ) );

		$this->assertSame(
			array(
				'source'       => 'edd',
				'order_number' => 'EDD-7',
			),
			$this->rest( 'GET', '/orders/' . $order->id )[1]['migrated_from']
		);
	}

	/**
	 * Who bought a bundle has the files of everything in it, also in a store without VuloCart Pro.
	 */
	public function test_bundle_order_delivers_its_files() {
		$this->store();

		$line = array(
			array(
				'product_id'   => $this->edd['bundle'],
				'product_name' => 'Everything',
				'subtotal'     => 50,
			),
		);

		$this->edd['set'] = $this->order( array( 'total' => 50 ), $line );

		// The theme comes only with the second price option.
		update_post_meta( $this->edd['bundle'], '_edd_bundled_products_conditions', array( 1 => 'all', 2 => '2' ) );
		$line[0]['price_id'] = 1;
		$this->edd['small']  = $this->order( array( 'total' => 50 ), $line );
		$line[0]['price_id'] = 2;
		$this->edd['large']  = $this->order( array( 'total' => 50 ), $line );

		$this->migrate();

		$files = fn( $name ) => wp_list_pluck( VuloCart()->download_service->for_order( (int) $this->order_of( $name )->id ), 'title' );

		$this->assertSame( array( 'Ada\'s guide', 'Theme' ), $files( 'set' ) );
		$this->assertSame( array( 'Ada\'s guide' ), $files( 'small' ) );
		$this->assertSame( array( 'Ada\'s guide', 'Theme' ), $files( 'large' ) );
	}

	/**
	 * Other currencies, part refunds and files taken back.
	 */
	public function test_unusual_orders() {
		$this->store();
		$result = $this->migrate();

		$euros = $this->order_of( 'euros' );
		$this->assertSame( array( 'EUR', 0.8, 20.0 ), array( $euros->currency, $euros->exchange_rate, $euros->in_store_currency( (float) $euros->total ) ) );
		$this->assertSame( 0, (int) $euros->items[0]->product_id );
		$this->assertWarns( '/Old thing.*not a VuloCart product/', $result );

		$two = $this->order_of( 'two' );
		$this->assertSame( array( 'paid', 19.5 ), array( $two->payment_status, (float) $two->refunded_amount ) );
		$this->assertSame( array( '1', '0' ), array_column( VuloCart()->download_service->for_order( (int) $two->id ), 'revoked' ) );

		$revoked = $this->order_of( 'revoked' );
		$this->assertSame( array( 'paid', 'cancelled' ), array( $revoked->payment_status, $revoked->fulfillment_status ) );
		$this->assertSame( array(), VuloCart()->download_service->for_order( (int) $revoked->id ) );

		$refunded = $this->order_of( 'refunded' );
		$this->assertSame( array( 'refunded', 19.5 ), array( $refunded->payment_status, (float) $refunded->refunded_amount ) );
		$this->assertSame( array(), VuloCart()->download_service->for_order( (int) $refunded->id ) );

		// Not the abandoned one, nor the one made in test mode, nor the refund.
		$this->assertSame( 5, ( new EddMigrator() )->count( 'orders' ) );
	}

	/**
	 * A customer keeps their account and the address something can be sent to.
	 */
	public function test_customer() {
		$this->store();
		$this->migrate();

		$customer  = VuloCart()->customer_service->get_by_email( 'grace@example.com' );
		$addresses = VuloCart()->customer_service->list_addresses( (int) $customer->id );

		$this->assertSame( 'Grace Hopper', $customer->name );
		$this->assertCount( 1, $addresses );
		$this->assertSame( array( '1 Main St', 'TX', '78701' ), array( $addresses[0]['address_1'], $addresses[0]['state'], $addresses[0]['postcode'] ) );
	}

	/**
	 * Running it again creates nothing twice, and nothing is left.
	 */
	public function test_running_again_skips_everything() {
		$this->store();
		$first  = $this->migrate();
		$second = $this->migrate();

		$this->assertSame( 0, $second['migrated'] );
		$this->assertSame( $first['migrated'] + $first['skipped'], $second['skipped'] );

		$sources = array_column( ( new MigrationManager() )->list_sources(), null, 'id' );
		$this->assertSame( 0, $sources['edd']['count'] );
		$this->assertSame( array(), $sources['edd']['keep'] );
	}

	/**
	 * Before EDD is switched off, the merchant hears what only EDD can do.
	 */
	public function test_reasons_to_keep_edd() {
		global $wpdb;

		// Real tables: SHOW TABLES does not list the temporary ones tests make.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$tables = array( $wpdb->prefix . 'edd_subscriptions', $wpdb->prefix . 'edd_licenses' );

		try {
			foreach ( $tables as $table ) {
				$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i ( id int, status varchar(20) )', $table ) );
				$wpdb->query( $wpdb->prepare( "INSERT INTO %i VALUES ( 1, 'active' ), ( 2, 'expired' )", $table ) );
			}

			$reasons = ( new EddMigrator() )->reasons_to_keep();
		} finally {
			foreach ( $tables as $table ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
			}
		}

		$this->assertCount( 2, $reasons );
		$this->assertStringContainsString( '1 subscription is', $reasons[0] );
		$this->assertStringContainsString( '1 license key is', $reasons[1] );
	}

	/**
	 * Another currency or tax setting is pointed out first.
	 */
	public function test_notices() {
		edd_update_option( 'currency', 'GBP' );
		edd_update_option( 'enable_taxes', '1' );
		edd_update_option( 'prices_include_tax', 'yes' );

		$notices = implode( ' ', ( new EddMigrator() )->notices() );

		$this->assertStringContainsString( 'Easy Digital Downloads sells in GBP and VuloCart in USD', $notices );
		$this->assertStringContainsString( 'Easy Digital Downloads prices include tax', $notices );
	}
}
