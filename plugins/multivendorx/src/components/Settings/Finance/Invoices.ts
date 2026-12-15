import { __ } from '@wordpress/i18n';

export default {
	id: 'invoices',
	priority: 6,
	headerTitle: __('Invoices', 'dc-woocommerce-multi-vendor'),
	settingTitle: 'Automatic invoice generation',
	headerDescription: __(
		'Choose at which order stages invoices should be generated automatically.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'invoice',
	submitUrl: 'settings',
	hideSettingHeader: true,
	modal: [],
};
