/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'facilitator',
	priority: 7,
	headerTitle: __('Facilitator', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Facilitators are users who assist stores and earn a commission or fee for their role. You can define a global facilitator, assign store-specific facilitators, and configure payment rules for each.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'facilitator',
	submitUrl: 'settings',
	moduleEnabled: 'facilitator',
	proSetting: true,
	modal: [
		{
			key: 'facilitator',
			type: 'select',
			label: __('Facilitators', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Assign a user as a facilitator who will receive the facilitator fee.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'Configure the facilitator fee structure directly from <a href="' +
				multivendorxAppLocalizer.site_url +
				'/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=commissions">this section</a>.',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'facilitator',
			size: '40%',
			options: multivendorxAppLocalizer.facilitators_list,
		},
		{
			key: 'facilitator_permissions',
			type: 'checkbox',
			label: __('Facilitator permissions', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Define what financial and commission-related capabilities are available to facilitators.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'read_shop_earning',
					label: __('View wallet', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Allow facilitators to access and view wallet earnings.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'read_shop_earning',
				},
				{
					key: 'view_transactions',
					label: __('View transactions', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Allow facilitators to view all wallet transaction records.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'view_transactions',
				},
				{
					key: 'edit_withdrawl_request',
					label: __('Request withdrawals', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Allow facilitators to submit withdrawal requests from wallet balance.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'edit_withdrawl_request',
				},
				{
					key: 'read_payout_section',
					label: __('Payout Settings', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Allow facilitators to submit withdrawal requests from wallet balance.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'read_payout_section',
				},
			],
			selectDeselect: true,
		}
	],
};
