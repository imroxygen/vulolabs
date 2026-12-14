/* global appLocalizer */
import { __ } from '@wordpress/i18n';

const methods = appLocalizer?.payments_settings
	? Object.values(appLocalizer.payments_settings)
	: [];

export default {
	id: 'withdrawal-methods',
	priority: 3,
	headerTitle: __('Withdrawal Methods', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Choose which payment integrations to enable for store payouts.',
		'multivendorx'
	),
	headerIcon: 'rules',
	submitUrl: 'settings',
	wrapperClass: 'form-wrapper',
	modal: [
		{
			key: 'payment_methods',
			type: 'expandable-panel',
			modal: methods,
		},
	],
};
