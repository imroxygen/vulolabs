import { __ } from '@wordpress/i18n';

export default {
	id: 'permanently-rejected',
	priority: 1,
	name: __('Permanently Rejected', 'dc-woocommerce-multi-vendor'),
	desc: '',
	icon: 'adminfont-store-inventory',
	submitUrl: 'settings',
	modal: [
		{
			key: 'paid_promotion_limit',
			label: __('Account capabilities', 'dc-woocommerce-multi-vendor'),
			type: 'itemlist',
			className: 'checklist',
			items: [
				{
					title: __('Can log in to dashboard', 'dc-woocommerce-multi-vendor'),
					icon: 'cross',
				},
				{
					title: __('Cannot modify store settings', 'dc-woocommerce-multi-vendor'),
					icon: 'cross',
				},
				{
					title: __('Cannot add or edit products', 'dc-woocommerce-multi-vendor'),
					icon: 'cross',
				},
			],
		},
	],
};
