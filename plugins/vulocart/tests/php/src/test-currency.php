<?php
/**
 * Currencies without two decimals: totals are rounded to the currency's decimals, and the gateways send the amount in
 * the provider's own unit (the yen is not multiplied by 100).
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Stripe_Units is this test's own helper.

use VuloCart\Currency;
use VuloCart\Payment\Gateways\PaypalGateway;
use VuloCart\Payment\Gateways\StripeGateway;

/**
 * Exposes the Stripe gateway's unit conversion.
 */
class Stripe_Units extends StripeGateway {

	/**
	 * Site amount to Stripe's unit.
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency.
	 * @return int
	 */
	public function to_stripe( float $amount, string $currency ): int {
		return $this->to_minor_unit( $amount, $currency );
	}

	/**
	 * Stripe's unit to a site amount.
	 *
	 * @param int    $minor    Amount from Stripe.
	 * @param string $currency Currency.
	 * @return float
	 */
	public function from_stripe( int $minor, string $currency ): float {
		return $this->from_minor_unit( $minor, $currency );
	}
}

/**
 * The Currency helper and the gateways' amounts.
 */
class Test_Currency extends TestCase {

	/**
	 * Decimals per currency, and the filter.
	 */
	public function test_decimals() {
		$this->assertSame( 2, Currency::decimals( 'USD' ) );
		$this->assertSame( 0, Currency::decimals( 'jpy' ) );
		$this->assertSame( 0, Currency::decimals( 'KRW' ) );
		$this->assertSame( 3, Currency::decimals( 'KWD' ) );
		$this->assertSame( 2, Currency::decimals( '' ) );

		$this->settings( array( 'default_currency' => 'JPY' ) );
		$this->assertSame( 0, Currency::decimals( null ) );

		add_filter(
			'vulocart_currency_decimals',
			static function ( $decimals, $code ) {
				return 'XTS' === $code ? 3 : $decimals;
			},
			10,
			2
		);
		$this->assertSame( 3, Currency::decimals( 'XTS' ) );
		$this->assertSame( 1000.0, Currency::round( 999.6, 'JPY' ) );
		$this->assertSame( 1.235, Currency::round( 1.2345, 'KWD' ) );
	}

	/**
	 * A yen store: tax and a percentage coupon are rounded to whole yen, and the order matches the summary.
	 */
	public function test_yen_totals_are_whole() {
		$this->settings(
			array(
				'default_currency'         => 'JPY',
				'default_tax_rate_percent' => 8,
			)
		);

		$product = $this->product( 999, array( 'currency' => 'JPY' ) );
		$token   = $this->cart( array( array( $product, 1 ) ) );

		// 8% of 999 is 79.92.
		$summary = $this->summary( $token );
		$this->assertSame( 80.0, (float) $summary['tax_amount'] );
		$this->assertSame( 1079.0, (float) $summary['total'] );

		$this->coupon(
			array(
				'code'   => 'YEN10',
				'amount' => 10,
			)
		);
		list( , $data ) = $this->rest( 'POST', '/coupons/apply', array( 'code' => 'YEN10' ), $token );

		// 10% of 999 is 99.9: 100 off, then 8% of 899 (71.92) is 72.
		$this->assertSame( 100.0, (float) $data['discount'] );
		$summary = $this->summary( $token );
		$this->assertSame( 72.0, (float) $summary['tax_amount'] );
		$this->assertSame( 971.0, (float) $summary['total'] );

		$order = $this->place_order( $token );
		$this->assertSame( 971.0, (float) $order->total );
	}

	/**
	 * Stripe gets cents, whole yen, thousandths of a dinar ending in 0, and ISK in hundredths; and reads them back.
	 */
	public function test_stripe_units() {
		$stripe = new Stripe_Units();

		$this->assertSame( 1250, $stripe->to_stripe( 12.5, 'usd' ) );
		$this->assertSame( 1500, $stripe->to_stripe( 1500, 'JPY' ) );
		$this->assertSame( 1079, $stripe->to_stripe( 1079, 'jpy' ) );
		$this->assertSame( 1260, $stripe->to_stripe( 1.255, 'KWD' ) );
		$this->assertSame( 50000, $stripe->to_stripe( 500, 'ISK' ) );

		$this->assertSame( 12.5, $stripe->from_stripe( 1250, 'usd' ) );
		$this->assertSame( 1500.0, $stripe->from_stripe( 1500, 'jpy' ) );
		$this->assertSame( 1.26, $stripe->from_stripe( 1260, 'kwd' ) );
		$this->assertSame( 500.0, $stripe->from_stripe( 50000, 'isk' ) );
	}

	/**
	 * PayPal gets a decimal string with the currency's decimals, and none for HUF, JPY and TWD.
	 */
	public function test_paypal_amounts() {
		$money = new \ReflectionMethod( PaypalGateway::class, 'money' );
		$money->setAccessible( true );
		$paypal = new PaypalGateway();

		$this->assertSame(
			array(
				'currency_code' => 'USD',
				'value'         => '12.50',
			),
			$money->invoke( $paypal, 12.5, 'usd' )
		);
		$this->assertSame( '1500', $money->invoke( $paypal, 1500, 'JPY' )['value'] );
		$this->assertSame( '1235', $money->invoke( $paypal, 1234.56, 'HUF' )['value'] );
	}
}
