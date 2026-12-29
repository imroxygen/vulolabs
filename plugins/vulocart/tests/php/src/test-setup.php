<?php
/**
 * First-time setup: when the wizard opens, and the pages it creates.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\SetupWizard;

/**
 * Setup and its routes.
 */
class Test_Setup extends TestCase {

	/**
	 * Only administrators.
	 */
	public function test_access() {
		foreach ( array( array( 'GET', '/setup' ), array( 'POST', '/setup/pages' ), array( 'POST', '/setup/done' ) ) as $route ) {
			$this->assertSame( 401, $this->rest( $route[0], $route[1], array( 'pages' => array( 'shop' ) ) )[0] );
		}
	}

	/**
	 * Creates the chosen pages, once, with blocks the storefront finds.
	 */
	public function test_pages_are_created_once() {
		$this->as_admin();
		$this->assertSame( array( '', '', '', '' ), array_column( $this->rest( 'GET', '/setup' )[1]['pages'], 'url' ) );

		$this->assertSame( 400, $this->rest( 'POST', '/setup/pages', array( 'pages' => array( 'other' ) ) )[0] );

		list( $status, $state ) = $this->rest( 'POST', '/setup/pages', array( 'pages' => array( 'shop' ) ) );
		$this->assertSame( 200, $status );
		$this->assertSame( array( true, false, false, false ), array_map( 'boolval', array_column( $state['pages'], 'url' ) ) );

		$all = array( 'pages' => array( 'shop', 'cart', 'checkout', 'account' ) );
		$this->rest( 'POST', '/setup/pages', $all );
		$state = $this->rest( 'POST', '/setup/pages', $all )[1];
		$this->assertNotContains( '', array_column( $state['pages'], 'url' ) );
		$this->assertCount( 4, get_posts( array( 'post_type' => 'page', 'numberposts' => -1 ) ) );

		foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1 ) ) as $page ) {
			$this->assertSame( $page->post_content, serialize_blocks( parse_blocks( $page->post_content ) ), $page->post_title );
		}
	}

	/**
	 * Finishing is remembered, and the Dashboard knows.
	 */
	public function test_done() {
		$this->as_admin();
		$this->assertFalse( $this->rest( 'GET', '/dashboard' )[1]['setup_done'] );
		$this->assertTrue( $this->rest( 'POST', '/setup/done' )[1]['done'] );
		$this->assertTrue( $this->rest( 'GET', '/dashboard' )[1]['setup_done'] );
	}

	/**
	 * A new store opens the wizard; activating VuloCart again, or several plugins at once, does not.
	 */
	public function test_opens_for_a_new_store_only() {
		SetupWizard::on_activation();
		$this->assertFalse( get_option( SetupWizard::REDIRECT_OPTION ), 'This store already runs.' );

		delete_option( 'vulocart_modules_seeded' );
		delete_option( 'vulocart_settings' );
		$_GET['activate-multi'] = 'true';
		SetupWizard::on_activation();
		unset( $_GET['activate-multi'] );
		$this->assertFalse( get_option( SetupWizard::REDIRECT_OPTION ) );

		SetupWizard::on_activation();
		$this->assertNotEmpty( get_option( SetupWizard::REDIRECT_OPTION ) );
	}
}
