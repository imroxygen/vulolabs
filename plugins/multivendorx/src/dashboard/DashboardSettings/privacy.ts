/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';
const settings =
	multivendorxAppLocalizer.admin_settings['privacy'].store_policy_override ||
	[];
export default {
	id: 'privacy',
	priority: 8,
	headerTitle: __('Policies', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Define your store’s policies so customers clearly understand your shipping, refund, and return terms.',
		'dc-woocommerce-multi-vendor'
	),
	module: 'privacy',
	headerIcon: 'privacy',
	submitUrl: `stores/${multivendorxAppLocalizer.store_id}`,
	modal: [
		// Store Policy
		{
			type: 'textarea',
			key: 'store_policy',
			label: __('Store policy', 'dc-woocommerce-multi-vendor'),
			usePlainText: false,
			readOnly: !settings.includes('store'),
		},

		// Shipping Policy
		{
			type: 'textarea',
			key: 'shipping_policy',
			label: __('Shipping policy', 'dc-woocommerce-multi-vendor'),
			usePlainText: false,
			readOnly: !settings.includes('shipping'),
		},

		// Refund Policy
		{
			type: 'textarea',
			key: 'refund_policy',
			label: __('Refund policy', 'dc-woocommerce-multi-vendor'),
			usePlainText: false,
			readOnly: !settings.includes('refund'),
		},

		// Cancellation Policy
		{
			type: 'textarea',
			key: 'cancellation_policy',
			label: __(
				'Cancellation / return / exchange policy',
				'dc-woocommerce-multi-vendor'
			),
			usePlainText: false,
			readOnly: !settings.includes('cancellation_return'),
		},

		// Section UI
		{
			type: 'section',
			title: __("Deactivation",'dc-woocommerce-multi-vendor'),
		},

		// Enable Deactivation Toggle
		{
			type: 'checkbox',
			label: __('Enable Deactivation', 'dc-woocommerce-multi-vendor'),
			key: 'enable_deactivation',
			look: 'toggle',
			options: [
				{
					key: 'enable_deactivation',
					value: 'enable_deactivation',
				},
			],
		},

		// Deactivation Reason
		{
			type: 'textarea',
			key: 'deactivation_reason',
			label: __('Deactivation Reason', 'dc-woocommerce-multi-vendor'),
			dependent: {
				key: 'enable_deactivation',
				value: 'enable_deactivation',
			},
		},
	],
};
