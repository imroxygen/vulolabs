import { __ } from '@wordpress/i18n';

export default {
	id: 'deactivated',
	priority: 1,
	name: __('Permanently deactivated', 'dc-woocommerce-multi-vendor'),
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
					title: __('Cannot log in to dashboard', 'dc-woocommerce-multi-vendor'),
					icon: 'cross',
				},
				{
					title: __(
						'Cannot access selling privileges',
						'dc-woocommerce-multi-vendor'
					),
					icon: 'cross',
				},
				{
					title: __(
						'Cannot view or manage product listings',
						'dc-woocommerce-multi-vendor'
					),
					icon: 'cross',
				},
			],
		},
	],
};
