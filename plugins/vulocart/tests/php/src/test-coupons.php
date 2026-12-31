<?php
/**
 * Coupons: what a code takes off, when it is refused, and that the checkout, the order and the payment agree.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests set up and read rows directly.

use VuloCart\Marketing\CouponRepository;

/**
 * Marketing module.
 */
class Test_Coupons extends TestCase {

	/**
	 * A percentage takes its share, a fixed amount its value, and neither more than the subtotal.
	 */
	public function test_discount_amounts() {
		$this->assertSame(
			6.0,
			CouponRepository::discount(
				array(
					'amount_type' => 'percentage',
					'amount'      => 10,
				),
				60.0
			)
		);
		$this->assertSame(
			3.33,
			CouponRepository::discount(
				array(
					'amount_type' => 'percentage',
					'amount'      => 33.3,
				),
				10.0
			)
		);
		$this->assertSame(
			60.0,
			CouponRepository::discount(
				array(
					'amount_type' => 'percentage',
					'amount'      => 150,
				),
				60.0
			)
		);
		$this->assertSame(
			15.0,
			CouponRepository::discount(
				array(
					'amount_type' => 'fixed',
					'amount'      => 15,
				),
				60.0
			)
		);
		$this->assertSame(
			60.0,
			CouponRepository::discount(
				array(
					'amount_type' => 'fixed',
					'amount'      => 70,
				),
				60.0
			)
		);
		$this->assertSame(
			0.0,
			CouponRepository::discount(
				array(
					'amount_type' => 'fixed',
					'amount'      => -5,
				),
				60.0
			)
		);
	}

	/**
	 * Only an administrator manages coupons, codes are unique, and a percentage stops at 100.
	 */
	public function test_admin_routes() {
		list( $status ) = $this->rest(
			'POST',
			'/coupons',
			array(
				'code'        => 'ANON',
				'amount_type' => 'fixed',
				'amount'      => 5,
			)
		);
		$this->assertSame( 401, $status );

		$coupon = $this->coupon(
			array(
				'code'        => ' save10 ',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$this->assertSame( 'SAVE10', $coupon['code'], 'Codes are stored trimmed and upper-case.' );

		$this->as_admin();
		list( $status, $data ) = $this->rest(
			'POST',
			'/coupons',
			array(
				'code'        => 'Save10',
				'amount_type' => 'fixed',
				'amount'      => 5,
			)
		);
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_duplicate_coupon_code', $data['code'] );

		list( $status, $data ) = $this->rest(
			'POST',
			'/coupons',
			array(
				'code'        => 'TOOMUCH',
				'amount_type' => 'percentage',
				'amount'      => 101,
			)
		);
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_invalid_coupon_amount', $data['code'] );
	}

	/**
	 * The discount is taken off the Review total and the order total alike, and recorded on the order.
	 */
	public function test_applied_code_lowers_summary_and_order() {
		$coupon = $this->coupon(
			array(
				'code'        => 'TEN',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$token  = $this->cart( array( array( $this->product( 30 ), 2 ) ) );

		list( $status, $data ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'ten' ), $token );
		$this->assertSame( 200, $status );
		$this->assertSame( 6.0, (float) $data['discount'] );

		$this->assertSame( 54.0, (float) $this->summary( $token )['total'] );

		$order = $this->place_order( $token );
		$this->assertSame( 54.0, (float) $order->total );
		$this->assertSame( 60.0, (float) $order->subtotal );

		$stored = VuloCart()->order_service->get_order( $order->id );
		$this->assertSame( 'TEN', $stored->meta['coupons'][0]['code'] );
		$this->assertSame( 6.0, (float) $stored->meta['coupons'][0]['discount'] );
		$this->assertSame( 1, (int) $this->stored_coupon( (int) $coupon['id'] )['times_used'] );
	}

	/**
	 * A fixed coupon bigger than the products takes only the products' price, never shipping.
	 */
	public function test_discount_never_reaches_shipping() {
		$this->settings( array( 'flat_rate_shipping_cost' => 5 ) );
		$this->coupon(
			array(
				'code'        => 'BIG',
				'amount_type' => 'fixed',
				'amount'      => 100,
			)
		);
		$token = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'BIG' ), $token );

		$this->assertSame( 5.0, (float) $this->summary( $token, null, 'flat_rate' )['total'] );

		$order = $this->place_order( $token, null, 'flat_rate' );
		$this->assertSame( 5.0, (float) $order->total );
		$this->assertNotSame( 'free', $order->payment_method, 'Shipping is still to pay.' );
	}

	/**
	 * Tax is charged on the price after the discount.
	 */
	public function test_tax_after_discount() {
		$this->settings( array( 'default_tax_rate_percent' => 10 ) );
		$this->coupon(
			array(
				'code'        => 'TEN',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$token = $this->cart( array( array( $this->product( 30 ), 2 ) ) );

		$this->assertSame( 6.0, (float) $this->summary( $token )['tax_amount'] );

		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'TEN' ), $token );
		$summary = $this->summary( $token );

		$this->assertSame( 5.4, (float) $summary['tax_amount'] );
		$this->assertSame( 59.4, (float) $summary['total'] );

		$order = $this->place_order( $token );
		$this->assertSame( 5.4, (float) $order->tax_amount );
		$this->assertSame( 59.4, (float) $order->total );
	}

	/**
	 * With tax-inclusive prices, the tax inside the price shrinks with the discount.
	 */
	public function test_tax_included_after_discount() {
		$this->settings(
			array(
				'default_tax_rate_percent' => 10,
				'prices_include_tax'       => array( 'prices_include_tax' ),
			)
		);
		$this->coupon(
			array(
				'code'        => 'TEN',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$token = $this->cart( array( array( $this->product( 110 ), 1 ) ) );
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'TEN' ), $token );

		$summary = $this->summary( $token );
		$this->assertSame( 99.0, (float) $summary['total'] );
		$this->assertSame( 9.0, (float) $summary['tax_included'] );
	}

	/**
	 * The tax spread keeps every cent of the discount, whatever the lines' sizes.
	 */
	public function test_tax_lines_share_the_discount_to_the_cent() {
		$this->coupon(
			array(
				'code'        => 'FIVE',
				'amount_type' => 'fixed',
				'amount'      => 5,
			)
		);
		$token = $this->cart(
			array(
				array( $this->product( 3.33 ), 1 ),
				array( $this->product( 3.33 ), 1 ),
				array( $this->product( 3.34 ), 1 ),
			)
		);
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'FIVE' ), $token );

		$lines = apply_filters(
			'vulocart_tax_items',
			array(
				array( 'amount' => 3.33 ),
				array( 'amount' => 3.33 ),
				array( 'amount' => 3.34 ),
			),
			array( 'cart_token' => $token )
		);

		$this->assertEqualsWithDelta( 5.0, array_sum( array_column( $lines, 'amount' ) ), 0.0001 );
		foreach ( $lines as $line ) {
			$this->assertGreaterThanOrEqual( 0, $line['amount'] );
		}
	}

	/**
	 * Unknown, expired, used-up and too-small orders are refused with a reason the shopper can act on.
	 */
	public function test_codes_that_cannot_be_used() {
		$token = $this->cart( array( array( $this->product( 30 ), 1 ) ) );

		list( $status, $data ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'NOPE' ), $token );
		$this->assertSame( 400, $status );
		$this->assertSame( 'This coupon code is not valid.', $data['message'] );

		$this->coupon(
			array(
				'code'         => 'MIN50',
				'amount_type'  => 'fixed',
				'amount'       => 5,
				'min_subtotal' => 50,
			)
		);
		list( $status, $data ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'MIN50' ), $token );
		$this->assertSame( 400, $status );
		$this->assertStringContainsString( 'at least', $data['message'] );

		$old = $this->coupon(
			array(
				'code'        => 'OLD',
				'amount_type' => 'fixed',
				'amount'      => 5,
			)
		);
		$this->set_coupon_field( (int) $old['id'], 'expires_at', '2020-01-01 00:00:00' );
		list( $status, $data ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'OLD' ), $token );
		$this->assertSame( 400, $status );
		$this->assertSame( 'This coupon code has expired.', $data['message'] );

		$this->coupon(
			array(
				'code'        => 'ONCE',
				'amount_type' => 'fixed',
				'amount'      => 5,
				'usage_limit' => 1,
			)
		);
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'ONCE' ), $token );
		$this->place_order( $token );

		$next                  = $this->cart( array( array( $this->product( 30 ), 1 ) ) );
		list( $status, $data ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'ONCE' ), $next );
		$this->assertSame( 400, $status );
		$this->assertSame( 'This coupon code has been used up.', $data['message'] );
	}

	/**
	 * A code that stops being valid after it was applied is not charged.
	 */
	public function test_code_that_expires_after_applying_is_dropped() {
		$coupon = $this->coupon(
			array(
				'code'        => 'TEN',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$token  = $this->cart( array( array( $this->product( 30 ), 2 ) ) );
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'TEN' ), $token );

		$this->set_coupon_field( (int) $coupon['id'], 'is_active', 0 );

		$this->assertSame( 60.0, (float) $this->summary( $token )['total'] );
		$order = $this->place_order( $token );
		$this->assertSame( 60.0, (float) $order->total );
		$this->assertArrayNotHasKey( 'coupon', (array) VuloCart()->order_service->get_order( $order->id )->meta );
	}

	/**
	 * Removing the code puts the full price back.
	 */
	public function test_remove() {
		$this->coupon(
			array(
				'code'        => 'TEN',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$token = $this->cart( array( array( $this->product( 30 ), 2 ) ) );
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'TEN' ), $token );

		list( $status ) = $this->rest( 'POST', '/coupons/remove', array(), $token );
		$this->assertSame( 200, $status );
		$this->assertSame( 60.0, (float) $this->summary( $token )['total'] );
	}

	/**
	 * A 100% code makes a free order: paid as placed, no gateway asked to charge 0.
	 */
	public function test_free_order() {
		$this->coupon(
			array(
				'code'        => 'ALL',
				'amount_type' => 'percentage',
				'amount'      => 100,
			)
		);
		$token = $this->cart( array( array( $this->product( 30 ), 2 ) ) );
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'ALL' ), $token );

		$this->assertSame( 0.0, (float) $this->summary( $token )['total'] );

		list( $status, $data ) = $this->rest(
			'POST',
			'/payment/intent',
			array(
				'gateway'         => 'stripe',
				'customer_email'  => 'buyer@example.test',
				'billing_address' => $this->address(),
			),
			$token
		);
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_nothing_to_pay', $data['code'] );

		$order = $this->place_order( $token, null, null, 'stripe' );
		$this->assertSame( 0.0, (float) $order->total );
		$this->assertSame( 'paid', $order->payment_status );
		$this->assertSame( 'free', $order->payment_method );
		$this->assertEmpty( $order->gateway_transaction_id );
	}

	/**
	 * After 10 codes that don't work, an address is refused for a while, even with a good code; others are not.
	 */
	public function test_guessing_is_limited() {
		$this->coupon(
			array(
				'code'        => 'REAL',
				'amount_type' => 'fixed',
				'amount'      => 5,
			)
		);
		$token = $this->cart( array( array( $this->product( 30 ), 1 ) ) );

		$statuses = array();
		for ( $i = 0; $i < 11; $i++ ) {
			list( $statuses[] ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'GUESS' . $i ), $token );
		}

		$this->assertSame( array_fill( 0, 10, 400 ), array_slice( $statuses, 0, 10 ) );
		$this->assertSame( 429, $statuses[10] );

		list( $status ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'REAL' ), $token );
		$this->assertSame( 429, $status );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		list( $status )         = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'REAL' ), $token );
		$this->assertSame( 200, $status, 'Another visitor is not affected.' );
	}

	/**
	 * A coupon row as stored.
	 *
	 * @param int $id Coupon id.
	 * @return array<string, mixed>
	 */
	private function stored_coupon( int $id ): array {
		global $wpdb;

		return (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}vulocart_coupons WHERE id = %d", $id ), ARRAY_A );
	}

	/**
	 * Changes one stored field of a coupon.
	 *
	 * @param int    $id    Coupon id.
	 * @param string $field Column.
	 * @param mixed  $value Value.
	 * @return void
	 */
	private function set_coupon_field( int $id, string $field, $value ): void {
		global $wpdb;

		$wpdb->update( $wpdb->prefix . 'vulocart_coupons', array( $field => $value ), array( 'id' => $id ) );
	}
}
