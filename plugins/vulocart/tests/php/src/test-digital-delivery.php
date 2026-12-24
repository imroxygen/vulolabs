<?php
/**
 * Digital products: the shorter billing address, and pages of this site sold as Online access.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tests set up and read rows directly.

/**
 * Checkout of digital products and the Downloads module's locked pages.
 */
class Test_Digital_Delivery extends TestCase {

	/**
	 * Places an order through the REST route, as the checkout does.
	 *
	 * @param string $token   Cart token.
	 * @param array  $billing Billing address.
	 * @return array{0: int, 1: mixed}
	 */
	private function post_order( string $token, array $billing ): array {
		return $this->rest(
			'POST',
			'/orders',
			array(
				'customer_email'  => 'buyer@example.test',
				'billing_address' => $billing,
				'payment_method'  => 'manual',
			),
			$token
		);
	}

	/**
	 * Nothing to ship: a country is enough. Something to ship: the full address is still required.
	 */
	public function test_billing_only_address_for_digital() {
		$ebook = $this->product( 9, array( 'type' => 'digital' ) );

		list( $status, $data ) = $this->post_order( $this->cart( array( array( $ebook, 1 ) ) ), array( 'country' => 'DE' ) );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );

		list( $status ) = $this->post_order( $this->cart( array( array( $ebook, 1 ) ) ), array( 'postcode' => '10115' ) );
		$this->assertSame( 400, $status, 'The country is still needed, for tax.' );

		list( $status ) = $this->post_order( $this->cart( array( array( $ebook, 1 ), array( $this->product( 20 ), 1 ) ) ), array( 'country' => 'DE' ) );
		$this->assertSame( 400, $status, 'A cart with something to ship needs the full address.' );
	}

	/**
	 * Tax for a digital order comes from the country (and region) given.
	 */
	public function test_digital_tax_from_country() {
		VuloCart()->tax_service->rates()->insert(
			array(
				'country' => 'DE',
				'rate'    => 19,
				'name'    => 'MwSt',
			)
		);
		$token = $this->cart( array( array( $this->product( 100, array( 'type' => 'digital' ) ), 1 ) ) );

		$this->assertSame( 19.0, (float) $this->summary( $token, array( 'country' => 'DE' ) )['tax_amount'] );
	}

	/**
	 * A page sold as Online access, and a paid order granting it.
	 *
	 * @param string|null $url Access URL; the new page's permalink when null.
	 * @return array{0: int, 1: array<string, mixed>} Page id and the buyer's grant.
	 */
	private function sold_page( ?string $url = null ): array {
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Members area',
				'post_content' => 'The secret lesson.',
			)
		);
		$product = $this->product(
			15,
			array(
				'type' => 'digital',
				'meta' => array(
					'subtype'      => 'access',
					'type_details' => array( 'access_url' => $url ?? get_permalink( $page ) ),
				),
			)
		);
		$order   = $this->place_order( $this->cart( array( array( $product, 1 ) ) ) );
		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );

		$grants = VuloCart()->download_service->for_order( (int) $order->id );
		$this->assertCount( 1, $grants );

		return array( $page, $grants[0] );
	}

	/**
	 * The page's content as a visitor would see it.
	 *
	 * @param int $page Page id.
	 * @return string
	 */
	private function content_of( int $page ): string {
		$this->go_to( get_permalink( $page ) );
		$GLOBALS['post'] = get_post( $page ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );

		return (string) apply_filters( 'the_content', get_post_field( 'post_content', $page ) );
	}

	/**
	 * Someone given the page's address sees a notice; the buyer, through their link, sees the content.
	 */
	public function test_page_locked_until_opened_from_buyers_link() {
		list( $page, $grant ) = $this->sold_page();

		$this->assertStringNotContainsString( 'secret lesson', $this->content_of( $page ) );
		$this->assertStringContainsString( 'customers who bought access', $this->content_of( $page ) );
		$this->assertStringNotContainsString( 'secret lesson', get_the_excerpt( $page ) );

		VuloCart()->access_pages->remember( $grant );
		$this->assertStringContainsString( 'secret lesson', $this->content_of( $page ) );
	}

	/**
	 * Revoking the buyer's access locks the page again, cookie or not; a forged cookie never opens it.
	 */
	public function test_revoked_or_forged_access() {
		list( $page, $grant ) = $this->sold_page();
		$cookie               = \VuloCart\Downloads\Application\AccessPages::COOKIE . $page;

		VuloCart()->access_pages->remember( $grant );
		$this->assertTrue( VuloCart()->access_pages->can_view( $page ) );

		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'vulocart_download_grants', array( 'revoked' => 1 ), array( 'id' => (int) $grant['id'] ) );
		$this->assertFalse( VuloCart()->access_pages->can_view( $page ) );

		$wpdb->update( $wpdb->prefix . 'vulocart_download_grants', array( 'revoked' => 0 ), array( 'id' => (int) $grant['id'] ) );
		$_COOKIE[ $cookie ] = $grant['id'] . '.' . ( time() + 3600 ) . '.' . str_repeat( 'a', 64 );
		$this->assertFalse( VuloCart()->access_pages->can_view( $page ) );

		unset( $_COOKIE[ $cookie ] );
	}

	/**
	 * Editors always see the page; pages no product sells are untouched.
	 */
	public function test_editors_and_other_pages() {
		list( $page ) = $this->sold_page();
		$other        = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Public page.',
			)
		);

		$this->assertStringContainsString( 'Public page.', $this->content_of( $other ) );

		$this->as_admin();
		$this->assertStringContainsString( 'secret lesson', $this->content_of( $page ) );
	}

	/**
	 * A URL on another site is not a page of this site, so nothing here is locked.
	 */
	public function test_other_site_url_not_locked() {
		list( $page ) = $this->sold_page( 'https://courses.example.com/lesson-1' );

		$this->assertSame( 0, VuloCart()->access_pages->post_for_url( 'https://courses.example.com/lesson-1' ) );
		$this->assertStringContainsString( 'secret lesson', $this->content_of( $page ) );
	}

	/**
	 * The product page, and what a visitor can ask the REST API, never give away the file or the access link.
	 */
	public function test_links_are_not_public() {
		foreach ( array( 'download', 'access' ) as $kind ) {
			$product = $this->product(
				10,
				array(
					'type' => 'digital',
					'meta' => array(
						'subtype'      => $kind,
						'type_details' => array(
							'download_url'   => 'https://files.test/secret-file.zip',
							'download_files' => 'a | secret | | https://files.test/secret-more.zip',
							'access_url'     => 'https://club.test/secret-door',
							'download_limit' => 3,
						),
					),
				)
			);
			$view    = \VuloCart\Storefront\ProductView::make_detail( $product, 'https://store.test/shop/' );
			$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $view ), $kind );
			$this->assertContains( 'Download limit', array_column( $view['details'], 'key' ) );

			foreach ( array( '/products', '/products/' . $product->id ) as $route ) {
				$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $this->rest( 'GET', $route )[1] ), $kind . ' ' . $route );
			}
		}
	}

	/**
	 * A module can add files to a product: each gets its own link and count, once. Saving keeps a link as it was typed.
	 */
	public function test_several_files() {
		$this->as_admin();
		list( , $data ) = $this->rest(
			'POST',
			'/products',
			array(
				'type'  => 'digital',
				'title'  => 'Course pack',
				'status' => 'published',
				'price' => 10,
				'meta'  => array(
					'subtype'      => 'download',
					'type_details' => array(
						'download_url'   => 'https://files.test/My%20guide.pdf?sig=a%2Fb',
						'download_files' => "a | Extra | | https://files.test/My%20extra.pdf\n\n<b>b</b> | x | | y",
						'download_limit' => 2,
					),
				),
			)
		);
		$details        = $data['meta']['type_details'];
		$this->assertSame( 'https://files.test/My%20guide.pdf?sig=a%2Fb', $details['download_url'] );
		$this->assertSame( "a | Extra | | https://files.test/My%20extra.pdf\nb | x | | y", $details['download_files'] );

		$product = VuloCart()->product_service->get_product( (int) $data['id'] );
		$add     = static function ( $files ) {
			$files[] = array(
				'key'  => 'a',
				'name' => 'Extra',
				'ref'  => 'https://files.test/extra.pdf',
			);

			return $files;
		};
		add_filter( 'vulocart_digital_files', $add );

		$order = $this->place_order( $this->cart( array( array( $product, 1 ) ) ) );
		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );
		VuloCart()->download_service->grant_order( VuloCart()->order_service->get_order( $order->id ) );
		remove_filter( 'vulocart_digital_files', $add );

		$grants = VuloCart()->download_service->for_order( (int) $order->id );
		$this->assertSame( array( 'Course pack', 'Course pack: Extra' ), array_column( $grants, 'title' ) );
		$this->assertSame( array( '', 'a' ), array_column( $grants, 'file_key' ) );
		$this->assertSame( array( '2', '2' ), array_column( $grants, 'download_limit' ) );
		$this->assertNotSame( $grants[0]['token'], $grants[1]['token'] );
	}
}
