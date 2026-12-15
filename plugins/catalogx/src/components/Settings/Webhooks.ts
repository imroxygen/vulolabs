import { createElement } from 'react';
import { __ } from '@wordpress/i18n';
import WebhooksPanel from '../Webhooks/WebhooksPanel';

export default {
    id: 'webhooks',
    priority: 14,
    headerTitle: __('Webhooks', 'woocommerce-catalog-enquiry'),
    headerDescription: __(
        'Send CatalogX enquiry and quote events to external services.',
        'woocommerce-catalog-enquiry'
    ),
    headerIcon: 'webhook',
    hideSettingHeader: true,
    modal: [],
    PanelComponent: () => createElement(WebhooksPanel),
};
