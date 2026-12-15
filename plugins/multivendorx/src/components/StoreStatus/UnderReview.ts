import { __ } from '@wordpress/i18n';

export default {
	id: 'under-review',
	priority: 1,
	name: __('Under Review', 'dc-woocommerce-multi-vendor'),
	desc: '',
	icon: 'adminfont-store-inventory',
	submitUrl: 'settings',
	modal: [
		{
			key: 'restriction_for_under_review',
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
					key: 'disable_product_upload',
					label: __('Disable product upload', 'dc-woocommerce-multi-vendor'),
					value: 'disable_product',
					desc: __(
						'Temporarily disables product sales and order fulfillment while the review is in progress.',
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
			key: 'under_review_msg',
			label: __('Message shown to stores under review', 'dc-woocommerce-multi-vendor'),
			type: 'text',
			des: __('What pending stores can do', 'dc-woocommerce-multi-vendor'),
		},
	],
};
