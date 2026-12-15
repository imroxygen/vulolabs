import { createElement } from 'react';
import { __ } from '@wordpress/i18n';
import QuoteEmailPanel from './QuoteEmailPanel';

export default {
    id: 'quote-email-template',
    priority: 2,
    headerTitle: __('Quote', 'woocommerce-catalog-enquiry'),
    headerDescription: __(
        'Preview the quote email and edit it in VuloMail.',
        'woocommerce-catalog-enquiry'
    ),
    headerIcon: 'quote',
    hideSettingHeader: true,
    submitUrl: 'settings',
    modal: [],
    PanelComponent: () => createElement(QuoteEmailPanel),
};