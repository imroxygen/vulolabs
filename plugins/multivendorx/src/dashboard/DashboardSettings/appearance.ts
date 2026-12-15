/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';

export default {
	id: 'appearance',
	priority: 2,
	headerTitle: __('Appearance', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Manage your store’s profile image, banner, and video.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'appearance',
	submitUrl: `stores/${multivendorxAppLocalizer.store_id}`,
	modal: [
		{
			type: 'attachment',
			label: __('Profile Image', 'dc-woocommerce-multi-vendor'),
			key: 'image',
			imageWidth: 75,
			imageHeight: 75,
			openUploader: __('Upload Image', 'dc-woocommerce-multi-vendor'),
		},
		{
			type: 'attachment',
			label: __('Banner Image', 'dc-woocommerce-multi-vendor'),
			key: 'banner',
			imageWidth: 300,
			imageHeight: 100,
			openUploader: __('Upload Banner', 'dc-woocommerce-multi-vendor'),
		},
	],
};
