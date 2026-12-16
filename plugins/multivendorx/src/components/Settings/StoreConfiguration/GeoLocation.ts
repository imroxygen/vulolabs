import { __ } from '@wordpress/i18n';

export default {
	id: 'geolocation',
	priority: 8,
	headerTitle: 'Geolocation',
	headerDescription: __(
		'Help customers discover stores and products/listings near them by enabling location-based search and maps.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'location',
	submitUrl: 'settings',
	modal: [
		{
			key: 'radius_search_unit',
			type: 'choice-toggle',
			label: __('Show map on', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Decide where the store map should appear.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>Store listing - Display a map on the page that lists all stores, showing their locations for easier discovery.</li><li>Shop page - Display a map on the store’s shop page showing the store’s location.</li><li>Both - Show the map on both pages for maximum visibility.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'store_lisiting',
					label: __('Store lisiting', 'dc-woocommerce-multi-vendor'),
					value: 'store_lisiting',
				},
				{
					key: 'shop_page',
					label: __('Shop page', 'dc-woocommerce-multi-vendor'),
					value: 'shop_page',
				},
				{
					key: 'both',
					label: __('Both', 'dc-woocommerce-multi-vendor'),
					value: 'both',
				},
			],
			moduleEnabled: 'geo-location',
		},
		{
			key: 'choose_map_api',
			type: 'choice-toggle',
			defaulValue: 'google_map',
			label: __('Map provider', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Choose the service that powers your maps and location search.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>Google Map - reliable and widely used, requires a Google API key.<li>Mapbox - customizable map provider, may also require an API key.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'google_map',
					label: __('Google', 'dc-woocommerce-multi-vendor'),
					value: __('google_map', 'dc-woocommerce-multi-vendor'),
					icon: 'google',
				},
				{
					key: 'mapbox',
					label: __('Mapbox', 'dc-woocommerce-multi-vendor'),
					value: __('mapbox', 'dc-woocommerce-multi-vendor'),
					icon: 'mapbox',
				},
			],
			moduleEnabled: 'geo-location',
		},
		{
			key: 'google_map_api_key',
			type: 'text',
			label: __('Google map API key', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'<a href="https://developers.google.com/maps/documentation/javascript/get-api-key#get-an-api-key" target="_blank">Click here to generate key.</a>',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'geo-location',
			dependent: {
				key: 'choose_map_api',
				set: true,
				value: 'google_map',
			},
		},
		{
			key: 'google_map_id',
			type: 'text',
			label: __('Google map ID', 'dc-woocommerce-multi-vendor'),
			moduleEnabled: 'geo-location',
			dependent: {
				key: 'choose_map_api',
				set: true,
				value: 'google_map',
			},
		},
		{
			key: 'mapbox_api_key',
			type: 'text',
			label: __('Mapbox access token', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'<a href="https://docs.mapbox.com/help/getting-started/access-tokens/" target="_blank">Click here to generate access token.</a>',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'geo-location',
			dependent: {
				key: 'choose_map_api',
				set: true,
				value: 'mapbox',
			},
		},
		{
			key: 'radius_search_distance',
			type: 'nested',
			label: 'Location search',
			single: true,
			settingDescription: __(
				'Define how customers can control their search radius when looking for nearby stores.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>Minimum distance - set the smallest possible radius a customer can select. For example, if set to 1 km, customers cannot search for anything closer than 1 km.<li>Maximum distance - set the largest radius available for search. For example, setting it to 500 km allows customers to expand their search across a wider region.</li><li>Units - decide whether distances are measured in kilometers or miles, depending on your store’s target region.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'geo-location',
			nestedFields: [
				{
					key: 'radius_search_min_distance',
					preText: __('Min', 'dc-woocommerce-multi-vendor'),
					type: 'number',
				},
				{
					key: 'radius_search_max_distance',
					preText: __('Max', 'dc-woocommerce-multi-vendor'),
					type: 'number',
				},
				{
					key: 'radius_search_unit',
					type: 'choice-toggle',
					options: [
						{
							key: 'kilometers',
							label: __('Kilometers', 'dc-woocommerce-multi-vendor'),
							value: 'kilometers',
						},
						{
							key: 'miles',
							label: __('Miles', 'dc-woocommerce-multi-vendor'),
							value: 'miles',
						},
					],
				},
			],
		},
	],
};
