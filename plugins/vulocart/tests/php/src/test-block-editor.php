<?php
/**
 * What the block editor gets for the previews of the cart, checkout and account blocks.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Block;

/**
 * Block::enqueue_editor_config().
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
}
