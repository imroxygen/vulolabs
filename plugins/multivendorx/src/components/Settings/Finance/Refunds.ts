import { __ } from '@wordpress/i18n';

export default {
	id: 'refunds',
	priority: 5,
	headerTitle: __('Refunds', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Control refund rules, eligibility stages, and valid claim periods.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'marketplace-refund',
	submitUrl: 'settings',
	modal: [
		{
			key: 'customer_refund_status',
			type: 'checkbox',
			label: __('Eligible order status for refund', 'dc-woocommerce-multi-vendor'),

			settingDescription: __(
				'Customers can only request a refund when their order is in the selected status.',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'marketplace-refund',
			options: [
				{
					key: 'completed',
					label: __('Completed', 'dc-woocommerce-multi-vendor'),
					value: 'completed',
				},
				{
					key: 'delivered',
					label: __('Delivered', 'dc-woocommerce-multi-vendor'),
					value: 'delivered',
					proSetting: true,
				},
				{
					key: 'processing',
					label: __('Processing', 'dc-woocommerce-multi-vendor'),
					value: 'processing',
				},
				{
					key: 'shipped',
					label: __('Shipped', 'dc-woocommerce-multi-vendor'),
					value: 'shipped',
					proSetting: true,
				},
			],
			selectDeselect: true,
		},
		{
			key: 'refund_days',
			type: 'number',
			label: __('Refund claim period', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Set the number of days within which a customer can request a refund.',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'marketplace-refund',
			size: 8,
			max: 365,
			postText: 'days',
		},
		{
			key: 'refund_reasons',
			type: 'expandable-panel',
			label: __('Refund reasons', 'dc-woocommerce-multi-vendor'),
			placeholder: __('Enter refund reasons here…', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Add one or more reasons that stores can select when handling refund requests.',
				'dc-woocommerce-multi-vendor'
			),
			addNewBtn: true,
			min: 1,
			addNewTemplate: {
				label: 'New Reasons',
				editableFields: {
					title: true,
					description: false,
				},
				disableBtn: true,
			},
			modal: [],
			moduleEnabled: 'marketplace-refund',
		},
	],
};
