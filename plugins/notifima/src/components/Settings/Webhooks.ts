import { createElement } from 'react';
import { __ } from '@wordpress/i18n';
import WebhooksPanel from '../Webhooks/WebhooksPanel';

export default {
    id: 'webhooks',
    priority: 6,
    headerTitle: __('Webhooks', 'notifima'),
    headerDescription: __(
        'Send Notifima subscription events to external services.',
        'notifima'
    ),
    headerIcon: 'webhook',
    hideSettingHeader: true,
    modal: [],
    PanelComponent: () => createElement(WebhooksPanel),
};
