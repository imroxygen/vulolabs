<?php
/**
 * Stock of simple products, products that are not published, and the shipping choice an order must carry.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests set up and read rows directly.

use VuloCart\Application\ProductStock;
use VuloCart\Cart\Domain\CartItemRejected;
use VuloCart\Storefront\ProductView;

/**
 * What a shopper may buy, and what a sale does to stock.
 */
class Test_Product_Stock extends TestCase {

	/**
	 * A product whose stock is counted.
	 *
	 * @param int|null $quantity Units on hand.
	 * @param string   $status   Stock status.
	 * @param array    $data     Other product fields.
	 * @return object
	 */
	private function stocked( ?int $quantity, string $status = 'in_stock', array $data = array() ) {
		$data['meta'] = ( $data['meta'] ?? array() ) + array(
			'stock_management' => true,
			'stock_quantity'   => $quantity,
			'stock_status'     => $status,
		);

		return $this->product( 20, $data );
	}

	/**
	 * A product's stored stock count and status.
	 *
	 * @param int $id Product id.
	 * @return array{0: mixed, 1: mixed}
	 */
	private function stock( int $id ): array {
		global $wpdb;

		$meta = json_decode( $wpdb->get_var( $wpdb->prepare( "SELECT meta FROM {$wpdb->prefix}vulocart_products WHERE id = %d", $id ) ), true );

		return array( $meta['stock_quantity'], $meta['stock_status'] );
	}

	/**
	 * Adds to a cart over REST, as the storefront does.
	 *
	 * @param object $product  The product.
	 * @param int    $quantity Units.
	 * @param string $token    Cart token.
	 * @return array{0: int, 1: mixed}
	 */
	private function add( $product, int $quantity, string $token ): array {
		return $this->rest(
			'POST',
			'/cart/items',
			array(
				'product_id' => $product->id,
				'quantity'   => $quantity,
			),
			$token
		);
	}

	/**
	 * Places an order over REST.
	 *
	 * @param string $token  Cart token.
	 * @param array  $fields Fields to add or change.
	 * @return array{0: int, 1: mixed}
	 */
	private function order( string $token, array $fields = array() ): array {
		return $this->rest(
			'POST',
			'/orders',
			$fields + array(
				'customer_email'   => 'buyer@example.test',
				'payment_method'   => 'manual',
				'billing_address'  => $this->address(),
				'shipping_address' => $this->address(),
			),
			$token
		);
	}

	/**
	 * Exactly what is left can be bought, one more cannot, counting what is already in the cart.
	 */
	public function test_cannot_add_more_than_is_left() {
		$product = $this->stocked( 3 );

		$this->assertSame( 201, $this->add( $product, 2, 'stock-a' )[0] );

		list( $status, $data ) = $this->add( $product, 2, 'stock-a' );
		$this->assertSame( 409, $status );
		$this->assertStringContainsString( 'Only 3 of', $data['message'] );

		$this->assertSame( 201, $this->add( $product, 1, 'stock-a' )[0] );
	}

	/**
	 * Sold out by count or by status: refused, and shown as sold out in the shop.
	 */
	public function test_sold_out_is_refused_and_shown() {
		foreach ( array( $this->stocked( 0 ), $this->stocked( 5, 'out_of_stock' ) ) as $i => $product ) {
			list( $status, $data ) = $this->add( $product, 1, 'sold-out-' . $i );

			$this->assertSame( 409, $status );
			$this->assertStringContainsString( 'sold out', $data['message'] );
			$this->assertTrue( ProductView::make( $product, '' )['sold_out'] );
		}
	}

	/**
	 * Backorders, a count left empty and stock that is not tracked have no limit.
	 */
	public function test_no_limit_cases() {
		$products = array(
			$this->stocked( 0, 'backorder' ),
			$this->stocked( null ),
			$this->product(
				20,
				array(
					'meta' => array(
						'stock_management' => false,
						'stock_quantity'   => 0,
					),
				)
			),
		);

		foreach ( $products as $i => $product ) {
			$this->assertNull( ProductStock::units_left( $product ) );
			$this->assertSame( 201, $this->add( $product, 50, 'no-limit-' . $i )[0] );
		}
	}

	/**
	 * A cart line can be raised to what is left, not beyond; lowering it works even when it is already over.
	 */
	public function test_changing_quantity() {
		$product = $this->stocked( 3 );
		$token   = $this->cart( array( array( $product, 2 ) ) );
		$path    = '/cart/items/' . VuloCart()->cart_service->find_cart( $token )->items[0]->id;

		$this->assertSame( 409, $this->rest( 'PUT', $path, array( 'quantity' => 4 ), $token )[0] );
		$this->assertSame( 200, $this->rest( 'PUT', $path, array( 'quantity' => 3 ), $token )[0] );

		VuloCart()->product_service->bulk_update_stock( array( $product->id ), null, 1 );
		$this->assertSame( 200, $this->rest( 'PUT', $path, array( 'quantity' => 2 ), $token )[0] );
	}

	/**
	 * The last unit was sold while it sat in this cart: checkout refuses it and keeps the cart.
	 */
	public function test_checkout_rechecks_stock() {
		$product = $this->stocked( 1 );
		$token   = $this->cart( array( array( $product, 1 ) ) );
		$other   = $this->place_order( $this->cart( array( array( $product, 1 ) ) ) );
		VuloCart()->order_service->update_payment_status( $other->id, 'paid' );

		$this->assertSame( 409, $this->order( $token )[0] );
		$this->assertCount( 1, VuloCart()->cart_service->find_cart( $token )->items );
	}

	/**
	 * An order paid later (cash on delivery, a transfer) takes stock when it is paid, once.
	 */
	public function test_stock_is_taken_once_when_paid_later() {
		$product = $this->stocked( 5 );
		$order   = $this->place_order( $this->cart( array( array( $product, 2 ) ) ) );
		$this->assertSame( array( 5, 'in_stock' ), $this->stock( $product->id ), 'Nothing is taken before payment.' );

		foreach ( array( 'paid', 'pending', 'paid' ) as $status ) {
			VuloCart()->order_service->update_payment_status( $order->id, $status );
		}

		$this->assertSame( array( 3, 'in_stock' ), $this->stock( $product->id ) );
	}

	/**
	 * An order that is paid as it is placed takes stock then, and not again on a later payment event.
	 */
	public function test_stock_is_taken_when_paid_at_checkout() {
		$product = $this->stocked( 5 );
		$this->coupon(
			array(
				'code'        => 'ALLFREE',
				'amount_type' => 'percentage',
				'amount'      => 100,
			)
		);
		$token        = $this->cart( array( array( $product, 2 ) ) );
		list( $code ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'ALLFREE' ), $token );
		$this->assertSame( 200, $code );

		$order = $this->place_order( $token );
		$this->assertSame( 'paid', $order->payment_status );
		$this->assertSame( 3, $this->stock( $product->id )[0] );

		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );
		$this->assertSame( 3, $this->stock( $product->id )[0] );
	}

	/**
	 * Selling the last unit marks the product out of stock; a product on backorder stays on backorder.
	 */
	public function test_status_when_the_last_unit_sells() {
		$last      = $this->stocked( 1 );
		$backorder = $this->stocked( 1, 'backorder' );
		$order     = $this->place_order( $this->cart( array( array( $last, 1 ), array( $backorder, 3 ) ) ) );
		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );

		$this->assertSame( array( 0, 'out_of_stock' ), $this->stock( $last->id ) );
		$this->assertSame( array( 0, 'backorder' ), $this->stock( $backorder->id ) );
	}

	/**
	 * Saving an older copy of the order does not let its stock be taken twice.
	 */
	public function test_an_old_copy_of_the_order_cannot_take_stock_again() {
		$product = $this->stocked( 5 );
		$order   = clone $this->place_order( $this->cart( array( array( $product, 1 ) ) ) );
		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );

		$order->payment_status = 'paid';
		VuloCart()->order_service->apply_payment_result( $order );

		$this->assertSame( 4, $this->stock( $product->id )[0] );
	}

	/**
	 * Updating the orders table from 1.0.0 adds the column; orders that were already paid are settled, unpaid ones
	 * still take stock.
	 */
	public function test_upgrade_settles_paid_orders() {
		global $wpdb;

		$orders = $wpdb->prefix . 'vulocart_orders';
		$wpdb->query( "ALTER TABLE $orders DROP COLUMN stock_taken" ); // phpcs:ignore WordPress.DB -- fixed name, test database.

		$product = $this->stocked( 9 );
		$paid    = $this->place_order( $this->cart( array( array( $product, 1 ) ) ) );
		$unpaid  = $this->place_order( $this->cart( array( array( $product, 2 ) ) ) );
		$wpdb->update( $orders, array( 'payment_status' => 'paid' ), array( 'id' => $paid->id ) );

		update_option( \VuloCart\Order\Install::TABLE_SCHEMA_VERSION_OPTION, '1.0.0' );
		( new \VuloCart\Order\Install() )->maybe_create_tables();

		try {
			$this->assertSame( '', $wpdb->last_error );

			VuloCart()->order_service->update_payment_status( $paid->id, 'paid' );
			$this->assertSame( 9, $this->stock( $product->id )[0] );

			VuloCart()->order_service->update_payment_status( $unpaid->id, 'paid' );
			$this->assertSame( 7, $this->stock( $product->id )[0] );
		} finally {
			// Changing a table commits what the test wrote, so the usual rollback would leave these rows for the next run.
			foreach ( array( $paid->id, $unpaid->id ) as $id ) {
				$wpdb->delete( $orders, array( 'id' => $id ) );
				$wpdb->delete( $wpdb->prefix . 'vulocart_order_items', array( 'order_id' => $id ) );
			}

			$wpdb->delete( $wpdb->prefix . 'vulocart_products', array( 'id' => $product->id ) );
			$wpdb->query( 'COMMIT' );
		}
	}

	/**
	 * A module that keeps its own stock answers for its products; a bundle's contents are taken instead of the bundle.
	 */
	public function test_hooks_for_other_stock_keepers() {
		$own    = $this->stocked( 5 );
		$bundle = $this->stocked( 5 );
		$inside = $this->stocked( 9 );
		$calls  = array();

		add_filter(
			'vulocart_take_product_stock',
			static function ( $taken, $product_id, $quantity ) use ( $own, &$calls ) {
				$calls[] = array( $product_id, $quantity );

				return $taken || $product_id === (int) $own->id;
			},
			10,
			3
		);
		add_filter(
			'vulocart_order_item_stock_lines',
			static function ( $lines, $item ) use ( $bundle, $inside ) {
				return (int) $item->product_id === (int) $bundle->id ? array(
					array(
						'product_id' => $inside->id,
						'quantity'   => 2 * $item->quantity,
					),
				) : $lines;
			},
			10,
			2
		);

		$order = $this->place_order( $this->cart( array( array( $own, 1 ), array( $bundle, 2 ) ) ) );
		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );

		$this->assertSame( array( array( (int) $own->id, 1 ), array( (int) $inside->id, 4 ) ), $calls );
		$this->assertSame( 5, $this->stock( $own->id )[0] );
		$this->assertSame( 5, $this->stock( $bundle->id )[0] );
		$this->assertSame( 5, $this->stock( $inside->id )[0] );
	}

	/**
	 * Draft and archived products cannot be added, and the answer does not give their name away.
	 */
	public function test_unpublished_products_cannot_be_added() {
		foreach ( array( 'draft', 'archived' ) as $status ) {
			$product = $this->product(
				20,
				array(
					'status' => $status,
					'title'  => 'Secret launch',
				)
			);

			list( $code, $data ) = $this->add( $product, 1, 'unpublished-' . $status );
			$this->assertSame( 400, $code );
			$this->assertStringNotContainsString( 'Secret launch', $data['message'] );
		}
	}

	/**
	 * A product unpublished or deleted while it is in a cart: checkout refuses the cart.
	 */
	public function test_product_unpublished_or_deleted_while_in_a_cart() {
		$hidden  = $this->product( 20 );
		$deleted = $this->product( 20 );
		$first   = $this->cart( array( array( $hidden, 1 ) ) );
		$second  = $this->cart( array( array( $deleted, 1 ) ) );

		$hidden->status = 'draft';
		VuloCart()->service_container->make( \VuloCart\Domain\Product\ProductRepositoryInterface::class )->update( $hidden );
		VuloCart()->product_service->bulk_delete( array( $deleted->id ) );

		$this->assertSame( 409, $this->order( $first )[0] );
		$this->assertSame( 409, $this->order( $second )[0] );
	}

	/**
	 * Shipping that costs money cannot be skipped by leaving the method out or making one up.
	 */
	public function test_shipping_method_is_required_and_real() {
		$this->settings( array( 'flat_rate_shipping_cost' => 10 ) );
		$token = $this->cart( array( array( $this->product( 20 ), 1 ) ) );

		$this->assertSame( 409, $this->order( $token )[0] );
		$this->assertSame( 409, $this->order( $token, array( 'shipping_method' => 'made-up' ) )[0] );

		list( $status, $order ) = $this->order( $token, array( 'shipping_method' => 'flat_rate' ) );
		$this->assertSame( 201, $status );
		$this->assertSame( 30.0, (float) $order['total'] );
	}

	/**
	 * With free shipping on offer, an order that names no method is still accepted.
	 */
	public function test_free_shipping_needs_no_choice() {
		$this->assertSame( 201, $this->order( $this->cart( array( array( $this->product( 20 ), 1 ) ) ) )[0] );
	}

	/**
	 * In a zone, the flat rate is not on offer: the methods route given the address lists the zone's rate, which the
	 * order accepts and charges. Leaving the shipping address out prices the billing address, not the flat rate.
	 */
	public function test_zone_rate_from_methods_route_to_order() {
		$this->settings( array( 'flat_rate_shipping_cost' => 3 ) );
		$this->as_admin();
		list( , $zone ) = $this->rest(
			'POST',
			'/shipping/zones',
			array(
				'name'      => 'US',
				'countries' => 'US',
			)
		);
		$this->rest(
			'POST',
			'/shipping/zones/' . $zone['id'] . '/rates',
			array(
				'label'     => 'Courier',
				'base_cost' => 12,
			)
		);
		wp_set_current_user( 0 );

		$token             = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		list( , $methods ) = $this->rest(
			'GET',
			'/shipping/methods',
			array(
				'cart_token' => $token,
				'country'    => 'US',
				'state'      => 'TX',
			)
		);
		$this->assertCount( 1, $methods );
		$this->assertSame( 12.0, (float) $methods[0]['cost'] );

		$this->assertSame( 409, $this->order( $token, array( 'shipping_method' => 'flat_rate' ) )[0] );
		$this->assertSame(
			409,
			$this->order(
				$token,
				array(
					'shipping_method'  => 'flat_rate',
					'shipping_address' => array(),
				)
			)[0]
		);

		list( $status, $order ) = $this->order( $token, array( 'shipping_method' => $methods[0]['id'] ) );
		$this->assertSame( 201, $status );
		$this->assertSame( 32.0, (float) $order['total'] );
	}

	/**
	 * Nothing is charged for a shipping choice or a quantity the order would refuse.
	 */
	public function test_payment_intent_runs_the_same_checks() {
		$this->settings( array( 'flat_rate_shipping_cost' => 10 ) );
		$product = $this->stocked( 1 );
		$token   = $this->cart( array( array( $product, 1 ) ) );
		$intent  = array(
			'gateway'          => 'stripe',
			'billing_address'  => $this->address(),
			'shipping_address' => $this->address(),
		);

		list( $status, $data ) = $this->rest( 'POST', '/payment/intent', $intent, $token );
		$this->assertSame( 409, $status );
		$this->assertSame( 'vulocart_shipping_method_rejected', $data['code'] );

		VuloCart()->product_service->bulk_update_stock( array( $product->id ), 'out_of_stock', 0 );
		list( $status, $data ) = $this->rest( 'POST', '/payment/intent', $intent + array( 'shipping_method' => 'flat_rate' ), $token );
		$this->assertSame( 409, $status );
		$this->assertSame( 'vulocart_cart_item_rejected', $data['code'] );
	}

	/**
	 * A module can answer how many units are left, also for a product whose stock is not counted.
	 */
	public function test_module_limits_units() {
		$product = $this->product( 20 );
		$token   = $this->cart( array() );
		$limit   = static function ( $left, $asked ) use ( $product ) {
			return (int) $asked->id === (int) $product->id ? 2 : $left;
		};

		add_filter( 'vulocart_product_units_left', $limit, 10, 2 );

		$this->assertSame( 409, $this->add( $product, 3, $token )[0] );
		$this->assertLessThan( 300, $this->add( $product, 2, $token )[0] );
		$this->assertSame( 409, $this->add( $product, 1, $token )[0] );
		$this->assertNull( ProductStock::units_on_hand( $product ) );
	}

	/**
	 * A product made to order has no stock, whatever count it kept from when it was a Simple one.
	 */
	public function test_made_to_order_has_no_stock() {
		$product = $this->stocked( 0, 'out_of_stock', array( 'meta' => array( 'subtype' => 'standard' ) ) );
		$this->assertTrue( ProductStock::is_sold_out( $product ) );

		$product->meta['subtype'] = 'made_to_order';
		$this->assertFalse( ProductStock::is_sold_out( $product ) );
	}
}
