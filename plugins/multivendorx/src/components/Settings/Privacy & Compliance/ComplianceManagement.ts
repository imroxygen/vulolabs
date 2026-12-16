/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'compliance',
	priority: 2,
	headerTitle: __('Compliance Management', 'dc-woocommerce-multi-vendor'),
	settingTitle: __('Store Compliance', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Control store access based on verification status. Ensure only compliant stores can operate fully on your marketplace.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'compliance',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'section',
			type: 'section',
			icon: 'compliance',
			title: __('Store Compliance', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'What happens when a store is missing documents or breaks the marketplace rules.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'store_compliance_management',
			type: 'expandable-panel',
			proSetting: true,
			modal: [
				{
					id: 'seller-verification',
					icon: 'seller-verification',
					label: 'Identity verification',
					connected: true,
					disableBtn: true,
					...(!multivendorxAppLocalizer.is_data_populated && {
						badgeColor: 'purple',
						badgeText: __('PRO', 'dc-woocommerce-multi-vendor'),
					}),
					desc: 'Verify store identity and business legitimacy',
					moduleEnabled: 'marketplace-compliance',
					formFields: [
						{
							key: 'paid_promotion_limit',
							type: 'itemlist',
							className: 'mini-card',
							items: [
								{
									title: __(
										'Identity verification',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Store is verified through official business documents like trade license or permit.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=store-identity">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
								{
									title: __(
										'Social verification',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Store authenticity is validated using connected social media accounts.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=store-identity">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
							],
						},
						{
							key: 'non_compliance_action',
							type: 'checkbox',
							label: __('Non-Compliance action', 'dc-woocommerce-multi-vendor'),
							options: [
								{
									key: 'restrict_store_access',
									label: __(
										'Restrict Store Access',
										'dc-woocommerce-multi-vendor'
									),
									value: 'restrict_store_access',
									desc: __(
										'Prevents the store from accessing its dashboard until verification is completed.',
										'dc-woocommerce-multi-vendor'
									),
								},
								{
									key: 'hide_store_products',
									label: __(
										'Hide store and products',
										'dc-woocommerce-multi-vendor'
									),
									value: 'hide_store_products',
									desc: __(
										'Hides the store from customers until verification is completed.',
										'dc-woocommerce-multi-vendor'
									),
									dependent: 'restrict_store_access',
								},
								{
									key: 'disable_product_upload',
									label: __(
										'Disable product upload',
										'dc-woocommerce-multi-vendor'
									),
									value: 'disable_product_upload',
									desc: __(
										'Temporarily disables product sales and order fulfillment while the review is in progress.',
										'dc-woocommerce-multi-vendor'
									),
									dependent: 'restrict_store_access',
								},
							],
							selectDeselect: true,
						},
					],
				},
				{
					id: 'legal-policy',
					icon: 'verification3',
					label: 'Legal & policy',
					moduleEnabled: 'marketplace-compliance',
					proSetting: true,
					disableBtn: true,
					...(!multivendorxAppLocalizer.is_data_populated && {
						badgeColor: 'purple',
						badgeText: __('PRO', 'dc-woocommerce-multi-vendor'),
					}),
					desc: 'Require acceptance of platform terms and policies',
					formFields: [
						{
							key: 'prohibited_items_check',
							type: 'itemlist',
							className: 'mini-card',
							items: [
								{
									title: __(
										'Terms & Conditions',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Require stores to accept platform terms and conditions before proceeding.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=legal-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
								{
									title: __(
										'Privacy policy consent',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Ensure stores acknowledge and agree to your platform’s data handling policies.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=legal-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
								{
									title: __(
										'Seller agreement upload',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Collect signed seller agreements as part of the onboarding process.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=legal-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
								{
									title: __(
										'Return policy compliance',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Ensure stores follow the marketplace’s standard refund and return guidelines.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=legal-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
							],
						},
						{
							key: 'non_compliance_action',
							type: 'checkbox',
							label: __('Non-Compliance action', 'dc-woocommerce-multi-vendor'),
							options: [
								{
									key: 'restrict_store_access',
									label: __(
										'Restrict Store Access',
										'dc-woocommerce-multi-vendor'
									),
									value: 'restrict_store_access',
									desc: __(
										'Limits specific store features while still allowing basic access.',
										'dc-woocommerce-multi-vendor'
									),
								},
								{
									key: 'notify_admin_only',
									label: __(
										'Notify admin only',
										'dc-woocommerce-multi-vendor'
									),
									value: 'NotifyAdmin',
									desc: __(
										'Alerts the admin about the compliance issue without restricting the stores activity.',
										'dc-woocommerce-multi-vendor'
									),
								},
							],
							selectDeselect: true,
						},
					],
				},
				{
					id: 'financial-compliance',
					icon: 'dollar',
					label: 'Tax compliance',
					disableBtn: true,
					moduleEnabled: 'marketplace-compliance',
					proSetting: true,
					...(!multivendorxAppLocalizer.is_data_populated && {
						badgeColor: 'purple',
						badgeText: __('PRO', 'dc-woocommerce-multi-vendor'),
					}),
					desc: 'Verify tax information and monitor transactions',
					formFields: [
						{
							key: 'paid_promotion_limit',
							type: 'itemlist',
							className: 'mini-card',
							items: [
								{
									title: __(
										'Tax information',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Require stores to provide valid TIN, VAT, GST, EIN, or other tax identification.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=tax-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
								{
									title: __(
										'Bank account details',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Collect verified bank details to ensure secure and accurate payouts.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=tax-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
							],
						},
						{
							key: 'non_compliance_action',
							type: 'checkbox',
							label: __('Non-Compliance action', 'dc-woocommerce-multi-vendor'),
							options: [
								{
									key: 'hide_store_products',
									label: __(
										'Hide store and products',
										'dc-woocommerce-multi-vendor'
									),
									value: 'hide_store_products',
									desc: __(
										'Removes the store and all its products from the marketplace. Customers cannot view the store, access products, or place orders.',
										'dc-woocommerce-multi-vendor'
									),
								},
								{
									key: 'disable_product_upload',
									label: __(
										'Disable product upload',
										'dc-woocommerce-multi-vendor'
									),
									value: 'disable_product',
									desc: __(
										'Temporarily disables product sales and order fulfillment while the review is in progress.',
										'dc-woocommerce-multi-vendor'
									),
								},
								{
									key: 'disable_payouts',
									label: __(
										'Disable payouts',
										'dc-woocommerce-multi-vendor'
									),
									value: 'disable_payouts',
									desc: __(
										'Suspends payout processing. Earnings will be released once the store successfully clears the review.',
										'dc-woocommerce-multi-vendor'
									),
								},
								{
									key: 'notify_admin_only',
									label: __(
										'Notify admin only',
										'dc-woocommerce-multi-vendor'
									),
									value: 'NotifyAdmin',
									desc: __(
										'Sends a notification to the admin about the compliance issue without restricting the store’s activity.',
										'dc-woocommerce-multi-vendor'
									),
								},
							],
							selectDeselect: true,
						},
					],
				},
			],
		},
		{
			key: 'separator_product_compliance',
			type: 'section',
			icon: 'product',
			desc: __(
				'Product compliance settings.',
				'dc-woocommerce-multi-vendor'
			),
			title: __('Product Compliance', 'dc-woocommerce-multi-vendor'),
		},
		{
			key: 'product_compliance_management',
			type: 'expandable-panel',
			proSetting: true,
			modal: [
				{
					id: 'product-compliance',
					icon: 'product',
					label: 'Product compliance',
					disableBtn: true,
					...(!multivendorxAppLocalizer.is_data_populated && {
						badgeColor: 'purple',
						badgeText: __('PRO', 'dc-woocommerce-multi-vendor'),
					}),
					desc: 'Ensure product listings meet marketplace standards',
					moduleEnabled: 'marketplace-compliance',
					proSetting: true,
					formFields: [
						{
							key: 'prohibited_items_check',
							type: 'itemlist',
							className: 'mini-card',
							items: [
								{
									title: __(
										'Prohibited items check',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Block restricted or banned products to maintain marketplace compliance.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=product-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
								{
									title: __(
										'Product images & descriptions',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Approve product reviews before publishing to ensure quality and consistency.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=product-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
								{
									title: __(
										'Product authenticity certificates',
										'dc-woocommerce-multi-vendor'
									),
									desc: __(
										'Enforce product image and description standards for authenticity and trust.',
										'dc-woocommerce-multi-vendor'
									),
									tags: `<a class="admin-btn btn-purple" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=product-compliance">${__('Set Up', 'dc-woocommerce-multi-vendor')}<i class="adminfont-arrow-right"/> </a>`,
								},
							],
						},
						{
							key: 'product_compliance_total_count',
							type: 'number',
							label: __('Product Compliance count', 'dc-woocommerce-multi-vendor'),
						},
						{
							key: 'product_compliance_active_count',
							type: 'number',
							label: __('Product Compliance Active count', 'dc-woocommerce-multi-vendor'),
						},
						{
							key: 'non_compliance_action',
							type: 'checkbox',
							label: __('Non-Compliance action', 'dc-woocommerce-multi-vendor'),
							options: [
								{
									key: 'disable_product_upload',
									label: __(
										'Disable product upload',
										'dc-woocommerce-multi-vendor'
									),
									value: 'disable_product_upload',
									desc: __(
										'Temporarily disables product sales and order fulfillment while the review is in progress.',
										'dc-woocommerce-multi-vendor'
									),
								},
								{
									key: 'restrict_store_access',
									label: __(
										'Restrict Store Access',
										'dc-woocommerce-multi-vendor'
									),
									value: 'restrict_store_access',
									desc: __(
										'Limits specific store features while still allowing basic access.',
										'dc-woocommerce-multi-vendor'
									),
								},
								{
									key: 'notify_admin_only',
									label: __(
										'Notify admin only',
										'dc-woocommerce-multi-vendor'
									),
									value: 'NotifyAdmin',
									desc: __(
										'Sends a notification to the admin about the compliance issue without restricting the store’s activity.',
										'dc-woocommerce-multi-vendor'
									),
								},
							],
							selectDeselect: true,
						},
					],
				},
			]
		}
	],
};
