import { __ } from '@wordpress/i18n';

export default {
	id: 'intelligence',
	priority: 10,
	name: __('Intelligence','dc-woocommerce-multi-vendor'),
	headerTitle: __('Intelligence','dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'AI services can be enabled to assist with creating product details and enhancing images automatically. These settings can be configured to control which AI services are used.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'intelligence',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'section_ai_provider_api_keys',
			type: 'section',
			icon: 'intelligence',
			title: __('AI provider API keys', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Connect the AI services that write and improve content for you and your stores.',
				'dc-woocommerce-multi-vendor'
			),
		},
		// --- Gemini API Key Section ---
		{
			key: 'gemini_api_key',
			type: 'text',
			label: __('Gemini', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Google’s AI can be enabled to assist with product content and image improvements.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<a href="https://ai.google.dev/gemini-api/docs/api-key" target="_blank">Click here to generate your Gemini API key.</a>',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'intelligence',
		},
		// --- OpenAI API Key Section ---
		{
			key: 'openai_api_key',
			type: 'text',
			label: __('OpenAI (for ChatGPT)', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'ChatGPT-powered AI can be enabled for intelligent product content creation.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<a href="https://platform.openai.com/api-keys" target="_blank">Click here to generate your OpenAI API key.</a>',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'intelligence',
		},
		{
			key: 'openrouter_api_key',
			type: 'text',
			label: __('OpenRouter (Text AI)', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'API key used for text-based AI features such as product name and description generation.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<a href="https://openrouter.ai/settings/keys" target="_blank">Generate an OpenRouter API key</a>',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'intelligence',
		},
		// --- AI Provider Choice ---
		{
			key: 'section_product_ai',
			type: 'section',
			icon: 'ai',
			title: __('Product AI', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'AI can be used to suggest product titles, descriptions, and other details automatically. The AI provider and model can be selected here.',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'intelligence',
		},
		{
			key: 'choose_ai_provider',
			type: 'choice-toggle',
			defaultValue: 'gemini_api',
			label: __('Default AI Provider', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Choose the primary AI service for product detail suggestions.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>Gemini API - Powerful model from Google for general and creative tasks.<li>OpenAI API - Widely used models like GPT-4, requires an OpenAI API key.<li>OpenRouter API - Option to use another third-party generative AI service.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'gemini_api',
					label: __('Gemini (Google)', 'dc-woocommerce-multi-vendor'),
					value: __('gemini_api', 'dc-woocommerce-multi-vendor'),
					icon: 'gemini',
				},
				{
					key: 'openai_api',
					label: __('OpenAI (ChatGPT)', 'dc-woocommerce-multi-vendor'),
					value: __('openai_api', 'dc-woocommerce-multi-vendor'),
					icon: 'chatgpt',
				},
				{
					key: 'openrouter_api',
					label: __('OpenRouter (Free/Open Models)', 'dc-woocommerce-multi-vendor'),
					value: __('openrouter_api', 'dc-woocommerce-multi-vendor'),
					icon: 'openrouter',
				},
			],
			moduleEnabled: 'intelligence',
		},

		// --- OpenRouter API Key Section ---

		{
			key: 'openrouter_api_model',
			type: 'select',
			label: __('Open Router Model', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Choose your preferred AI model from OpenRouter.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'openai/gpt-4o-mini',
					label: 'OpenAI GPT-4o Mini - Performance: Quick Output • Price: Budget-Friendly',
					value: 'openai/gpt-4o-mini',
				},
				{
					key: 'openai/gpt-5-mini',
					label: 'OpenAI GPT-5 Mini - Performance: Best-in-Class • Price: Premium',
					value: 'openai/gpt-5-mini',
				},
				{
					key: 'google/gemini-2.0-flash-exp:free',
					label: 'Google Gemini 2.0 Flash - Performance: Lightning Speed • Price: Low-Cost',
					value: 'google/gemini-2.0-flash-exp:free',
				},
			],
			moduleEnabled: 'intelligence',
			dependent: {
				key: 'choose_ai_provider',
				set: true,
				value: 'openrouter_api',
			},
		},
		// --- Image Enhancement Provider ---
		{
			key: 'section_image_ai',
			type: 'section',
			icon: 'image',
			title: __('Image AI', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Product images can be enhanced automatically to look professional, improving visual appeal and customer engagement.',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'intelligence',
		},
		{
			key: 'image_enhancement_provider',
			type: 'choice-toggle',
			label: __('Image Enhancement Provider', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Choose which AI provider to use for image enhancement.',
				'dc-woocommerce-multi-vendor'
			),
			settingDescription: __(
				'Select the AI service that will enhance and improve images across your marketplace.',
				'dc-woocommerce-multi-vendor'
			),

			options: [
				{
					key: 'gemini_api_image_enhancement',
					label: __('Gemini (Google)', 'dc-woocommerce-multi-vendor'),
					value: 'gemini_api',
					icon: 'gemini',
				},
				{
					key: 'openrouter_api_image_enhancement',
					label: __('OpenRouter (Free/Open Models)', 'dc-woocommerce-multi-vendor'),
					value: 'openrouter_api',
					icon: 'openrouter',
				},
			],
			defaultValue: 'gemini_api_image_enhancement',
			proSetting: true,
			moduleEnabled: 'intelligence',
		},
		// --- Gemini Image Enhancement Settings ---
		// {
		// 	key: 'gemini_api_image_enhancement_key',
		// 	type: 'text',
		// 	label: __('Gemini API Key for Image Enhancement', 'dc-woocommerce-multi-vendor'),
		// 	desc: __(
		// 		'<a href="https://ai.google.dev/gemini-api/docs/api-key" target="_blank">Click here to generate your Gemini API key.</a>',
		// 		'multivendorx'
		// 	),
		// 	dependent: {
		// 		key: 'image_enhancement_provider',
		// 		set: true,
		// 		value: 'gemini_api',
		// 	},
		// },
		// --- OpenRouter Image Enhancement Settings ---

		{
			key: 'openrouter_api_image_model',
			type: 'select',
			label: __('Gemini Model', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Choose your preferred AI model for image enhancement from OpenRouter.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'google/gemini-2.5-flash-image-preview',
					label: 'Google Gemini 2.5 Flash Image Preview',
					value: 'google/gemini-2.5-flash-image-preview',
				},
				{
					key: 'google/gemini-2.5-flash-image',
					label: 'Google Gemini 2.5 Flash Image',
					value: 'google/gemini-2.5-flash-image',
				},
				{
					key: 'google/gemini-3-pro-image-preview',
					label: 'Google Gemini 3 Pro Image Preview',
					value: 'google/gemini-3-pro-image-preview',
				},
			],
			proSetting: true,
			moduleEnabled: 'intelligence',
			dependent: {
				key: 'image_enhancement_provider',
				set: true,
				value: 'openrouter_api',
			},
		},
	],
};
