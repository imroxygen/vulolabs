<?php
/**
 * Addresses: postcodes must fit the country chosen.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Checkout\AddressService;

/**
 * Postcode formats, in the address check and at checkout.
 */
class Test_Address extends TestCase {

	/**
	 * A postcode is judged by the format of its own country; countries without one accept anything.
	 */
	public function test_postcode_fits_the_country() {
		$cases = array(
			array( 'US', '10001', true ),
			array( 'US', '10001-1234', true ),
			array( 'US', '700064', false ),
			array( 'IN', '700064', true ),
			array( 'IN', '10001', false ),
			array( 'GB', 'sw1a 1aa', true ),
			array( 'GB', '12345', false ),
			array( 'CA', 'K1A0B1', true ),
			array( 'NL', '1012 AB', true ),
			array( 'JP', '１００－０００１', true ),
			array( 'SA', '١٢٣٤٥', true ),
			array( 'HK', 'anything', true ),
			array( 'US', '', true ),
		);

		foreach ( $cases as list( $country, $postcode, $valid ) ) {
			$this->assertSame( $valid, AddressService::is_valid_postcode( $postcode, $country ), "$country $postcode" );
		}
	}

	/**
	 * `vulocart_address_country_rules` can add, change or remove a format.
	 */
	public function test_formats_can_be_filtered() {
		$filter = static function ( $rules ) {
			$rules['postcode']['IE'] = '^[A-Z]\d{2} ?[A-Z\d]{4}$';
			unset( $rules['postcode']['US'] );

			return $rules;
		};
		add_filter( 'vulocart_address_country_rules', $filter );

		$this->assertTrue( AddressService::is_valid_postcode( 'D02 X285', 'IE' ) );
		$this->assertFalse( AddressService::is_valid_postcode( 'Dublin 2', 'IE' ) );
		$this->assertTrue( AddressService::is_valid_postcode( '700064', 'US' ) );

		remove_filter( 'vulocart_address_country_rules', $filter );
	}

	/**
	 * The order and the payment for it are both refused when a postcode does not fit, before anything is charged.
	 */
	public function test_checkout_refuses_postcode_of_another_country() {
		$token  = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$wrong  = array( 'postcode' => '700064' ) + $this->address( 'US', 'NY' );
		$params = array(
			'customer_email'   => 'buyer@example.test',
			'payment_method'   => 'manual',
			'billing_address'  => $wrong,
			'shipping_address' => $wrong,
		);

		list( $status, $data ) = $this->rest( 'POST', '/orders', $params, $token );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_invalid_billing_address', $data['code'] );
		$this->assertStringContainsString( 'postcode', $data['message'] );

		list( $status, $data ) = $this->rest( 'POST', '/orders', array( 'billing_address' => $this->address( 'US', 'NY' ) ) + $params, $token );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_invalid_shipping_address', $data['code'] );

		list( $status, $data ) = $this->rest( 'POST', '/payment/intent', array( 'gateway' => 'stripe' ) + $params, $token );
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_invalid_billing_address', $data['code'] );

		$request = new \WP_REST_Request( 'POST', '/' . VuloCart()->rest_namespace . '/address/validate' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $wrong ) );
		$data = rest_do_request( $request )->get_data();
		$this->assertFalse( $data['valid'] );
		$this->assertSame( array( 'postcode' ), $data['invalid_fields'] );

		$params['billing_address']  = $this->address( 'US', 'NY' );
		$params['shipping_address'] = $this->address( 'US', 'NY' );

		list( $status, $data ) = $this->rest( 'POST', '/orders', $params, $token );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
	}
}
