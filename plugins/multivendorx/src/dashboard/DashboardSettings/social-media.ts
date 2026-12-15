/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'social-media',
	priority: 10,
	headerTitle: __('Social Media', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Add your store’s social media links to help buyers connect with you across platforms.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'social-media-content',
	submitUrl: `stores/${multivendorxAppLocalizer.store_id}`,
	modal: [
		// Facebook
		{
			type: 'text',
			key: 'facebook',
			icon: 'facebook',
			label: __('Facebook', 'dc-woocommerce-multi-vendor'),
		},

		// X / Twitter
		{
			type: 'text',
			key: 'twitter',
			icon: 'twitter',
			label: __('X', 'dc-woocommerce-multi-vendor'),
		},

		// LinkedIn
		{
			type: 'text',
			key: 'linkedin',
			icon: 'linkedin',
			label: __('LinkedIn', 'dc-woocommerce-multi-vendor'),
		},

		// YouTube
		{
			type: 'text',
			key: 'youtube',
			icon: 'youtube',
			label: __('YouTube', 'dc-woocommerce-multi-vendor'),
		},

		// Instagram
		{
			type: 'text',
			key: 'instagram',
			icon: 'instagram',
			label: __('Instagram', 'dc-woocommerce-multi-vendor'),
		},

		// Pinterest
		{
			type: 'text',
			key: 'pinterest',
			icon: 'pinterest',
			label: __('Pinterest', 'dc-woocommerce-multi-vendor'),
		},
	],
};
