<?php
/**
 * Communications class file.
 *
 * @package Notifima
 */

namespace Notifima\Discovery;

use VuloLabs\Engagement\Engagement;

defined( 'ABSPATH' ) || exit;

/**
 * Prompts admins to upgrade to VuloForm/VuloMail for form/email customization, each via its own independent notice.
 *
 * @version     3.1.9
 * @package     Notifima
 */
class Communications {

	/**
	 * Requests the VuloForm/VuloMail upgrade notices from the shared framework, if available.
	 */
	public function __construct() {
		if ( ! class_exists( Engagement::class ) ) {
			return;
		}

		add_action( 'init', array( $this, 'request_vuloform_upgrade_notice' ) );
		add_action( 'init', array( $this, 'request_vulomail_upgrade_notice' ) );
		add_action( 'init', array( $this, 'request_free_pro_version_mismatch_notice' ) );

		// TEMPORARY -- sample `immediate` notice to compare against the existing queued
		// (onboarding campaign) notice, remove before release.
		// add_action( 'init', array( $this, 'request_sample_immediate_notice' ) );
	}

	/**
	 * Announces VuloForm as the dedicated stock-subscription form customization path. Shows by
	 * default ('operational' -- no impression cap) until it's installed and active; always
	 * dismissible by the admin in the meantime. The "Install"/"Activate" button links to
	 * WordPress's own plugin search/activate screen - the admin installs and activates it
	 * themselves from there.
	 */
	public function request_vuloform_upgrade_notice() {
		if ( ! is_admin() || class_exists( '\VuloForm\VuloForm' ) ) {
			return;
		}

		Engagement::instance()->notices->request(
			array(
				'kind'    => 'notice',
				'id'      => 'notifima_vuloform_announcement',
				'type'    => 'operational',
				'source'  => 'notifima',
				'priority' => 100,
				'content' => array(
					'title'       => __( 'Customize Your Stock Subscription Forms with VuloForm!', 'woocommerce-product-stock-alert' ),
					'description' => __( 'Want more control over the information customers provide when subscribing to product availability alerts? Install and activate VuloForm to access advanced form fields and customize your product stock subscription forms to suit your business needs.', 'woocommerce-product-stock-alert' ),
					'layout'      => 'card',
				),
				'actions' => array_filter(
					array(
						$this->plugin_action( '\VuloForm\VuloForm', 'vuloform/vuloform.php', 'vuloform', __( 'VuloForm', 'woocommerce-product-stock-alert' ) ),
						array(
							'id'    => 'learn_more',
							'label' => __( 'Learn more', 'woocommerce-product-stock-alert' ),
							'type'  => 'url',
							'url'   => 'https://wordpress.org/plugins/vuloform/',
						),
						array(
							'id'    => 'dismiss',
							'label' => __( 'Dismiss', 'woocommerce-product-stock-alert' ),
							'type'  => 'dismiss',
						),
					)
				),
			)
		);
	}

	/**
	 * Announces VuloMail as the dedicated email customization path. Shows by default
	 * ('operational' -- no impression cap) until it's installed and active; always dismissible by
	 * the admin in the meantime. The "Install"/"Activate" button links to WordPress's own plugin
	 * search/activate screen - the admin installs and activates it themselves from there.
	 */
	public function request_vulomail_upgrade_notice() {
		if ( ! is_admin() || class_exists( '\VuloMail\VuloMail' ) ) {
			return;
		}

		Engagement::instance()->notices->request(
			array(
				'kind'    => 'notice',
				'id'      => 'notifima_vulomail_announcement',
				'type'    => 'operational',
				'source'  => 'notifima',
				'priority' => 100,
				'content' => array(
					'title'       => __( 'Personalize Your Notification Emails with VuloMail!', 'woocommerce-product-stock-alert' ),
					'description' => __( 'Give your product availability notifications a personal touch! Install and activate VuloMail to customize email templates and create branded, professional communication for your customers.', 'woocommerce-product-stock-alert' ),
					'layout'      => 'card',
				),
				'actions' => array_filter(
					array(
						$this->plugin_action( '\VuloMail\VuloMail', 'vulomail/vulomail.php', 'vulomail', __( 'VuloMail', 'woocommerce-product-stock-alert' ) ),
						array(
							'id'    => 'learn_more',
							'label' => __( 'Learn more', 'woocommerce-product-stock-alert' ),
							'type'  => 'url',
							'url'   => 'https://wordpress.org/plugins/vulomail/',
						),
						array(
							'id'    => 'dismiss',
							'label' => __( 'Dismiss', 'woocommerce-product-stock-alert' ),
							'type'  => 'dismiss',
						),
					)
				),
			)
		);
	}

	/**
	 * Requests a notice when the installed Pro plugin version is below the required minimum.
	 * Re-evaluated every request - once dismissed, the framework's own per-id dismiss record
	 * keeps it hidden until either Pro is updated (the condition itself goes false) or a
	 * different required version makes it eligible again with a new id (below).
	 */
	public function request_free_pro_version_mismatch_notice() {
		if ( ! is_admin() ) {
			return;
		}

		$pro_plugin_version = defined( 'NOTIFIMA_PRO_PLUGIN_VERSION' ) ? NOTIFIMA_PRO_PLUGIN_VERSION : '';

		if (
			empty( $pro_plugin_version ) ||
			version_compare( $pro_plugin_version, NOTIFIMA_REQUIRED_PRO_VERSION, '>=' )
		) {
			return;
		}

		Engagement::instance()->notices->request(
			array(
				'kind'    => 'notice',
				'id'      => 'notifima_free_pro_version_mismatch_' . NOTIFIMA_REQUIRED_PRO_VERSION,
				'type'    => 'operational',
				'source'  => 'notifima',
				'content' => array(
					'title'       => __( 'Notifima Pro needs an update', 'woocommerce-product-stock-alert' ),
					'description' => sprintf(
						/* translators: %s: Minimum required Notifima Pro version. */
						__( 'This version of Notifima needs Notifima Pro %s or later. Update Pro to keep every feature working.', 'woocommerce-product-stock-alert' ),
						NOTIFIMA_REQUIRED_PRO_VERSION
					),
					'layout'      => 'inline',
				),
				'actions' => array(
					array(
						'id'    => 'update',
						'label' => __( 'Update now', 'woocommerce-product-stock-alert' ),
						'type'  => 'url',
						'url'   => admin_url( 'plugins.php' ),
					),
					array(
						'id'    => 'dismiss',
						'label' => __( 'Dismiss', 'woocommerce-product-stock-alert' ),
						'type'  => 'dismiss',
					),
				),
			)
		);
	}

	/**
	 * Builds this notice's action for one companion plugin, reflecting its actual state: not
	 * present at all -> links to WordPress's own plugin search screen ("Install X"); present but
	 * inactive -> the exact nonced link WordPress's own Plugins list uses for its "Activate"
	 * action ("Activate X"), so clicking it goes through WordPress's standard activation handler,
	 * not any code of ours; already active -> no action (null). Never installs or activates
	 * anything itself in either case.
	 *
	 * @param string $class       Fully-qualified main class, e.g. '\VuloForm\VuloForm'.
	 * @param string $plugin_file Plugin basename, e.g. 'vuloform/vuloform.php'.
	 * @param string $slug        Plugin slug, used for the install-search URL.
	 * @param string $label       Plugin display name, e.g. 'VuloForm'.
	 * @return array|null
	 */
	private function plugin_action( $class, $plugin_file, $slug, $label ) {
		if ( class_exists( $class ) ) {
			return null;
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		if ( array_key_exists( $plugin_file, get_plugins() ) ) {
			return array(
				'id'    => 'activate_' . $slug,
				/* translators: %s: Plugin name. */
				'label' => sprintf( __( 'Activate %s', 'woocommerce-product-stock-alert' ), $label ),
				'type'  => 'url',
				'url'   => wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . $plugin_file ), 'activate-plugin_' . $plugin_file ),
			);
		}

		return array(
			'id'    => 'install_' . $slug,
			/* translators: %s: Plugin name. */
			'label' => sprintf( __( 'Install %s', 'woocommerce-product-stock-alert' ), $label ),
			'type'  => 'url',
			'url'   => admin_url( 'plugin-install.php?s=' . $slug . '&tab=search&type=term' ),
		);
	}

	public function request_sample_immediate_notice() {
		if ( ! is_admin() ) {
			return;
		}

		Engagement::instance()->notices->request(
			array(
				'kind'      => 'notice',
				'id'        => 'notifima_sample_immediate_notice',
				'type'      => 'product_discovery',
				'source'    => 'notifima',
				'priority'  => 'immediate',
				'content'   => array(
					'title'       => '[TEST] Immediate sample notice',
					'description' => 'This notice has immediate: true -- it should always render ahead of the queued onboarding campaign notice, even while that one is also eligible.',
					'layout'      => 'card',
				),
				'actions'   => array(
					array(
						'id'    => 'dismiss',
						'label' => __( 'Dismiss', 'woocommerce-product-stock-alert' ),
						'type'  => 'dismiss',
					),
				),
			)
		);
	}

}
