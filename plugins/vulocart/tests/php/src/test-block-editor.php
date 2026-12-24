<?php
/**
 * What the block editor gets for the previews of the cart, checkout and account blocks, and which pages get their styles.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Block;

/**
 * Block::enqueue_editor_config() and Block::enqueue_storefront_bootstrap().
 */
class Test_Block_Editor extends TestCase {

	/**
	 * The data on the page, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function editor_data(): array {
		wp_deregister_script( 'vulocart-editor-data' );
		( new Block() )->enqueue_editor_config();
		$inline = implode( '', array_filter( (array) wp_scripts()->get_data( 'vulocart-editor-data', 'after' ) ) );

		return (array) json_decode( preg_replace( '/^window\.vulocartEditorData = |;$/', '', $inline ), true );
	}

	/**
	 * The previews follow Settings → Checkout and list this store's steps, payment methods and account tabs.
	 */
	public function test_previews_follow_the_store() {
		$this->as_admin();
		$this->settings(
			array(
				'default_currency' => 'EUR',
				'checkout_mode'    => 'single_page',
				'checkout_steps'   => array( 'address' ),
				'checkout_fields'  => array( 'name' ),
				'checkout_phone'   => 'hidden',
			)
		);

		$data = $this->editor_data();

		$this->assertSame( 'EUR', $data['currency'] );
		$this->assertSame( 'single_page', $data['checkoutMode'] );
		$this->assertSame( array( 'customer', 'address', 'payment' ), $data['checkoutSteps'] );
		$this->assertSame( array( 'name' ), $data['checkoutFields'] );
		$this->assertContains( 'payment', array_column( $data['steps'], 'id' ) );
		$this->assertNotEmpty( array_column( $data['paymentMethods'], 'label' ) );
		$this->assertSame( 'orders', $data['accountTabs'][0]['id'] );
	}

	/**
	 * Order tracking is drawn with the account page's stylesheet, so its page gets that too; another page does not.
	 */
	public function test_order_tracking_gets_the_account_stylesheet() {
		// Not registered while the plugin is not built.
		if ( ! wp_style_is( 'vulocart-account', 'registered' ) ) {
			wp_register_style( 'vulocart-account', 'https://example.com/account.css', array(), '1' );
		}

		$pages = array(
			'<!-- wp:vulocart/order-tracking /-->' => true,
			'<!-- wp:paragraph /-->'               => false,
		);

		foreach ( $pages as $content => $expected ) {
			wp_dequeue_style( 'vulocart-account' );
			$page = self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_content' => $content,
				)
			);
			$this->go_to( get_permalink( $page ) );
			( new Block() )->enqueue_storefront_bootstrap();

			$this->assertSame( $expected, wp_style_is( 'vulocart-account', 'enqueued' ) );
		}
	}
}
