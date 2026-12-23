<?php
/**
 * Online payments: an order is only paid by a payment made for it, in full, once.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * Stripe and PayPal checkouts, with both services answered by this class instead of the network.
 */
class Test_Payments extends TestCase {

	/**
	 * Payments the fake Stripe and PayPal know, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $payments = array();

	/**
	 * Requests sent, as `METHOD path`.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * What PayPal says about the money.
	 *
	 * @var string
	 */
	private $paypal_capture = 'COMPLETED';

	/**
	 * Switches both gateways on and answers their API calls.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->settings(
			array(
				'enable_stripe'           => true,
				'stripe_publishable_key'  => 'pk_test',
				'stripe_secret_key'       => 'sk_test',
				'stripe_webhook_secret'   => 'whsec_test',
				'enable_paypal'           => true,
				'paypal_client_id'        => 'client',
				'paypal_client_secret'    => 'secret',
				'paypal_webhook_id'       => 'hook',
				'flat_rate_shipping_cost' => 5,
			)
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Plays Stripe and PayPal.
	 *
	 * @param mixed  $response Unused.
	 * @param array  $args     Request.
	 * @param string $url      URL.
	 * @return mixed
	 */
	public function answer( $response, $args, $url ) {
		$path             = (string) wp_parse_url( $url, PHP_URL_PATH );
		$this->requests[] = $args['method'] . ' ' . $path;

		if ( false !== strpos( $url, 'api.stripe.com' ) ) {
			if ( '/v1/payment_intents' === $path ) {
				parse_str( $args['body'], $body );
				$id                    = 'pi_' . wp_generate_password( 12, false );
				$this->payments[ $id ] = $this->stripe( $id, (int) $body['amount'], $body['currency'], 'pm_3ds' === ( $body['payment_method'] ?? '' ) ? 'requires_action' : 'succeeded' );
			} else {
				$id = basename( $path );
			}

			return $this->json( $this->payments[ $id ] );
		}

		if ( false !== strpos( $path, 'oauth2' ) ) {
			return $this->json( array( 'access_token' => 'token' ) );
		}

		if ( '/v2/checkout/orders' === $path ) {
			$id                    = 'PP' . wp_generate_password( 12, false );
			$this->payments[ $id ] = json_decode( $args['body'], true )['purchase_units'][0]['amount'];

			return $this->json(
				array(
					'id'     => $id,
					'status' => 'CREATED',
				)
			);
		}

		if ( false !== strpos( $path, 'verify-webhook-signature' ) ) {
			return $this->json( array( 'verification_status' => 'SUCCESS' ) );
		}

		$id = 'GET' === $args['method'] ? basename( $path ) : basename( dirname( $path ) );

		return $this->json(
			array(
				'id'             => $id,
				'status'         => 'COMPLETED',
				'purchase_units' => array(
					array(
						'payments' => array(
							'captures' => array(
								array(
									'status' => $this->paypal_capture,
									'amount' => $this->payments[ $id ],
								),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * A PaymentIntent as Stripe returns it.
	 *
	 * @param string $id       Intent id.
	 * @param int    $cents    Amount.
	 * @param string $currency Currency.
	 * @param string $status   Status.
	 * @return array<string, mixed>
	 */
	private function stripe( string $id, int $cents, string $currency = 'usd', string $status = 'succeeded' ): array {
		return array(
			'id'              => $id,
			'amount'          => $cents,
			'amount_received' => 'succeeded' === $status ? $cents : 0,
			'currency'        => $currency,
			'status'          => $status,
			'client_secret'   => $id . '_secret',
		);
	}

	/**
	 * A 200 JSON response.
	 *
	 * @param array $data Body.
	 * @return array
	 */
	private function json( array $data ): array {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $data ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * The checkout's first payment request, with what prices the cart.
	 *
	 * @param string $token   Cart token.
	 * @param array  $payment `payment_data`.
	 * @param string $gateway Gateway id.
	 * @return array{0: int, 1: mixed}
	 */
	private function start( string $token, array $payment = array( 'payment_method_id' => 'pm_ok' ), string $gateway = 'stripe' ): array {
		return $this->rest(
			'POST',
			'/payment/intent',
			array(
				'gateway'          => $gateway,
				'billing_address'  => $this->address(),
				'shipping_address' => $this->address(),
				'shipping_method'  => 'flat_rate',
				'customer_email'   => 'buyer@example.test',
				'payment_data'     => $payment,
			),
			$token
		);
	}

	/**
	 * The checkout's second payment request, after 3-D Secure or PayPal's window. As the storefront sends it: nothing
	 * but the payment.
	 *
	 * @param string $token   Cart token.
	 * @param array  $payment `payment_data`.
	 * @param string $gateway Gateway id.
	 * @return array{0: int, 1: mixed}
	 */
	private function finish( string $token, array $payment, string $gateway = 'stripe' ): array {
		return $this->rest(
			'POST',
			'/payment/intent',
			array(
				'gateway'      => $gateway,
				'payment_data' => $payment,
			),
			$token
		);
	}

	/**
	 * Places the order with a payment.
	 *
	 * @param string $token   Cart token.
	 * @param string $payment Payment id.
	 * @param string $method  Payment method sent.
	 * @return array{0: int, 1: mixed}
	 */
	private function order( string $token, string $payment, string $method = 'stripe' ): array {
		return $this->rest(
			'POST',
			'/orders',
			array(
				'customer_email'    => 'buyer@example.test',
				'billing_address'   => $this->address(),
				'shipping_address'  => $this->address(),
				'shipping_method'   => 'flat_rate',
				'payment_method'    => $method,
				'payment_intent_id' => $payment,
			),
			$token
		);
	}

	/**
	 * A cart with one new product, paid for with a card.
	 *
	 * @param float $price Price before the $5 shipping.
	 * @return array{0: string, 1: string} Cart token and payment id.
	 */
	private function paid_cart( float $price ): array {
		$token                 = $this->cart( array( array( $this->product( $price ), 1 ) ) );
		list( $status, $data ) = $this->start( $token );
		$this->assertSame( 200, $status, wp_json_encode( $data ) );
		$this->assertSame( 'captured', $data['status'] );

		return array( $token, $data['gateway_transaction_id'] );
	}

	/**
	 * The stored order behind a REST response.
	 *
	 * @param array $data Order response.
	 * @return object
	 */
	private function stored( array $data ) {
		return VuloCart()->order_service->get_order( (int) $data['id'] );
	}

	/**
	 * A card payment covers the order it was made for: discount and shipping included, gateway and amount recorded.
	 */
	public function test_card_payment_pays_its_order() {
		$this->coupon(
			array(
				'code'        => 'TENOFF',
				'amount_type' => 'percentage',
				'amount'      => 10,
			)
		);
		$token = $this->cart( array( array( $this->product( 33.33 ), 3 ) ) );
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'TENOFF' ), $token );
		$intent = $this->start( $token )[1];

		list( $status, $data ) = $this->order( $token, $intent['gateway_transaction_id'], 'manual' );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );

		$order = $this->stored( $data );
		$this->assertSame( 'paid', $order->payment_status );
		$this->assertSame( 94.99, (float) $order->total );
		$this->assertSame( 94.99, (float) $order->captured_amount );
		$this->assertSame( 'stripe', $order->payment_method, 'The gateway that took the money, whatever the browser says: refunds go there.' );
	}

	/**
	 * 3-D Secure on a cart that ships: the second request carries only the payment.
	 */
	public function test_three_d_secure_with_shipping() {
		$token  = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$intent = $this->start( $token, array( 'payment_method_id' => 'pm_3ds' ) )[1];
		$id     = $intent['gateway_transaction_id'];
		$this->assertSame( 'requires_action', $intent['status'] );

		$this->payments[ $id ] = $this->stripe( $id, 2500 );
		list( $status, $data ) = $this->finish( $token, array( 'payment_intent_id' => $id ) );
		$this->assertSame( 200, $status, wp_json_encode( $data ) );

		list( $status, $data ) = $this->order( $token, $id );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
		$this->assertSame( 'paid', $this->stored( $data )->payment_status );
		$this->assertSame( 25.0, (float) $this->stored( $data )->captured_amount );
	}

	/**
	 * PayPal on a cart that ships: approved in PayPal's window, then captured.
	 */
	public function test_paypal_with_shipping() {
		$token = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$id    = $this->start( $token, array(), 'paypal' )[1]['gateway_transaction_id'];

		list( $status, $data ) = $this->finish( $token, array( 'order_id' => $id ), 'paypal' );
		$this->assertSame( 200, $status, wp_json_encode( $data ) );

		list( $status, $data ) = $this->order( $token, $id, 'paypal' );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
		$this->assertSame( 'paid', $this->stored( $data )->payment_status );
		$this->assertSame( 25.0, (float) $this->stored( $data )->captured_amount );
	}

	/**
	 * An order whose number is still being written (another shopper checking out at the same moment) does not stop this one.
	 */
	public function test_orders_placed_at_the_same_moment() {
		global $wpdb;

		$starting = array();
		$watch    = static function ( $query ) use ( &$starting ) {
			if ( preg_match( "/INSERT INTO \S*vulocart_orders\S* .*?VALUES \('([^']*)'/s", $query, $matches ) ) {
				$starting[] = $matches[1];
			}

			return $query;
		};
		add_filter( 'query', $watch );
		$this->place_order( $this->cart( array( array( $this->product( 10, array( 'type' => 'digital' ) ), 1 ) ) ) );
		$order = $this->place_order( $this->cart( array( array( $this->product( 10, array( 'type' => 'digital' ) ), 1 ) ) ) );
		remove_filter( 'query', $watch );

		$this->assertCount( 2, array_unique( array_filter( $starting ) ), 'Two unfinished orders can exist side by side.' );
		$this->assertSame( sprintf( 'VC-%06d', $order->id ), $order->order_number );
		$this->assertSame( '', $wpdb->last_error );
	}

	/**
	 * PayPal's window closed, but the money was declined: no order.
	 */
	public function test_declined_paypal_payment_is_refused() {
		$token                = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$id                   = $this->start( $token, array(), 'paypal' )[1]['gateway_transaction_id'];
		$this->paypal_capture = 'DECLINED';

		$data = $this->finish( $token, array( 'order_id' => $id ), 'paypal' )[1];
		$this->assertSame( 'failed', $data['status'] );
		$this->assertNotEmpty( $data['error_message'] );
		$this->assertSame( 409, $this->order( $token, $id, 'paypal' )[0] );
	}

	/**
	 * A PayPal payment still clearing (an eCheck) leaves the order unpaid until PayPal reports how it ended.
	 *
	 * @dataProvider endings
	 * @param string $capture  PayPal's final word.
	 * @param string $expected The order's payment status.
	 */
	public function test_pending_paypal_payment_waits_for_paypal( string $capture, string $expected ) {
		$token                = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$id                   = $this->start( $token, array(), 'paypal' )[1]['gateway_transaction_id'];
		$this->paypal_capture = 'PENDING';
		$this->finish( $token, array( 'order_id' => $id ), 'paypal' );

		list( $status, $data ) = $this->order( $token, $id, 'paypal' );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
		$this->assertSame( 'pending', $this->stored( $data )->payment_status );

		$this->paypal_capture = $capture;
		$request              = new \WP_REST_Request( 'POST', '/' . VuloCart()->rest_namespace . '/payments/webhook/paypal' );
		$request->set_body(
			wp_json_encode(
				array(
					'event_type' => 'PAYMENT.CAPTURE.' . $capture,
					'resource'   => array( 'supplementary_data' => array( 'related_ids' => array( 'order_id' => $id ) ) ),
				)
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( $expected, $this->stored( $data )->payment_status );
	}

	/**
	 * How a pending PayPal payment can end.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function endings(): array {
		return array(
			'cleared'  => array( 'COMPLETED', 'paid' ),
			'declined' => array( 'DECLINED', 'failed' ),
		);
	}

	/**
	 * Adding to the cart after paying: the smaller payment does not buy it. Taking it out again does.
	 */
	public function test_payment_smaller_than_the_order_is_refused() {
		list( $token, $payment ) = $this->paid_cart( 10 );
		VuloCart()->cart_service->add_item( $token, (int) $this->product( 500 )->id, 1 );

		list( $status, $data ) = $this->order( $token, $payment );
		$this->assertSame( 409, $status, wp_json_encode( $data ) );

		$items = VuloCart()->cart_service->find_cart( $token )->items;
		$this->assertCount( 2, $items, 'The cart is kept.' );
		VuloCart()->cart_service->remove_item( $token, (int) end( $items )->id );
		$this->assertSame( 201, $this->order( $token, $payment )[0] );
	}

	/**
	 * One payment, one order.
	 */
	public function test_payment_cannot_be_used_twice() {
		list( $token, $payment ) = $this->paid_cart( 10 );
		$this->assertSame( 201, $this->order( $token, $payment )[0] );

		VuloCart()->cart_service->add_item( $token, (int) $this->product( 10 )->id, 1 );
		$this->assertSame( 409, $this->order( $token, $payment )[0] );
	}

	/**
	 * A payment made for another cart, in either request.
	 */
	public function test_payment_for_another_cart_is_refused() {
		$payment = $this->paid_cart( 10 )[1];
		$token   = $this->cart( array( array( $this->product( 10 ), 1 ) ) );

		$this->assertSame( 409, $this->order( $token, $payment )[0] );
		$this->assertSame( 409, $this->finish( $token, array( 'payment_intent_id' => $payment ) )[0] );
		$this->assertSame( 409, $this->order( $token, $payment )[0] );
	}

	/**
	 * A payment on the same Stripe account that this store never started (another site's, a small one) is not looked up.
	 */
	public function test_payment_this_store_did_not_start_is_refused() {
		$this->payments['pi_elsewhere'] = $this->stripe( 'pi_elsewhere', 100 );
		$token                          = $this->cart( array( array( $this->product( 500 ), 1 ) ) );
		$request                        = array( 'payment_intent_id' => 'pi_elsewhere' );

		$this->assertSame( 409, $this->finish( $token, $request )[0] );
		$this->assertSame( 409, $this->start( $token, $request )[0] );
		$this->assertSame( 409, $this->order( $token, 'pi_elsewhere' )[0] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A made-up payment id, also in a store whose orders start as paid.
	 */
	public function test_made_up_payment_is_refused() {
		$this->settings( array( 'default_payment_status' => 'paid' ) );
		$token = $this->cart( array( array( $this->product( 10 ), 1 ) ) );

		$this->assertSame( 409, $this->order( $token, 'pi_made_up' )[0] );
	}

	/**
	 * A payment still waiting for the bank does not make the order paid.
	 */
	public function test_unfinished_payment_leaves_the_order_unpaid() {
		$token = $this->cart( array( array( $this->product( 10 ), 1 ) ) );
		$id    = $this->start( $token, array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];

		list( $status, $data ) = $this->order( $token, $id );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
		$this->assertSame( 'pending', $this->stored( $data )->payment_status );
	}

	/**
	 * Stripe's events can arrive late: "created" after the payment went through does not undo it.
	 */
	public function test_late_webhook_does_not_undo_a_payment() {
		list( $token, $payment ) = $this->paid_cart( 10 );
		$this->webhook( 'created', $this->stripe( $payment, 1500, 'usd', 'requires_payment_method' ) );

		list( $status, $data ) = $this->order( $token, $payment );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
		$this->assertSame( 'paid', $this->stored( $data )->payment_status );
	}

	/**
	 * Stripe's event recorded before the store's own request returned.
	 */
	public function test_early_webhook() {
		global $wpdb;

		list( $token, $payment ) = $this->paid_cart( 10 );
		$table                   = $wpdb->prefix . 'vulocart_payment_transactions';
		$row                     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE gateway_transaction_id = %s", $payment ), ARRAY_A ); // phpcs:ignore WordPress.DB -- fixed name, test database.
		$wpdb->delete( $table, array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB
		$this->webhook( 'created', $this->stripe( $payment, 1500, 'usd', 'requires_action' ) );
		unset( $row['id'] );
		$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB

		$this->assertSame( 200, $this->finish( $token, array( 'payment_intent_id' => $payment ) )[0] );
		list( $status, $data ) = $this->order( $token, $payment );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );
		$this->assertSame( array( 'paid', 15.0 ), array( $this->stored( $data )->payment_status, (float) $this->stored( $data )->captured_amount ) );
	}

	/**
	 * Delivers a signed Stripe event.
	 *
	 * @param string $event  Event, after `payment_intent.`.
	 * @param array  $intent PaymentIntent.
	 * @return void
	 */
	private function webhook( string $event, array $intent ): void {
		$body    = wp_json_encode(
			array(
				'type' => 'payment_intent.' . $event,
				'data' => array( 'object' => $intent ),
			)
		);
		$time    = time();
		$request = new \WP_REST_Request( 'POST', '/' . VuloCart()->rest_namespace . '/payments/webhook/stripe' );
		$request->set_header( 'Stripe-Signature', "t=$time,v1=" . hash_hmac( 'sha256', "$time.$body", 'whsec_test' ) );
		$request->set_body( $body );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
	}

	/**
	 * A coupon that makes the order free after it was paid: the payment stays on the order, so it can be refunded.
	 */
	public function test_order_made_free_after_payment_keeps_the_payment() {
		$this->coupon(
			array(
				'code'        => 'ALLFREE',
				'amount_type' => 'percentage',
				'amount'      => 100,
			)
		);
		$token   = $this->cart( array( array( $this->product( 10, array( 'type' => 'digital' ) ), 1 ) ) );
		$payment = $this->start( $token )[1]['gateway_transaction_id'];
		$this->rest( 'POST', '/coupons/apply', array( 'code' => 'ALLFREE' ), $token );

		list( $status, $data ) = $this->order( $token, $payment );
		$this->assertSame( 201, $status, wp_json_encode( $data ) );

		$order = $this->stored( $data );
		$this->assertSame( 0.0, (float) $order->total );
		$this->assertSame( array( 'paid', 'stripe', 10.0 ), array( $order->payment_status, $order->payment_method, (float) $order->captured_amount ) );
	}
}
