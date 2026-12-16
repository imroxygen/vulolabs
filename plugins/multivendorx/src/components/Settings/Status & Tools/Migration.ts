import { __ } from '@wordpress/i18n';

export default {
	id: 'migration',
	priority: 5,
	headerTitle: __('Migration', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Follow the step-by-step wizard to import products, stores, and settings effortlessly from other multivendor solutions.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'migration',
	submitUrl: 'settings',
	modal: [
		{
			key: 'migrate',
			type: 'button',
			name: __('Run Migration Wizard', 'dc-woocommerce-multi-vendor'),
			label: __('Multivendor migration', 'dc-woocommerce-multi-vendor'),
			position: 'left',
			desc: __(
				'Seamlessly transfer your store data from your previous multivendor plugin (i.e. Dokan, WCFM and WC Vendor) using this migration tool.',
				'dc-woocommerce-multi-vendor'
			),
			action: 'open_modal',
		},
	],
};
