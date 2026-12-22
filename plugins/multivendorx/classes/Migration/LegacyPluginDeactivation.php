<?php
/**
 * LegacyPluginDeactivation class file.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\Migration;

use VuloLabs\Engagement\Engagement;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the site admin before deactivating a legacy marketplace plugin (Dokan/WC Vendors/WCFM)
 * once its order/commission data has already been migrated into MultiVendorX. The migration
 * classes themselves only ever record the pending basenames via mark_pending() - they never
 * call deactivate_plugins() directly, so nothing is turned off without an explicit admin click.
 *
 * @class       LegacyPluginDeactivation class
 * @version     5.0.0
 * @author      MultiVendorX
 */
class LegacyPluginDeactivation {

	/** Option holding the basenames of legacy plugins awaiting admin-confirmed deactivation. */
	const OPTION = 'multivendorx_pending_plugin_deactivation';

	/** Admin-post.php action name for the "Deactivate now" link. */
	const ACTION = 'multivendorx_confirm_plugin_deactivation';

	/**
	 * Constructor. Hooks the notice registration and its confirmation handler.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'maybe_register_notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_confirm' ) );
	}

	/**
	 * Record a legacy plugin as ready to be deactivated, pending admin confirmation. Called by
	 * the Migration\* classes in place of calling deactivate_plugins() themselves.
	 *
	 * @param string $basename Plugin basename, e.g. 'dokan-lite/dokan.php'.
	 * @return void
	 */
	public static function mark_pending( $basename ) {
		$pending = get_option( self::OPTION, array() );
		if ( ! in_array( $basename, $pending, true ) ) {
			$pending[] = $basename;
			update_option( self::OPTION, $pending, false );
		}
	}

	/**
	 * Register the admin notice asking for confirmation, if any legacy plugin is pending.
	 * Priority 'immediate' so it always shows (outranks the telemetry consent prompt and the
	 * frequency/promotional caps - see Notices::render()/immediate_notice()).
	 */
	public function maybe_register_notice() {
		if ( ! class_exists( Engagement::class ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$pending = get_option( self::OPTION, array() );
		if ( empty( $pending ) ) {
			return;
		}

		if ( $this->pending_requires_network_capability( $pending ) && ! current_user_can( 'manage_network_plugins' ) ) {
			return;
		}

		Engagement::instance()->notices->request(
			array(
				'kind'     => 'notice',
				'id'       => 'multivendorx_confirm_legacy_deactivation',
				'type'     => 'system',
				'source'   => 'multivendorx',
				'priority' => 'immediate',
				'content'  => array(
					'title'       => __( 'MultiVendorX migration complete', 'dc-woocommerce-multi-vendor' ),
					'description' => __( 'Your order and commission data has been migrated to MultiVendorX. The previous marketplace plugin is still active - deactivate it now?', 'dc-woocommerce-multi-vendor' ),
					'layout'      => 'card',
				),
				'actions'  => array(
					array(
						'id'    => 'deactivate',
						'label' => __( 'Deactivate now', 'dc-woocommerce-multi-vendor' ),
						'type'  => 'url',
						'url'   => wp_nonce_url(
							add_query_arg( 'action', self::ACTION, admin_url( 'admin-post.php' ) ),
							self::ACTION
						),
					),
					array(
						'id'    => 'dismiss',
						'label' => __( 'Not now', 'dc-woocommerce-multi-vendor' ),
						'type'  => 'dismiss',
					),
				),
			)
		);
	}

	/**
	 * Admin-post.php handler for the "Deactivate now" link - the only place in this plugin that
	 * actually calls deactivate_plugins() on a legacy marketplace plugin, and only ever in
	 * direct response to this authenticated, nonced admin click.
	 */
	public function handle_confirm() {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'dc-woocommerce-multi-vendor' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$pending = get_option( self::OPTION, array() );

		if ( $this->pending_requires_network_capability( $pending ) && ! current_user_can( 'manage_network_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'dc-woocommerce-multi-vendor' ) );
		}

		foreach ( $pending as $basename ) {
			if ( is_multisite() && is_plugin_active_for_network( $basename ) ) {
				deactivate_plugins( $basename, false, true );
			} elseif ( is_plugin_active( $basename ) ) {
				deactivate_plugins( $basename );
			}
		}

		delete_option( self::OPTION );

		wp_safe_redirect( wp_get_referer() ?: admin_url() ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
		exit;
	}

	/**
	 * Whether any of the given legacy plugin basenames is network-active, which requires the
	 * `manage_network_plugins` capability (not merely `activate_plugins`/`manage_options`) to
	 * deactivate on a multisite install - deactivating it affects every site on the network.
	 *
	 * @param array $basenames Plugin basenames to check.
	 * @return bool
	 */
	private function pending_requires_network_capability( $basenames ) {
		if ( ! is_multisite() ) {
			return false;
		}

		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( $basenames as $basename ) {
			if ( is_plugin_active_for_network( $basename ) ) {
				return true;
			}
		}

		return false;
	}
}
