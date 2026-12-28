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

	/**
	 * A catalog too large for one page: two old products that run out, then 105 newer ones.
	 *
	 * @return void
	 */
	private function large_catalog(): void {
		foreach ( array(
			'Old and low'  => 2,
			'Old and gone' => 0,
		) as $title => $units ) {
			$this->product(
				10,
				array(
					'title' => $title,
					'meta'  => array(
						'stock_management' => true,
						'stock_quantity'   => $units,
					),
				)
			);
		}

		for ( $i = 1; $i <= 105; $i++ ) {
			$this->product( 10, array( 'title' => "Newer $i" ) );
		}

		$this->product(
			10,
			array(
				'type'  => 'digital',
				'title' => 'Has no stock',
			)
		);
	}

	/**
	 * Stock warnings cover the whole catalog, not only the newest products.
	 */
	public function test_stock_warnings_cover_every_product() {
		$this->large_catalog();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$data = $this->rest( 'GET', '/dashboard', array( 'range' => 7 ) )[1];

		$this->assertSame( 108, $data['catalog']['products'] );
		$this->assertSame( 1, $data['attention']['low_stock'] );
		$this->assertSame( 1, $data['attention']['out_of_stock'] );
		$this->assertSame( array( 'Old and gone', 'Old and low' ), array_column( $data['low_stock'], 'title' ) );
	}

	/**
	 * The stock list has every product once, over its pages, and finds an old one.
	 */
	public function test_the_stock_list_has_every_product() {
		$this->large_catalog();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$get = static function ( array $params ) {
			$request = new \WP_REST_Request( 'GET', '/' . VuloCart()->rest_namespace . '/inventory' );
			$request->set_query_params( $params );
			return rest_do_request( $request );
		};

		$titles = array();
		foreach ( array( 1, 2 ) as $page ) {
			// More than a page holds counts as a full page.
			$response = $get(
				array(
					'page'     => $page,
					'per_page' => 500,
				)
			);
			$this->assertEquals( array( 107, 2 ), array( $response->get_headers()['X-WP-Total'], $response->get_headers()['X-WP-TotalPages'] ) );
			$titles = array_merge( $titles, array_column( $response->get_data(), 'title' ) );
		}

		$this->assertCount( 107, array_unique( $titles ) );
		$this->assertContains( 'Old and gone', $titles );
		$this->assertNotContains( 'Has no stock', $titles );

		$found = $get( array( 'search' => 'old and LOW' ) )->get_data();
		$this->assertSame( array( 'Old and low' ), array_column( $found, 'title' ) );
		$this->assertTrue( $found[0]['low_stock'] );
	}
}
