<?php
/**
 * The money of a whole checkout: the Review step, the order and the stored lines agree when shipping, tax and a
 * coupon all apply.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * Order creation and the Review summary.
 */
class Test_Checkout_Totals extends TestCase {

	/**
	 * Zone shipping, tax and a coupon together: the Review step and the order charge the same, to the cent.
	 */
	public function test_review_and_order_agree() {
		$this->settings( array( 'default_tax_rate_percent' => 7.5 ) );

		$this->as_admin();
		list( , $zone ) = $this->rest(
			'POST',
			'/shipping/zones',
			array(
				'name'      => 'US',
				'countries' => 'US',
			)
		);
		list( , $rate ) = $this->rest(
			'POST',
			'/shipping/zones/' . $zone['id'] . '/rates',
			array(
				'label'                => 'Ground',
				'base_cost'            => 4.99,
				'cost_per_weight_unit' => 0.5,
			)
		);
		$this->rest(
			'POST',
			'/coupons',
			array(
				'code'        => 'SAVE15',
				'amount_type' => 'percentage',
				'amount'      => 15,
			)
		);
		wp_set_current_user( 0 );

		$token = $this->cart(
			array(
				array( $this->product( 24.99, array( 'meta' => array( 'weight' => 1.2 ) ) ), 2 ),
				array( $this->product( 9.5, array( 'meta' => array( 'weight' => 0.3 ) ) ), 3 ),
			)
		);
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'SAVE15' ), $token );

		$method  = 'zone-rate-' . $rate['id'];
		$summary = $this->summary( $token, null, $method );

		// 2 × 24.99 + 3 × 9.50 = 78.48; 15% off = 11.77; weight 3.3 kg → 4.99 + 1.65 = 6.64;
		// tax 7.5% of 66.71 = 5.00; total 66.71 + 6.64 + 5.00 = 78.35.
		$this->assertSame( 78.48, (float) $summary['subtotal'] );
		$this->assertSame( 6.64, (float) $summary['shipping_cost'] );
		$this->assertSame( 5.0, (float) $summary['tax_amount'] );
		$this->assertSame( 78.35, (float) $summary['total'] );

		$order = $this->place_order( $token, null, $method );
		$this->assertSame( (float) $summary['total'], (float) $order->total );
		$this->assertSame( (float) $summary['tax_amount'], (float) $order->tax_amount );
		$this->assertSame( (float) $summary['shipping_cost'], (float) $order->shipping_cost );
		$this->assertSame( 11.77, (float) $order->meta['coupons'][0]['discount'] );
	}

	/**
	 * The order keeps the prices it was bought at, whatever happens to the product later.
	 */
	public function test_order_keeps_its_prices() {
		$product = $this->product( 30 );
		$order   = $this->place_order( $this->cart( array( array( $product, 2 ) ) ) );

		VuloCart()->product_service->update_product( (int) $product->id, array( 'price' => 45 ) );

		$stored = VuloCart()->order_service->get_order( $order->id );
		$this->assertSame( 60.0, (float) $stored->total );
		$this->assertSame( 30.0, (float) $stored->items[0]->unit_price );
		$this->assertSame( 2, (int) $stored->items[0]->quantity );
	}

	/**
	 * Placing an order empties the cart, and an empty cart cannot be ordered.
	 */
	public function test_empty_cart_cannot_be_ordered() {
		$token = $this->cart( array( array( $this->product( 10 ), 1 ) ) );
		$this->place_order( $token );

		$this->expectException( \InvalidArgumentException::class );
		$this->place_order( $token );
	}

	/**
	 * An order paid with an offline method starts at the payment status chosen in Settings.
	 */
	public function test_offline_payment_starts_pending() {
		$order = $this->place_order( $this->cart( array( array( $this->product( 10 ), 1 ) ) ) );

		$this->assertSame( 'pending', $order->payment_status );
		$this->assertSame( 10.0, (float) $order->total );
	}
}
