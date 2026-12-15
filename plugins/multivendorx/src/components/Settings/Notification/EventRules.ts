import { __ } from '@wordpress/i18n';

export default {
	id: 'event-rules',
	priority: 2,
	headerTitle: __('Event Rules','dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Help customers discover stores and products near them by enabling location-based search and maps.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'notification',
	submitUrl: 'settings',
	modal: [],
};
