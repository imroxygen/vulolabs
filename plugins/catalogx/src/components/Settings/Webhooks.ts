import { createElement } from 'react';
import { __ } from '@wordpress/i18n';
import WebhooksPanel from '../Webhooks/WebhooksPanel';

export default {
    id: 'webhooks',
    priority: 14,
    headerTitle: __('Webhooks', 'catalogx'),
    headerDescription: __(
        'Send CatalogX enquiry and quote events to external services.',
        'catalogx'
    ),
    headerIcon: 'webhook',
    hideSettingHeader: true,
    modal: [],
    PanelComponent: () => createElement(WebhooksPanel),
};
