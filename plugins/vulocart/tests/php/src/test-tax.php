<?php
/**
 * Tax: the flat rate, rates by place, stacked rates, tax-inclusive prices, untaxed products and taxed shipping.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * Taxes module.
 */
class Test_Tax extends TestCase {

	/**
	 * Adds a tax rate.
	 *
	 * @param array<string, mixed> $fields Rate fields.
	 * @return void
	 */
	private function tax_rate( array $fields ): void {
		VuloCart()->tax_service->rates()->insert( $fields );
	}

	/**
	 * The flat rate is charged on the products.
	 */
	public function test_flat_rate() {
		$this->settings( array( 'default_tax_rate_percent' => 8.25 ) );
		$token = $this->cart( array( array( $this->product( 19.99 ), 3 ) ) );

		$summary = $this->summary( $token );
		$this->assertSame( 4.95, (float) $summary['tax_amount'] );
		$this->assertSame( 64.92, (float) $summary['total'] );
		$this->assertSame( 64.92, (float) $this->place_order( $token )->total );
	}

	/**
	 * A rate for a state applies there only; rates of different priorities stack.
	 */
	public function test_rates_by_place_and_stacking() {
		$this->tax_rate(
			array(
				'country'  => 'US',
				'rate'     => 5,
				'name'     => 'Federal',
				'priority' => 1,
			)
		);
		$this->tax_rate(
			array(
				'country'  => 'US',
				'state'    => 'NY',
				'rate'     => 4,
				'name'     => 'NY',
				'priority' => 2,
			)
		);
		$token = $this->cart( array( array( $this->product( 100 ), 1 ) ) );

		$this->assertSame( 9.0, (float) $this->summary( $token, $this->address( 'US', 'NY' ) )['tax_amount'] );
		$this->assertSame( 5.0, (float) $this->summary( $token, $this->address( 'US', 'TX' ) )['tax_amount'] );
		$this->assertSame( 0.0, (float) $this->summary( $token, $this->address( 'GB', '' ) )['tax_amount'] );

		$lines = $this->summary( $token, $this->address( 'US', 'NY' ) )['tax_lines'];
		$this->assertCount( 2, $lines, 'Stacked taxes show as separate lines.' );
	}

	/**
	 * With tax-inclusive prices the total is the price, and the tax is the part of it that is tax.
	 */
	public function test_prices_include_tax() {
		$this->settings(
			array(
				'default_tax_rate_percent' => 20,
				'prices_include_tax'       => array( 'prices_include_tax' ),
			)
		);
		$token = $this->cart( array( array( $this->product( 120 ), 1 ) ) );

		$summary = $this->summary( $token );
		$this->assertSame( 120.0, (float) $summary['total'] );
		$this->assertSame( 0.0, (float) $summary['tax_amount'] );
		$this->assertSame( 20.0, (float) $summary['tax_included'] );
	}

	/**
	 * A product marked as not taxable is left out.
	 */
	public function test_untaxed_product() {
		$this->settings( array( 'default_tax_rate_percent' => 10 ) );
		$token = $this->cart(
			array(
				array( $this->product( 50 ), 1 ),
				array( $this->product( 50, array( 'meta' => array( 'tax_status' => 'none' ) ) ), 1 ),
			)
		);

		$this->assertSame( 5.0, (float) $this->summary( $token )['tax_amount'] );
	}

	/**
	 * Once rates exist and shipping is taxed, the shipping cost is taxed too.
	 */
	public function test_shipping_taxed_with_rates() {
		$this->settings(
			array(
				'flat_rate_shipping_cost' => 10,
				'tax_shipping'            => array( 'tax_shipping' ),
			)
		);
		$this->tax_rate(
			array(
				'country'  => 'US',
				'rate'     => 10,
				'name'     => 'Tax',
				'shipping' => 1,
			)
		);
		$token = $this->cart( array( array( $this->product( 40 ), 1 ) ) );

		$summary = $this->summary( $token, null, 'flat_rate' );
		$this->assertSame( 5.0, (float) $summary['tax_amount'] );
		$this->assertSame( 55.0, (float) $summary['total'] );
	}

	/**
	 * An order keeps the tax it was placed with, line by line, also when prices include it; later changes to the rates
	 * do not touch it.
	 */
	public function test_order_keeps_its_tax() {
		$this->settings(
			array(
				'prices_include_tax'      => array( 'prices_include_tax' ),
				'tax_shipping'            => array( 'tax_shipping' ),
				'flat_rate_shipping_cost' => 5.95,
			)
		);
		$rate = array(
			'country'  => 'DE',
			'rate'     => 19,
			'name'     => 'MwSt',
			'shipping' => 1,
		);
		$this->tax_rate( $rate );
		$this->coupon(
			array(
				'code'        => 'TEN',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);

		$token = $this->cart(
			array(
				array( $this->product( 119 ), 1 ),
				array( $this->product( 50, array( 'type' => 'digital', 'meta' => array( 'tax_status' => 'none' ) ) ), 1 ),
			)
		);
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'TEN' ), $token );

		$order = $this->place_order( $token, $this->address( 'DE', '' ), 'flat_rate' );
		$tax   = VuloCart()->order_service->get_order( (int) $order->id )->meta['tax'];

		$this->assertSame( 0.0, (float) $order->tax_amount );
		$this->assertSame( array( 'DE', true, 'rates' ), array( $tax['country'], $tax['inclusive'], $tax['source'] ) );
		$this->assertEqualsWithDelta( 90, $tax['items'][0]['net'], 0.001 );
		$this->assertEqualsWithDelta( 17.1, $tax['items'][0]['tax'], 0.001 );
		$this->assertEquals( 19, $tax['items'][0]['rates'][0]['rate'] );
		$this->assertTrue( $tax['items'][0]['ships'] );
		$this->assertEquals( array( 45, 0, array(), false ), array_values( $tax['items'][1] ) );
		$this->assertEqualsWithDelta( 5, $tax['shipping']['net'], 0.001 );
		$this->assertEqualsWithDelta( 18.05, $tax['included'], 0.001 );
	}

	/**
	 * Every refund is noted with its date and amount, however it was made.
	 */
	public function test_order_keeps_its_refunds() {
		$service = VuloCart()->order_service;
		$amounts = static fn( $id ) => array_map( 'floatval', array_column( $service->get_order( $id )->meta['refunds'] ?? array(), 'amount' ) );
		$id      = (int) $this->place_order( $this->cart( array( array( $this->product( 100 ), 1 ) ) ) )->id;

		$service->update_payment_status( $id, 'paid' );
		$service->refund_order_via_gateway( $id, 30 );
		$service->refund_order( $id, 50 );
		$this->assertSame( array( 30.0, 20.0 ), $amounts( $id ) );
		$this->assertEqualsWithDelta( time(), strtotime( $service->get_order( $id )->meta['refunds'][0]['at'] . ' UTC' ), 60 );

		$other = (int) $this->place_order( $this->cart( array( array( $this->product( 80 ), 1 ) ) ) )->id;
		$service->update_payment_status( $other, 'refunded' );
		$service->update_payment_status( $other, 'refunded' );
		$this->assertSame( array( 80.0 ), $amounts( $other ) );
	}

	/**
	 * A module can have a line taxed as several products: the price is shared, and there is still one result per line.
	 */
	public function test_a_line_taxed_as_several_products() {
		$this->tax_rate(
			array(
				'country' => 'US',
				'rate'    => 20,
				'name'    => 'VAT',
			)
		);
		$plain  = $this->product( 10 );
		$exempt = $this->product( 10, array( 'meta' => array( 'tax_status' => 'none' ) ) );
		$box    = $this->product( 9.99 );
		$share  = static fn( $product, $share ) => array(
			'product_id' => $product->id,
			'share'      => $share,
			'label'      => 'Part ' . $share,
			'ships'      => true,
		);

		add_filter( 'vulocart_tax_item_split', static fn( $split, $item ) => (int) $item->product_id === (int) $box->id ? array( $share( $plain, 1 ), $share( $exempt, 1 ), $share( $plain, 1 ) ) : $split, 10, 2 );

		$order = $this->place_order( $this->cart( array( array( $box, 1 ), array( $plain, 1 ) ) ) );
		$items = $order->meta['tax']['items'];

		// 6.66 of the 9.99 at 20%, and the other line's 10.
		$this->assertSame( 3.33, (float) $order->tax_amount );
		$this->assertCount( 2, $items );
		$this->assertSame( array( 'Part 1, Part 1', 'Part 1' ), array_column( $items[0]['split'], 'label' ) );
		$this->assertEqualsWithDelta( 9.99, $items[0]['net'], 0.0001 );
		$this->assertEqualsWithDelta( 1.332, $items[0]['tax'], 0.0001 );
		$this->assertArrayNotHasKey( 'split', $items[1] );
	}
}
