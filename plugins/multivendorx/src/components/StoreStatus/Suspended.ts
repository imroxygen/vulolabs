import { __ } from '@wordpress/i18n';

export default {
	id: 'suspended',
	priority: 1,
	name: __('Suspended', 'dc-woocommerce-multi-vendor'),
	desc: '',
	icon: 'adminfont-store-inventory',
	submitUrl: 'settings',
	modal: [
		{
			key: 'restriction_for_suspended',
			type: 'checkbox',
			label: __('Account capabilities', 'dc-woocommerce-multi-vendor'),

			options: [
				{
					key: 'hide_store_products',
					label: __('Hide store and products', 'dc-woocommerce-multi-vendor'),
					value: 'hide_store_products',
					desc: __(
						'Removes the store and all its products from the marketplace. Customers cannot view the store, access products, or place orders.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'disable_checkout',
					label: __('Disable checkout', 'dc-woocommerce-multi-vendor'),
					value: 'disable_checkout',
					desc: __(
						'Prevents customers from placing new orders from this store while keeping the store and its products visible.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'disable_payouts',
					label: __('Disable payouts', 'dc-woocommerce-multi-vendor'),
					value: 'DisablePayouts',
					desc: __(
						'Suspends payout processing. Earnings will be released once the store successfully clears the review.',
						'dc-woocommerce-multi-vendor'
					),
				},
			],
			selectDeselect: true,
		},
		{
			key: 'suspended_msg',
			label: __('Message shown to suspended stores', 'dc-woocommerce-multi-vendor'),
			type: 'textarea',
			des: __('What suspended stores can do', 'dc-woocommerce-multi-vendor'),
		},
	],
};
