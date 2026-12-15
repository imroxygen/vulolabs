<?php
/**
 * MultiVendorX webhooks integration.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX;

defined( 'ABSPATH' ) || exit;

use MultiVendorX\Commission\CommissionUtil;
use MultiVendorX\Store\Store;
use MultiVendorX\Store\StoreUtil;

/**
 * Registers MultiVendorX webhook topics and admin localization data.
 */
class Webhooks {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'multivendorx_webhooks_topics', array( $this, 'multivendorx_register_webhook_topics' ) );
		add_filter( 'multivendorx_localize_scripts', array( $this, 'multivendorx_localize_webhook_topics' ) );
		add_action( 'multivendorx_after_store_active', array( $this, 'multivendorx_trigger_store_created_webhook' ) );
		add_action( 'multivendorx_after_calculate_commission', array( $this, 'multivendorx_trigger_commission_created_webhook' ), 10, 3 );
	}

	/**
	 * Register available MultiVendorX webhook topics.
	 *
	 * @param array $topics Existing webhook topics.
	 * @return array
	 */
	public function multivendorx_register_webhook_topics( $topics ) {
		$topics['store.created'] = array(
			'label' => __( 'Store Created', 'dc-woocommerce-multi-vendor' ),
		);
		$topics['commission.created'] = array(
			'label' => __( 'Commission Created', 'dc-woocommerce-multi-vendor' ),
		);

		return $topics;
	}

	/**
	 * Dispatch the store-created webhook.
	 *
	 * @param int $store_id Store ID.
	 * @return void
	 */
	public function multivendorx_trigger_store_created_webhook( $store_id ) {
		$store_id = (int) $store_id;
		$store    = Store::get_store( $store_id );
		$user_id  = StoreUtil::get_primary_owner( $store_id );

		do_action(
			'multivendorx_webhooks_trigger',
			'store.created',
			array(
				'store_id' => (int) $store_id,
				'user_id'  => (int) $user_id,
				'name'     => $store ? $store->get( Utill::STORE_SETTINGS_KEYS['name'] ) : '',
				'slug'     => $store ? $store->get( Utill::STORE_SETTINGS_KEYS['slug'] ) : '',
				'status'   => $store ? $store->get( Utill::STORE_SETTINGS_KEYS['status'] ) : '',
			)
		);
	}

	/**
	 * Dispatch the commission-created webhook.
	 *
	 * @param int   $commission_id Commission ID.
	 * @param mixed $store_order Store order object.
	 * @param mixed $main_order Main WooCommerce order object.
	 * @return void
	 */
	public function multivendorx_trigger_commission_created_webhook( $commission_id, $store_order, $main_order ) {
		$commission = CommissionUtil::get_commission_db( (int) $commission_id );

		do_action(
			'multivendorx_webhooks_trigger',
			'commission.created',
			array(
				'commission_id'          => (int) $commission_id,
				'store_id'               => (int) ( is_object( $store_order ) ? $store_order->get_meta( Utill::POST_META_SETTINGS['store_id'] ) : 0 ),
				'order_id'               => is_object( $store_order ) ? (int) $store_order->get_id() : 0,
				'main_order_id'          => is_object( $main_order ) ? (int) $main_order->get_id() : 0,
				'customer_id'            => isset( $commission->customer_id ) ? (int) $commission->customer_id : 0,
				'marketplace_commission' => isset( $commission->marketplace_commission ) ? (float) $commission->marketplace_commission : 0,
				'store_earning'          => isset( $commission->store_earning ) ? (float) $commission->store_earning : 0,
				'store_payable'          => isset( $commission->store_payable ) ? (float) $commission->store_payable : 0,
				'currency'               => isset( $commission->currency ) ? (string) $commission->currency : '',
				'status'                 => isset( $commission->status ) ? (string) $commission->status : '',
			)
		);
	}

	/**
	 * Add webhook topics to admin localization data.
	 *
	 * @param array $scripts Localization scripts.
	 * @return array
	 */
	public function multivendorx_localize_webhook_topics( $scripts ) {
		if ( ! isset( $scripts['multivendorx-admin-script']['data'] ) ) {
			return $scripts;
		}

		$topics = apply_filters( 'multivendorx_webhooks_topics', array() );

		$scripts['multivendorx-admin-script']['data']['webhooks'] = array(
			'topics' => array_map(
				static function ( $key, $topic ) {
					return array(
						'value' => $key,
						'label' => $topic['label'],
					);
				},
				array_keys( $topics ),
				$topics
			),
		);

		return $scripts;
	}
}
