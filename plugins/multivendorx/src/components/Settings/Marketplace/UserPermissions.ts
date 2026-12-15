/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

const columns = multivendorxAppLocalizer?.custom_roles
	? Object.entries(multivendorxAppLocalizer.custom_roles).map(([key, value]) => ({
			key,
			label: value,
			type: 'checkbox',
			proSetting: key === 'store_owner' ? false : true,
			moduleEnabled: key != 'store_owner' && 'staff-manager',
		}))
	: [];
export default {
	id: 'user-permissions',
	priority: 3,
	headerTitle: __('User Capabilities', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Define what each store role can access and manage within the marketplace.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'user-network-icon',
	submitUrl: 'settings',
	modal: [
		{
			key: 'role_access_table',
			type: 'multi-checkbox-table',
			classes: 'full-width',
			columns: columns,
			rows: multivendorxAppLocalizer?.capabilities || {},
		},
	],
};
