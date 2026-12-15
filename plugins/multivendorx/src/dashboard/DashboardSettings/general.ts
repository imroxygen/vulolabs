/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

const settings =
	multivendorxAppLocalizer.admin_settings['store-permissions']
		?.edit_store_info_activation || [];

export default {
	id: 'general',
	priority: 1,
	headerTitle: __('General', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Update your store’s core information - name, slug, description, and buyer message',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'tools',
	submitUrl: `stores/${multivendorxAppLocalizer.store_id}`,
	modal: [
		{
			type: 'text',
			label: __('Name', 'dc-woocommerce-multi-vendor'),
			key: 'name',
			readOnly: !settings.includes('store_name'),
		},
		{
			type: 'text',
			label: __('Storefront link', 'dc-woocommerce-multi-vendor'),
			key: 'slug',
		},
		{
			type: 'textarea',
			label: __('Description', 'dc-woocommerce-multi-vendor'),
			key: 'description',
			readOnly: !settings.includes('store_description'),
		},
		// {
		// 	type: 'text',
		// 	label: __('Buyer welcome message after purchase', 'dc-woocommerce-multi-vendor'),
		// 	key: 'messageToBuyer',
		// },
	],
};
