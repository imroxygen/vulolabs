<?php
/**
 * Product variants: each variant's price, stock and weight, and the checks that stop a sale the stock can't cover.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests set up and read rows directly.

use VuloCart\Cart\CartItemRejected;

/**
 * Product Variants module.
 */
class Test_Product_Variants extends TestCase {

	/**
	 * A Variable product with sizes S (10.00, 3 in stock, 2.5 kg) and M (12.00, sold out).
	 *
	 * @return array{0: object, 1: array<string, int>} The product, and variant ids by key.
	 */
	private function tshirt(): array {
		$product = $this->product( 0, array( 'meta' => array( 'subtype' => 'variable' ) ) );

		$this->as_admin();
		list( $status, $data ) = $this->rest(
			'POST',
			'/products/' . $product->id . '/variant-setup',
			array(
				'variants_config' => array(
					'options'  => array(
						array(
							'id'      => 'size',
							'name'    => 'Size',
							'show_as' => 'dropdown',
							'values'  => array(
								array(
									'id'    => 's',
									'label' => 'S',
								),
								array(
									'id'    => 'm',
									'label' => 'M',
								),
							),
						),
					),
					'variants' => array(
						array(
							'key'    => 's',
							'price'  => 10,
							'stock'  => 3,
							'weight' => 2.5,
						),
						array(
							'key'   => 'm',
							'price' => 12,
							'stock' => 0,
						),
					),
				),
			)
		);
		$this->assertSame( 200, $status, wp_json_encode( $data ) );

		list( , $variants ) = $this->rest( 'GET', '/products/' . $product->id . '/product-variants' );
		wp_set_current_user( 0 );

		return array( VuloCart()->product_service->get_product( $product->id ), array_column( $variants, 'id', 'key' ) );
	}

	/**
	 * The stock left of a variant.
	 *
	 * @param int $id Variant id.
	 * @return int|null
	 */
	private function stock( int $id ): ?int {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( "SELECT stock_quantity FROM {$wpdb->prefix}vulocart_product_variants WHERE id = %d", $id ) );

		return null === $value ? null : (int) $value;
	}

	/**
	 * The product's own price becomes its lowest variant price; shoppers see the range, lowest – highest.
	 */
	public function test_product_price_is_lowest_variant() {
		list( $product ) = $this->tshirt();

		$this->assertSame( 10.0, (float) $product->price );

		$view = \VuloCart\Storefront\ProductView::make( $product, '' );
		$this->assertSame( array( 10.0, 12.0 ), array( (float) $view['amount'], (float) $view['to_amount'] ) );
	}

	/**
	 * The line is priced and weighed by its variant.
	 */
	public function test_line_uses_variant_price_and_weight() {
		list( $product, $ids ) = $this->tshirt();
		$token                 = $this->cart( array( array( $product, 2, array( 'variant_id' => $ids['s'] ) ) ) );

		$item = VuloCart()->cart_service->find_cart( $token )->items[0];
		$this->assertSame( 10.0, (float) $item->unit_price );
		$this->assertSame( 2.5, (float) $item->meta['variant_weight'] );

		$context = VuloCart()->shipping_service->context_for_cart( VuloCart()->cart_service->find_cart( $token ), $this->address(), 20.0 );
		$this->assertSame( 5.0, (float) $context['cart_weight'] );

		$this->assertSame( 20.0, (float) $this->place_order( $token )->total );
	}

	/**
	 * No variant chosen: refused.
	 */
	public function test_variant_required() {
		list( $product ) = $this->tshirt();

		$this->expectException( CartItemRejected::class );
		$this->cart( array( array( $product, 1 ) ) );
	}

	/**
	 * A sold-out variant: refused.
	 */
	public function test_sold_out_variant_refused() {
		list( $product, $ids ) = $this->tshirt();

		$this->expectException( CartItemRejected::class );
		$this->cart( array( array( $product, 1, array( 'variant_id' => $ids['m'] ) ) ) );
	}

	/**
	 * More than the stock: refused.
	 */
	public function test_more_than_stock_refused() {
		list( $product, $ids ) = $this->tshirt();

		$this->expectException( CartItemRejected::class );
		$this->cart( array( array( $product, 4, array( 'variant_id' => $ids['s'] ) ) ) );
	}

	/**
	 * Stock is taken when the order is paid, and only once even if payment is recorded again.
	 */
	public function test_stock_taken_once_when_paid() {
		list( $product, $ids ) = $this->tshirt();
		$order                 = $this->place_order( $this->cart( array( array( $product, 2, array( 'variant_id' => $ids['s'] ) ) ) ) );

		$this->assertSame( 3, $this->stock( $ids['s'] ), 'Nothing is taken before payment.' );

		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );
		$this->assertSame( 1, $this->stock( $ids['s'] ) );

		VuloCart()->order_service->update_payment_status( $order->id, 'pending' );
		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );
		$this->assertSame( 1, $this->stock( $ids['s'] ), 'Paying again does not take stock again.' );
	}

	/**
	 * A physical product that comes without a kind (an import, the API) is a Simple one, not Variable without variants.
	 */
	public function test_products_without_a_kind() {
		$make = static fn( $type, $meta ) => VuloCart()->product_service->create_product(
			array(
				'type'  => $type,
				'title' => 'Mug',
				'meta'  => $meta,
			)
		)->meta['subtype'] ?? '';

		$this->assertSame( 'standard', $make( 'physical', array() ) );
		$this->assertSame( 'variable', $make( 'physical', array( 'subtype' => 'variable' ) ) );
		$this->assertSame( '', $make( 'digital', array() ) );
	}
}
