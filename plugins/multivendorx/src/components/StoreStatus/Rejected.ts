import { __ } from '@wordpress/i18n';

export default {
	id: 'rejected',
	priority: 1,
	name: __('Rejected', 'dc-woocommerce-multi-vendor'),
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
					title: __('Log in to dashboard', 'dc-woocommerce-multi-vendor'),
					icon: 'success',
				},
				{
					title: __('View rejection reason', 'dc-woocommerce-multi-vendor'),
					icon: 'success',
				},
				{
					title: __('Submit new application', 'dc-woocommerce-multi-vendor'),
					icon: 'success',
				},
				{
					title: __(
						'Cannot modify products or settings',
						'dc-woocommerce-multi-vendor'
					),
					icon: 'cross',
				},
				{
					title: __('Cannot sell or fulfill orders', 'dc-woocommerce-multi-vendor'),
					icon: 'cross',
				},
			],
		},
		{
			key: 'rejected_msg',
			label: __('Message shown to rejected stores', 'dc-woocommerce-multi-vendor'),
			type: 'textarea',
			des: __('What rejected stores can do', 'dc-woocommerce-multi-vendor'),
		},
	],
};
