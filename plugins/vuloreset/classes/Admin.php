<?php
/**
 * Admin class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

defined( 'ABSPATH' ) || exit;

/**
 * The owner's admin menu.
 */
class Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_script' ) );
		add_filter( 'plugin_action_links_' . VuloReset()->plugin_base, array( $this, 'add_action_links' ) );
	}

	/**
	 * Registers the menu, for the owner only.
	 *
	 * @return void
	 */
	public function add_menus() {
		if ( ! VuloReset()->access->can_manage() ) {
			return;
		}

		add_menu_page( 'VuloReset', 'VuloReset', 'manage_options', 'vuloreset', array( $this, 'create_admin_page' ), 'dashicons-update', 59 );
	}

	/**
	 * Renders the mount point of the React app.
	 *
	 * @return void
	 */
	public function create_admin_page() {
		echo '<div id="admin-main-wrapper" class="admin-main-wrapper"></div>';
	}

	/**
	 * Loads the app on its own screen.
	 *
	 * @return void
	 */
	public function enqueue_admin_script() {
		$screen = get_current_screen();

		if ( $screen && 'toplevel_page_vuloreset' === $screen->id ) {
			FrontendScripts::enqueue();
		}
	}

	/**
	 * Adds a settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function add_action_links( $links ) {
		if ( VuloReset()->access->can_manage() ) {
			array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=vuloreset' ) ), esc_html__( 'Setup', 'vuloreset' ) ) );
		}

		return $links;
	}
}
