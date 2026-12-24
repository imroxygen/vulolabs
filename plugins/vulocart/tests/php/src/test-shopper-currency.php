<?php
/**
 * Selling in a shopper's own currency: prices, cart, coupons, shipping and orders are converted, and reports stay in the
 * store currency. Free has no rates of its own, so the tests answer the filters a module would.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Currency;
use VuloCart\Order\Domain\PaymentStatus;

/**
 * Currency conversion through the cart, the order and the reports.
 */
class Test_Shopper_Currency extends TestCase {

	/**
	 * What the shopper chose.
	 *
	 * @var string
	 */
	private $chosen = 'EUR';

	/**
	 * One dollar is 0.5 euro and 150 yen.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->chosen = 'EUR';

		add_filter( 'vulocart_shopper_currency', fn() => $this->chosen );
		add_filter(
			'vulocart_currency_rate',
			static function ( $rate, $code ) {
				$rates = array(
					'EUR' => 0.5,
					'JPY' => 150.0,
				);

				return $rates[ $code ] ?? $rate;
			},
			10,
			2
		);
	}

	/**
	 * Stops converting.
	 *
	 * @return void
	 */
	public function tear_down() {
		Currency::set_scope( null );
		parent::tear_down();
	}

	/**
	 * Converting between any two currencies; without a rate nothing changes.
	 */
	public function test_convert() {
		$this->assertSame( 5.0, Currency::convert( 10, 'USD', 'EUR' ) );
		$this->assertSame( 20.0, Currency::convert( 10, 'EUR', null ) );
		$this->assertSame( 3000.0, Currency::convert( 10, 'EUR', 'JPY' ) );
		$this->assertSame( 10.0, Currency::convert( 10, 'USD', 'XTS' ) );
		$this->assertSame( 0.0, Currency::rate( 'XTS' ) );
	}

	/**
	 * A currency without a rate is never used, whatever the shopper asks for.
	 */
	public function test_unknown_currency_is_ignored() {
		$this->chosen = 'XTS';

		$this->assertSame( 'USD', Currency::of_shopper() );
	}

	/**
	 * Products are converted while a shopper looks at them, and only then.
	 */
	public function test_products_follow_the_shopper() {
		$id = $this->product(
			20,
			array(
				'meta' => array(
					'sale_price'   => 15,
					'type_details' => array( 'sign_up_fee' => 4 ),
				),
			)
		)->id;

		$this->assertEquals( 20, VuloCart()->product_service->get_product( $id )->price );

		Currency::set_scope( 'EUR' );
		$shown = VuloCart()->product_service->get_product( $id );

		$this->assertSame( 'EUR', $shown->currency );
		$this->assertEquals( 10, $shown->price );
		$this->assertEquals( 7.5, $shown->meta['sale_price'] );
		$this->assertEquals( 2, $shown->meta['type_details']['sign_up_fee'] );
		$this->assertEquals( 20, $shown->original->price );
		$this->assertSame( 3.0, Currency::for_product( 6, $shown ) );
		$this->assertSame( 6.0, Currency::for_product( 6, $shown->original ) );
	}

	/**
	 * Saving the meta of a converted copy keeps the product's own prices.
	 */
	public function test_a_converted_copy_is_never_saved() {
		$id = $this->product( 20, array( 'meta' => array( 'sale_price' => 15 ) ) )->id;

		Currency::set_scope( 'EUR' );
		$copy = VuloCart()->product_service->get_product( $id );
		VuloCart()->product_service->update_product( $id, array( 'meta' => array( 'note' => 'hello' ) + $copy->meta ) );
		Currency::set_scope( null );

		$stored = VuloCart()->product_service->get_product( $id );

		$this->assertEquals( 15, $stored->meta['sale_price'] );
		$this->assertSame( 'hello', $stored->meta['note'] );
		$this->assertArrayNotHasKey( Currency::CONVERTED_KEY, $stored->meta );
	}

	/**
	 * A cart is in the shopper's currency, and changes with it, there and back without a cent of difference.
	 */
	public function test_cart_changes_currency() {
		$token = $this->cart( array( array( $this->product( 9.99 ), 3 ) ) );
		$cart  = VuloCart()->cart_service->find_cart( $token );

		$this->assertSame( 'EUR', $cart->currency );
		$this->assertEquals( 5.0, $cart->items[0]->unit_price );

		$this->chosen = 'JPY';
		$this->assertSame( 200, $this->rest( 'GET', '/cart', array(), $token )[0] );
		$cart = VuloCart()->cart_service->find_cart( $token );

		$this->assertSame( 'JPY', $cart->currency );
		$this->assertSame( 'JPY', $cart->items[0]->currency );
		$this->assertEquals( 1499, $cart->items[0]->unit_price );

		$this->chosen = 'USD';
		$this->rest( 'GET', '/cart', array(), $token );
		$cart = VuloCart()->cart_service->find_cart( $token );

		$this->assertSame( 'USD', $cart->currency );
		$this->assertEquals( 9.99, $cart->items[0]->unit_price );
		$this->assertEquals( 3, $cart->items[0]->quantity );
	}

	/**
	 * An order is placed in the cart's currency, even when the shopper's choice changes at the last moment.
	 */
	public function test_order_keeps_the_carts_currency() {
		$token = $this->cart( array( array( $this->product( 20 ), 1 ) ) );

		$this->chosen = 'JPY';
		$order        = $this->place_order( $token );

		$this->assertSame( 'EUR', $order->currency );
		$this->assertEquals( 10, $order->total );
	}

	/**
	 * Fixed coupons, their lowest order amount and shipping costs are converted too.
	 */
	public function test_coupons_and_shipping() {
		$this->settings( array( 'flat_rate_shipping_cost' => 8 ) );
		$this->coupon(
			array(
				'code'         => 'FIVE',
				'amount_type'  => 'fixed',
				'amount'       => 5,
				'min_subtotal' => 30,
			)
		);

		$small = $this->cart( array( array( $this->product( 28 ), 1 ) ) );
		$large = $this->cart( array( array( $this->product( 40 ), 1 ) ) );

		$this->assertNotSame( 200, $this->rest( 'POST', '/coupons/apply', array( 'code' => 'FIVE' ), $small )[0] );
		$this->assertSame( 200, $this->rest( 'POST', '/coupons/apply', array( 'code' => 'FIVE' ), $large )[0] );

		$summary = $this->summary( $large, null, 'flat_rate' );

		$this->assertEquals( 20, $summary['subtotal'] );
		$this->assertEquals( 4, $summary['shipping_cost'] );
		$this->assertEquals( 21.5, $summary['total'] );
		$this->assertEquals( 21.5, $this->place_order( $large, null, 'flat_rate' )->total );
	}

	/**
	 * The order remembers the rate; reports and the customer's total count in the store currency.
	 */
	public function test_reports_are_in_the_store_currency() {
		$product = $this->product( 20 );
		$euro    = $this->place_order( $this->cart( array( array( $product, 1 ) ) ) );

		$this->chosen = 'USD';
		$dollar       = $this->place_order( $this->cart( array( array( $product, 1 ) ) ) );

		$this->assertEquals( 0.5, $euro->exchange_rate );
		$this->assertEquals( 1, $dollar->exchange_rate );
		$this->assertEquals( 20, $euro->in_store_currency( (float) $euro->total ) );

		foreach ( array( $euro, $dollar ) as $order ) {
			VuloCart()->order_service->update_payment_status( $order->id, PaymentStatus::PAID );
		}

		$this->assertEquals( 40, VuloCart()->customer_service->get_by_email( 'buyer@example.test' )->total_spent );

		$this->as_admin();
		list( , $data ) = $this->rest( 'GET', '/orders/' . $euro->id );
		$this->assertEquals( 10, $data['total'] );
		$this->assertEquals( 20, $data['store_total'] );
		$this->assertSame( 'USD', $data['store_currency'] );
	}

	/**
	 * An order written by hand is in the product's own currency, or the one asked for, never the visitor's.
	 */
	public function test_manual_orders() {
		$product = $this->product( 20 );
		$line    = array(
			'product_id' => $product->id,
			'quantity'   => 1,
		);

		Currency::set_scope( 'EUR' );
		$own = VuloCart()->order_service->create_manual_order( array( $line ), 'a@example.test', 'A' );
		$yen = VuloCart()->order_service->create_manual_order( array( $line + array( 'unit_price' => 1500 ) ), 'a@example.test', 'A', null, array( 'currency' => 'JPY' ) );

		$this->assertSame( 'USD', $own->currency );
		$this->assertEquals( 20, $own->total );
		$this->assertSame( 'JPY', $yen->currency );
		$this->assertEquals( 150, $yen->exchange_rate );
	}

	/**
	 * PayPal is not offered for a currency it cannot charge.
	 */
	public function test_paypal_currencies() {
		$paypal = new \VuloCart\Payment\Gateways\PaypalGateway();

		$this->assertTrue( $paypal->supports_currency( 'EUR' ) );
		$this->assertFalse( $paypal->supports_currency( 'INR' ) );
		$this->assertFalse( $paypal->supports_currency( 'BRL' ) );

		$this->settings( array( 'default_currency' => 'BRL' ) );
		$this->assertTrue( $paypal->supports_currency( 'BRL' ) );
	}
}
