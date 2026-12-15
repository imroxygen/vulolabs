import { __ } from '@wordpress/i18n';

export default {
	id: 'dashboard-menu',
	priority: 4,
	headerTitle: __('Dashboard Menu', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Choose which menus to show or hide in the store dashboard and arrange their display order.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'menu-manager',
	submitUrl: 'settings',
	modal: [
		{
			key: 'menu_manager',
			type: 'endpoint-editor',
			apiLink: 'dashboard-menu',
		},
	],
};
