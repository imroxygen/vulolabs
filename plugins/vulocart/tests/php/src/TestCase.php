<?php
/**
 * Shared base for VuloCart's tests.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * Builds products, carts, addresses and REST calls the way a shopper or admin would, through VuloCart's own services.
 * Each test runs in a database transaction that WordPress rolls back afterwards, so tests start from the same store.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * Settings as they were before the test.
	 *
	 * @var mixed
	 */
	private $saved_settings;

	/**
	 * Starts every test as a visitor with default settings, USD, no tax and free shipping everywhere.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->saved_settings = get_option( 'vulocart_settings', array() );
		wp_set_current_user( 0 );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 254 );

		$this->settings(
			array(
				'default_currency'         => 'USD',
				'default_tax_rate_percent' => 0,
				'prices_include_tax'       => array(),
				'flat_rate_shipping_cost'  => 0,
				// The store's own emails are tested on their own (test-store-settings.php).
				'store_emails'             => array(),
			)
		);
	}

	/**
	 * Puts the settings back.
	 *
	 * @return void
	 */
	public function tear_down() {
		update_option( 'vulocart_settings', $this->saved_settings );
		unset( $_SERVER['REMOTE_ADDR'] );
		parent::tear_down();
	}

	/**
	 * Changes some settings.
	 *
	 * @param array<string, mixed> $patch Keys to change.
	 * @return void
	 */
	protected function settings( array $patch ): void {
		update_option( 'vulocart_settings', array_merge( (array) get_option( 'vulocart_settings', array() ), $patch ) );
	}

	/**
	 * Signs in as a new administrator.
	 *
	 * @return int User id.
	 */
	protected function as_admin(): int {
		$id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $id );

		return $id;
	}

	/**
	 * A published product.
	 *
	 * @param float                $price Price.
	 * @param array<string, mixed> $data  Other fields (`type`, `meta`, `title`).
	 * @return \VuloCart\Product\Product
	 */
	protected function product( float $price, array $data = array() ) {
		return VuloCart()->product_service->create_product(
			$data + array(
				'type'     => 'physical',
				'title'    => 'Test product ' . wp_rand(),
				'status'   => 'published',
				'price'    => $price,
				'currency' => 'USD',
			)
		);
	}

	/**
	 * A cart holding some products.
	 *
	 * @param array<int, array{0: object, 1: int, 2?: array}> $lines Product, quantity, item data.
	 * @return string Cart token.
	 */
	protected function cart( array $lines ): string {
		$token = 'test-' . wp_generate_password( 16, false );

		VuloCart()->cart_service->get_or_create_cart( $token );

		foreach ( $lines as $line ) {
			VuloCart()->cart_service->add_item( $token, (int) $line[0]->id, (int) $line[1], null, $line[2] ?? array() );
		}

		return $token;
	}

	/**
	 * A complete address.
	 *
	 * @param string $country Country code.
	 * @param string $state   State code.
	 * @return array<string, string>
	 */
	protected function address( string $country = 'US', string $state = 'TX' ): array {
		return array(
			'full_name' => 'Pat Buyer',
			'address_1' => '1 Main Street',
			'city'      => 'Springfield',
			'state'     => $state,
			'postcode'  => '12345',
			'country'   => $country,
		);
	}

	/**
	 * What the checkout's Review step shows for a cart.
	 *
	 * @param string      $token   Cart token.
	 * @param array|null  $address Billing and shipping address.
	 * @param string|null $method  Shipping method id.
	 * @return array<string, mixed>
	 */
	protected function summary( string $token, ?array $address = null, ?string $method = null ): array {
		$address = $address ?? $this->address();

		return VuloCart()->order_review_service->build_summary( $token, $address, $address, $method, null, 'buyer@example.test' );
	}

	/**
	 * Places the order for a cart, the way the checkout does.
	 *
	 * @param string      $token          Cart token.
	 * @param array|null  $address        Billing and shipping address.
	 * @param string|null $method         Shipping method id.
	 * @param string|null $payment_method Payment method id.
	 * @return \VuloCart\Order\Order
	 */
	protected function place_order( string $token, ?array $address = null, ?string $method = null, ?string $payment_method = 'manual' ) {
		$address = $address ?? $this->address();

		return VuloCart()->order_service->create_from_cart( $token, 'buyer@example.test', 'Pat Buyer', null, null, $address, $address, $method, $payment_method, null );
	}

	/**
	 * Sends a REST request inside WordPress.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route after the namespace, e.g. `/coupons`.
	 * @param array<string, mixed> $params Parameters.
	 * @param string|null          $token  Cart token, sent as `X-Cart-Token`.
	 * @return array{0: int, 1: mixed} Status and data.
	 */
	protected function rest( string $method, string $route, array $params = array(), ?string $token = null ): array {
		$request = new \WP_REST_Request( $method, '/' . VuloCart()->rest_namespace . $route );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		if ( $token ) {
			$request->set_header( 'X-Cart-Token', $token );
		}

		$response = rest_do_request( $request );

		return array( $response->get_status(), $response->get_data() );
	}

	/**
	 * Creates a coupon through the admin REST route, as an administrator, and signs back out.
	 *
	 * @param array<string, mixed> $fields Coupon fields.
	 * @return array<string, mixed> The saved coupon.
	 */
	protected function coupon( array $fields ): array {
		$user = get_current_user_id();
		$this->as_admin();

		list( $status, $data ) = $this->rest( 'POST', '/coupons', $fields );

		wp_set_current_user( $user );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );

		return $data;
	}
}
