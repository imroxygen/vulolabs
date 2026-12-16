/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';
import { CountryCodes } from '@zyra/core';

const settings =
	multivendorxAppLocalizer.admin_settings['store-permissions']
		?.edit_store_info_activation || [];

export default {
	id: 'contact-information',
	priority: 6,
	headerTitle: __('Contact Information', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Add your store’s contact details so customers can reach you easily through phone, email.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'form-phone',
	submitUrl: `stores/${multivendorxAppLocalizer.store_id}`,
	modal: [
		{
			key: 'phone',
			type: 'number',
			size: 12,
			label: __('Phone', 'dc-woocommerce-multi-vendor'),
			beforeElement: {
				type: 'select',
				key: 'country_code',
				size: 10,
				options: CountryCodes,
			},
		},

		// Email / Additional Email
		{
			type: 'email-input',
			label: __('Email / Additional Email', 'dc-woocommerce-multi-vendor'),
			key: 'store_email',
			readOnly: !settings.includes('store_contact'),
		},
	],
};
