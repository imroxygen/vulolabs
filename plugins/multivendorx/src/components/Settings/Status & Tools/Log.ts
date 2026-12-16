import { __ } from '@wordpress/i18n';

export default {
	id: 'log',
	priority: 2,
	headerTitle: __('Log', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Site errors and events are logged for easy troubleshooting.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'document',
	submitUrl: 'settings',
	modal: [
		{
			key: 'multivendorx_adv_log',
			type: 'log',
			classes: 'log-section full-width',
			toggle: true,
			modeTitle: __('What to record', 'dc-woocommerce-multi-vendor'),
			modeDesc: __(
				'Basic records usual messages and errors. Advanced also records every marketplace sync and vendor action in detail.',
				'dc-woocommerce-multi-vendor'
			),
			modeWarning: __(
				'Advanced recording is on, so the log grows quickly. Switch back to Basic when you are done troubleshooting.',
				'dc-woocommerce-multi-vendor'
			),
			modeLabels: {
				on: __('Advanced', 'dc-woocommerce-multi-vendor'),
				off: __('Basic', 'dc-woocommerce-multi-vendor'),
			},
			pluginLabel: __('MultiVendorX', 'dc-woocommerce-multi-vendor'),
			apiLink: 'logs',
			fileName: 'error.txt',
		},
	],
};
