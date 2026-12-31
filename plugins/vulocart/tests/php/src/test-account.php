<?php
/**
 * The customer account: saved addresses, personal data export and erasure, and the cached page links.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * Customer module routes, Privacy and the block page cache.
 */
class Test_Account extends TestCase {

	/**
	 * A full address for the account routes.
	 *
	 * @param array<string, string> $patch Changes.
	 * @return array<string, string>
	 */
	private function saved( array $patch = array() ): array {
		return $patch + $this->address() + array( 'label' => 'Home' );
	}

	/**
	 * Signs in as a new customer.
	 *
	 * @return int User id.
	 */
	private function as_customer(): int {
		$id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $id );

		return $id;
	}

	/**
	 * A customer adds, edits, defaults and deletes their own addresses.
	 */
	public function test_customer_manages_addresses() {
		list( $status ) = $this->rest( 'GET', '/customer/me/addresses' );
		$this->assertSame( 401, $status );

		$this->as_customer();

		list( $status, $home ) = $this->rest( 'POST', '/customer/me/addresses', $this->saved( array( 'is_default_shipping' => true ) ) );
		$this->assertSame( 201, $status, wp_json_encode( $home ) );

		list( , $work ) = $this->rest(
			'POST',
			'/customer/me/addresses',
			$this->saved(
				array(
					'label'               => 'Work',
					'is_default_shipping' => true,
				)
			)
		);

		list( , $list ) = $this->rest( 'GET', '/customer/me/addresses' );
		$defaults       = array_column( $list, 'is_default_shipping', 'label' );
		$this->assertSame( 1, (int) $defaults['Work'] );
		$this->assertSame( 0, (int) $defaults['Home'], 'Only one default shipping address.' );

		list( $status, $edited ) = $this->rest( 'PATCH', '/customer/me/addresses/' . $home['id'], array( 'city' => 'Shelbyville' ) );
		$this->assertSame( 200, $status );
		$this->assertSame( 'Shelbyville', $edited['city'] );

		list( $status ) = $this->rest( 'DELETE', '/customer/me/addresses/' . $work['id'] );
		$this->assertSame( 200, $status );
		list( , $list ) = $this->rest( 'GET', '/customer/me/addresses' );
		$this->assertSame( array( 'Home' ), array_column( $list, 'label' ) );
	}

	/**
	 * An address missing a required field, or an edit clearing one, is refused.
	 */
	public function test_incomplete_addresses_refused() {
		$this->as_customer();

		list( $status, $data ) = $this->rest( 'POST', '/customer/me/addresses', $this->saved( array( 'city' => '' ) ) );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_invalid_address', $data['code'] );

		list( , $home ) = $this->rest( 'POST', '/customer/me/addresses', $this->saved() );
		list( $status ) = $this->rest( 'PATCH', '/customer/me/addresses/' . $home['id'], array( 'postcode' => ' ' ) );
		$this->assertSame( 400, $status );
	}

	/**
	 * The state and the postcode are only required in the countries that use them.
	 */
	public function test_state_and_postcode_follow_the_country() {
		$this->as_customer();

		$cases = array(
			array( 'DE', '', '10115', 201 ),
			array( 'NL', '', '', 400 ),
			array( 'HK', '', '', 201 ),
			array( 'AE', 'DU', '', 201 ),
			array( 'AE', '', '', 400 ),
			array( 'US', '', '10001', 400 ),
			array( 'US', 'NY', '700064', 400 ),
			array( 'IN', 'WB', '700064', 201 ),
		);

		foreach ( $cases as list( $country, $state, $postcode, $expected ) ) {
			$address = array(
				'country'  => $country,
				'state'    => $state,
				'postcode' => $postcode,
			);

			list( $status, $saved ) = $this->rest( 'POST', '/customer/me/addresses', $this->saved( $address ) );
			$this->assertSame( $expected, $status, $country );

			$service = VuloCart()->address_service;
			$this->assertSame( 201 === $expected, $service->validate( $service->sanitize( $this->saved( $address ) ) ), $country );

			// An edit is judged by the country of the saved address.
			if ( 'DE' === $country ) {
				list( $status ) = $this->rest( 'PATCH', '/customer/me/addresses/' . $saved['id'], array( 'state' => '' ) );
				$this->assertSame( 200, $status );
				list( $status ) = $this->rest( 'PATCH', '/customer/me/addresses/' . $saved['id'], array( 'postcode' => '' ) );
				$this->assertSame( 400, $status );
			}
		}
	}

	/**
	 * Nobody can edit or delete someone else's address.
	 */
	public function test_other_customers_addresses_untouchable() {
		$owner          = $this->as_customer();
		list( , $mine ) = $this->rest( 'POST', '/customer/me/addresses', $this->saved() );

		$this->as_customer();
		list( $status ) = $this->rest( 'PATCH', '/customer/me/addresses/' . $mine['id'], array( 'city' => 'Hacked' ) );
		$this->assertSame( 404, $status );

		$this->rest( 'DELETE', '/customer/me/addresses/' . $mine['id'] );

		wp_set_current_user( $owner );
		list( , $list ) = $this->rest( 'GET', '/customer/me/addresses' );
		$this->assertSame( array( (int) $mine['id'] ), array_map( 'intval', array_column( $list, 'id' ) ), 'Still there, unchanged.' );
		$this->assertSame( 'Springfield', $list[0]['city'] );
	}

	/**
	 * A signed-in shopper's checkout address is saved to their address book once, as the default; a guest's is not.
	 */
	public function test_checkout_saves_address() {
		$order = function ( ?int $user ) {
			VuloCart()->order_service->create_from_cart( $this->cart( array( array( $this->product( 10 ), 1 ) ) ), 'buyer@example.test', 'Pat Buyer', null, $user, $this->address(), $this->address(), null, 'manual', null );
		};

		$order( null );
		$guest = VuloCart()->customer_service->get_by_email( 'buyer@example.test' );
		$this->assertSame( array(), VuloCart()->customer_service->list_addresses( (int) $guest->id ) );

		$user = $this->as_customer();
		$order( $user );
		$order( $user );

		list( , $list ) = $this->rest( 'GET', '/customer/me/addresses' );
		$this->assertCount( 1, $list );
		$this->assertSame( 1, (int) $list[0]['is_default_billing'] );
		$this->assertSame( 1, (int) $list[0]['is_default_shipping'] );

		// Orders placed before addresses were saved fill an empty address book once.
		VuloCart()->customer_service->delete_address( (int) $list[0]['id'], (int) $list[0]['customer_id'] );
		delete_user_meta( $user, \VuloCart\Customer\CustomerService::ADDRESSES_IMPORTED_USER_META_KEY );
		list( , $list ) = $this->rest( 'GET', '/customer/me/addresses' );
		$this->assertCount( 1, $list );
		VuloCart()->customer_service->delete_address( (int) $list[0]['id'], (int) $list[0]['customer_id'] );
		$this->assertSame( array(), $this->rest( 'GET', '/customer/me/addresses' )[1], 'Not refilled once emptied.' );
	}

	/**
	 * The export holds the customer's orders; erasure removes their record and keeps their orders.
	 */
	public function test_personal_data_export_and_erase() {
		$email = 'buyer@example.test';
		$order = $this->place_order( $this->cart( array( array( $this->product( 12 ), 2 ) ) ) );
		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );

		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$export    = call_user_func( $exporters['vulocart-orders']['callback'], $email, 1 );
		$this->assertCount( 1, $export['data'] );
		$values = array_column( $export['data'][0]['data'], 'value', 'name' );
		$this->assertSame( $order->order_number, $values['Order number'] );

		$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$result  = call_user_func( $erasers['vulocart']['callback'], $email, 1 );
		$this->assertTrue( $result['items_retained'] );
		$this->assertSame( $email, VuloCart()->order_service->get_order( $order->id )->customer_email, 'Orders are kept by default.' );

		add_filter( 'vulocart_privacy_erase_order_data', '__return_true' );
		VuloCart()->order_service->update_fulfillment_status( $order->id, 'completed' );
		call_user_func( $erasers['vulocart']['callback'], $email, 1 );
		remove_filter( 'vulocart_privacy_erase_order_data', '__return_true' );

		$erased = VuloCart()->order_service->get_order( $order->id );
		$this->assertEmpty( $erased->customer_email );
		$this->assertSame( 24.0, (float) $erased->total, 'The sale itself stays.' );
	}

	/**
	 * An order shows its buyer what the page needs: pictures, what a coupon took off and where the bill goes. A guest
	 * with the order's token sees the same picture.
	 */
	public function test_order_shows_pictures_and_discount() {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$mug   = $this->product( 12, array( 'meta' => array( 'featured_image' => array( 'id' => $image ) ) ) );
		$order = $this->place_order( $this->cart( array( array( $mug, 2 ), array( $this->product( 5 ), 1 ) ) ) );

		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'vulocart_orders', array( 'total' => 19 ), array( 'id' => $order->id ) );

		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'buyer@example.test' ) ) );
		list( $status, $shown ) = $this->rest( 'GET', '/customer/me/orders/' . $order->order_number );

		$this->assertSame( 200, $status );
		$this->assertSame( array( wp_get_attachment_image_url( $image, 'thumbnail' ), null ), array_column( $shown['items'], 'image' ) );
		$this->assertSame( 10.0, (float) $shown['discount_total'] );
		$this->assertArrayHasKey( 'shipping_label', $shown );

		list( , $list ) = $this->rest( 'GET', '/customer/me/orders' );
		$this->assertNotEmpty( $list[0]['items'][0]['image'] );

		wp_set_current_user( 0 );
		list( , $tracked ) = $this->rest(
			'GET',
			'/orders/track',
			array(
				'order_number' => $order->order_number,
				'access_token' => $order->access_token,
			)
		);
		$this->assertSame( $shown['items'][0]['image'], $tracked['items'][0]['image'] );
	}

	/**
	 * Every tab says which icon it has; a module's tab may leave it out.
	 */
	public function test_tabs_carry_an_icon() {
		$this->as_customer();

		$add = fn( $tabs ) => array_merge(
			$tabs,
			array(
				array(
					'id'    => 'plain',
					'label' => 'Plain',
				),
			)
		);

		add_filter( 'vulocart_account_tabs', $add );
		list( , $account ) = $this->rest( 'GET', '/customer/me/account' );
		remove_filter( 'vulocart_account_tabs', $add );

		$icons = array_column( $account['tabs'], 'icon', 'id' );
		$this->assertSame( 'package', $icons['orders'] );
		$this->assertSame( '', $icons['plain'] );
	}

	/**
	 * Saving or deleting a page drops every cached block page URL.
	 */
	public function test_page_url_cache_cleared() {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:vulocart/product-compare /-->',
			)
		);

		$this->assertSame( get_permalink( $page ), VuloCart()->storefront->url_for_block( 'vulocart/product-compare' ) );

		wp_delete_post( $page, true );
		$this->assertSame( '', VuloCart()->storefront->url_for_block( 'vulocart/product-compare' ) );
	}
}
