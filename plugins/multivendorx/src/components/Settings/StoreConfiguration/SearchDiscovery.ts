import { __ } from '@wordpress/i18n';

export default {
	id: 'search-discovery',
	priority: 7,
	headerTitle: __('Search & Discovery', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Enable stores to enhance their product visibility using advanced third-party SEO plugins.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'search-discovery',
	submitUrl: 'settings',
	modal: [
		{
			key: 'store_seo_options',
			type: 'choice-toggle',
			label: __('Third-party SEO tools', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Let stores manage SEO and boost their visibility using advanced plugins.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'Stores are enabled to professionally optimize product titles, meta descriptions, keywords, rich snippets, and other SEO features through this advanced, third-party supported SEO integration using Yoast SEO or Rank Math.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'yoast',
					label: __('Yoast', 'dc-woocommerce-multi-vendor'),
					value: 'yoast',
					requiredPlugin: 'wordpress-seo/wp-seo.php',
					pluginName: 'Yoast SEO', // human-friendly name
					pluginLink: 'https://wordpress.org/plugins/wordpress-seo/',
				},
				{
					key: 'rank_math',
					label: __('Rank Math', 'dc-woocommerce-multi-vendor'),
					value: 'rank_math',
					requiredPlugin: 'seo-by-rank-math/rank-math.php',
					pluginName: 'Rank Math SEO', // human-friendly name
					pluginLink:
						'https://wordpress.org/plugins/seo-by-rank-math/',
				},
			],
			moduleEnabled: 'search-discovery',
			proSetting: true,
		},
	],
};
