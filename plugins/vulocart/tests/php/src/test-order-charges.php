<?php
/**
 * Extra charges a module adds to an order, such as a rental deposit.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Order\Domain\OrderCharges;

/**
 * `vulocart_order_charges`.
 */
class Test_Order_Charges extends TestCase {

	/**
	 * A charge is added once, untaxed and undiscounted, the same in the review and the order, and stays on the order.
	 */
	public function test_charge_on_top() {
		$this->settings( array( 'default_tax_rate_percent' => 10 ) );
		$this->coupon(
			array(
				'code'        => 'SAVE20',
				'amount_type' => 'percentage',
				'amount'      => 20,
			)
		);

		$totals = array();

		foreach ( array( false, true ) as $with_charge ) {
			if ( $with_charge ) {
				add_filter(
					'vulocart_order_charges',
					fn( $charges ) => array_merge(
						$charges,
						array(
							array( 'id' => 'deposit', 'label' => 'Deposit', 'amount' => 25.004 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
							array( 'id' => 'none', 'label' => 'None', 'amount' => 0 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
							array( 'id' => 'negative', 'label' => 'Negative', 'amount' => -5 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
							'nonsense',
						)
					)
				);
			}

			$token = $this->cart( array( array( $this->product( 50 ), 2 ) ) );
			$this->rest( 'POST', '/coupons/apply', array( 'code' => 'SAVE20' ), $token );
			$summary = $this->summary( $token );
			$order   = $this->place_order( $token );

			$this->assertEqualsWithDelta( $summary['total'], $order->total, 0.001 );
			$this->assertEqualsWithDelta( 20.0, OrderCharges::discount( $order ), 0.001 );
			$totals[] = array( $order, $summary );
		}

		list( list( $plain ), list( $charged, $review ) ) = $totals;
		$this->assertEqualsWithDelta( 25.0, $charged->total - $plain->total, 0.001 );
		$this->assertEqualsWithDelta( $plain->tax_amount, $charged->tax_amount, 0.001 );
		$this->assertCount( 1, $review['charges'] );

		// The order keeps it, whatever the module does later.
		remove_all_filters( 'vulocart_order_charges' );
		$stored = OrderCharges::of_order( VuloCart()->order_service->get_order( $charged->id ) );
		$this->assertSame( array( 'deposit', 25.0 ), array( $stored[0]['id'], $stored[0]['amount'] ) );
		$this->assertSame( array(), OrderCharges::of_order( $plain ) );
	}
}
