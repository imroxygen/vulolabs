<?php
/**
 * A product saved without a SKU gets one.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * SKUs are made from the product's slug and never repeat.
 */
class Test_Product_Sku extends TestCase {

	/**
	 * A new product gets a SKU from its name; one typed in is kept.
	 */
	public function test_new_product_gets_a_sku() {
		$this->as_admin();

		list( $status, $data ) = $this->rest( 'POST', '/products', array( 'type' => 'physical', 'title' => 'Blue Bottle', 'price' => 10 ) );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
		$this->assertSame( 'BLUE-BOTTLE', $data['sku'] );

		list( , $same_name ) = $this->rest( 'POST', '/products', array( 'type' => 'physical', 'title' => 'Blue Bottle', 'price' => 10 ) );
		$this->assertSame( 'blue-bottle-2', $same_name['slug'] );
		$this->assertSame( 'BLUE-BOTTLE-2', $same_name['sku'] );

		list( , $typed ) = $this->rest( 'POST', '/products', array( 'type' => 'physical', 'title' => 'Green Cup', 'sku' => 'GC-01', 'price' => 10 ) );
		$this->assertSame( 'GC-01', $typed['sku'] );
	}

	/**
	 * A product whose slug's SKU is already used by another one gets the next free number.
	 */
	public function test_sku_already_used() {
		$this->product( 5, array( 'title' => 'Mug', 'sku' => 'TEA-POT' ) );

		$product = $this->product( 5, array( 'title' => 'Tea pot' ) );
		$this->assertSame( 'TEA-POT-2', $product->sku );
	}

	/**
	 * An older product without a SKU gets one the next time it is saved, and keeps it.
	 */
	public function test_saving_an_old_product_fills_it_in() {
		add_filter( 'vulocart_generate_sku', '__return_false' );
		$product = $this->product( 5, array( 'title' => 'Old lamp' ) );
		remove_filter( 'vulocart_generate_sku', '__return_false' );
		$this->assertNull( $product->sku, 'The filter turns generating off.' );

		$this->as_admin();
		list( $status, $data ) = $this->rest( 'PUT', '/products/' . $product->id, array( 'price' => 6 ) );
		$this->assertSame( 200, $status, wp_json_encode( $data ) );
		$this->assertSame( 'OLD-LAMP', $data['sku'] );

		list( , $again ) = $this->rest( 'PUT', '/products/' . $product->id, array( 'title' => 'Old desk lamp' ) );
		$this->assertSame( 'OLD-LAMP', $again['sku'], 'A SKU it has stays.' );
	}

	/**
	 * The editor is told the SKU before saving, and it is the one the product then gets.
	 */
	public function test_suggestion_is_what_gets_saved() {
		$this->as_admin();
		$this->product( 5, array( 'title' => 'Red Scarf' ) );

		list( $status, $suggestion ) = $this->rest( 'GET', '/products/sku-suggestion', array( 'title' => 'Red Scarf' ) );
		$this->assertSame( 200, $status );
		$this->assertSame( 'RED-SCARF-2', $suggestion['sku'] );

		list( , $data ) = $this->rest( 'POST', '/products', array( 'type' => 'physical', 'title' => 'Red Scarf', 'price' => 10 ) );
		$this->assertSame( $suggestion['sku'], $data['sku'] );

		list( , $own ) = $this->rest( 'GET', '/products/sku-suggestion', array( 'title' => 'Red Scarf', 'id' => $data['id'] ) );
		$this->assertSame( 'RED-SCARF-2', $own['sku'], 'A product\'s own SKU does not count as taken.' );

		list( , $empty ) = $this->rest( 'GET', '/products/sku-suggestion', array( 'title' => '' ) );
		$this->assertSame( '', $empty['sku'] );
	}
}
