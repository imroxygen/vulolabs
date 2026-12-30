<?php
/**
 * Store settings: price format, sold-out products in the shop, emails to the store, where the store sells and ships,
 * local pickup, and prices shown with or without tax.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Checkout\AddressService;
use VuloCart\Storefront\ProductView;

/**
 * The settings a WooCommerce store would look for.
 */
class Test_Store_Settings extends TestCase {

	/**
	 * Emails sent during the test.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	/**
	 * Catches every email.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		add_filter(
			'pre_wp_mail',
			function ( $sent, $mail ) {
				$this->mails[] = $mail;
				return true;
			},
			10,
			2
		);
	}

	/**
	 * Subjects of the emails sent to one address.
	 *
	 * @param string $to Address.
	 * @return string[]
	 */
	private function subjects_to( string $to ): array {
		return array_values( array_map( static fn( $mail ) => (string) $mail['subject'], array_filter( $this->mails, static fn( $mail ) => in_array( $to, (array) $mail['to'], true ) ) ) );
	}

	/**
	 * A product whose stock is counted.
	 *
	 * @param int    $quantity Units.
	 * @param string $status   Stock status.
	 * @return object
	 */
	private function stocked( int $quantity, string $status = 'in_stock' ) {
		return $this->product(
			20,
			array(
				'meta' => array(
					'stock_management' => true,
					'stock_quantity'   => $quantity,
					'stock_status'     => $status,
				),
			)
		);
	}

	/**
	 * The symbol goes where the store says, with its separators; empty settings follow the language.
	 */
	public function test_price_format() {
		$this->assertSame( '$1,234.50', ProductView::money( 1234.5, 'USD' ) );

		$this->settings(
			array(
				'currency_position'  => 'right_space',
				'thousand_separator' => '.',
				'decimal_separator'  => ',',
			)
		);
		$this->assertSame( '1.234,50 $', ProductView::money( 1234.5, 'USD' ) );
		$this->assertSame( '-5,00 $', ProductView::money( -5, 'USD' ) );
		$this->assertSame( '1.235 ¥', ProductView::money( 1234.5, 'JPY' ) );

		$this->settings( array( 'currency_position' => 'left_space' ) );
		$this->assertSame( 'CHF 9,90', ProductView::money( 9.9, 'CHF' ) );
		$this->assertSame( 'XYZ 9,90', ProductView::money( 9.9, 'XYZ' ) );

		$this->assertSame(
			array(
				'position' => 'left_space',
				'thousand' => '.',
				'decimal'  => ',',
			),
			ProductView::price_format()
		);
	}

	/**
	 * A space typed as the thousand separator is kept.
	 */
	public function test_separator_space_is_kept() {
		$this->as_admin();
		$this->rest( 'POST', '/settings', array( 'setting' => array( 'thousand_separator' => ' ' ) ) );

		$this->assertSame( '$1 234.50', ProductView::money( 1234.5, 'USD' ) );
	}

	/**
	 * Sold-out products leave the shop lists only when the store says so; the admin list keeps them.
	 */
	public function test_sold_out_products_can_be_hidden() {
		$gone = $this->stocked( 0, 'out_of_stock' );
		$left = $this->stocked( 4 );
		$ids  = static fn( array $args ) => array_map( static fn( $product ) => (int) $product->id, VuloCart()->product_service->list_products( $args + array( 'per_page' => 50 ) )['data'] );

		$this->assertContains( (int) $gone->id, $ids( array( 'listing' => true ) ) );

		$this->settings( array( 'hide_out_of_stock' => array( 'hide_out_of_stock' ) ) );
		$this->assertNotContains( (int) $gone->id, $ids( array( 'listing' => true ) ) );
		$this->assertContains( (int) $left->id, $ids( array( 'listing' => true ) ) );
		$this->assertContains( (int) $gone->id, $ids( array() ) );
	}

	/**
	 * A placed order is emailed to each store address; not while it is off, and not for an admin's draft.
	 */
	public function test_new_order_email_to_the_store() {
		$this->settings(
			array(
				'store_emails'          => array( 'new_order' ),
				'store_email_recipient' => 'owner@example.test, team@example.test, not-an-address',
			)
		);

		$order = $this->place_order( $this->cart( array( array( $this->product( 25 ), 2 ) ) ) );

		foreach ( array( 'owner@example.test', 'team@example.test' ) as $to ) {
			$this->assertCount( 1, $this->subjects_to( $to ) );
			$this->assertStringContainsString( 'New order ' . $order->order_number, $this->subjects_to( $to )[0] );
		}

		$store = array_values( array_filter( $this->mails, static fn( $mail ) => in_array( 'owner@example.test', (array) $mail['to'], true ) ) )[0];
		$this->assertStringContainsString( 'Total: $50.00', (string) $store['message'] );
		$this->assertStringContainsString( 'page=orders&action=edit&id=' . $order->id, (string) $store['message'] );

		$this->mails = array();
		$line        = array(
			'product_id' => (int) $this->product( 5 )->id,
			'quantity'   => 1,
		);
		VuloCart()->order_service->create_manual_order( array( $line ), 'buyer@example.test', 'Pat' );
		$this->assertSame( array(), $this->subjects_to( 'owner@example.test' ) );

		$this->settings( array( 'store_emails' => array() ) );
		$this->place_order( $this->cart( array( array( $this->product( 25 ), 1 ) ) ) );
		$this->assertSame( array(), $this->subjects_to( 'owner@example.test' ) );
	}

	/**
	 * Selling takes a product down to the threshold: one low-stock email; to 0: one out-of-stock email.
	 */
	public function test_stock_emails() {
		$this->settings(
			array(
				'store_emails'          => array( 'low_stock', 'out_of_stock' ),
				'store_email_recipient' => 'owner@example.test',
				'low_stock_threshold'   => 5,
			)
		);
		$product = $this->stocked( 8 );

		VuloCart()->product_service->reduce_stock( (int) $product->id, 2 );
		$this->assertSame( array(), $this->subjects_to( 'owner@example.test' ) );

		VuloCart()->product_service->reduce_stock( (int) $product->id, 2 );
		VuloCart()->product_service->reduce_stock( (int) $product->id, 1 );
		$this->assertCount( 1, $this->subjects_to( 'owner@example.test' ) );
		$this->assertStringContainsString( 'is low in stock', $this->subjects_to( 'owner@example.test' )[0] );

		VuloCart()->product_service->reduce_stock( (int) $product->id, 3 );
		$this->assertCount( 2, $this->subjects_to( 'owner@example.test' ) );
		$this->assertStringContainsString( 'is out of stock', $this->subjects_to( 'owner@example.test' )[1] );

		$this->settings( array( 'store_emails' => array() ) );
		VuloCart()->product_service->reduce_stock( (int) $this->stocked( 1 )->id, 1 );
		$this->assertCount( 2, $this->subjects_to( 'owner@example.test' ) );
	}

	/**
	 * Billing follows the selling countries, shipping the shipping ones; an empty list is every country.
	 */
	public function test_where_you_sell() {
		$this->assertTrue( AddressService::country_allowed( 'IN', 'billing' ) );

		$this->settings(
			array(
				'selling_locations' => 'specific',
				'selling_countries' => array( 'US', 'CA' ),
			)
		);
		$this->assertTrue( AddressService::country_allowed( 'ca', 'billing' ) );
		$this->assertFalse( AddressService::country_allowed( 'IN', 'billing' ) );
		$this->assertFalse( AddressService::country_allowed( 'IN', 'shipping' ) );

		$this->settings(
			array(
				'shipping_locations' => 'specific',
				'shipping_countries' => array( 'US' ),
			)
		);
		$this->assertTrue( AddressService::country_allowed( 'CA', 'billing' ) );
		$this->assertFalse( AddressService::country_allowed( 'CA', 'shipping' ) );

		$this->settings(
			array(
				'selling_locations'        => 'all_except',
				'selling_countries_except' => array( 'IN' ),
				'shipping_locations'       => 'selling',
			)
		);
		$this->assertFalse( AddressService::country_allowed( 'IN', 'shipping' ) );
		$this->assertTrue( AddressService::country_allowed( 'DE', 'shipping' ) );

		$this->settings(
			array(
				'selling_locations' => 'specific',
				'selling_countries' => array(),
			)
		);
		$this->assertTrue( AddressService::country_allowed( 'IN', 'billing' ) );
	}

	/**
	 * The checkout refuses an order from a country the store does not sell or ship to.
	 */
	public function test_order_from_another_country_is_refused() {
		$this->settings(
			array(
				'selling_locations'  => 'specific',
				'selling_countries'  => array( 'US', 'CA' ),
				'shipping_locations' => 'specific',
				'shipping_countries' => array( 'US' ),
			)
		);

		$order  = function ( array $billing, array $shipping ) {
			return $this->rest(
				'POST',
				'/orders',
				array(
					'customer_email'   => 'buyer@example.test',
					'payment_method'   => 'manual',
					'billing_address'  => $billing,
					'shipping_address' => $shipping,
				),
				$this->cart( array( array( $this->product( 10 ), 1 ) ) )
			);
		};
		$canada = array(
			'postcode' => 'K1A 0B1',
			'state'    => 'ON',
		) + $this->address( 'CA', 'ON' );

		list( $status, $data ) = $order( $this->address( 'DE', '' ), $this->address() );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_country_not_sold', $data['code'] );

		list( $status, $data ) = $order( $canada, $canada );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_country_not_shipped', $data['code'] );

		$this->assertSame( 201, $order( $canada, $this->address() )[0] );
	}

	/**
	 * Local pickup is offered with its cost, taxed for the store's address, and its details reach the buyer.
	 */
	public function test_local_pickup() {
		$this->settings(
			array(
				'local_pickup_enabled'          => array( 'local_pickup_enabled' ),
				'local_pickup_cost'             => 3,
				'local_pickup_details'          => "Shop 4, Market Street\nMon-Fri 9-5",
				'send_order_confirmation_email' => array( 'send_order_confirmation_email' ),
				'store_country'                 => 'US',
				'store_state'                   => 'NY',
			)
		);
		VuloCart()->tax_service->rates()->insert(
			array(
				'country' => 'US',
				'state'   => 'NY',
				'rate'    => 10,
				'name'    => 'NY',
			)
		);

		$methods = array_column( VuloCart()->shipping_service->get_available_methods( array( 'shipping_address' => $this->address() ) ), null, 'id' );
		$this->assertSame( 'Local pickup', $methods['local_pickup']['label'] );
		$this->assertSame( 3.0, (float) $methods['local_pickup']['cost'] );

		$token = $this->cart( array( array( $this->product( 50 ), 1 ) ) );

		// Shipped to Texas: no tax. Picked up in New York: New York's.
		$this->assertSame( 0.0, (float) $this->summary( $token, null, 'free' )['tax_amount'] );
		$summary = $this->summary( $token, null, 'local_pickup' );
		$this->assertSame( 3.0, (float) $summary['shipping_cost'] );
		$this->assertSame( 5.0, (float) $summary['tax_amount'] );

		$order = $this->place_order( $token, null, 'local_pickup' );
		$this->assertSame( 'local_pickup', $order->shipping_method );
		$this->assertSame( 58.0, (float) $order->total );

		$confirmation = array_values( array_filter( $this->mails, static fn( $mail ) => in_array( 'buyer@example.test', (array) $mail['to'], true ) ) );
		$this->assertStringContainsString( "Collecting your order:\nShop 4, Market Street", (string) $confirmation[0]['message'] );

		$this->settings( array( 'local_pickup_enabled' => array() ) );
		$this->assertNotContains( 'local_pickup', array_column( VuloCart()->shipping_service->get_available_methods(), 'id' ) );
	}

	/**
	 * Shop prices with or without tax, at the store's rate, with the suffix after them.
	 */
	public function test_shop_prices_with_or_without_tax() {
		$this->settings( array( 'store_country' => 'US' ) );
		VuloCart()->tax_service->rates()->insert(
			array(
				'country' => 'US',
				'rate'    => 20,
				'name'    => 'VAT',
			)
		);
		$product = $this->product( 100 );

		$this->assertSame( '$100.00', ProductView::make( $product, home_url( '/' ) )['current'] );

		$this->settings(
			array(
				'tax_display_shop'     => 'incl',
				'price_display_suffix' => 'incl. VAT',
			)
		);
		$view = ProductView::make( $product, home_url( '/' ) );
		$this->assertSame( '$120.00', $view['current'] );
		$this->assertSame( 'incl. VAT', $view['suffix'] );

		$this->settings(
			array(
				'prices_include_tax' => array( 'prices_include_tax' ),
				'tax_display_shop'   => 'excl',
			)
		);
		$this->assertSame( '$83.33', ProductView::make( $product, home_url( '/' ) )['current'] );

		$untaxed = $this->product( 100, array( 'meta' => array( 'tax_status' => 'none' ) ) );
		$this->assertSame( '$100.00', ProductView::make( $untaxed, home_url( '/' ) )['current'] );
	}

	/**
	 * The cart and checkout show lines, shipping and the discount with tax; the total is what is charged.
	 */
	public function test_cart_prices_with_tax() {
		$this->settings(
			array(
				'store_country'           => 'US',
				'flat_rate_shipping_cost' => 10,
				'tax_shipping'            => array( 'tax_shipping' ),
				'tax_display_cart'        => 'incl',
			)
		);
		VuloCart()->tax_service->rates()->insert(
			array(
				'country'  => 'US',
				'rate'     => 20,
				'name'     => 'VAT',
				'shipping' => 1,
			)
		);
		$this->coupon(
			array(
				'code'        => 'TEN',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$token = $this->cart( array( array( $this->product( 50 ), 2 ) ) );

		list( , $cart ) = $this->rest( 'GET', '/cart', array(), $token );
		$this->assertSame( 60.0, (float) $cart['items'][0]['shown_unit_price'] );
		$this->assertSame( 120.0, (float) $cart['totals']['shown_subtotal'] );
		$this->assertSame( 'incl', $cart['totals']['tax_display'] );

		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'TEN' ), $token );
		$summary = $this->summary( $token, null, 'flat_rate' );
		$shown   = $summary['display'];

		// 100 - 10 off + 10 shipping, plus 20% on the 100.
		$this->assertSame( 120.0, (float) $summary['total'] );
		$this->assertSame( 120.0, (float) $shown['subtotal'] );
		$this->assertSame( 12.0, (float) $shown['shipping_cost'] );
		$this->assertSame( 0.0, (float) $shown['tax_amount'] );
		$this->assertSame( 20.0, (float) $shown['tax_included'] );
		// The discount the summary shows: 10 off, with its tax.
		$this->assertSame( 12.0, round( $shown['subtotal'] + $shown['shipping_cost'] + $shown['tax_amount'] - $summary['total'], 2 ) );

		$this->settings( array( 'tax_display_cart' => 'auto' ) );
		$this->assertNull( $this->summary( $token, null, 'flat_rate' )['display'] );
	}
}
