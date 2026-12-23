<?php
/**
 * Paying for an order that already exists: from the payment request email, or in the customer account.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

/**
 * Payment\Application\OrderPayments, with Stripe answered here.
 */
class Test_Order_Payments extends TestCase {

	/**
	 * PaymentIntents by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $intents = array();

	/**
	 * Refunded or cancelled intents.
	 *
	 * @var string[]
	 */
	private $returned = array();

	/**
	 * Emails sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	/**
	 * Switches Stripe on and answers it.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->settings(
			array(
				'enable_stripe'          => true,
				'stripe_publishable_key' => 'pk_test',
				'stripe_secret_key'      => 'sk_test',
				'stripe_webhook_secret'  => 'whsec_test',
			)
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		add_filter(
			'pre_wp_mail',
			function ( $sent, $mail ) {
				$this->mails[] = $mail;
				return true;
			},
			10,
			2
		);
	}

	/**
	 * Plays Stripe.
	 *
	 * @param mixed  $response Unused.
	 * @param array  $args     Request.
	 * @param string $url      URL.
	 * @return mixed
	 */
	public function answer( $response, $args, $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$body = array();
		$code = 200;
		parse_str( is_string( $args['body'] ) ? $args['body'] : '', $body );

		if ( '/v1/payment_intents' === $path ) {
			$id   = 'pi_' . wp_generate_password( 12, false );
			$data = array(
				'id'              => $id,
				'amount'          => (int) $body['amount'],
				'amount_received' => 'pm_ok' === $body['payment_method'] ? (int) $body['amount'] : 0,
				'currency'        => $body['currency'],
				'status'          => 'pm_ok' === $body['payment_method'] ? 'succeeded' : 'requires_action',
				'client_secret'   => $id . '_secret',
			);

			if ( 'pm_bad' === $body['payment_method'] ) {
				$code = 402;
				$data = array( 'error' => array( 'message' => 'Your card was declined.' ) );
			} else {
				$this->intents[ $id ] = $data;
			}
		} elseif ( '/v1/refunds' === $path ) {
			$this->returned[] = $body['payment_intent'];
			$data             = array(
				'status'   => 'succeeded',
				'amount'   => $this->intents[ $body['payment_intent'] ]['amount'],
				'currency' => 'usd',
			);
		} elseif ( 'cancel' === basename( $path ) ) {
			$id   = basename( dirname( $path ) );
			$code = 'succeeded' === $this->intents[ $id ]['status'] ? 400 : 200;
			$data = 400 === $code ? array( 'error' => array( 'message' => 'Already paid.' ) ) : array( 'status' => 'canceled' ) + $this->intents[ $id ];
		} else {
			$data = $this->intents[ basename( $path ) ];
		}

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
	 * The customer confirms a payment in the bank's window.
	 *
	 * @param string $id Intent id.
	 * @return void
	 */
	private function confirm( string $id ): void {
		$this->intents[ $id ]['status']          = 'succeeded';
		$this->intents[ $id ]['amount_received'] = $this->intents[ $id ]['amount'];
	}

	/**
	 * An order the store wrote for a customer, with the payment asked for.
	 *
	 * @return \VuloCart\Order\Domain\Order
	 */
	private function invoice() {
		$order = VuloCart()->order_service->create_manual_order(
			array(
				array(
					'product_id' => (int) $this->product( 40 )->id,
					'quantity'   => 1,
				),
			),
			'buyer@example.test',
			'Pat Buyer'
		);

		return VuloCart()->order_service->request_payment( (int) $order->id );
	}

	/**
	 * How the order can be paid, as its email link shows it.
	 *
	 * @param object $order Order.
	 * @return array<string, mixed>|null
	 */
	private function offer( $order ): ?array {
		list( $status, $data ) = $this->rest(
			'GET',
			'/orders/track',
			array(
				'order_number' => $order->order_number,
				'access_token' => $order->access_token,
			)
		);
		$this->assertSame( 200, $status );

		return $data['payment'];
	}

	/**
	 * Sends a payment, as the card form does.
	 *
	 * @param string $token   Pay token.
	 * @param array  $payment `payment_data`.
	 * @param string $gateway Gateway id.
	 * @return array{0: int, 1: mixed}
	 */
	private function pay( string $token, array $payment = array( 'payment_method_id' => 'pm_ok' ), string $gateway = 'stripe' ): array {
		return $this->rest(
			'POST',
			'/payment/intent',
			array(
				'gateway'      => $gateway,
				'payment_data' => $payment,
				// What a browser says about the price is not read.
				'amount'       => 1,
			),
			$token
		);
	}

	/**
	 * The order now.
	 *
	 * @param object $order Order.
	 * @return \VuloCart\Order\Domain\Order
	 */
	private function stored( $order ) {
		return VuloCart()->order_service->get_order( (int) $order->id );
	}

	/**
	 * The email links to the order, and a card pays it in full: paid, out of draft, and refundable through Stripe.
	 */
	public function test_customer_pays_a_payment_request() {
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:vulocart/account --><div class="wp-block-vulocart-account"></div><!-- /wp:vulocart/account -->',
			)
		);
		$order = $this->invoice();
		$this->assertStringContainsString( 'vc_order=' . $order->order_number, end( $this->mails )['message'] );
		$this->assertStringContainsString( 'pay=1', end( $this->mails )['message'] );

		$offer = $this->offer( $order );
		$this->assertSame( array( 40.0, array( 'stripe' ) ), array( $offer['amount'], array_column( $offer['methods'], 'id' ) ) );
		$this->assertStringNotContainsString( $order->access_token, wp_json_encode( $offer ) );

		list( $status, $data ) = $this->pay( $offer['token'] );
		$this->assertSame( array( 200, 'captured' ), array( $status, $data['status'] ), wp_json_encode( $data ) );

		$paid = $this->stored( $order );
		$this->assertSame( array( 'paid', 'pending', 'stripe', 40.0, $data['gateway_transaction_id'] ), array( $paid->payment_status, $paid->fulfillment_status, $paid->payment_method, (float) $paid->captured_amount, $paid->gateway_transaction_id ) );
		$this->assertNull( $this->offer( $order ) );

		$this->assertSame( 409, $this->pay( $offer['token'] )[0], 'Not paid twice.' );
		$this->assertCount( 1, $this->intents );
	}

	/**
	 * A declined card leaves the order as it was, and another card pays it.
	 */
	public function test_declined_card_can_be_replaced() {
		$order = $this->invoice();
		$token = $this->offer( $order )['token'];

		$this->assertSame( 'failed', $this->pay( $token, array( 'payment_method_id' => 'pm_bad' ) )[1]['status'] );
		$this->assertSame( array( 'pending', null ), array( $this->stored( $order )->payment_status, $this->stored( $order )->gateway_transaction_id ) );

		$this->pay( $token );
		$this->assertSame( 'paid', $this->stored( $order )->payment_status );
	}

	/**
	 * 3-D Secure in two windows at once: the first pays the order, the second is given back.
	 */
	public function test_second_payment_is_returned() {
		$order  = $this->invoice();
		$token  = $this->offer( $order )['token'];
		$first  = $this->pay( $token, array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];
		$second = $this->pay( $token, array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];
		$this->assertSame( 'pending', $this->stored( $order )->payment_status );

		$this->confirm( $first );
		$this->confirm( $second );
		$this->assertSame( 'captured', $this->pay( $token, array( 'payment_intent_id' => $first ) )[1]['status'] );

		list( $status, $data ) = $this->pay( $token, array( 'payment_intent_id' => $second ) );
		$this->assertSame( 409, $status );
		$this->assertStringContainsString( 'refunded', $data['message'] );
		$this->assertSame( array( $second ), $this->returned );
		$this->assertSame( $first, $this->stored( $order )->gateway_transaction_id );
	}

	/**
	 * The browser never came back after 3-D Secure: Stripe's event pays the order, and a late browser is told so.
	 */
	public function test_webhook_pays_the_order() {
		$order = $this->invoice();
		$token = $this->offer( $order )['token'];
		$id    = $this->pay( $token, array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];
		$this->confirm( $id );

		$body    = wp_json_encode(
			array(
				'type' => 'payment_intent.succeeded',
				'data' => array( 'object' => $this->intents[ $id ] ),
			)
		);
		$time    = time();
		$request = new \WP_REST_Request( 'POST', '/' . VuloCart()->rest_namespace . '/payments/webhook/stripe' );
		$request->set_header( 'Stripe-Signature', "t=$time,v1=" . hash_hmac( 'sha256', "$time.$body", 'whsec_test' ) );
		$request->set_body( $body );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( array( 'paid', 40.0 ), array( $this->stored( $order )->payment_status, (float) $this->stored( $order )->captured_amount ) );

		$this->assertSame( 'captured', $this->pay( $token, array( 'payment_intent_id' => $id ) )[1]['status'] );
		$this->assertSame( array(), $this->returned );
	}

	/**
	 * The order became dearer after the payment was started: it does not pass for paid, and the money goes back.
	 */
	public function test_payment_that_no_longer_covers_the_order_is_returned() {
		global $wpdb;

		$order = $this->invoice();
		$token = $this->offer( $order )['token'];
		$id    = $this->pay( $token, array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];
		$this->confirm( $id );
		$wpdb->update( $wpdb->prefix . 'vulocart_orders', array( 'total' => 60 ), array( 'id' => $order->id ) ); // phpcs:ignore WordPress.DB

		$this->assertSame( 409, $this->pay( $token, array( 'payment_intent_id' => $id ) )[0] );
		$this->assertSame( array( $id ), $this->returned );
		$this->assertSame( 'pending', $this->stored( $order )->payment_status );
	}

	/**
	 * Nobody pays a cancelled order or an unfinished draft, or marks an order paid with an offline method, a made-up
	 * token, or a payment made for something else.
	 */
	public function test_what_cannot_be_paid() {
		// Offline payments would count as paid at once on this store.
		$this->settings( array( 'default_payment_status' => 'paid' ) );
		$order = $this->invoice();
		$token = $this->offer( $order )['token'];
		$this->assertSame( 400, $this->pay( $token, array(), 'manual' )[0] );
		$this->assertSame( 404, $this->pay( substr( $token, 0, -1 ) . ( 'a' === substr( $token, -1 ) ? 'b' : 'a' ) )[0] );

		$other = $this->pay( $this->offer( $this->invoice() )['token'], array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];
		$this->confirm( $other );
		$this->assertSame( 409, $this->pay( $token, array( 'payment_intent_id' => $other ) )[0] );
		$this->assertSame( 'pending', $this->stored( $order )->payment_status );

		VuloCart()->order_service->update_fulfillment_status( (int) $order->id, 'cancelled' );
		$this->assertNull( $this->offer( $order ) );
		$this->assertSame( 409, $this->pay( $token )[0] );

		$draft = VuloCart()->order_service->create_manual_order(
			array(
				array(
					'product_id' => (int) $this->product( 40 )->id,
					'quantity'   => 1,
				),
			),
			'buyer@example.test'
		);
		$this->assertNull( $this->offer( $draft ) );
	}

	/**
	 * A signed-in customer can pay their own order from the account; the amount held for capture is not asked for twice.
	 */
	public function test_signed_in_customer_and_held_payment() {
		$this->settings( array( 'payment_capture_mode' => 'manual' ) );
		$order = $this->invoice();
		$user  = self::factory()->user->create( array( 'user_email' => 'buyer@example.test' ) );
		wp_set_current_user( $user );

		$route = '/customer/me/orders/' . $order->order_number;
		$offer = $this->rest( 'GET', $route )[1]['payment'];
		$this->assertSame( 40.0, $offer['amount'] );
		$id = $this->pay( $offer['token'], array( 'payment_method_id' => 'pm_3ds' ) )[1]['gateway_transaction_id'];

		$this->intents[ $id ]['status']            = 'requires_capture';
		$this->intents[ $id ]['amount_capturable'] = 4000;
		$this->assertSame( 'authorized', $this->pay( $offer['token'], array( 'payment_intent_id' => $id ) )[1]['status'] );
		$this->assertSame( array( 'pending', $id ), array( $this->stored( $order )->payment_status, $this->stored( $order )->gateway_transaction_id ) );
		$this->assertNull( $this->rest( 'GET', $route )[1]['payment'] );
	}
}
