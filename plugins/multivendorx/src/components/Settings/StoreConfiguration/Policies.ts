import { __ } from '@wordpress/i18n';

export default {
	id: 'policies',
	priority: 9,
	headerTitle: __('Policies', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Define and publish the rules and guidelines that apply to your marketplace.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'store-policy',
	submitUrl: 'settings',
	modal: [
		{
			key: 'store_policy',
			type: 'textarea',
			desc: __(
				'Policies created by the admin are displayed by default. Stores can edit and override their own policies.',
				'dc-woocommerce-multi-vendor'
			),
			usePlainText: false,
			label: __('Store policy', 'dc-woocommerce-multi-vendor'),
			moduleEnabled: 'store-policy',
		},
		{
			key: 'shipping_policy',
			type: 'textarea',
			desc: __(
				'Admin-created shipping policies are displayed by default. Stores can modify them as needed.',
				'dc-woocommerce-multi-vendor'
			),
			usePlainText: false,
			label: __('Shipping policy', 'dc-woocommerce-multi-vendor'),
			moduleEnabled: 'store-policy',
		},
		{
			key: 'refund_policy',
			type: 'textarea',
			desc: __(
				'Admin creates refund policies. Stores can adjust them for their store.',
				'dc-woocommerce-multi-vendor'
			),
			usePlainText: false,
			label: __('Refund policy', 'dc-woocommerce-multi-vendor'),
			moduleEnabled: 'store-policy',
		},
		{
			key: 'cancellation_policy',
			type: 'textarea',
			desc: __(
				'Default cancellation, return, or exchange policies set by the admin are displayed. Stores can override them.',
				'dc-woocommerce-multi-vendor'
			),
			usePlainText: false,
			label: __(
				'Cancellation / return / exchange policy',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'store-policy',
		},
	],
};
