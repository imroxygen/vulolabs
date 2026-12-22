import { __ } from '@wordpress/i18n';

export default {
	id: 'privacy',
	priority: 1,
	headerTitle: __('Privacy Management', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Manage how store details are shared with customers, from branding and contact info to policies and profile visibility.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'privacy',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'section',
			type: 'section',
			icon: 'privacy',
			title: __('Store Profile Visibility', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Which store details customers can see on store pages and in orders.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'store_branding_details',
			type: 'checkbox',
			label: __('Store branding', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Decide which details appear with products and on store pages.',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'privacy',
			options: [
				{
					key: 'show_store_name',
					value: 'show_store_name',
					label: __('Name', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'show_store_logo_next_to_products',
					value: 'show_store_logo_next_to_products',
					label: __('Logo', 'dc-woocommerce-multi-vendor'),
					dependent: 'show_store_name',
				},
				{
					key: 'show_store_description',
					value: 'show_store_description',
					label: __('Store description', 'dc-woocommerce-multi-vendor'),
					dependent: 'show_store_name',
				},
				{
					key: 'show_store_ratings',
					value: 'show_store_ratings',
					label: __('Store ratings', 'dc-woocommerce-multi-vendor'),
					dependent: 'show_store_name',
				},
			],
			selectDeselect: true,
		},
		{
			key: 'store_contact_details',
			type: 'checkbox',
			label: __('Store contact informations', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Choose the contact details visible to customers.',
				'dc-woocommerce-multi-vendor'
			),

			moduleEnabled: 'privacy',
			options: [
				{
					key: 'show_store_owner_info',
					label: __('Business address', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Make the store’s physical location available.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'show_store_owner_info',
				},
				{
					key: 'show_store_phone',
					label: __('Phone number', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Provide a direct contact number.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'show_store_phone',
				},
				{
					key: 'show_store_email',
					label: __('Email address', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Offer an email for customer queries.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'show_store_email',
				},
			],
			selectDeselect: true,
		},
		{
			key: 'store_order_display',
			type: 'checkbox',
			label: __('Store-wise order display', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Control whether customers see orders grouped by vendor in cart, checkout, and confirmation emails.',
				'dc-woocommerce-multi-vendor'
			),

			moduleEnabled: 'privacy',
			options: [
				{
					key: 'group_items_by_store_in_cart',
					label: __('Group items by store in cart', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Organize cart contents by individual stores for clarity.',
						'dc-woocommerce-multi-vendor'
					),
					value: 'group_items_by_store_in_cart',
				},
			],
			selectDeselect: true,
		},
		{
			key: 'store_policy_override',
			type: 'checkbox',
			label: __('Store policy override', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Give stores the option to create their own policies instead of using marketplace defaults.',
				'dc-woocommerce-multi-vendor'
			),

			moduleEnabled: 'privacy',
			options: [
				{
					key: 'store',
					label: __('Store', 'dc-woocommerce-multi-vendor'),
					value: 'store',
				},
				{
					key: 'shipping',
					label: __('Shipping', 'dc-woocommerce-multi-vendor'),
					value: 'shipping',
				},
				{
					key: 'refund',
					label: __('Refund', 'dc-woocommerce-multi-vendor'),
					value: 'refund',
				},
				{
					key: 'cancellation_return',
					label: __('Cancellation / return', 'dc-woocommerce-multi-vendor'),
					value: 'cancellation_return',
				},
			],
			selectDeselect: true,
		},
		{
			key: 'separator_store_policy_override',
			type: 'section',
			icon: 'supervised-user-circle',
			desc: __(
				'Protect your shoppers by deciding how much of their information stores can access.',
				'dc-woocommerce-multi-vendor'
			),
			title: __('Customer Data Privacy', 'dc-woocommerce-multi-vendor'),
		},
		{
			key: 'customer_information_access',
			type: 'checkbox',
			label: __('Customer information access', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Choose what stores can see about customers.',
				'dc-woocommerce-multi-vendor'
			),

			moduleEnabled: 'privacy',
			options: [
				{
					key: 'name',
					label: __('Name', 'dc-woocommerce-multi-vendor'),
					value: 'name',
				},
				{
					key: 'email_address',
					label: __('Email address', 'dc-woocommerce-multi-vendor'),
					value: 'email_address',
				},
				{
					key: 'phone_number',
					label: __('Phone number', 'dc-woocommerce-multi-vendor'),
					value: 'phone_number',
				},
				{
					key: 'shipping_address',
					label: __('Shipping address', 'dc-woocommerce-multi-vendor'),
					value: 'shipping_address',
				},
				{
					key: 'order_notes',
					label: __('Order notes', 'dc-woocommerce-multi-vendor'),
					value: 'order_notes',
				},
			],
			selectDeselect: true,
		},
		{
			key: 'separator_visitor_analytics',
			type: 'section',
			icon: 'supervised-user-circle',
			desc: __(
				'Visitor location statistics send a visitor’s IP address to a third-party geolocation service. Disabled by default.',
				'dc-woocommerce-multi-vendor'
			),
			title: __('Visitor Analytics', 'dc-woocommerce-multi-vendor'),
		},
		{
			key: 'enable_visitor_geolocation',
			type: 'checkbox',
			label: __('Visitor location tracking', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'When enabled, a visitor’s IP address is sent to ip-api.com to determine their approximate location for store visitor statistics. Off by default.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'enable_visitor_geolocation',
					value: 'enable_visitor_geolocation',
				},
			],
			look: 'toggle',
			moduleEnabled: 'privacy',
		},
	],
};
