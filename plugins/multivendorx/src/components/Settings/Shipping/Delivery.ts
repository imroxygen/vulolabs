import { __ } from '@wordpress/i18n';

export default {
	id: 'delivery',
	priority: 2,
	headerTitle: __('Delivery', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Define the steps orders follow from purchase to completion. Set what customers see in tracking and choose whether orders complete automatically or after customer confirmation.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'delivery',
	submitUrl: 'settings',
	modal: [
		{
			key: 'shipping_stage',
			type: 'expandable-panel',
			proSetting: true,
			moduleEnabled: 'store-shipping',
			label: __('Delivery progress stages', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Steps customers see as their order moves toward delivery. These stages show up in order tracking so customers know where their package is.',
				'dc-woocommerce-multi-vendor'
			),
			name: 'abuse_report_reasons',
			addNewBtn: true,
			min: 2,
			addNewTemplate: {
				label: 'New progress stages',
				desc: 'dummy desc',
				icon: 'rejecte',
				iconEnable: true,
				iconOptions: [
					'delivery',
					'rejecte',
					'delivery-person',
					'pending',
					'order-completed',
					'refund',
					'cart',
					'active',
					'store-shipping',
					'geo-my-wp',
					'per-product-shipping',
					'verification7',
					'verification9',
					'verification3',
					'multi-product',
					'marketplace',
					'location',
					'wholesale1',
				],
			},
		},
		{
			key: 'order-completion-rules',
			type: 'choice-toggle',
			label: __('When orders are marked complete', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Specifies how orders are finalized and transitioned from Delivered to Completed after the package has reached the customer',
				'dc-woocommerce-multi-vendor'
			),
			proSetting: true,
			desc: __(
				'<ul><li>Auto complete on delivery - completes orders automatically when delivery happens (system-controlled).</li><li>Customer confirm delivery - completes orders only if the customer confirms (buyer-controlled).</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'north_america',
					label: __('Auto complete on delivery', 'dc-woocommerce-multi-vendor'),
					value: 'zone_wise',
				},
				{
					key: 'country_wise',
					label: __('Customer confirm delivery', 'dc-woocommerce-multi-vendor'),
					value: 'country_wise',
				},
			],
		},
	],
};
