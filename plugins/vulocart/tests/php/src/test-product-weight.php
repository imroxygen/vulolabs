<?php
/**
 * A product's weight unit: weights are stored in kg, the unit is only how the merchant sees and types them.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Storefront\ProductView;

/**
 * The weight unit is kept with the product and used on the product page.
 */
class Test_Product_Weight extends TestCase {

	/**
	 * The editor saves kg plus the unit; an unknown unit is dropped.
	 */
	public function test_unit_is_kept_with_the_product() {
		$this->as_admin();

		list( $status, $data ) = $this->rest(
			'POST',
			'/products',
			array(
				'type'   => 'physical',
				'title'  => 'Kettlebell',
				'status' => 'published',
				'price'  => 40,
				'meta'   => array(
					'weight'      => '2.267962',
					'weight_unit' => 'lb',
				),
			)
		);
		$this->assertSame( 201, $status, wp_json_encode( $data ) );

		$product = VuloCart()->product_service->get_product( (int) $data['id'] );
		$this->assertSame( '2.267962', $product->meta['weight'], 'The weight stays in kg.' );
		$this->assertSame( 'lb', $product->meta['weight_unit'] );

		list( $status ) = $this->rest(
			'PUT',
			'/products/' . $product->id,
			array(
				'meta' => array(
					'weight'      => '1',
					'weight_unit' => 'stone',
				),
			)
		);
		$this->assertSame( 200, $status );
		$this->assertArrayNotHasKey( 'weight_unit', VuloCart()->product_service->get_product( $product->id )->meta );
	}

	/**
	 * The product page shows the weight in the product's unit, and in kg for products saved before units.
	 */
	public function test_product_page_shows_the_unit() {
		$in_pounds = $this->product(
			40,
			array(
				'meta' => array(
					'weight'      => '2.267962',
					'weight_unit' => 'lb',
				),
			)
		);
		$older     = $this->product( 40, array( 'meta' => array( 'weight' => '1.5' ) ) );

		$this->assertSame( '5 lb', ProductView::make_detail( $in_pounds, '' )['weight'] );
		$this->assertSame( '1.5 kg', ProductView::make_detail( $older, '' )['weight'] );
	}
}
