<?php
/**
 * Product addresses: pretty on a shop page, `?product=` where a pretty address would not resolve.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Storefront\Permalinks;

/**
 * The address the product editor's View button and the shop's product links use.
 */
class Test_Permalinks extends TestCase {

	/**
	 * A product's address on a site whose shop is the given post.
	 *
	 * @param string $post_type `page` or `post`.
	 * @return array{0: string, 1: int} The address of product 12, and the shop's id.
	 */
	private function address_with_shop( string $post_type ): array {
		$shop = self::factory()->post->create(
			array(
				'post_type'    => $post_type,
				'post_name'    => 'shop',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:vulocart/product-collection /-->',
			)
		);

		return array( Permalinks::product_url( 12, 'clay-cup', VuloCart()->storefront->shop_url() ), $shop );
	}

	/**
	 * With pretty permalinks the product sits under the shop page.
	 */
	public function test_pretty_address_on_the_shop_page() {
		$this->set_permalink_structure( '/%postname%/' );

		$this->assertSame( home_url( '/shop/clay-cup/' ), $this->address_with_shop( 'page' )[0] );
	}

	/**
	 * With plain permalinks (`/?page_id=5`) there is no path to build on.
	 */
	public function test_plain_permalinks_use_the_product_id() {
		$this->set_permalink_structure( '' );

		list( $address, $shop ) = $this->address_with_shop( 'page' );
		$this->assertSame( add_query_arg( 'product', 12, get_permalink( $shop ) ), $address );
	}

	/**
	 * A shop in a post cannot be found by the page rewrite rule, so it gets the id form too.
	 */
	public function test_shop_in_a_post_uses_the_product_id() {
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );

		list( $address, $shop ) = $this->address_with_shop( 'post' );
		$this->assertSame( add_query_arg( 'product', 12, get_permalink( $shop ) ), $address );
	}
}
