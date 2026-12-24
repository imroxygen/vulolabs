<?php
/**
 * Shipping zones: which zone an address falls in, how a rate is priced by weight, and the flat-rate fallback.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * Shipping module zones and rates.
 */
class Test_Shipping_Zones extends TestCase {

	/**
	 * Creates a zone through the admin route.
	 *
	 * @param array<string, mixed> $fields Zone fields.
	 * @return array<string, mixed>
	 */
	private function zone( array $fields ): array {
		$this->as_admin();
		list( $status, $data ) = $this->rest( 'POST', '/shipping/zones', $fields );
		wp_set_current_user( 0 );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );

		return $data;
	}

	/**
	 * Creates a rate in a zone through the admin route.
	 *
	 * @param int                  $zone_id Zone id.
	 * @param array<string, mixed> $fields  Rate fields.
	 * @return array<string, mixed>
	 */
	private function rate( int $zone_id, array $fields ): array {
		$this->as_admin();
		list( $status, $data ) = $this->rest( 'POST', '/shipping/zones/' . $zone_id . '/rates', $fields );
		wp_set_current_user( 0 );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );

		return $data;
	}

	/**
	 * The methods offered for a cart going to an address.
	 *
	 * @param string $token   Cart token.
	 * @param array  $address Address.
	 * @return array<string, float> Method id => cost.
	 */
	private function methods( string $token, array $address ): array {
		$cart     = VuloCart()->cart_service->find_cart( $token );
		$subtotal = (float) VuloCart()->cart_service->get_totals( $cart )['subtotal'];
		$service  = VuloCart()->shipping_service;
		$methods  = $service->get_available_methods( $service->context_for_cart( $cart, $address, $subtotal ) );

		return array_column( $methods, 'cost', 'id' );
	}

	/**
	 * A product weighing so many kilograms.
	 *
	 * @param float $price  Price.
	 * @param float $weight Weight.
	 * @return object
	 */
	private function heavy( float $price, float $weight ) {
		return $this->product( $price, array( 'meta' => array( 'weight' => $weight ) ) );
	}

	/**
	 * Inside a zone its rates replace the flat rate; base cost plus the weight above the band's minimum.
	 */
	public function test_zone_rate_priced_by_weight_replaces_flat_rate() {
		$this->settings( array( 'flat_rate_shipping_cost' => 7 ) );
		$zone = $this->zone(
			array(
				'name'      => 'New York',
				'countries' => 'us',
				'regions'   => 'US:NY',
			)
		);
		$rate = $this->rate(
			(int) $zone['id'],
			array(
				'label'                => 'Standard',
				'base_cost'            => 5,
				'cost_per_weight_unit' => 2,
			)
		);

		$token  = $this->cart( array( array( $this->heavy( 20, 1.5 ), 2 ) ) );
		$method = 'zone-rate-' . $rate['id'];

		$this->assertSame( array( $method => 11.0 ), $this->methods( $token, $this->address( 'US', 'NY' ) ) );

		$summary = $this->summary( $token, $this->address( 'US', 'NY' ), $method );
		$this->assertSame( 11.0, (float) $summary['shipping_cost'] );
		$this->assertSame( 51.0, (float) $summary['total'] );

		$order = $this->place_order( $token, $this->address( 'US', 'NY' ), $method );
		$this->assertSame( 11.0, (float) $order->shipping_cost );
		$this->assertSame( 51.0, (float) $order->total, 'The order charges what the Review step showed.' );
	}

	/**
	 * Outside every zone the flat rate applies; with no flat rate, shipping is free.
	 */
	public function test_outside_zones_flat_rate_applies() {
		$zone = $this->zone(
			array(
				'name'      => 'New York',
				'countries' => array( 'US' ),
				'regions'   => array( 'US:NY' ),
			)
		);
		$this->rate(
			(int) $zone['id'],
			array(
				'label'     => 'Standard',
				'base_cost' => 5,
			)
		);
		$token = $this->cart( array( array( $this->heavy( 20, 1 ), 1 ) ) );

		$this->settings( array( 'flat_rate_shipping_cost' => 7 ) );
		$this->assertSame( array( 'flat_rate' => 7.0 ), $this->methods( $token, $this->address( 'US', 'TX' ) ) );
		$this->assertSame( array( 'flat_rate' => 7.0 ), $this->methods( $token, $this->address( 'GB', '' ) ) );

		$this->settings( array( 'flat_rate_shipping_cost' => 0 ) );
		$this->assertSame( array( 'free' => 0.0 ), $this->methods( $token, $this->address( 'US', 'TX' ) ) );
	}

	/**
	 * Regions narrow only the country they name: "US, CA" with "US:NY" covers New York and all of Canada.
	 */
	public function test_regions_narrow_only_their_country() {
		$zones = VuloCart()->shipping_service->zones();
		$this->zone(
			array(
				'name'      => 'NY and Canada',
				'countries' => 'US, CA',
				'regions'   => 'US:NY',
			)
		);

		$this->assertNotNull( $zones->zone_for( 'US', 'NY' ) );
		$this->assertNotNull( $zones->zone_for( 'CA', 'ON' ) );
		$this->assertNotNull( $zones->zone_for( 'ca', 'qc' ), 'Codes are matched case-insensitively.' );
		$this->assertNull( $zones->zone_for( 'US', 'TX' ) );
		$this->assertNull( $zones->zone_for( 'US' ) );
	}

	/**
	 * When zones overlap, the one with the higher priority wins.
	 */
	public function test_priority() {
		$this->zone(
			array(
				'name'      => 'All US',
				'countries' => 'US',
				'priority'  => 1,
			)
		);
		$this->zone(
			array(
				'name'      => 'Texas',
				'countries' => 'US',
				'regions'   => 'US:TX',
				'priority'  => 5,
			)
		);

		$this->assertSame( 'Texas', VuloCart()->shipping_service->zones()->zone_for( 'US', 'TX' )['name'] );
		$this->assertSame( 'All US', VuloCart()->shipping_service->zones()->zone_for( 'US', 'CA' )['name'] );
	}

	/**
	 * Weight bands pick the rate; the per-unit cost counts from the band's minimum.
	 */
	public function test_weight_bands() {
		$zone  = $this->zone(
			array(
				'name'      => 'US',
				'countries' => 'US',
			)
		);
		$light = $this->rate(
			(int) $zone['id'],
			array(
				'label'      => 'Light',
				'base_cost'  => 4,
				'max_weight' => 5,
			)
		);
		$heavy = $this->rate(
			(int) $zone['id'],
			array(
				'label'                => 'Heavy',
				'base_cost'            => 10,
				'min_weight'           => 5,
				'cost_per_weight_unit' => 1.5,
			)
		);

		$small = $this->cart( array( array( $this->heavy( 10, 2 ), 1 ) ) );
		$big   = $this->cart( array( array( $this->heavy( 10, 4 ), 3 ) ) );

		$this->assertSame( array( 'zone-rate-' . $light['id'] => 4.0 ), $this->methods( $small, $this->address() ) );
		$this->assertSame( array( 'zone-rate-' . $heavy['id'] => 20.5 ), $this->methods( $big, $this->address() ) );
	}

	/**
	 * At or above the free-shipping amount, a rate costs nothing.
	 */
	public function test_free_shipping_threshold() {
		$zone = $this->zone(
			array(
				'name'      => 'US',
				'countries' => 'US',
			)
		);
		$rate = $this->rate(
			(int) $zone['id'],
			array(
				'label'                   => 'Standard',
				'base_cost'               => 6,
				'free_shipping_threshold' => 100,
			)
		);
		$id   = 'zone-rate-' . $rate['id'];

		$this->assertSame( array( $id => 6.0 ), $this->methods( $this->cart( array( array( $this->product( 99.99 ), 1 ) ) ), $this->address() ) );
		$this->assertSame( array( $id => 0.0 ), $this->methods( $this->cart( array( array( $this->product( 50 ), 2 ) ) ), $this->address() ) );
	}

	/**
	 * Nothing to ship: no shipping charged even when a method is sent.
	 */
	public function test_cart_with_nothing_to_ship() {
		$this->settings( array( 'flat_rate_shipping_cost' => 7 ) );
		$token = $this->cart( array( array( $this->product( 15, array( 'type' => 'digital' ) ), 1 ) ) );

		$order = $this->place_order( $token, null, 'flat_rate' );
		$this->assertSame( 0.0, (float) $order->shipping_cost );
		$this->assertSame( 15.0, (float) $order->total );
		$this->assertNull( $order->shipping_method );
	}

	/**
	 * Bad input is refused, and only administrators manage zones.
	 */
	public function test_validation_and_access() {
		list( $status ) = $this->rest(
			'POST',
			'/shipping/zones',
			array(
				'name'      => 'X',
				'countries' => 'US',
			)
		);
		$this->assertSame( 401, $status );

		$this->as_admin();

		list( $status ) = $this->rest(
			'POST',
			'/shipping/zones',
			array(
				'name'      => 'X',
				'countries' => 'not a code',
			)
		);
		$this->assertSame( 400, $status );

		list( $status ) = $this->rest(
			'POST',
			'/shipping/zones',
			array(
				'name'      => '',
				'countries' => 'US',
			)
		);
		$this->assertSame( 400, $status );

		list( , $zone ) = $this->rest(
			'POST',
			'/shipping/zones',
			array(
				'name'      => 'US',
				'countries' => 'US',
			)
		);

		list( $status, $data ) = $this->rest(
			'POST',
			'/shipping/zones/' . $zone['id'] . '/rates',
			array(
				'label'      => 'Bad band',
				'min_weight' => 10,
				'max_weight' => 2,
			)
		);
		$this->assertSame( 400, $status );
		$this->assertSame( 'vulocart_invalid_rate_weight', $data['code'] );
	}

	/**
	 * Deleting a zone deletes its rates.
	 */
	public function test_deleting_zone_deletes_rates() {
		$zone = $this->zone(
			array(
				'name'      => 'US',
				'countries' => 'US',
			)
		);
		$this->rate(
			(int) $zone['id'],
			array(
				'label'     => 'Standard',
				'base_cost' => 6,
			)
		);

		$this->as_admin();
		list( $status ) = $this->rest( 'DELETE', '/shipping/zones/' . $zone['id'] );
		$this->assertSame( 200, $status );
		$this->assertSame( array(), VuloCart()->shipping_service->zones()->list_rates( (int) $zone['id'] ) );
	}
}
