<?php
/**
 * Moving a WooCommerce store into VuloCart (classes/Migration/).
 *
 * Needs WooCommerce: run with VULOCART_TESTS_WOOCOMMERCE set to its main file (see tests/php/bootstrap.php and
 * docs/developer/TESTING.md). Skipped otherwise.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Migration\MigrationManager;
use VuloCart\Migration\WooCommerceMigrator;

/**
 * A small WooCommerce store, migrated: what carries over, what is left out with a warning, and that running it again
 * creates nothing twice.
 */
class Test_WooCommerce_Migration extends TestCase {

	/**
	 * WooCommerce ids of the store `store()` builds.
	 *
	 * @var array<string, int>
	 */
	private array $wc = array();

	/**
	 * Skips without WooCommerce; signs in as an administrator, as the migration screen needs.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( ! class_exists( '\WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded; set VULOCART_TESTS_WOOCOMMERCE to run these tests.' );
		}

		update_option( 'woocommerce_currency', 'USD' );
		update_option( 'woocommerce_calc_taxes', 'no' );
		$this->as_admin();
	}

	/**
	 * Builds a WooCommerce store: two categories (one inside the other), a tag, a simple product on sale, a download,
	 * an external product, a variable product, a coupon, a registered customer and a completed, partly refunded order.
	 *
	 * @return void
	 */
	private function store(): void {
		$clothing = wp_insert_term( 'Clothing', 'product_cat' );
		$hoodies  = wp_insert_term( 'Hoodies', 'product_cat', array( 'parent' => $clothing['term_id'] ) );
		$gifts    = wp_insert_term( 'Gifts', 'product_tag' );

		$mug = new \WC_Product_Simple();
		$mug->set_name( 'Ada\'s mug' );
		$mug->set_slug( 'adas-favourite-mug' );
		$mug->set_regular_price( '12.50' );
		$mug->set_sale_price( '10' );
		$mug->set_sku( 'MUG-1' );
		$mug->set_manage_stock( true );
		$mug->set_stock_quantity( 7 );
		$mug->set_category_ids( array( $hoodies['term_id'] ) );
		$mug->set_tag_ids( array( $gifts['term_id'] ) );
		$mug->set_description( '<p>Line one</p><p>Line <strong>two</strong> &amp; more</p>' );
		$mug->set_status( 'publish' );
		$mug->save();

		// WooCommerce accepts downloads only from approved folders unless that check is off.
		$approved = '\Automattic\WooCommerce\Internal\ProductDownloads\ApprovedDirectories\Register';
		wc_get_container()->get( $approved )->set_mode( $approved::MODE_DISABLED );

		$download = new \WC_Product_Download();
		$download->set_name( 'Guide' );
		$download->set_file( 'https://example.com/guide.pdf' );

		$more = new \WC_Product_Download();
		$more->set_id( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' );
		$more->set_name( 'Work | book' );
		$more->set_file( 'https://example.com/work%20book.pdf' );

		$guide = new \WC_Product_Simple();
		$guide->set_name( 'Guide' );
		$guide->set_regular_price( '5' );
		$guide->set_virtual( true );
		$guide->set_downloadable( true );
		$guide->set_downloads( array( $download, $more ) );
		$guide->set_download_limit( 3 );
		$guide->set_status( 'publish' );
		$guide->save();

		$external = new \WC_Product_External();
		$external->set_name( 'Elsewhere' );
		$external->set_product_url( 'https://example.com/' );
		$external->set_regular_price( '9' );
		$external->set_status( 'publish' );
		$external->save();

		$shirt = new \WC_Product_Variable();
		$shirt->set_name( 'Shirt' );
		$shirt->set_status( 'publish' );
		$shirt->set_attributes(
			array(
				self::attribute( 'Color', array( 'Red', 'Blue' ) ),
				self::attribute( 'Size', array( 'S', 'M' ) ),
			)
		);
		$shirt->save();

		// Red S 20, Red M 22, Blue in any size 25.
		foreach ( array( array( 'Red', 'S', '20' ), array( 'Red', 'M', '22' ), array( 'Blue', '', '25' ) ) as $row ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $shirt->get_id() );
			$variation->set_attributes(
				array(
					'color' => $row[0],
					'size'  => $row[1],
				)
			);
			$variation->set_regular_price( $row[2] );
			$variation->set_status( 'publish' );
			$variation->save();
		}

		\WC_Product_Variable::sync( $shirt->get_id() );

		$coupon = new \WC_Coupon();
		$coupon->set_code( 'save10' );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( 10 );
		$coupon->set_product_ids( array( $mug->get_id() ) );
		$coupon->set_individual_use( true );
		$coupon->set_free_shipping( true );
		$coupon->set_usage_count( 4 );
		$coupon->save();

		$user_id  = self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_email' => 'grace@example.com',
				'first_name' => 'Grace',
				'last_name'  => 'Hopper',
			)
		);
		$customer = new \WC_Customer( $user_id );
		$customer->set_billing_first_name( 'Grace' );
		$customer->set_billing_last_name( 'Hopper' );
		$customer->set_billing_address_1( '1 Main St' );
		$customer->set_billing_city( 'Austin' );
		$customer->set_billing_state( 'TX' );
		$customer->set_billing_postcode( '78701' );
		$customer->set_billing_country( 'US' );
		$customer->set_billing_phone( '555-0100' );
		$customer->save();

		$order = wc_create_order( array( 'customer_id' => $user_id ) );
		$order->add_product( wc_get_product( $mug->get_id() ), 2 );
		$order->set_billing_email( 'grace@example.com' );
		$order->set_billing_first_name( 'Grace' );
		$order->set_billing_last_name( 'Hopper' );
		$order->set_billing_address_1( '1 Main St' );
		$order->set_billing_city( 'Austin' );
		$order->set_billing_state( 'TX' );
		$order->set_billing_postcode( '78701' );
		$order->set_billing_country( 'US' );
		$order->set_payment_method( 'bacs' );
		$order->set_date_created( strtotime( '2024-03-05 10:00:00 UTC' ) );
		$order->calculate_totals( false );
		$order->set_status( 'completed' );
		$order->save();

		wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => 5,
			)
		);

		$this->wc = array(
			'mug'      => $mug->get_id(),
			'guide'    => $guide->get_id(),
			'external' => $external->get_id(),
			'shirt'    => $shirt->get_id(),
			'coupon'   => $coupon->get_id(),
			'order'    => $order->get_id(),
			'hoodies'  => (int) $hoodies['term_id'],
		);
	}

	/**
	 * A custom (not global) attribute used for variations.
	 *
	 * @param string   $name    Name.
	 * @param string[] $options Values.
	 * @return \WC_Product_Attribute
	 */
	private static function attribute( string $name, array $options ): \WC_Product_Attribute {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( $name );
		$attribute->set_options( $options );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		return $attribute;
	}

	/**
	 * Runs every step to the end, as the migration screen does.
	 *
	 * @return array{migrated: int, skipped: int, warnings: string[], errors: string[]}
	 */
	private function migrate(): array {
		$migrator = new WooCommerceMigrator();
		$total    = array(
			'migrated' => 0,
			'skipped'  => 0,
			'warnings' => array(),
			'errors'   => array(),
		);

		foreach ( array_keys( $migrator->steps() ) as $step ) {
			$page = 1;

			while ( $page ) {
				$batch = $migrator->migrate_batch( $step, $page );

				$total['migrated'] += $batch['migrated'];
				$total['skipped']  += $batch['skipped'];
				$total['warnings']  = array_merge( $total['warnings'], $batch['warnings'] );
				$total['errors']    = array_merge( $total['errors'], $batch['errors'] );
				$page               = $batch['done'] ? 0 : (int) $batch['next_page'];
			}
		}

		return $total;
	}

	/**
	 * The VuloCart id a WooCommerce record became.
	 *
	 * @param string $entity Step id.
	 * @param int    $id     WooCommerce id.
	 * @return int|null
	 */
	private static function target( string $entity, int $id ): ?int {
		return WooCommerceMigrator::map_get( 'woocommerce', $entity, $id );
	}

	/**
	 * Products, categories and tags carry over with their prices, stock, slugs and text.
	 *
	 * @return void
	 */
	public function test_products_and_categories(): void {
		$this->store();
		$result = $this->migrate();

		$this->assertSame( array(), $result['errors'] );

		$hoodies = VuloCart()->term_service->get_term( self::target( 'categories', $this->wc['hoodies'] ) );
		$this->assertSame( 'hoodies', $hoodies->slug );
		$this->assertSame( 'clothing', VuloCart()->term_service->get_term( $hoodies->parent_id )->slug );

		$mug = VuloCart()->product_service->get_product( self::target( 'products', $this->wc['mug'] ) );
		$this->assertSame( 'physical', $mug->type );
		$this->assertSame( 'Ada\'s mug', $mug->title );
		$this->assertSame( 'adas-favourite-mug', $mug->slug );
		$this->assertSame( 'published', $mug->status );
		$this->assertSame( 'MUG-1', $mug->sku );
		$this->assertEqualsWithDelta( 12.5, (float) $mug->price, 0.001 );
		$this->assertEqualsWithDelta( 10.0, (float) $mug->meta['sale_price'], 0.001 );
		$this->assertTrue( $mug->meta['stock_management'] );
		// 7, less the 2 the completed order took.
		$this->assertSame( 5, $mug->meta['stock_quantity'] );
		$this->assertSame( array( 'hoodies' ), $mug->meta['categories'] );
		$this->assertSame( array( 'gifts' ), $mug->meta['tags'] );
		$this->assertSame( "Line one\n\nLine two & more", $mug->meta['full_description'] );

		$guide = VuloCart()->product_service->get_product( self::target( 'products', $this->wc['guide'] ) );
		$this->assertSame( 'digital', $guide->type );
		$this->assertSame( 'download', $guide->meta['subtype'] );
		$this->assertSame( 'https://example.com/guide.pdf', $guide->meta['type_details']['download_url'] );
		$this->assertSame( 3, $guide->meta['type_details']['download_limit'] );
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee | Work book |  | https://example.com/work%20book.pdf', $guide->meta['type_details']['download_files'] );
		$this->assertNotEmpty( preg_grep( '/Guide.* has 2 files/', $result['warnings'] ) );

		// External products have no VuloCart equivalent: left out, said so, and not offered again.
		$this->assertSame( 0, self::target( 'products', $this->wc['external'] ) );
		$this->assertNotEmpty( preg_grep( '/Elsewhere.*no external products/', $result['warnings'] ) );
	}

	/**
	 * A variable product keeps its options; a variation set to "any" size fills both sizes.
	 *
	 * @return void
	 */
	public function test_variable_product(): void {
		$this->store();
		$this->migrate();

		$id    = self::target( 'products', $this->wc['shirt'] );
		$shirt = VuloCart()->product_service->get_product( $id );

		$this->assertSame( 'variable', $shirt->meta['subtype'] );
		$this->assertEqualsWithDelta( 20.0, (float) $shirt->price, 0.001 );

		list( $status, $setup ) = $this->rest( 'GET', '/products/' . $id . '/variant-setup' );
		$this->assertSame( 200, $status, wp_json_encode( $setup ) );

		$config = $setup['variants_config'];
		$this->assertSame( array( 'Color', 'Size' ), wp_list_pluck( $config['options'], 'name' ) );

		$prices = array();

		foreach ( $config['variants'] as $variant ) {
			$prices[ $variant['key'] ] = $variant['enabled'] ? (float) $variant['price'] : null;
		}

		// o1v1 Red, o1v2 Blue; o2v1 S, o2v2 M.
		$this->assertEquals(
			array(
				'o1v1|o2v1' => 20.0,
				'o1v1|o2v2' => 22.0,
				'o1v2|o2v1' => 25.0,
				'o1v2|o2v2' => 25.0,
			),
			$prices
		);
	}

	/**
	 * A coupon keeps its limits and use count; a rule VuloCart lacks is reported.
	 *
	 * @return void
	 */
	public function test_coupon(): void {
		$this->store();
		$result = $this->migrate();

		$coupon = ( new \VuloCart\Coupons\CouponRepository() )->find_by_code( 'SAVE10' );

		$this->assertSame( 'percentage', $coupon['amount_type'] );
		$this->assertEqualsWithDelta( 10.0, (float) $coupon['amount'], 0.001 );
		$this->assertSame( 1, (int) $coupon['individual_use'] );
		$this->assertSame( 4, (int) $coupon['times_used'] );
		$this->assertSame( array( self::target( 'products', $this->wc['mug'] ) ), array_map( 'intval', json_decode( $coupon['product_ids'], true ) ) );
		$this->assertNotEmpty( preg_grep( '/SAVE10.*free shipping/', $result['warnings'] ) );
	}

	/**
	 * A completed, partly refunded order keeps its date, amounts and lines, and its customer gets their address.
	 *
	 * @return void
	 */
	public function test_order_and_customer(): void {
		$this->store();
		$this->migrate();

		$id    = self::target( 'orders', $this->wc['order'] );
		$order = VuloCart()->service_container->make( \VuloCart\Order\Domain\OrderRepositoryInterface::class )->find( $id );

		$this->assertSame( 'paid', $order->payment_status );
		$this->assertSame( 'completed', $order->fulfillment_status );
		$this->assertSame( 'grace@example.com', $order->customer_email );
		$this->assertSame( 'bank-transfer', $order->payment_method );
		$this->assertEqualsWithDelta( 20.0, (float) $order->total, 0.001 );
		$this->assertEqualsWithDelta( 20.0, (float) $order->subtotal, 0.001 );
		$this->assertEqualsWithDelta( 5.0, (float) $order->refunded_amount, 0.001 );
		$this->assertSame( '2024-03-05 10:00:00', (string) $order->created_at );
		$this->assertSame( (string) wc_get_order( $this->wc['order'] )->get_order_number(), $order->meta['woocommerce_order_number'] );

		$this->assertCount( 1, $order->items );
		$this->assertSame( self::target( 'products', $this->wc['mug'] ), (int) $order->items[0]->product_id );
		$this->assertSame( 2, (int) $order->items[0]->quantity );

		$customer = VuloCart()->customer_service->get_by_email( 'grace@example.com' );
		$this->assertNotNull( $customer );

		$addresses = VuloCart()->customer_service->list_addresses( (int) $customer->id );
		$this->assertCount( 1, $addresses );
		$this->assertSame( 'Austin', $addresses[0]['city'] );
	}

	/**
	 * Running it again creates nothing twice, and the source shows nothing left.
	 *
	 * @return void
	 */
	public function test_running_again_skips_everything(): void {
		$this->store();
		$first = $this->migrate();

		$second = $this->migrate();
		$this->assertSame( 0, $second['migrated'] );
		$this->assertSame( $first['migrated'] + $first['skipped'], $second['skipped'] );

		$sources = ( new MigrationManager() )->list_sources();
		$this->assertSame( 'woocommerce', $sources[0]['id'] );
		$this->assertSame( 0, $sources[0]['count'] );
	}

	/**
	 * The REST routes: sources for an administrator only, and an unknown step is refused.
	 *
	 * @return void
	 */
	public function test_rest_routes(): void {
		$this->store();

		list( $status, $data ) = $this->rest( 'GET', '/migration/sources' );
		$this->assertSame( 200, $status );
		$this->assertSame( 'WooCommerce', $data['data'][0]['label'] );
		$this->assertGreaterThan( 0, $data['data'][0]['count'] );

		list( $status ) = $this->rest(
			'POST',
			'/migration/run',
			array(
				'source' => 'woocommerce',
				'step'   => 'nope',
			)
		);
		$this->assertSame( 400, $status );

		list( $status, $data ) = $this->rest(
			'POST',
			'/migration/run',
			array(
				'source' => 'woocommerce',
				'step'   => 'categories',
			)
		);
		$this->assertSame( 200, $status );
		$this->assertSame( 2, $data['migrated'] );

		wp_set_current_user( 0 );
		list( $status ) = $this->rest( 'GET', '/migration/sources' );
		$this->assertSame( 401, $status );
	}
}
