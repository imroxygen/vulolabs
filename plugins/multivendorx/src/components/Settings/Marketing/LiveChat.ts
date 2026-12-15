import { __ } from '@wordpress/i18n';

export default {
	id: 'live-chat',
	priority: 5,
	headerTitle: __('Live Chat', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Set up and manage live chat options for customer interaction.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'live-chat',
	submitUrl: 'settings',
	modal: [
		{
			key: 'product_page_chat',
			type: 'choice-toggle',
			label: __('Chat button position', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Choose where the chat button will appear on product/listing pages.',
				'dc-woocommerce-multi-vendor'
			),
			moduleEnabled: 'live-chat',
			options: [
				{
					key: 'add_to_cart_button',
					label: __('Next to Add to Cart button', 'dc-woocommerce-multi-vendor'),
					value: 'add_to_cart_button',
				},
				{
					key: 'store_info',
					label: __('Inside Store details tab', 'dc-woocommerce-multi-vendor'),
					value: 'store_info',
				},
				{
					key: 'both',
					label: __('Both', 'dc-woocommerce-multi-vendor'),
					value: 'both',
				},
			],
			proSetting: true,
		},
		{
			key: 'chat_provider',
			type: 'choice-toggle',
			label: __('Chat platform integration', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Select the chat provider you want to connect with your store. For step-by-step setup instructions, please check our documentation.',
				'dc-woocommerce-multi-vendor'
			),

			moduleEnabled: 'live-chat',
			options: [
				{
					key: 'facebook',
					label: __('Facebook Messenger', 'dc-woocommerce-multi-vendor'),
					value: 'facebook',
				},
				{
					key: 'talkjs',
					label: __('TalkJS', 'dc-woocommerce-multi-vendor'),
					value: 'talkjs',
					// 		desc: __(
					// 	'<a href="https://docs.mapbox.com/help/getting-started/access-tokens/" target="_blank">Click here to generate access token.</a>',
					// 	'multivendorx'
					// ),
				},
				{
					key: 'whatsapp',
					label: __('WhatsApp', 'dc-woocommerce-multi-vendor'),
					value: 'whatsapp',
				},
				{
					key: 'tawk',
					label: __('Tawk.to', 'dc-woocommerce-multi-vendor'),
					value: 'tawk',
				},
			],
			proSetting: true,
		},
		{
			key: 'app_id',
			type: 'text',
			label: __('TalkJS App ID', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Enter your TalkJS App ID. Go to the <a href="https://talkjs.com/dashboard" target="_blank">TalkJS dashboard</a> → select your project → copy the App ID.',
				'dc-woocommerce-multi-vendor'
			),
			dependent: {
				key: 'chat_provider',
				set: true,
				value: 'talkjs',
			},
			moduleEnabled: 'live-chat',
			proSetting: true,
		},
		{
			key: 'app_secret',
			type: 'text',
			label: __('TalkJS App Secret', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Enter the App Secret for the selected TalkJS project. Copy it from the project settings in your <a href="https://talkjs.com/dashboard" target="_blank">TalkJS dashboard.</a>',
				'dc-woocommerce-multi-vendor'
			),
			dependent: {
				key: 'chat_provider',
				set: true,
				value: 'talkjs',
			},
			moduleEnabled: 'live-chat',
			proSetting: true,
		},
	],
};
