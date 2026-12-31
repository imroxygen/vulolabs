<?php
/**
 * Coupon rules: several codes on one order, codes that must be used alone, and codes limited to products or
 * categories.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests set up and read rows directly.

use VuloCart\Marketing\Discounts;

/**
 * Marketing module: combining and limiting codes.
 */
class Test_Coupon_Rules extends TestCase {

	/**
	 * Applies a code to a cart through the checkout's route.
	 *
	 * @param string $token Cart token.
	 * @param string $code  Code.
	 * @return array{0: int, 1: mixed}
	 */
	private function apply( string $token, string $code ): array {
		return $this->rest( 'POST', '/coupons/apply', array( 'code' => $code ), $token );
	}

	/**
	 * Two codes both come off, each is stored on the order with its own discount, and each use is counted.
	 */
	public function test_two_codes_on_one_order() {
		$token = $this->cart( array( array( $this->product( 50 ), 2 ) ) );
		$ten   = $this->coupon(
			array(
				'code'   => 'TENPC',
				'amount' => 10,
			)
		);
		$five  = $this->coupon(
			array(
				'code'        => 'FIVEOFF',
				'amount_type' => 'fixed',
				'amount'      => 5,
			)
		);

		$this->assertSame( 200, $this->apply( $token, 'TENPC' )[0] );
		list( $status, $data ) = $this->apply( $token, 'fiveoff' );
		$this->assertSame( 200, $status, wp_json_encode( $data ) );
		$this->assertSame( array( 'TENPC', 'FIVEOFF' ), array_column( $data['codes'], 'code' ) );
		$this->assertSame( array( 10.0, 5.0 ), array_map( 'floatval', array_column( $data['codes'], 'discount' ) ) );
		$this->assertSame( 15.0, (float) $data['discount'] );
		$this->assertSame( 5.0, (float) $data['code_discount'] );

		$this->assertSame( 85.0, (float) $this->summary( $token )['total'] );

		$order  = $this->place_order( $token );
		$stored = VuloCart()->order_service->get_order( $order->id );
		$this->assertSame( 85.0, (float) $order->total );
		$this->assertSame(
			array(
				array(
					'code'     => 'TENPC',
					'discount' => 10.0,
				),
				array(
					'code'     => 'FIVEOFF',
					'discount' => 5.0,
				),
			),
			Discounts::order_coupons( $stored->meta )
		);

		global $wpdb;
		$used = $wpdb->get_col( $wpdb->prepare( 'SELECT times_used FROM %i WHERE id IN (%d, %d) ORDER BY id', $wpdb->prefix . 'vulocart_coupons', $ten['id'], $five['id'] ) );
		$this->assertSame( array( '1', '1' ), $used );

		// The codes are cleared from the checkout once the order is placed.
		$this->assertSame( array(), VuloCart()->discounts->applied_codes( $token ) );
	}

	/**
	 * Each percentage is worked out on the full price, so 10% and 10% make 20%; fixed codes together never take the
	 * products below zero.
	 */
	public function test_codes_add_up_and_stop_at_the_price() {
		$token = $this->cart( array( array( $this->product( 100 ), 1 ) ) );

		foreach ( array( 'TENA', 'TENB' ) as $code ) {
			$this->coupon(
				array(
					'code'   => $code,
					'amount' => 10,
				)
			);
			$this->apply( $token, $code );
		}

		$this->assertSame( 80.0, (float) $this->summary( $token )['total'] );

		$other = $this->cart( array( array( $this->product( 100 ), 1 ) ) );
		$this->coupon(
			array(
				'code'        => 'EIGHTY',
				'amount_type' => 'fixed',
				'amount'      => 80,
			)
		);
		$this->coupon(
			array(
				'code'        => 'FIFTY',
				'amount_type' => 'fixed',
				'amount'      => 50,
			)
		);
		$this->apply( $other, 'EIGHTY' );
		list( , $data ) = $this->apply( $other, 'FIFTY' );

		$this->assertSame( array( 80.0, 20.0 ), array_map( 'floatval', array_column( $data['codes'], 'discount' ) ) );
		$this->assertSame( 0.0, (float) $this->summary( $other )['total'] );
	}

	/**
	 * A code marked individual use is refused next to another code, and another code is refused next to it.
	 */
	public function test_individual_use() {
		$this->coupon(
			array(
				'code'   => 'STACK',
				'amount' => 5,
			)
		);
		$this->coupon(
			array(
				'code'           => 'ALONE',
				'amount'         => 20,
				'individual_use' => true,
			)
		);

		$token = $this->cart( array( array( $this->product( 40 ), 1 ) ) );
		$this->apply( $token, 'STACK' );
		list( $status, $data ) = $this->apply( $token, 'ALONE' );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_coupon_not_combinable', $data['code'] );

		$other = $this->cart( array( array( $this->product( 40 ), 1 ) ) );
		$this->apply( $other, 'ALONE' );
		list( $status ) = $this->apply( $other, 'STACK' );
		$this->assertSame( 400, $status );
		$this->assertSame( 32.0, (float) $this->summary( $other )['total'] );

		// Codes stored on the session some other way are still never combined with it.
		VuloCart()->discounts->save_codes( $other, array( 'ALONE', 'STACK' ) );
		$this->assertSame( 32.0, (float) $this->summary( $other )['total'] );
	}

	/**
	 * A code limited to a product takes its discount off that product only, and tax is charged on what is left.
	 */
	public function test_limited_to_products() {
		$this->settings( array( 'default_tax_rate_percent' => 10 ) );

		$shirt = $this->product( 40 );
		$mug   = $this->product( 60 );
		$token = $this->cart( array( array( $shirt, 1 ), array( $mug, 1 ) ) );

		$this->coupon(
			array(
				'code'        => 'HALFSHIRT',
				'amount'      => 50,
				'product_ids' => array( $shirt->id ),
			)
		);
		list( $status, $data ) = $this->apply( $token, 'HALFSHIRT' );
		$this->assertSame( 200, $status, wp_json_encode( $data ) );
		$this->assertSame( 20.0, (float) $data['discount'] );

		// Tax on 20 + 60 = 8, total 80 + 8.
		$summary = $this->summary( $token );
		$this->assertSame( 8.0, (float) $summary['tax_amount'] );
		$this->assertSame( 88.0, (float) $summary['total'] );
		$this->assertSame( 88.0, (float) $this->place_order( $token )->total );

		// A fixed amount is capped at the products it applies to.
		$this->coupon(
			array(
				'code'        => 'SHIRT100',
				'amount_type' => 'fixed',
				'amount'      => 100,
				'product_ids' => array( $shirt->id ),
			)
		);
		$next           = $this->cart( array( array( $shirt, 1 ), array( $mug, 1 ) ) );
		list( , $data ) = $this->apply( $next, 'SHIRT100' );
		$this->assertSame( 40.0, (float) $data['discount'] );

		// Nothing in the cart it applies to.
		$only_mug              = $this->cart( array( array( $mug, 1 ) ) );
		list( $status, $data ) = $this->apply( $only_mug, 'HALFSHIRT' );
		$this->assertSame( 400, $status );
		$this->assertSame( 'This coupon does not apply to the products in your cart.', $data['message'] );
	}

	/**
	 * A code limited to a category covers its subcategories too.
	 */
	public function test_limited_to_categories() {
		$clothing = VuloCart()->term_service->create_term(
			array(
				'taxonomy' => 'category',
				'name'     => 'Clothing',
			)
		);
		$shirts   = VuloCart()->term_service->create_term(
			array(
				'taxonomy'  => 'category',
				'name'      => 'Shirts',
				'parent_id' => (int) $clothing->id,
			)
		);

		$shirt = $this->product( 30, array( 'meta' => array( 'categories' => array( $shirts->slug ) ) ) );
		$mug   = $this->product( 20 );

		$this->coupon(
			array(
				'code'       => 'CLOTHES10',
				'amount'     => 10,
				'categories' => array( $clothing->slug ),
			)
		);

		$token          = $this->cart( array( array( $shirt, 2 ), array( $mug, 1 ) ) );
		list( , $data ) = $this->apply( $token, 'CLOTHES10' );
		$this->assertSame( 6.0, (float) $data['discount'] );
		$this->assertSame( 74.0, (float) $this->summary( $token )['total'] );

		$this->as_admin();
		list( , $list ) = $this->rest( 'GET', '/coupons' );
		$saved          = wp_list_filter( $list, array( 'code' => 'CLOTHES10' ) );
		$this->assertSame( array( $clothing->slug ), reset( $saved )['categories'] );
		$this->assertSame( array(), reset( $saved )['product_ids'] );
	}

	/**
	 * Up to five codes; one more is refused. A code is not applied twice. Removing one code keeps the others, and
	 * removing without a code clears them all.
	 */
	public function test_limits_and_removing() {
		$token = $this->cart( array( array( $this->product( 200 ), 1 ) ) );

		for ( $i = 1; $i <= 6; $i++ ) {
			$this->coupon(
				array(
					'code'        => 'ONE' . $i,
					'amount_type' => 'fixed',
					'amount'      => 1,
				)
			);
		}

		for ( $i = 1; $i <= 5; $i++ ) {
			$this->assertSame( 200, $this->apply( $token, 'ONE' . $i )[0] );
		}

		list( $status, $data ) = $this->apply( $token, 'ONE6' );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_too_many_coupons', $data['code'] );

		list( $status, $data ) = $this->apply( $token, 'ONE1' );
		$this->assertSame( 'vulocart_coupon_already_applied', $data['code'] );

		list( $status, $data ) = $this->rest( 'POST', '/coupons/remove', array( 'code' => 'one3' ), $token );
		$this->assertSame( 200, $status );
		$this->assertSame( array( 'ONE1', 'ONE2', 'ONE4', 'ONE5' ), array_column( $data['codes'], 'code' ) );

		list( , $data ) = $this->rest( 'GET', '/coupons/applied', array(), $token );
		$this->assertSame( 4.0, (float) $data['discount'] );

		list( , $data ) = $this->rest( 'POST', '/coupons/remove', array(), $token );
		$this->assertSame( array(), $data['codes'] );
		$this->assertSame( 200.0, (float) $this->summary( $token )['total'] );
	}

	/**
	 * How many payments of a subscription a coupon lowers is kept with it and on the order, with each line's part.
	 */
	public function test_payments_of_a_subscription() {
		$this->as_admin();
		$body = array(
			'code'        => 'LATER',
			'amount_type' => 'fixed',
			'amount'      => 10,
		);
		$this->assertSame( 1, $this->rest( 'POST', '/coupons', array( 'code' => 'PLAIN' ) + $body )[1]['payments'], 'Only the first one, unless told otherwise.' );
		$coupon = $this->rest( 'POST', '/coupons', $body + array( 'payments' => 3 ) )[1];
		$this->assertSame( 0, $this->rest( 'PATCH', '/coupons/' . $coupon['id'], array( 'payments' => 0 ) )[1]['payments'], 'Every one.' );

		$token = $this->cart( array( array( $this->product( 30 ), 1 ), array( $this->product( 10 ), 1 ) ) );
		$this->assertSame( 0, $this->apply( $token, 'LATER' )[1]['codes'][0]['payments'] );
		$order = $this->place_order( $token );
		$saved = VuloCart()->order_service->get_order( (int) $order->id );
		$used  = $saved->meta['coupons'][0];
		$this->assertSame( array( 'fixed', 10.0, 0 ), array( $used['amount_type'], (float) $used['amount'], $used['payments'] ) );
		$this->assertSame( array( 0.75, 0.25 ), array_map( static fn( $item ) => (float) $used['shares'][ $item->id ], $saved->items ) );
	}

	/**
	 * A checkout started before 1.1 kept one code under `coupon_code`; it still counts.
	 */
	public function test_code_kept_by_the_old_version() {
		$token = $this->cart( array( array( $this->product( 50 ), 1 ) ) );
		$this->coupon(
			array(
				'code'   => 'OLDCODE',
				'amount' => 10,
			)
		);

		VuloCart()->checkout_service->start_session( $token, 'multi_step' );
		VuloCart()->checkout_service->update_progress( $token, array( 'meta' => array( 'coupon_code' => 'OLDCODE' ) ) );

		$this->assertSame( array( 'OLDCODE' ), VuloCart()->discounts->applied_codes( $token ) );
		$this->assertSame( 45.0, (float) $this->summary( $token )['total'] );
	}
}
