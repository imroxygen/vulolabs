/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'system-status',
	priority: 1,
	headerTitle: __('System Status', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Website technical details are displayed to ensure optimal performance and compatibility.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'cogs-on-wheels',
	submitUrl: 'settings',
	modal: [
		{
			key: 'system_information',
			type: 'system-info',
			classes: 'system-info-section',
			apiLink: 'status',
			multivendorxAppLocalizer,
			copyButtonLabel: 'Copy All',
			copiedLabel: 'Copied!',
		},
	],
};
