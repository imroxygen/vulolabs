/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'setup-widget',
	priority: 4,
	headerTitle: __('Setup Widget', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Data from your previous marketplace can be seamlessly transferred using this migration tool.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'setup',
	submitUrl: 'settings',
	modal: [
		{
			key: 'setup_wizard',
			type: 'button',
			name: __('Setup Wizard', 'dc-woocommerce-multi-vendor'),
			label: __('Run setup wizard', 'dc-woocommerce-multi-vendor'),
			position: 'left',
			desc: __(
				'Launch the step-by-step wizard to configure your marketplace quickly and effortlessly.',
				'dc-woocommerce-multi-vendor'
			),
			redirect_url: `${multivendorxAppLocalizer.admin_url}index.php?page=multivendorx-setup`,
		},
	],
};
