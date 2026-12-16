import { __ } from '@wordpress/i18n';

export default {
	id: 'pending',
	priority: 1,
	name: __('Pending Approval', 'dc-woocommerce-multi-vendor'),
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
					icon: 'success',
				},
				{
					title: __('Cannot modify store settings', 'dc-woocommerce-multi-vendor'),
					icon: 'cross',
				},
				{
					title: __(
						'Denied from adding or editing products',
						'dc-woocommerce-multi-vendor'
					),
					icon: 'cross',
				},
				{
					title: __(
						'Cannot process or fulfill orders',
						'dc-woocommerce-multi-vendor'
					),
					icon: 'cross',
				},
			],
		},
		{
			key: 'pending_msg',
			label: __('Message shown to pending stores', 'dc-woocommerce-multi-vendor'),
			type: 'textarea',
			des: __('What pending stores can do', 'dc-woocommerce-multi-vendor'),
		},
	],
};
