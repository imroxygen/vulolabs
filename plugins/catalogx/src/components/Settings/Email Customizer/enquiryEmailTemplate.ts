import { createElement } from 'react';
import { __ } from '@wordpress/i18n';
import EnquiryEmailPanel from './EnquiryEmailPanel';

export default {
    id: 'enquiry-email-template',
    priority: 1,
    headerTitle: __('Enquiry', 'woocommerce-catalog-enquiry'),
    headerDescription: __(
        'Preview the enquiry email and edit it in VuloMail.',
        'woocommerce-catalog-enquiry'
    ),
    headerIcon: 'enquiry',
    hideSettingHeader: true,
    submitUrl: 'settings',
    modal: [],
    PanelComponent: () => createElement(EnquiryEmailPanel),
};
