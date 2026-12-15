import { createElement } from 'react';
import { __ } from '@wordpress/i18n';
import WebhooksPanel from '../Webhooks/WebhooksPanel';

export default {
	id: 'webhooks',
	priority: 16,
	headerTitle: __('Webhooks', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Manage webhook endpoints and marketplace events.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'webhook',
	hideSettingHeader: true,
	modal: [],
	PanelComponent: () => createElement(WebhooksPanel),
};
