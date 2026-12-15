import { __ } from '@wordpress/i18n';

export default {
	id: 'events-delivery',
	priority: 1,
	headerTitle: __('Events Delivery','dc-woocommerce-multi-vendor'),
	settingTitle: 'Email & SMS delivery',
	headerDescription: __(
		'Get notified about important updates by email. Sender identity, SMS gateways, and the admin SMS number are now configured in VuloMail.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'notification',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'section',
			type: 'section',
			icon: 'notification',
			title: __('Notification recipients', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Where admin notifications are sent.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'receiver_email_address',
			type: 'email',
			size: '50%',
			label: __('Admin email recipient', 'dc-woocommerce-multi-vendor'),
			placeholder: __('noreply@yourstore.com', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'The primary email address that will receive system and marketplace notifications. VuloMail has no equivalent setting, so this stays here.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'You can add multiple email addresses separated by commas to notify additional recipients.',
				'dc-woocommerce-multi-vendor'
			),
		},
	],
};
