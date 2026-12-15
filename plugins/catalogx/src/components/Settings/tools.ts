import { __ } from '@wordpress/i18n';

export default {
    id: 'tools',
    priority: 7,
    headerTitle: __('System', 'woocommerce-catalog-enquiry'),
    headerDescription: __('Review all system logs and errors', 'woocommerce-catalog-enquiry'),
    groupBySections: true,
    hideSettingHeader: true,
    headerIcon: 'desktop-pc-valuation',
    submitUrl: 'settings',
    modal: [
        {
            key: 'system_section',
            type: 'section',
            icon: 'desktop-pc-valuation',
            title: __('System', 'woocommerce-catalog-enquiry'),
            desc: __(
                'Logs, diagnostics - for troubleshooting, not day-to-day configuration.',
                'woocommerce-catalog-enquiry'
            ),
        },
        {
            key: 'catalogx_adv_log',
            type: 'log',
            classes: 'log-section full-width',
            toggle: true,
            modeTitle: __('What to record', 'woocommerce-catalog-enquiry'),
            modeDesc: __(
                'Basic records usual messages and errors. Advanced also records every catalog sync and import step in detail.',
                'woocommerce-catalog-enquiry'
            ),
            modeWarning: __(
                'Advanced recording is on, so the log grows quickly. Switch back to Basic when you are done troubleshooting.',
                'woocommerce-catalog-enquiry'
            ),
            modeLabels: {
                on: __('Advanced', 'woocommerce-catalog-enquiry'),
                off: __('Basic', 'woocommerce-catalog-enquiry'),
            },
            pluginLabel: __('CatalogX', 'woocommerce-catalog-enquiry'),
            apiLink: 'logs',
            fileName: 'error.txt',
        },
    ],
};
