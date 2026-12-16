import { __ } from '@wordpress/i18n';

export default {
	id: 'wholesale',
	priority: 3,
	headerTitle: __('Wholesale', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Configure rules for wholesale buyers and pricing.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'wholesale1',
	submitUrl: 'settings',
	modal: [
		{
			key: 'wholesale_buyer_verification',
			type: 'choice-toggle',
			label: __('Wholesale buyer verification', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Decide how wholesale buyers are approved before they can access bulk pricing.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>Automatic - Any user registering as a wholesale buyer is instantly approved without admin review.</li><li>Manual - Admin must review and approve each wholesale buyer request before access is granted.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'automatic',
					label: __('Automatic', 'dc-woocommerce-multi-vendor'),
					value: 'automatic',
				},
				{
					key: 'manual',
					label: __('Manual', 'dc-woocommerce-multi-vendor'),
					value: 'manual',
				},
			],
			moduleEnabled: 'wholesale',
			proSetting: true,
		},
		{
			key: 'wholesale_price_access',
			type: 'choice-toggle',
			label: __('Who can see wholesale prices', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Choose which users can see wholesale pricing in store catalogs.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>All registered users - Every logged-in customer can see wholesale prices, regardless of approval status.</li><li>Approved wholesale buyers only - Only users approved as wholesale buyers can see wholesale prices.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'registered',
					label: __('All registered users', 'dc-woocommerce-multi-vendor'),
					value: 'registered',
				},
				{
					key: 'wholesale_only',
					label: __('Approved wholesale buyers only', 'dc-woocommerce-multi-vendor'),
					value: 'wholesale_only',
				},
			],
			moduleEnabled: 'wholesale',
			proSetting: true,
		},
		{
			key: 'wholesale_price_display',
			type: 'choice-toggle',
			label: __('How wholesale prices are shown', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Control whether wholesale prices are shown alongside retail prices or separately.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>Along with retail prices - Display both retail and wholesale prices side by side, so buyers can compare.</li><li>Wholesale price only - Replace retail pricing with wholesale pricing for eligible buyers.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'with_retail',
					label: __('Along with retail prices', 'dc-woocommerce-multi-vendor'),
					value: 'with_retail',
				},
				{
					key: 'wholesale_price',
					label: __('Wholesale price only', 'dc-woocommerce-multi-vendor'),
					value: 'wholesale_price',
				},
			],
			moduleEnabled: 'wholesale',
			proSetting: true,
		},
	],
};
