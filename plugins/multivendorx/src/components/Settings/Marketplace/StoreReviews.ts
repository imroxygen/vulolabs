import { __ } from '@wordpress/i18n';

export default {
	id: 'store-reviews',
	priority: 4,
	headerTitle: __('Store Reviews', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Manage how customers rate and review stores on your marketplace.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'store-review',
	submitUrl: 'settings',
	modal: [
		{
			key: 'store_rating_page',
			type: 'notice',
			message: __(
				`Store reviews are managed separately from product/listing reviews. You can configure product/listing reviews directly from your <a class="link-item" href="${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=wc-settings&tab=products" target="_blank">WooCommerce settings</a>.`,
				'dc-woocommerce-multi-vendor'
			),
			noticeType: 'info',
			display: 'notice',
		},
		{
			key: 'is_store_review_verified',
			type: 'checkbox',
			label: __('Verified buyer reviews only', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Accept reviews only from verified buyers who purchased a product/listing.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'is_store_review_verified',
					value: 'is_store_review_verified',
				},
			],
			look: 'toggle',
			moduleEnabled: 'store-review',
		},
		{
			key: 'ratings_parameters',
			type: 'expandable-panel',
			label: __('Rating parameters', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Define the key factors customers will use to evaluate each store.',
				'dc-woocommerce-multi-vendor'
			),
			min: 3,
			desc: __(
				'Give customers a fair way to share feedback! Define what they rate, like product/listing quality, delivery, or service. You’ll start with five default parameters that can be edited or removed, but make sure at least three stay active for balanced, detailed reviews.',
				'dc-woocommerce-multi-vendor'
			),
			addNewBtn: true,
			addNewTemplate: {
				label: 'New Rating Parameters',
				editableFields: {
					title: true,
					description: false,
				},
				disableBtn: true,
			},
			proSetting: false,
			moduleEnabled: 'store-review',
		},
	],
};
