/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'active',
	priority: 1,
	name: __('Active', 'dc-woocommerce-multi-vendor'),
	desc: '',
	icon: 'adminfont-store-inventory',
	submitUrl: 'settings',
	modal: [
		{
			key: 'store_promotion_limit',
			type: 'nested',
			single: true,
			nestedFields: [
				{
					key: 'paid_promotion_limit',
					type: 'button',
					name: __('Configure store permissions', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Control what dashboard sections and tools are available to active stores.',
						'dc-woocommerce-multi-vendor'
					),
					redirect_url: `${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=store-permissions`,
				},
			],
		},
	],
};
