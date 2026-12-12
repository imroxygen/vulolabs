import { createElement } from 'react';
import { __ } from '@wordpress/i18n';
import WebhooksPanel from './WebhooksPanel';

export default {
	id: 'webhooks',
	priority: 6,
	headerTitle: __('Webhooks', 'moowoodle'),
	headerDescription: __(
		'Manage webhook endpoints and the events sent to external services.',
		'moowoodle'
	),
	headerIcon: 'webhook',
	hideSettingHeader: true,
	modal: [],
	PanelComponent: () => createElement(WebhooksPanel),
};