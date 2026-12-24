<?php
/**
 * The Dashboard's revenue figures.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests write rows directly.

/**
 * `GET /dashboard`.
 */
class Test_Dashboard extends TestCase {

	/**
	 * Writes an order made now straight to the table.
	 *
	 * @param array<string, mixed> $fields Order columns.
	 * @return void
	 */
	private function order( array $fields ): void {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'vulocart_orders',
			$fields + array(
				'order_number'       => 'D-' . wp_generate_password( 8, false ),
				'access_token'       => wp_generate_password( 20, false ),
				'customer_email'     => 'buyer@example.test',
				'status'             => 'pending',
				'payment_status'     => 'paid',
				'fulfillment_status' => 'pending',
				'currency'           => 'USD',
				'created_at'         => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * A part refund takes only the refunded amount off revenue, in the key figure, the chart and the month so far.
	 */
	public function test_refunds_come_off_revenue() {
		$this->order( array( 'total' => 100 ) );

		// Part refund: 73 is kept.
		$this->order(
			array(
				'total'           => 80,
				'payment_status'  => 'refunded',
				'refunded_amount' => 7,
			)
		);

		// Nothing is kept: refunded in full, marked refunded without an amount, and refunded for more than the total.
		foreach ( array( 40, null, 60 ) as $refunded ) {
			$this->order(
				array(
					'total'           => 40,
					'payment_status'  => 'refunded',
					'refunded_amount' => $refunded,
				)
			);
		}

		// Never paid.
		$this->order(
			array(
				'total'          => 500,
				'payment_status' => 'pending',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		list( $status, $data ) = $this->rest( 'GET', '/dashboard', array( 'range' => 7 ) );

		$this->assertSame( 200, $status );
		$this->assertEqualsWithDelta( 173.0, $data['current']['revenue'], 0.001 );
		$this->assertEqualsWithDelta( 173.0, array_sum( array_column( $data['series'], 'revenue' ) ), 0.001 );
		$this->assertEqualsWithDelta( 173.0, $data['month']['revenue'], 0.001 );
	}
}
