import { __ } from '@wordpress/i18n';

export default {
	id: 'product-advertising',
	priority: 1,
	headerTitle: __('Product Advertising', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Let stores promote their top products or unique offerings in site-wide placements.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'product-advertising',
	submitUrl: 'settings',
	modal: [
		{
			key: 'store_promotion_limit',
			label: __('Store promotion limit', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Define how many products a store can promote for free and the cost for additional paid promotions.',
				'dc-woocommerce-multi-vendor'
			),
			type: 'nested',
			single: true,
			moduleEnabled: 'product-advertising',
			proSetting: true,
			nestedFields: [
				{
					key: 'free_promotion_limit',
					type: 'number',
					size: 8,
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __(
							'Each store can promote up to',
							'dc-woocommerce-multi-vendor'
						),
					},
					afterElement: {
						type: 'preposttext',
						textType: 'post',
						postText: __(
							'products for free, and can promote up to',
							'dc-woocommerce-multi-vendor'
						),
					},
				},
				{
					key: 'pro_promotion_limit',
					type: 'number',
					size: 8,
					afterElement: {
						type: 'preposttext',
						textType: 'post',
						postText: __(
							'additional products by paying',
							'dc-woocommerce-multi-vendor'
						),
					},
				},
				{
					key: 'promotion_slot_cost',
					type: 'number',
					size: 8,
					afterElement: {
						type: 'preposttext',
						textType: 'post',
						postText: __('per promotion slot.', 'dc-woocommerce-multi-vendor'),
					},
				},
			],
		},

		{
			key: 'expire_after_days',
			type: 'number',
			label: __('Promotion duration', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Set the maximum number of days a product can be promoted.',
				'dc-woocommerce-multi-vendor'
			),
			beforeElement: {
				type: 'preposttext',
				textType: 'pre',
				preText: __(
					'Promoted products can stay visible for up to',
					'dc-woocommerce-multi-vendor'
				),
			},
			postText: __('days', 'dc-woocommerce-multi-vendor'),
			size: 8,
			moduleEnabled: 'product-advertising',
			proSetting: true,
		},
		{
			key: 'store_advertisement_advanced_settings',
			type: 'checkbox',
			label: __('Advanced advertising settings', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Manage how promoted products appear. Control featured status, catalog placement, subscription inclusion, and out-of-stock visibility for advertised items.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'mark_advertised_product_as_featured',
					label: __(
						'Mark advertised products as featured',
						'dc-woocommerce-multi-vendor'
					),
					value: 'mark_advertised_product_as_featured',
					desc: __(
						'Automatically mark advertised products as featured. They will be removed from the featured list once advertising expires.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'out_of_stock_visibility',
					label: __(
						'Hide promoted products when out of stock',
						'dc-woocommerce-multi-vendor'
					),
					value: 'out_of_stock_visibility',
					desc: __(
						'Hide advertised products that are out of stock. Note: if WooCommerce’s out-of-stock visibility setting is enabled, products will be hidden regardless of this setting.',
						'dc-woocommerce-multi-vendor'
					),
				},
			],
			selectDeselect: true,
			proSetting: true,
			moduleEnabled: 'product-advertising',
		},
	],
};
