<?php
/**
 * FrontendScripts class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the built admin app.
 */
class FrontendScripts {

	/**
	 * Enqueues the scripts, styles and their data.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$url          = VuloReset()->plugin_url . 'assets/';
		$dependencies = array();

		foreach ( array( 'vendors', 'index' ) as $name ) {
			$path  = VuloReset()->plugin_path . 'assets/js/' . $name . '.asset.php';
			$asset = file_exists( $path )
				? include $path
				: array(
					'dependencies' => array( 'wp-element', 'wp-i18n' ),
					'version'      => VULORESET_PLUGIN_VERSION,
				);

			if ( 'vendors' === $name && ! file_exists( VuloReset()->plugin_path . 'assets/js/vendors.js' ) ) {
				continue;
			}

			wp_enqueue_script( 'vuloreset-' . $name, $url . 'js/' . $name . '.js', array_merge( $asset['dependencies'], $dependencies ), $asset['version'], true );
			$dependencies[] = 'vuloreset-' . $name;
		}

		wp_set_script_translations( 'vuloreset-index', 'vuloreset' );
		wp_enqueue_style( 'vuloreset-style', $url . 'styles/index.css', array( 'wp-components', 'dashicons' ), $asset['version'] );

		wp_localize_script(
			'vuloreset-index',
			'vuloresetAppLocalizer',
			array(
				'apiUrl'            => untrailingslashit( get_rest_url() ),
				'restUrl'           => VuloReset()->rest_namespace,
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'downloadUrl'       => add_query_arg(
					array(
						'action'   => Export::ACTION,
						'_wpnonce' => wp_create_nonce( Export::ACTION ),
					),
					admin_url( 'admin-post.php' )
				),
				'version'           => VuloReset()->version,
				// zyra's header and settings components read these on every VuloLabs screen.
				'active_plugins'    => array(),
				'is_data_populated' => false,
				'active_modules'    => array(),
			)
		);
	}
}
