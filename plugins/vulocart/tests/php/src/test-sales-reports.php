<?php
/**
 * Sales reports: which orders count as sales, the totals, refunds, the period before, buckets and breakdowns.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests set up and read rows directly.

/**
 * `GET /reports/sales`.
 */
class Test_Sales_Reports extends TestCase {

	/**
	 * Writes an order straight to the table, at a given time.
	 *
	 * @param string               $created_at When, in the site's time (UTC in tests).
	 * @param array<string, mixed> $fields     Order columns.
	 * @param array<int, array>    $items      Lines: product_id, title, quantity, unit_price.
	 * @return int Order id.
	 */
	private function order( string $created_at, array $fields, array $items = array() ): int {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'vulocart_orders',
			$fields + array(
				'order_number'       => 'R-' . wp_generate_password( 8, false ),
				'access_token'       => wp_generate_password( 20, false ),
				'customer_email'     => 'buyer@example.test',
				'status'             => 'pending',
				'payment_status'     => 'paid',
				'fulfillment_status' => 'pending',
				'currency'           => 'USD',
				'created_at'         => $created_at,
			)
		);
		$id = (int) $wpdb->insert_id;

		foreach ( $items as $item ) {
			$wpdb->insert(
				$wpdb->prefix . 'vulocart_order_items',
				$item + array(
					'order_id' => $id,
					'currency' => 'USD',
				)
			);
		}

		return $id;
	}

	/**
	 * The report for a range.
	 *
	 * @param array<string, string> $params from, to, interval.
	 * @return array{0: int, 1: mixed}
	 */
	private function report( array $params ): array {
		return $this->rest( 'GET', '/reports/sales', $params );
	}

	/**
	 * A deposit is not a sale, unless the store keeps it. Refunds count against it first.
	 */
	public function test_deposits_are_left_out() {
		$order = fn( string $at, array $fields = array(), array $meta = array() ) => $this->order(
			$at,
			$fields + array(
				'subtotal'       => 90,
				'total'          => 140,
				'payment_method' => 'stripe',
				'meta'           => wp_json_encode(
					$meta + array(
						'charges' => array(
							array(
								'id'     => 'deposit',
								'label'  => 'Deposit',
								'amount' => 50,
							),
						),
					)
				),
			)
		);
		$day   = gmdate( 'Y-m-d' );
		$this->as_admin();

		$order( $day . ' 00:00:01' );
		$order( $day . ' 00:00:02', array( 'refunded_amount' => 50 ) );
		$order( $day . ' 00:00:03', array( 'payment_status' => 'refunded' ) );
		$order(
			$day . ' 00:00:04',
			array(
				'refunded_amount' => 30,
				'total'           => 130,
			),
			array( 'charges_kept' => 20 )
		);

		$data = $this->report(
			array(
				'from' => $day,
				'to'   => $day,
			)
		)[1];

		foreach ( array(
			'gross'     => 360,
			'discounts' => 10,
			'total'     => 370,
			'refunds'   => 90,
			'net'       => 280,
		) as $key => $amount ) {
			$this->assertEqualsWithDelta( $amount, $data['totals'][ $key ], 0.001, $key );
		}

		$this->assertEqualsWithDelta( 370.0, $data['payment_methods'][0]['total'], 0.001 );

		// The dashboard says the same.
		$summary = $this->rest( 'GET', '/dashboard', array( 'range' => 30 ) )[1];
		$this->assertEqualsWithDelta( 280.0, $summary['current']['revenue'], 0.001 );
		$this->assertEqualsWithDelta( 280.0, end( $summary['series'] )['revenue'], 0.001 );
		$this->assertEqualsWithDelta( 370.0, $summary['current']['order_value'], 0.001 );
		$this->assertEqualsWithDelta( 280.0, $summary['month']['revenue'], 0.001 );
	}

	/**
	 * Paid and refunded orders count; unpaid and cancelled ones don't. Refunds come off the net.
	 */
	public function test_totals_and_breakdowns() {
		$this->order(
			'2026-03-03 12:00:00',
			array(
				'subtotal'       => 100,
				'shipping_cost'  => 10,
				'tax_amount'     => 5,
				'total'          => 115,
				'payment_method' => 'stripe',
			),
			array(
				array(
					'product_id' => 7,
					'title'      => 'Mug',
					'quantity'   => 2,
					'unit_price' => 50,
				),
			)
		);
		$this->order(
			'2026-03-05 09:30:00',
			array(
				'subtotal'       => 50,
				'total'          => 45,
				'payment_method' => 'stripe',
				'meta'           => wp_json_encode(
					array(
						'coupon' => array(
							'code'     => 'SAVE5',
							'discount' => 5,
						),
					)
				),
			),
			array(
				array(
					'product_id' => 7,
					'title'      => 'Mug',
					'quantity'   => 1,
					'unit_price' => 50,
				),
			)
		);
		$this->order(
			'2026-03-10 18:00:00',
			array(
				'subtotal'       => 30,
				'total'          => 30,
				'payment_status' => 'refunded',
				'payment_method' => 'manual',
			),
			array(
				array(
					'product_id' => 8,
					'title'      => 'Cap',
					'quantity'   => 1,
					'unit_price' => 30,
				),
			)
		);
		$this->order(
			'2026-03-11 10:00:00',
			array(
				'subtotal'       => 99,
				'total'          => 99,
				'payment_status' => 'pending',
			)
		);
		$this->order(
			'2026-03-12 10:00:00',
			array(
				'subtotal' => 99,
				'total'    => 99,
				'status'   => 'cancelled',
			)
		);
		$this->order(
			'2026-02-25 10:00:00',
			array(
				'subtotal'       => 20,
				'total'          => 20,
				'payment_method' => 'manual',
			)
		);

		$this->as_admin();
		list( $status, $data ) = $this->report(
			array(
				'from'     => '2026-03-02',
				'to'       => '2026-03-15',
				'interval' => 'week',
			)
		);
		$this->assertSame( 200, $status, wp_json_encode( $data ) );

		$totals = $data['totals'];
		$this->assertSame( 3, $totals['orders'] );
		$this->assertSame( 4, $totals['items'] );
		$this->assertSame( 180.0, (float) $totals['gross'] );
		$this->assertSame( 5.0, (float) $totals['discounts'] );
		$this->assertSame( 10.0, (float) $totals['shipping'] );
		$this->assertSame( 5.0, (float) $totals['tax'] );
		$this->assertSame( 190.0, (float) $totals['total'] );
		$this->assertSame( 30.0, (float) $totals['refunds'] );
		$this->assertSame( 160.0, (float) $totals['net'] );

		$this->assertSame( 1, $data['previous']['totals']['orders'] );
		$this->assertSame( 20.0, (float) $data['previous']['totals']['total'] );

		// Weeks start on Monday (WordPress's default): 2 to 8 March, 9 to 15 March.
		$this->assertSame( array( '2026-03-02', '2026-03-09' ), array_column( $data['series'], 'date' ) );
		$this->assertSame( array( 2, 1 ), array_column( $data['series'], 'orders' ) );
		$this->assertSame( (float) $totals['total'], (float) array_sum( array_column( $data['series'], 'total' ) ) );

		$this->assertSame( 'Mug', $data['products'][0]['title'] );
		$this->assertSame( 3, $data['products'][0]['quantity'] );
		$this->assertSame( 150.0, (float) $data['products'][0]['sales'] );

		$methods = array_column( $data['payment_methods'], 'total', 'method' );
		$this->assertSame( 160.0, (float) $methods['stripe'] );

		$this->assertSame( 'SAVE5', $data['coupons'][0]['code'] );
		$this->assertSame( 5.0, (float) $data['coupons'][0]['discount'] );
	}

	/**
	 * A partial refund counts only what was refunded.
	 */
	public function test_partial_refund() {
		$this->order(
			'2026-03-03 12:00:00',
			array(
				'subtotal'        => 80,
				'total'           => 80,
				'refunded_amount' => 25,
			)
		);

		$this->as_admin();
		list( , $data ) = $this->report(
			array(
				'from' => '2026-03-01',
				'to'   => '2026-03-31',
			)
		);

		$this->assertSame( 25.0, (float) $data['totals']['refunds'] );
		$this->assertSame( 55.0, (float) $data['totals']['net'] );
	}

	/**
	 * Bad ranges are refused, and only administrators see reports.
	 */
	public function test_ranges_and_access() {
		list( $status ) = $this->report( array() );
		$this->assertSame( 401, $status );

		$this->as_admin();
		list( $status ) = $this->report(
			array(
				'from' => '2026-03-10',
				'to'   => '2026-03-01',
			)
		);
		$this->assertSame( 400, $status );

		list( $status ) = $this->report(
			array(
				'from' => '2020-01-01',
				'to'   => '2026-01-01',
			)
		);
		$this->assertSame( 400, $status );

		list( $status, $data ) = $this->report(
			array(
				'from' => '2026-01-01',
				'to'   => '2026-12-31',
			)
		);
		$this->assertSame( 200, $status );
		$this->assertSame( 'month', $data['interval'], 'A year is shown by month.' );
	}
}
