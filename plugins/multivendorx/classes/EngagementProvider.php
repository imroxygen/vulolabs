<?php
/**
 * EngagementProvider class file.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX;

defined( 'ABSPATH' ) || exit;

use VuloLabs\Engagement\Engagement;
use VuloLabs\Engagement\VuloCloudTracker;

/**
 * Registers MultiVendorX as a consumer of the shared MultivendorX Engagement Framework - same
 * pattern as CatalogX's/Notifima's/MooWoodle's own EngagementProvider.
 *
 * @package MultiVendorX
 */
class EngagementProvider {

	const SOURCE = 'multivendorx';

	/**
	 * Guard option so `setup_completed` is only ever dispatched once per
	 * MULTIVENDORX_OTHER_SETTINGS `installed` flag becoming set - same pattern as CatalogX's/
	 * Notifima's/MooWoodle's EngagementProvider.
	 *
	 * @var string
	 */
	const SETUP_DISPATCHED_FLAG = 'multivendorx_engagement_setup_dispatched';

	/**
	 * Registers the provider if the shared framework package is available.
	 */
	public function __construct() {
		if ( ! class_exists( Engagement::class ) ) {
			return;
		}

		add_action( 'multivendorx_loaded', array( $this, 'register' ) );
	}

	/**
	 * Register this plugin with the shared framework. register_campaigns()/
	 * dispatch_setup_completed_on_install() are deferred to `init` separately -
	 * `multivendorx_loaded` fires too early for `__()` calls on translatable content (triggers
	 * WP's "translation loading too early" notice), same reasoning as the other plugins'
	 * EngagementProvider.
	 */
	public function register() {
		Engagement::instance()->register_provider( self::SOURCE, MultiVendorX()->rest_namespace );

		new Discovery\Communications();

		new VuloCloudTracker(
			array(
				'plugin_id'            => self::SOURCE,
				'plugin_version'       => MultiVendorX()->version,
				'vulocloud_url'        => MULTIVENDORX_VULOCLOUD_URL,
				'vulocloud_org_id'     => MULTIVENDORX_VULOCLOUD_ORGANIZATION_ID,
				'rest_namespace'       => MultiVendorX()->rest_namespace,
				'plugin_label'         => 'MultiVendorX',
				'pro_version'          => defined( 'MULTIVENDORX_PRO_PLUGIN_VERSION' ) ? MULTIVENDORX_PRO_PLUGIN_VERSION : '',
				'plugin_file'          => MultiVendorX()->plugin_path . 'dc_product_vendor.php',
				'plugin_base'          => MultiVendorX()->plugin_base,
				'vendor_script_handle' => 'multivendorx-vendor-script',
				'admin_script_handle'  => 'multivendorx-admin-script',
				'admin_style_handle'   => 'multivendorx-index-style',
			)
		);

		add_action( 'init', array( $this, 'register_campaigns' ) );
		add_action( 'init', array( $this, 'dispatch_setup_completed_on_install' ) );
		add_action( 'multivendorx_after_store_active', array( $this, 'dispatch_feature_used_event' ) );
	}

	/**
	 * Register MultiVendorX's onboarding campaign, shown once `setup_completed` fires. Not
	 * gated on usage duration - onboarding is a first-run moment. Priority competes fairly with
	 * the consent prompt and other notices (priority must exceed 90 to win, see
	 * Notices::render()). Hooked to `init`, same early-textdomain reason as register().
	 */
	public function register_campaigns() {
		if ( ! is_admin() ) {
			return;
		}

		Engagement::instance()->notices->request(
			array(
				'kind'      => 'campaign',
				'id'        => 'multivendorx_product_discovery',
				'type'      => 'onboarding',
				'source'    => self::SOURCE,
				'priority'  => 40,
				'trigger'   => array(
					'event' => 'setup_completed',
				),
				'content'   => array(
					'title'       => __( 'Explore more marketplace capabilities', 'dc-woocommerce-multi-vendor' ),
					'description' => __( 'MultiVendorX Pro adds advanced commission rules, vendor subscriptions and dedicated shipping/payment integrations on top of the free marketplace.', 'dc-woocommerce-multi-vendor' ),
					'layout'      => 'card',
				),
				'actions'   => array(
					array(
						'id'    => 'explore',
						'label' => __( 'Explore MultiVendorX Pro', 'dc-woocommerce-multi-vendor' ),
						'type'  => 'url',
						'url'   => MULTIVENDORX_PRO_SHOP_URL,
					),
					array(
						'id'    => 'dismiss',
						'label' => __( 'Dismiss', 'dc-woocommerce-multi-vendor' ),
						'type'  => 'dismiss',
					),
				),
				'frequency' => array(
					'max_impressions' => 2,
					'cooldown_days'   => 14,
				),
			)
		);

		// Previously Promotions::seek_product_review() - its own transient/user-meta dismiss
		// state is superseded by the framework's own frequency cap/dismiss handling.
		Engagement::instance()->notices->request(
			array(
				'kind'      => 'campaign',
				'id'        => 'multivendorx_review_request',
				'type'      => 'review_request',
				'source'    => self::SOURCE,
				'trigger'   => array(
					'event'               => 'setup_completed',
					'minimum_usage_days'  => 14,
				),
				'content'   => array(
					'title'       => __( 'Enjoying MultiVendorX?', 'dc-woocommerce-multi-vendor' ),
					'description' => __( 'If it has helped your business, please consider leaving a quick review. It helps other store owners find us.', 'dc-woocommerce-multi-vendor' ),
					'layout'      => 'card',
				),
				'actions'   => array(
					array(
						'id'    => 'review',
						'label' => __( 'Review now', 'dc-woocommerce-multi-vendor' ),
						'type'  => 'url',
						'url'   => sprintf( 'https://wordpress.org/support/plugin/%s/reviews/#new-post', MultiVendorX()->plugin_slug ),
					),
					array(
						'id'    => 'dismiss',
						'label' => __( 'Remind me later', 'dc-woocommerce-multi-vendor' ),
						'type'  => 'dismiss',
					),
				),
				'frequency' => array(
					'max_impressions' => 3,
					'cooldown_days'   => 30,
				),
			)
		);
	}

	/**
	 * Dispatch `setup_completed` once, the first time the plugin's own `installed` flag is
	 * seen set. Checked on `init`, same reasoning as the other plugins' EngagementProvider -
	 * activation hooks run before this class's own hooks are registered.
	 */
	public function dispatch_setup_completed_on_install() {
		if ( ! is_admin() || ! get_option( Utill::MULTIVENDORX_OTHER_SETTINGS['installed'] ) || get_option( self::SETUP_DISPATCHED_FLAG ) ) {
			return;
		}

		update_option( self::SETUP_DISPATCHED_FLAG, 1, false );

		Engagement::instance()->dispatch( 'setup_completed', array(), self::SOURCE );
	}

	/**
	 * Local usage milestone - dispatched on `multivendorx_after_store_active`, the existing
	 * action classes/RestAPI/Controllers/Stores.php already fires once a store/vendor is
	 * activated. Only actually queued for transmission if telemetry consent is currently
	 * accepted (checked inside TelemetryManager::queue_event()).
	 */
	public function dispatch_feature_used_event() {
		Engagement::instance()->dispatch(
			'feature_used',
			array( 'feature' => 'store_activated' ),
			self::SOURCE
		);
	}
}
