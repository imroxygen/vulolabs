<?php
/**
 * Emails to customers, and what the VuloMail plugin changes about them.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Notifications\Html;
use VuloCart\Notifications\Mailer;
use VuloCart\Order\Domain\PaymentStatus;
use VuloCart\Utill;
use VuloMail\Templates\Registry;

/**
 * Integrations\VuloMail and Notifications\Mailer. `vulomail-double.php` stands in for the plugin.
 */
class Test_VuloMail extends TestCase {

	/**
	 * An empty mailbox, and two emails more than Free's own.
	 */
	public function set_up() {
		parent::set_up();

		require_once __DIR__ . '/vulomail-double.php';

		reset_phpmailer_instance();
		$GLOBALS['vulomail_sources'] = array();

		add_filter(
			'vulocart_email_templates',
			static fn( $emails ) => $emails + array(
				'test_news' => array( 'about' => array( 'name', 'product', 'link' ) ),
				'test_link' => array(
					'about' => array( 'name', 'link' ),
					'keep'  => 'link',
				),
			)
		);
	}

	/**
	 * The last email sent: subject, plain text and HTML.
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	private function last(): array {
		$sent = tests_retrieve_phpmailer_instance()->mock_sent;
		$mail = end( $sent );
		$body = str_replace( "\r", '', quoted_printable_decode( $mail['body'] ) );
		$at   = strpos( $body, '<div style="font-family' );

		return array( $mail['subject'], false === $at ? $body : substr( $body, 0, $at ), false === $at ? '' : substr( $body, $at ) );
	}

	/**
	 * How many emails were sent.
	 *
	 * @return int
	 */
	private function count_sent(): int {
		return count( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * VuloMail lists VuloCart's emails, and one nobody changed goes out in VuloCart's words, as plain text.
	 */
	public function test_unchanged_email() {
		$template = Registry::get( 'vulocart/order_confirmation' );

		$this->assertSame( 'vulocart', $template['category'] );
		$this->assertStringContainsString( '{order_number}', $template['description'] );
		$this->assertArrayHasKey( 'vulocart', apply_filters( 'vulomail_email_template_categories', array() ) );

		Mailer::send( 'test_news', 'ann@example.com', 'News', "Hi Ann,\n\nHello." );

		$this->assertSame( array( 'News', "Hi Ann,\n\nHello.", '' ), array_map( 'trim', $this->last() ) );
		$this->assertSame( array( 'vulocart' ), $GLOBALS['vulomail_sources'] );

		// VuloMail saves an email when somebody only clicks in it.
		Registry::save( 'vulocart/test_news', Registry::defaults( 'vulocart/test_news' ) );
		$this->assertIsArray( get_option( 'vulomail_email_template_vulocart__test_news' ) );
		Mailer::send( 'test_news', 'ann@example.com', 'News', "Hi Ann,\n\nHello." );
		$this->assertSame( '', $this->last()[2] );
	}

	/**
	 * The merchant's words around VuloCart's text in a real order confirmation, as VuloMail's editor saves them.
	 */
	public function test_own_words_in_an_order_confirmation() {
		Registry::save(
			'vulocart/order_confirmation',
			array(
				'subject' => 'Thank you {Customer_Name}! ({order_number})',
				'content' => '<h2>Great choice</h2><div style="margin-bottom:16px">Dear {customer_name},<br>it costs {order_total}</div><p>{text}</p><div>{order_items}</div><p><a href="{link}" style="color:#fff">Your order</a></p>',
			)
		);

		$token = $this->cart( array( array( $this->product( 24, array( 'title' => 'Mug & cup' ) ), 1 ) ) );
		$order = VuloCart()->order_service->create_from_cart( $token, 'maria@example.com', 'Maria <b>x</b> {order_number}', null, null, $this->address(), $this->address(), null, 'manual', null );

		list( $subject, $plain, $html ) = $this->last();

		$this->assertSame( 'Thank you Maria <b>x</b> {order_number}! (' . $order->order_number . ')', $subject );
		$this->assertStringContainsString( '<h2>Great choice</h2>', $html );
		// What a customer typed stays as typed.
		$this->assertStringContainsString( 'Dear Maria &lt;b&gt;x&lt;/b&gt; {order_number},<br', $html );
		$this->assertStringContainsString( '- Mug &amp; cup × 1', $html );
		$this->assertStringContainsString( $order->access_token, $html );
		$this->assertStringNotContainsString( '{text}', $html . $plain );
		// One greeting, not two, and no paragraph inside another.
		$this->assertStringNotContainsString( 'Hi Maria', $html . $plain );
		$this->assertStringNotContainsString( '<p><p', $html );
		$this->assertStringContainsString( "Great choice\n\nDear Maria <b>x</b> {order_number},\nit costs", $plain );
		$this->assertStringContainsString( '- Mug & cup × 1', $plain );
		$this->assertStringContainsString( $order->access_token, $plain );
	}

	/**
	 * A button leads to this email's link; without a link it is left out.
	 */
	public function test_button() {
		Registry::save( 'vulocart/test_news', array( 'content' => '<div>Hi</div><p class="x"><a href="{link}" style="color:red">Go to {product}</a></p><div>Bye {link}</div>' ) );

		Mailer::send( 'test_news', 'ann@example.com', 'News', 'See: ' . home_url( '/a?b=1&c=2' ) . '.', array( 'product' => 'Tea' ) );
		list( , $plain, $html ) = $this->last();
		$this->assertStringContainsString( 'href="' . esc_url( home_url( '/a?b=1&c=2' ) ) . '"', $html );
		$this->assertStringContainsString( 'Go to Tea: ' . home_url( '/a?b=1&c=2' ), $plain );

		Mailer::send( 'test_news', 'ann@example.com', 'News', 'Nothing.' );
		list( , $plain, $html ) = $this->last();
		$this->assertStringNotContainsString( '<a', $html );
		$this->assertStringNotContainsString( 'Go to', $plain );
	}

	/**
	 * Buttons and pictures as VuloMail's editor saves them: a button gets its look back, one without an address is left out.
	 */
	public function test_buttons_of_the_editor() {
		$button = '<p><a href="%s" style="font-size:16px;line-height:1.5;text-align:center;color:%s;font-weight:400">%s</a></p>';

		Registry::save(
			'vulocart/test_news',
			array( 'content' => sprintf( $button, '{link}', '#000000', 'Plain' ) . sprintf( $button, 'https://example.org/a?b=1&amp;c=2', '#ffcc00', 'Yellow' ) . sprintf( $button, '', '#000000', 'Nowhere' ) . '<img src="https://example.org/a.png" alt="" /><img src="https://example.org/b.png" alt="" style="margin-top:4px" />' )
		);
		Mailer::send( 'test_news', 'ann@example.com', 'News', 'See: ' . home_url( '/x' ) );
		list( , $plain, $html ) = $this->last();

		// VuloCart's exact style, which the Email Design module of Pro gives the brand's colour.
		$this->assertStringContainsString( '<p style="margin:24px 0;text-align:center;"><a href="' . home_url( '/x' ) . '" style="' . Mailer::BUTTON_STYLE . 'font-size:16px;font-weight:400">Plain</a></p>', $html );
		$this->assertStringContainsString( 'background:#ffcc00;color:#111827;', $html );
		$this->assertStringContainsString( 'href="https://example.org/a?b=1&amp;c=2"', $html );
		$this->assertStringContainsString( 'Yellow: https://example.org/a?b=1&c=2', $plain );
		$this->assertStringNotContainsString( 'Nowhere', $html . $plain );
		$this->assertSame( 2, substr_count( $html, 'max-width:100%;height:auto;' ) );
	}

	/**
	 * The tags of VuloMail's editor are filled in or left out, never sent as they are.
	 */
	public function test_tags_of_the_editor() {
		Registry::save( 'vulocart/test_news', array( 'content' => '<div>[user_name], [user_email], [site_name], [store_name], [store_email], [date].</div><div>Sold: [total_orders][net_earnings]</div><div>[our own words] {text}</div>' ) );
		Mailer::send( 'test_news', 'ann@example.com', 'News', 'Typed: [user_name]', array( 'name' => 'Ann <b>' ) );
		list( , $plain, $html ) = $this->last();

		$store = Html::store_name();
		$this->assertStringContainsString( 'Ann &lt;b&gt;, ann@example.com, ' . esc_html( $store ) . ', ', $html );
		$this->assertStringContainsString( "Ann <b>, ann@example.com, $store, $store, " . get_option( 'admin_email' ) . ', ' . wp_date( get_option( 'date_format' ) ) . ".\n\nSold:", $plain );
		$this->assertStringNotContainsString( '[total_orders]', $html . $plain );
		$this->assertStringNotContainsString( '[net_earnings]', $html . $plain );
		$this->assertStringContainsString( '[our own words]', $html );
		$this->assertStringContainsString( 'Typed: [user_name]', $plain );
	}

	/**
	 * What the customer needs is added when the merchant deleted it.
	 */
	public function test_needed_parts_stay() {
		Registry::save( 'vulocart/payment_request', array( 'content' => '<div>Please pay.</div>' ) );
		Mailer::send( 'payment_request', 'ann@example.com', 'Pay', "Hi Ann,\n\nAmount due: 5" );
		$this->assertStringContainsString( 'Amount due: 5', $this->last()[2] );

		Registry::save( 'vulocart/test_link', array( 'content' => '<div>Go: {link}</div>' ) );
		Mailer::send( 'test_link', 'ann@example.com', 'Go', 'VuloCart says: ' . home_url( '/x' ) );
		$this->assertStringNotContainsString( 'VuloCart says', $this->last()[2] );

		Registry::save( 'vulocart/test_link', array( 'content' => '<div>Go.</div>' ) );
		Mailer::send( 'test_link', 'ann@example.com', 'Go', 'VuloCart says: ' . home_url( '/x' ) );
		$this->assertStringContainsString( home_url( '/x' ), $this->last()[2] );

		Registry::save( 'vulocart/test_news', array( 'content' => '<div>Only this.</div>' ) );
		Mailer::send( 'test_news', 'ann@example.com', 'News', 'VuloCart says hello.' );
		$this->assertStringNotContainsString( 'VuloCart says', $this->last()[2] );
	}

	/**
	 * An email switched off is not sent; one that customers need stays on; the order emails share VuloCart's setting.
	 */
	public function test_switching_off() {
		Registry::set_enabled( 'vulocart/test_news', false );
		$this->assertTrue( Mailer::send( 'test_news', 'ann@example.com', 'News', 'Hello.' ), 'Nobody should try again.' );
		$this->assertSame( 0, $this->count_sent() );

		$this->assertFalse( Registry::set_enabled( 'vulocart/payment_request', false ) );
		Mailer::send( 'payment_request', 'ann@example.com', 'Pay', 'Pay.' );
		$this->assertSame( 1, $this->count_sent() );

		Registry::set_enabled( 'vulocart/order_confirmation', false );
		$this->assertSame( array(), get_option( Utill::SETTINGS_KEY )['send_order_confirmation_email'] );
		$order = $this->place_order( $this->cart( array( array( $this->product( 24 ), 1 ) ) ) );
		$this->assertSame( 1, $this->count_sent() );

		VuloCart()->order_service->update_payment_status( (int) $order->id, PaymentStatus::PAID );
		$this->assertSame( 2, $this->count_sent(), 'The other order email is still on.' );

		$this->settings( array( 'send_order_confirmation_email' => array( 'send_order_confirmation_email' ) ) );
		$this->assertTrue( Registry::is_enabled( 'vulocart/order_confirmation' ) );
	}

	/**
	 * An email made of HTML keeps its parts inside the merchant's.
	 */
	public function test_html_email() {
		Registry::save( 'vulocart/test_news', array( 'content' => '<div>A present!</div><div>{text}</div>' ) );
		Mailer::send( 'test_news', 'ann@example.com', 'Card', "Hi Ann,\n\nHere it is.", array( 'html' => '<p>Hi Ann,</p><p>Here it is.</p><table><tr><td>CARD</td></tr></table>' ) );

		list( , $plain, $html ) = $this->last();
		$this->assertStringNotContainsString( 'Hi Ann', $html . $plain );
		$this->assertStringContainsString( '<td>CARD</td>', $html );
		$this->assertStringContainsString( "A present!\n\nHere it is.", $plain );
	}

	/**
	 * Text as HTML: this site's first link becomes a button, an address a customer typed never hides behind words.
	 */
	public function test_text_to_html() {
		$html = Html::from_text( "Click here: https://evil.example/pay\n\nOpen it: " . home_url( '/ok' ) . "\n\nAgain: " . home_url( '/ok' ) . "\n\n<i> a\nb" );

		$this->assertStringNotContainsString( '>Click here</a>', $html );
		$this->assertStringContainsString( '>https://evil.example/pay</a>', $html );
		$this->assertStringContainsString( Mailer::BUTTON_STYLE . '">Open it</a>', $html );
		$this->assertSame( 1, substr_count( $html, Mailer::BUTTON_STYLE ) );
		$this->assertStringContainsString( '&lt;i&gt; a<br />b', $html );
	}

	/**
	 * An email to the store: from its address, in VuloCart's words, labelled in VuloMail's log.
	 */
	public function test_email_to_the_store() {
		$this->settings( array( 'notification_from_email' => 'shop@example.com' ) );
		$this->assertTrue( Mailer::to_store( 'Look', 'At this.' ) );

		$mail = tests_retrieve_phpmailer_instance()->mock_sent[0];
		$this->assertSame( get_option( 'admin_email' ), $mail['to'][0][0] );
		$this->assertStringContainsString( 'shop@example.com', $mail['header'] );
		$this->assertSame( array( 'vulocart' ), $GLOBALS['vulomail_sources'] );
	}
}
