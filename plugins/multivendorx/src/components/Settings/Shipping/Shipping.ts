/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'shipping',
	priority: 1,
	headerTitle: __('Shipping', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Choose whether stores follow a step-by-step guided process through the category hierarchy or freely select multiple categories & subcategories without restrictions.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'shipping',
	submitUrl: 'settings',
	modal: [
		{
			key: 'shipping_class_access',
			type: 'choice-toggle',
			label: __('Shipping classes available to stores', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Choose which shipping classes store can assign to their products.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>Marketplace Shipping Classes Only - Stores can assign shipping classes created by the marketplace administrator.</li><li>Marketplace & Store Shipping Classes - Stores can assign both marketplace shipping classes and shipping classes created for their own store.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),

			options: [
				{
					key: 'store',
					label: __('Store Shipping Classes Only', 'dc-woocommerce-multi-vendor'),
					value: 'store',
				},
				{
					key: 'both',
					label: __('Marketplace & Store Shipping Classes', 'dc-woocommerce-multi-vendor'),
					value: 'both',
				},
			],
			moduleEnabled: 'store-shipping',
		},
		{
			key: 'shipping_modules',
			type: 'expandable-panel',
			moduleEnabled: 'store-shipping',
			label: __('Shipping methods available to stores ', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'See which shipping options your stores can offer to customers. Each method determines how shipping costs are calculated.',
				'dc-woocommerce-multi-vendor'
			),
			settingDescription: __(
				'Control which shipping options stores can use to calculate and manage delivery costs for their products. Enable or disable specific shipping methods to decide how stores define shipping charges across different locations.',
				'dc-woocommerce-multi-vendor'
			),
			modal: [
				{
					id: 'zone-wise-shipping',
					icon: 'zone-wise-shipping',
					label: 'Zone based shipping',
					disableBtn: true,
					moduleEnabled: 'store-shipping',
					desc: 'Stores can configure multiple shipping zones.',
					formFields: [
						{
							key: 'paid_promotion_limit',
							label: 'Shipping Zones',
							type: 'itemlist',
							className: 'badge-list',
							items: multivendorxAppLocalizer.zones_list,
						},
						{
							key: 'add_new_zone',
							type: 'button',
							label: ' ',
							name: __('Add New Zone', 'dc-woocommerce-multi-vendor'),
							position: 'left',
							desc: __(
								'Create shipping zones in WooCommerce → Shipping using the ‘Add Zone’ button. Assign the shipping method ‘Store shipping’ to let each store set its own shipping costs for that zone.',
								'dc-woocommerce-multi-vendor'
							),
							icon: 'plus',
							onClick: () => {
								window.open(
									`${multivendorxAppLocalizer.admin_url}admin.php?page=wc-settings&tab=shipping`,
									'_blank'
								);
							},
						},
						{
							key: 'shipping',
							type: 'notice',
							message: __(
								'Create shipping zones in<b> WooCommerce → Shipping using the ‘Add Zone’ button </b>. Assign the shipping method ‘Store shipping’ to let each store set its own shipping costs for that zone.',
								'dc-woocommerce-multi-vendor'
							),
							noticeType: 'info',
							displayPosition: 'notice',
						},
					],
				},
				{
					id: 'country-wise-shipping',
					icon: 'country-shipping',
					label: 'Country-wise shipping',
					moduleEnabled: 'store-shipping',
					disableBtn: true,
					desc: 'Let store set specific shipping rates based on destination countries.',
					formFields: [
						{
							key: 'country_shipping_method_name',
							type: 'text',
							label: 'Method name',
							placeholder: 'Enter Name',
						},
					],
				},
				{
					id: 'distance-based-shipping',
					icon: 'store-shipping',
					label: 'Distance-based shipping',
					disableBtn: true,
					moduleEnabled: 'store-shipping',
					desc: 'Calculate shipping costs based on actual distance between locations.',
					formFields: [
						{
							key: 'distance_shipping_method_name',
							type: 'text',
							label: 'Method name',
							placeholder: 'Enter Name',
						},
					],
				},
			],
		},
		{
			key: 'shipping_providers',
			type: 'checkbox',
			label: __(' Shipping carriers', 'dc-woocommerce-multi-vendor'),
			moduleEnabled: 'store-shipping',
			settingDescription: __(
				' Choose which shipping providers stores can use. Only the carriers you enable will be available for sellers to ship their products and add tracking details. This helps keep all shipments through trusted, approved providers.',
				'dc-woocommerce-multi-vendor'
			),

			addNewBtnText: 'Add Custom Provider',
			options: [
				{
					key: 'australia_post',
					label: __('Australia post', 'dc-woocommerce-multi-vendor'),
					value: 'australia_post',
					edit: true,
				},
				{
					key: 'canada_post',
					label: __('Canada post', 'dc-woocommerce-multi-vendor'),
					value: 'canada_post',
					edit: true,
				},
				{
					key: 'city_link',
					label: __('City link', 'dc-woocommerce-multi-vendor'),
					value: 'city_link',
					edit: true,
				},
				{
					key: 'dhl',
					label: __('DHL', 'dc-woocommerce-multi-vendor'),
					value: 'dhl',
					edit: true,
				},
				{
					key: 'fastway_south_africa',
					label: __('Fastway South Africa', 'dc-woocommerce-multi-vendor'),
					value: 'fastway_south_africa',
					edit: true,
				},
				{
					key: 'fedex',
					label: __('FedEx', 'dc-woocommerce-multi-vendor'),
					value: 'fedex',
					edit: true,
				},
				{
					key: 'ontrac',
					label: __('OnTrac', 'dc-woocommerce-multi-vendor'),
					value: 'ontrac',
					edit: true,
				},
				{
					key: 'polish_shipping',
					label: __('Polish shipping providers', 'dc-woocommerce-multi-vendor'),
					value: 'polish_shipping',
					edit: true,
				},
			],
			selectDeselect: true,
		},
	],
};
