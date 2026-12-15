import { __ } from '@wordpress/i18n';

export default {
	id: 'shipping',
	priority: 9,
	headerTitle: __('Shipping', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Manage your store’s shipping method, pricing rules, and location-based rates.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'shipping',
	module: 'store-shipping',
	hideSettingHeader: true,
	modal: [],
};
