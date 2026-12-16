import { __ } from '@wordpress/i18n';

export default {
	id: 'store-inventory',
	priority: 6,
	headerTitle: __('Store Inventory', 'dc-woocommerce-multi-vendor'),
	settingTitle: 'Store Inventory Notifications',
	headerDescription: __(
		'Manage inventory alerts and stock monitoring settings for stores in your marketplace.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'store-inventory',
	submitUrl: 'settings',
	modal: [
		{
			key: 'store_rating_page',
			type: 'notice',
			message: __(
				'<b>Note: </b>You can configure or customize the notification templates for these alerts from the <b><a class="link-item" href="#&tab=settings&subtab=events-delivery">Notification Settings</a> </b> section.',
				'dc-woocommerce-multi-vendor'
			),
			noticeType: 'info',
			display: 'notice',
		},
		{
			key: 'low_stock_notifications', // changed key
			type: 'nested',
			label: __('Low stock alerts', 'dc-woocommerce-multi-vendor'),
			single: true,
			proSetting: true,
			moduleEnabled: 'store-inventory',
			nestedFields: [
				{
					key: 'low_stock_alert',
					type: 'checkbox',
					proSetting: true,
					moduleEnabled: 'store-inventory',
					options: [
						{
							key: 'low_stock_alert',
							value: 'low_stock_alert',
						},
					],
					look: 'toggle',
				},
				{
					key: 'low_stock_alert_threshold',
					type: 'number',
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __(
							'Notify stores when inventory reaches below',
							'dc-woocommerce-multi-vendor'
						),
					},
					afterElement: {
						type: 'preposttext',
						textType: 'post',
						postText: __('units.', 'dc-woocommerce-multi-vendor'),
					},
					size: 8,
					dependent: {
						key: 'low_stock_alert', // field it depends on
						value: 'low_stock_alert', // value that must be selected
						set: true, // show when this value is selected
					},
				},
			],
		},
		{
			key: 'out_of_stock_notifications', // main key for this nested setting
			type: 'nested',
			label: __('Out of stock alerts', 'dc-woocommerce-multi-vendor'),
			single: true,
			moduleEnabled: 'store-inventory',
			proSetting: true,
			nestedFields: [
				{
					key: 'out_of_stock_alert',
					type: 'checkbox',
					proSetting: true,
					moduleEnabled: 'store-inventory',
					options: [
						{
							key: 'out_of_stock_alert',
							value: 'out_of_stock_alert',
						},
					],
					look: 'toggle',
				},
				{
					key: 'out_of_stock_alert_threshold',
					type: 'number',
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __(
							'Notify stores when inventory reaches below',
							'dc-woocommerce-multi-vendor'
						),
					},
					afterElement: {
						type: 'preposttext',
						textType: 'post',
						postText: __('units.', 'dc-woocommerce-multi-vendor'),
					},
					size: 8,
					dependent: {
						key: 'out_of_stock_alert', // depends on checkbox
						value: 'out_of_stock_alert', // show when selected
						set: true,
					},
				},
			],
		},

		// {
		//     key: 'low_stock_alert',
		//     type: 'checkbox',
		//     label: __('Low stock alerts', 'dc-woocommerce-multi-vendor'),
		//     desc: __(
		//         'Automatically notify stores when product inventory drops below a specified level',
		//         'multivendorx'
		//     ),
		//     options: [
		//         {
		//             key: 'low_stock_alert',
		//             value: 'low_stock_alert',
		//         },
		//     ],
		//     look: 'toggle',
		//     // //proSetting:true
		// },
		// {
		//     key: 'low_stock_alert_threshold',
		//     type: 'number',
		//     label: __('Low stock alert threshold', 'dc-woocommerce-multi-vendor'),
		//     desc: __(
		//         'Set the minimum inventory count that triggers low stock notifications',
		//         'multivendorx'
		//     ),
		//     dependent: {
		//         key: 'low_stock_alert',
		//         value: 'low_stock_alert',
		//     },
		//     // //proSetting:true
		// },
		// {
		//     key: 'out_of_stock_alert',
		//     type: 'checkbox',
		//     label: __('Out of stock alerts', 'dc-woocommerce-multi-vendor'),
		//     desc: __(
		//         'Automatically notify stores when products become completely unavailable',
		//         'multivendorx'
		//     ),
		//     options: [
		//         {
		//             key: 'out_of_stock_alert',
		//             value: 'out_of_stock_alert',
		//         },
		//     ],
		//     look: 'toggle',
		//     // //proSetting:true
		// },
		// {
		//     key: 'out_of_stock_alert_threshold',
		//     type: 'number',
		//     label: __('Out of stock alert threshold', 'dc-woocommerce-multi-vendor'),
		//     desc: __(
		//         'Set the inventory level (typically 0) that triggers out of stock notifications.',
		//         'multivendorx'
		//     ),
		//     dependent: {
		//         key: 'out_of_stock_alert',
		//         value: 'out_of_stock_alert',
		//     },
		//     // //proSetting:true
		// },
	],
};
