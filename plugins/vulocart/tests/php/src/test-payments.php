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
	 * Whether the gateways refuse to give money back.
	 *
	 * @var bool
	 */
	private $refuse_refunds = false;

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

		if ( '/v1/refunds' === $path || '/refund' === substr( $path, -7 ) ) {
			return $this->refund( (array) $args['body'], $path );
		}

		if ( false !== strpos( $url, 'api.stripe.com' ) ) {
			if ( '/v1/payment_intents' === $path ) {
				parse_str( $args['body'], $body );
				$id                    = 'pi_' . wp_generate_password( 12, false );
				$status                = 'manual' === ( $body['capture_method'] ?? '' ) ? 'requires_capture' : 'succeeded';
				$status                = 'pm_3ds' === ( $body['payment_method'] ?? '' ) ? 'requires_action' : $status;
				$this->payments[ $id ] = $this->stripe( $id, (int) $body['amount'], $body['currency'], $status );
			} elseif ( in_array( basename( $path ), array( 'cancel', 'capture' ), true ) ) {
				$id = basename( dirname( $path ) );

				if ( $this->refuse_refunds || 'succeeded' === $this->payments[ $id ]['status'] ) {
					return $this->json( array( 'error' => array( 'message' => 'Not possible now.' ) ), 400 );
				}

				$this->payments[ $id ]['status'] = 'cancel' === basename( $path ) ? 'canceled' : 'succeeded';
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
									'id'     => 'CAP' . $id,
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
	 * Stripe's or PayPal's answer to a refund.
	 *
	 * @param array  $body Request body: parsed, or one JSON or form string.
	 * @param string $path Request path.
	 * @return array
	 */
	private function refund( array $body, string $path ): array {
		if ( $this->refuse_refunds ) {
			return $this->json(
				array(
					'error'   => array( 'message' => 'Insufficient funds.' ),
					'message' => 'Insufficient funds.',
				),
				400
			);
		}

		if ( '/v1/refunds' !== $path ) {
			return $this->json( array( 'status' => 'COMPLETED' ) );
		}

		if ( isset( $body[0] ) ) {
			parse_str( $body[0], $body );
		}

		return $this->json(
			array(
				'status'   => 'succeeded',
				'amount'   => (int) ( $body['amount'] ?? $this->payments[ $body['payment_intent'] ]['amount'] ),
				'currency' => 'usd',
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
	 * A JSON response.
	 *
	 * @param array $data Body.
	 * @param int   $code HTTP status.
	 * @return array
	 */
	private function json( array $data, int $code = 200 ): array {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $data ),
			'response' => array(
				'code'    => $code,
				'message' => '',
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
	 * Stripe uses the live keys by default and the test keys in sandbox mode; a sandbox without test keys is not set up.
	 */
	public function test_stripe_mode_picks_its_keys() {
		$settings = \VuloCart\Payment\Gateways\StripeGateway::settings();
		$this->assertFalse( $settings['sandbox'] );
		$this->assertSame( 'sk_test', $settings['secret_key'], 'A store from before the mode setting keeps its keys.' );

		$this->settings( array( 'stripe_mode' => 'sandbox' ) );
		$this->assertFalse( ( new \VuloCart\Payment\Gateways\StripeGateway() )->is_configured() );

		$this->settings(
			array(
				'stripe_test_publishable_key' => 'pk_test_sandbox',
				'stripe_test_secret_key'      => 'sk_test_sandbox',
				'stripe_test_webhook_secret'  => 'whsec_sandbox',
			)
		);
		$settings = \VuloCart\Payment\Gateways\StripeGateway::settings();
		$this->assertTrue( $settings['sandbox'] );
		$this->assertSame( array( 'pk_test_sandbox', 'sk_test_sandbox', 'whsec_sandbox' ), array( $settings['publishable_key'], $settings['secret_key'], $settings['webhook_secret'] ) );
		$this->assertTrue( ( new \VuloCart\Payment\Gateways\StripeGateway() )->is_configured() );
	}

	/**
	 * PayPal uses the live credentials by default and the sandbox ones, on PayPal's sandbox host, in sandbox mode.
	 */
	public function test_paypal_mode_picks_its_credentials() {
		$settings = \VuloCart\Payment\Gateways\PaypalGateway::settings();
		$this->assertFalse( $settings['sandbox'] );
		$this->assertSame( 'client', $settings['client_id'] );

		$this->settings(
			array(
				'paypal_mode'               => 'sandbox',
				'paypal_test_client_id'     => 'sandbox-client',
				'paypal_test_client_secret' => 'sandbox-secret',
				'paypal_test_webhook_id'    => 'sandbox-hook',
			)
		);
		$settings = \VuloCart\Payment\Gateways\PaypalGateway::settings();
		$this->assertTrue( $settings['sandbox'] );
		$this->assertSame( array( 'sandbox-client', 'sandbox-secret', 'sandbox-hook' ), array( $settings['client_id'], $settings['client_secret'], $settings['webhook_id'] ) );
	}

	/**
	 * A store that had the old sandbox switch on stays in the sandbox, with its credentials moved to the sandbox fields.
	 */
	public function test_old_paypal_sandbox_switch_is_kept() {
		$this->settings( array( 'paypal_sandbox' => array( 'paypal_sandbox' ) ) );
		\VuloCart\Payment\Gateways\PaypalGateway::adopt_legacy_sandbox();

		$stored = get_option( 'vulocart_settings' );
		$this->assertSame( 'sandbox', $stored['paypal_mode'] );
		$this->assertArrayNotHasKey( 'paypal_sandbox', $stored );
		$this->assertSame( array( 'client', 'secret', 'hook' ), array( $stored['paypal_test_client_id'], $stored['paypal_test_client_secret'], $stored['paypal_test_webhook_id'] ) );
		$this->assertSame( '', $stored['paypal_client_id'], 'Sandbox credentials are not left in the live fields.' );
		$this->assertSame( 'client', \VuloCart\Payment\Gateways\PaypalGateway::settings()['client_id'] );

		// Once the store has a mode of its own, it is left alone.
		$this->settings(
			array(
				'paypal_mode'    => 'live',
				'paypal_sandbox' => array( 'paypal_sandbox' ),
			)
		);
		\VuloCart\Payment\Gateways\PaypalGateway::adopt_legacy_sandbox();
		$this->assertSame( 'live', get_option( 'vulocart_settings' )['paypal_mode'] );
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
	 * Adding to the cart after paying: the smaller payment does not buy it and is given back. The cart is kept, and
	 * the shopper pays again.
	 */
	public function test_payment_smaller_than_the_order_is_returned() {
		list( $token, $payment ) = $this->paid_cart( 10 );
		VuloCart()->cart_service->add_item( $token, (int) $this->product( 500 )->id, 1 );

		list( $status, $data ) = $this->order( $token, $payment );
		$this->assertSame( 409, $status, wp_json_encode( $data ) );
		$this->assertTrue( $data['data']['pay_again'] );
		$this->assertStringContainsString( 'returned', $data['message'] );
		$this->assertSame( 1, $this->sent( 'POST /v1/refunds' ) );
		$this->assertCount( 2, VuloCart()->cart_service->find_cart( $token )->items, 'The cart is kept.' );

		$this->assertSame( 409, $this->order( $token, $payment )[0], 'Money that went back buys nothing.' );
		$this->assertSame( 1, $this->sent( 'POST /v1/refunds' ), 'It goes back once.' );

		$payment = $this->start( $token )[1]['gateway_transaction_id'];
		$this->assertSame( 201, $this->order( $token, $payment )[0] );
	}

	/**
	 * Sold out, or emptied in another tab, after paying: the money goes back, on Stripe and PayPal.
	 */
	public function test_payment_is_returned_when_the_order_cannot_be_placed() {
		$product = $this->product( 20 );
		$token   = $this->cart( array( array( $product, 1 ) ) );
		$id      = $this->start( $token, array(), 'paypal' )[1]['gateway_transaction_id'];
		$this->finish( $token, array( 'order_id' => $id ), 'paypal' );
		VuloCart()->product_service->update_product( $product->id, array( 'status' => 'draft' ) );

		$this->assertSame( 409, $this->order( $token, $id, 'paypal' )[0] );
		$this->assertSame( 1, $this->sent( "POST /v2/payments/captures/CAP$id/refund" ) );

		list( $token, $payment ) = $this->paid_cart( 10 );
		VuloCart()->cart_service->clear_cart( $token );
		list( $status, $data ) = $this->order( $token, $payment );
		$this->assertSame( 409, $status );
		$this->assertStringContainsString( 'returned', $data['message'] );
		$this->assertSame( 1, $this->sent( 'POST /v1/refunds' ) );
	}

	/**
	 * Money only held is released, not refunded.
	 */
	public function test_held_payment_is_released_when_the_order_cannot_be_placed() {
		$this->settings( array( 'payment_capture_mode' => 'manual' ) );
		$token  = $this->cart( array( array( $this->product( 10 ), 1 ) ) );
		$intent = $this->start( $token )[1];
		$this->assertSame( 'authorized', $intent['status'] );
		VuloCart()->cart_service->add_item( $token, (int) $this->product( 500 )->id, 1 );

		$this->assertSame( 409, $this->order( $token, $intent['gateway_transaction_id'] )[0] );
		$this->assertSame( 1, $this->sent( 'POST /v1/payment_intents/' . $intent['gateway_transaction_id'] . '/cancel' ) );
		$this->assertSame( 0, $this->sent( 'POST /v1/refunds' ) );
	}

	/**
	 * The gateway will not give the money back: the shopper is told, the store is emailed once, and the payment still
	 * buys the cart it was made for.
	 */
	public function test_payment_that_cannot_be_returned_is_reported() {
		$this->refuse_refunds    = true;
		list( $token, $payment ) = $this->paid_cart( 10 );
		VuloCart()->cart_service->add_item( $token, (int) $this->product( 500 )->id, 1 );
		reset_phpmailer_instance();

		foreach ( array( 1, 2 ) as $try ) {
			list( $status, $data ) = $this->order( $token, $payment );
			$this->assertSame( 409, $status, "Try $try" );
			$this->assertFalse( $data['data']['pay_again'] );
			$this->assertStringContainsString( $payment, $data['message'] );
		}

		$mails = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertCount( 1, $mails );
		$this->assertSame( get_option( 'admin_email' ), $mails[0]['to'][0][0] );
		$this->assertStringContainsString( $payment, $mails[0]['body'] );

		$items = VuloCart()->cart_service->find_cart( $token )->items;
		VuloCart()->cart_service->remove_item( $token, (int) end( $items )->id );
		$this->assertSame( 201, $this->order( $token, $payment )[0] );
	}

	/**
	 * A PayPal payment still clearing cannot be returned yet; it is when it clears.
	 */
	public function test_payment_that_clears_after_the_order_was_refused_is_returned() {
		$token                = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$id                   = $this->start( $token, array(), 'paypal' )[1]['gateway_transaction_id'];
		$this->paypal_capture = 'PENDING';
		$this->finish( $token, array( 'order_id' => $id ), 'paypal' );
		VuloCart()->cart_service->add_item( $token, (int) $this->product( 500 )->id, 1 );
		$this->assertSame( 409, $this->order( $token, $id, 'paypal' )[0] );
		$this->assertSame( 0, $this->sent( "POST /v2/payments/captures/CAP$id/refund" ) );

		$this->paypal_capture = 'COMPLETED';
		$this->assertSame( 200, $this->paypal_event( $id ) );
		$this->assertSame( 200, $this->paypal_event( $id ) );
		$this->assertSame( 1, $this->sent( "POST /v2/payments/captures/CAP$id/refund" ) );
	}

	/**
	 * Delivers a PayPal event about a payment.
	 *
	 * @param string $id PayPal order id.
	 * @return int HTTP status.
	 */
	private function paypal_event( string $id ): int {
		$request = new \WP_REST_Request( 'POST', '/' . VuloCart()->rest_namespace . '/payments/webhook/paypal' );
		$request->set_body(
			wp_json_encode(
				array(
					'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
					'resource'   => array( 'supplementary_data' => array( 'related_ids' => array( 'order_id' => $id ) ) ),
				)
			)
		);

		return rest_do_request( $request )->get_status();
	}

	/**
	 * Runs the hourly job as if every payment so far was made some hours ago.
	 *
	 * @param int $hours Hours.
	 * @return void
	 */
	private function hours_later( int $hours ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}vulocart_payment_transactions SET created_at = DATE_SUB(created_at, INTERVAL %d HOUR)", $hours ) ); // phpcs:ignore WordPress.DB
		do_action( 'vulocart_return_abandoned_payments' );
	}

	/**
	 * Paid, then the page was closed: the money goes back after an hour, once. Paid orders are not touched.
	 */
	public function test_payment_left_without_an_order_is_returned() {
		update_option( 'vulocart_abandoned_payments_since', 0 );
		list( $token, $payment ) = $this->paid_cart( 10 );
		list( $other, $used )    = $this->paid_cart( 10 );
		$placed                  = $this->order( $other, $used )[1];

		$this->hours_later( 0 );
		$this->assertSame( 0, $this->sent( 'POST /v1/refunds' ), 'The shopper may still be there.' );

		$this->hours_later( 2 );
		$this->hours_later( 2 );
		$this->assertSame( 1, $this->sent( 'POST /v1/refunds' ) );
		$this->assertSame( 'paid', $this->stored( $placed )->payment_status );

		list( $status, $data ) = $this->order( $token, $payment );
		$this->assertSame( array( 409, true ), array( $status, $data['data']['pay_again'] ), 'Back after all: pay again.' );
	}

	/**
	 * The gateway refuses: the store is emailed once and the payment is not tried every hour.
	 */
	public function test_abandoned_payment_that_cannot_be_returned() {
		update_option( 'vulocart_abandoned_payments_since', 0 );
		$payment              = $this->paid_cart( 10 )[1];
		$this->refuse_refunds = true;
		reset_phpmailer_instance();
		$this->hours_later( 2 );
		$this->hours_later( 2 );

		$this->assertSame( 1, $this->sent( 'POST /v1/refunds' ) );
		$mails = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( $payment, $mails[0]['body'] );
	}

	/**
	 * Left at the bank's 3-D Secure page: cancelled after a day, or refunded when Stripe took the money and the store
	 * never heard. A declined try before a successful one does not hide the payment.
	 */
	public function test_unfinished_payment_is_ended_after_a_day() {
		update_option( 'vulocart_abandoned_payments_since', 0 );
		$ids = array();

		foreach ( array( 'left', 'taken', 'declined' ) as $case ) {
			$token        = $this->cart( array( array( $this->product( 10 ), 1 ) ) );
			$ids[ $case ] = $this->start( $token, array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];
		}

		$this->payments[ $ids['taken'] ]['status'] = 'succeeded';
		$this->webhook( 'payment_failed', $this->stripe( $ids['declined'], 1500, 'usd', 'requires_payment_method' ) );
		$this->webhook( 'succeeded', $this->stripe( $ids['declined'], 1500 ) );

		$this->hours_later( 2 );
		$this->assertSame( 1, $this->sent( 'POST /v1/refunds' ), 'Only the one known to be paid.' );
		$this->assertSame( 0, $this->sent( "POST /v1/payment_intents/{$ids['left']}/cancel" ) );

		$this->hours_later( 24 );
		$this->hours_later( 24 );
		$this->assertSame( 1, $this->sent( "POST /v1/payment_intents/{$ids['left']}/cancel" ) );
		$this->assertSame( 1, $this->sent( "POST /v1/payment_intents/{$ids['taken']}/cancel" ) );
		$this->assertSame( 2, $this->sent( 'POST /v1/refunds' ) );
	}

	/**
	 * Payments from before the store had this job may have been settled by hand.
	 */
	public function test_older_payments_are_left_alone() {
		$this->paid_cart( 10 );
		delete_option( 'vulocart_abandoned_payments_since' );
		wp_clear_scheduled_hook( 'vulocart_return_abandoned_payments' );
		( new \VuloCart\Payment\AbandonedPayments( VuloCart()->payment_service, new \VuloCart\Payment\WPDBTransactionLedger() ) )->maybe_schedule();
		$this->assertNotFalse( wp_next_scheduled( 'vulocart_return_abandoned_payments' ) );

		$this->hours_later( 48 );
		$this->assertSame( 0, $this->sent( 'POST /v1/refunds' ) );
	}

	/**
	 * How many times a request was sent.
	 *
	 * @param string $request `METHOD path`.
	 * @return int
	 */
	private function sent( string $request ): int {
		return count( array_keys( $this->requests, $request, true ) );
	}

	/**
	 * A refund the gateway refuses changes nothing on the order, and says why.
	 *
	 * @dataProvider gateways
	 * @param string $gateway Gateway id.
	 */
	public function test_refused_refund_leaves_the_order_paid( string $gateway ) {
		$token = $this->cart( array( array( $this->product( 20 ), 1 ) ) );
		$id    = $this->start( $token, array( 'payment_method_id' => 'pm_ok' ), $gateway )[1]['gateway_transaction_id'];

		if ( 'paypal' === $gateway ) {
			$this->finish( $token, array( 'order_id' => $id ), $gateway );
		}

		$placed = $this->order( $token, $id, $gateway )[1];
		$this->as_admin();
		$this->refuse_refunds = true;
		$events               = did_action( 'vulocart_order_refunded' );

		list( $status, $data ) = $this->rest( 'POST', "/orders/{$placed['id']}/refund", array( 'amount' => 25 ) );
		$this->assertSame( 409, $status, wp_json_encode( $data ) );
		$this->assertStringContainsString( 'Insufficient funds.', $data['message'] );
		$order = $this->stored( $placed );
		$this->assertSame( array( 'paid', 0.0, 25.0 ), array( $order->payment_status, (float) $order->refunded_amount, (float) $order->captured_amount ) );
		$this->assertSame( $events, did_action( 'vulocart_order_refunded' ) );

		$this->refuse_refunds = false;
		$this->assertSame( 200, $this->rest( 'POST', "/orders/{$placed['id']}/refund", array( 'amount' => 10 ) )[0] );
		$this->assertSame( 409, $this->rest( 'POST', "/orders/{$placed['id']}/refund", array( 'amount' => 20 ) )[0], 'Only 15 is left.' );
		$this->assertSame( 200, $this->rest( 'POST', "/orders/{$placed['id']}/refund", array( 'amount' => 15 ) )[0] );
		$order = $this->stored( $placed );
		$this->assertSame( array( 'refunded', 25.0, 0.0 ), array( $order->payment_status, (float) $order->refunded_amount, (float) $order->captured_amount ) );
	}

	/**
	 * Both online gateways.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function gateways(): array {
		return array(
			'stripe' => array( 'stripe' ),
			'paypal' => array( 'paypal' ),
		);
	}

	/**
	 * An online payment whose gateway is gone is not marked refunded; one taken by hand is recorded.
	 */
	public function test_refund_without_a_gateway() {
		$order                 = $this->place_order( $this->cart( array( array( $this->product( 10, array( 'type' => 'digital' ) ), 1 ) ) ) );
		$order->payment_method = 'removed_gateway';
		$order->payment_status = 'paid';
		$order                 = VuloCart()->order_service->apply_payment_result( $order );
		$this->as_admin();

		$order->gateway_transaction_id = 'tx_1';
		VuloCart()->order_service->apply_payment_result( $order );
		$this->assertSame( 409, $this->rest( 'POST', "/orders/$order->id/refund", array( 'amount' => 10 ) )[0] );
		$this->assertSame( 'paid', VuloCart()->order_service->get_order( $order->id )->payment_status );

		$order->gateway_transaction_id = null;
		VuloCart()->order_service->apply_payment_result( $order );
		$this->assertSame( 200, $this->rest( 'POST', "/orders/$order->id/refund", array( 'amount' => 10 ) )[0] );
		$this->assertSame( 'refunded', VuloCart()->order_service->get_order( $order->id )->payment_status );
	}

	/**
	 * A held payment the gateway will not capture or release stays held.
	 */
	public function test_refused_capture_and_release_change_nothing() {
		$this->settings( array( 'payment_capture_mode' => 'manual' ) );
		$token  = $this->cart( array( array( $this->product( 10 ), 1 ) ) );
		$placed = $this->order( $token, $this->start( $token )[1]['gateway_transaction_id'] )[1];
		$before = $this->stored( $placed );
		$this->assertSame( 15.0, (float) $before->authorized_amount );
		$this->as_admin();
		$this->refuse_refunds = true;

		foreach ( array( 'capture', 'cancel' ) as $action ) {
			list( $status, $data ) = $this->rest( 'POST', "/orders/{$placed['id']}/$action-payment" );
			$this->assertSame( 409, $status, wp_json_encode( $data ) );
			$this->assertStringContainsString( 'Not possible now.', $data['message'] );
			$order = $this->stored( $placed );
			$this->assertSame( array( $before->payment_status, 15.0 ), array( $order->payment_status, (float) $order->authorized_amount ) );
		}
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

	/**
	 * A bank transfer order shows the store's bank details, its number as the reference and the instructions, until paid.
	 */
	public function test_bank_transfer_details_on_confirmation() {
		$this->settings(
			array(
				'enable_bank_transfer'         => array( 'enable_bank_transfer' ),
				'bank_transfer_account_number' => '12345678',
				'bank_transfer_iban'           => '',
				'bank_transfer_instructions'   => "Pay within 7 days.\nEmail us the receipt.",
			)
		);

		$order    = $this->place_order( $this->cart( array( array( $this->product( 20, array( 'type' => 'digital' ) ), 1 ) ) ), null, null, 'bank-transfer' );
		$sections = \VuloCart\Notifications\OrderSections::for_order( $order, 'confirmation' );

		$this->assertSame( 'bank-transfer', $sections[0]['id'] );
		$this->assertSame(
			array( 'Account number: 12345678', 'Reference: ' . $order->order_number, 'Pay within 7 days.', 'Email us the receipt.' ),
			array_map(
				static function ( $item ) {
					return $item['label'] . ( '' !== $item['value'] ? ': ' . $item['value'] : '' );
				},
				$sections[0]['items']
			)
		);

		VuloCart()->order_service->update_payment_status( $order->id, 'paid' );
		$paid = VuloCart()->order_service->get_order( $order->id );
		$this->assertSame( array(), array_column( \VuloCart\Notifications\OrderSections::for_order( $paid, 'confirmation' ), 'id' ) );
	}
}
