/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

const capabilityOptions = multivendorxAppLocalizer?.capabilities
	? Object.entries(multivendorxAppLocalizer.capabilities).map(([key, group]) => {
			return {
				key,
				type: 'checkbox',
				label: group.label,
				desc: group.desc,
				options: Object.entries(group.capability || {}).map(
					([capKey, capLabel]) => {
						const proData =
							multivendorxAppLocalizer.capability_pro?.[capKey] || {};
						return {
							key: capKey,
							label: capLabel,
							value: capKey,
							proSetting: proData.prosetting === true,
							moduleEnabled: proData.module || null,
						};
					}
				),
				selectDeselect: true,
			};
		})
	: [];

const staticOptions = [
	{
		key: 'section_what_stores_can_change_after_approval',
		type: 'section',
		icon: 'wholesale',
		title: __('What stores can change after approval', 'dc-woocommerce-multi-vendor'),
		desc: __(
			'Store details that stay editable once a store is live, and which changes need your approval.',
			'dc-woocommerce-multi-vendor'
		),
	},
	{
		key: 'edit_store_info_activation',
		type: 'checkbox',
		label: __('Post-activation edit controls', 'dc-woocommerce-multi-vendor'),
		desc: __(
			'Control which store information fields can be modified after a store has been activated.',
			'dc-woocommerce-multi-vendor'
		),
		options: [
			{
				key: 'store_description',
				label: __('Store description', 'dc-woocommerce-multi-vendor'),
				value: 'store_description',
			},
			{
				key: 'store_images',
				label: __('Logo and banner', 'dc-woocommerce-multi-vendor'),
				value: 'store_images',
			},
			{
				key: 'store_address',
				label: __('Store address', 'dc-woocommerce-multi-vendor'),
				value: 'store_address',
			},
			{
				key: 'store_contact',
				label: __('Phone and email', 'dc-woocommerce-multi-vendor'),
				value: 'store_contact',
			},
			{
				key: 'store_name',
				label: __('Store name', 'dc-woocommerce-multi-vendor'),
				value: 'store_name',
			},
		],
		selectDeselect: true,
	},
];

const leadingSection = {
	key: 'section_store_role_capabilities',
	type: 'section',
	icon: 'wholesale',
	title: __('Store role capabilities', 'dc-woocommerce-multi-vendor'),
};

const modalOptions = [leadingSection, ...capabilityOptions, ...staticOptions];

export default {
	id: 'store-permissions',
	priority: 2,
	headerTitle: __('Store Permissions', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Control which features and actions are available to each store role.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'wholesale',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: modalOptions,
};
