import { __ } from '@wordpress/i18n';

export default {
    id: 'tools',
    priority: 7,
    headerTitle: __('System', 'catalogx'),
    headerDescription: __('Review all system logs and errors', 'catalogx'),
    groupBySections: true,
    hideSettingHeader: true,
    headerIcon: 'desktop-pc-valuation',
    submitUrl: 'settings',
    modal: [
        {
            key: 'system_section',
            type: 'section',
            icon: 'desktop-pc-valuation',
            title: __('System', 'catalogx'),
            desc: __(
                'Logs, diagnostics - for troubleshooting, not day-to-day configuration.',
                'catalogx'
            ),
        },
        {
            key: 'catalogx_adv_log',
            type: 'log',
            classes: 'log-section full-width',
            toggle: true,
            modeTitle: __('What to record', 'catalogx'),
            modeDesc: __(
                'Basic records usual messages and errors. Advanced also records every catalog sync and import step in detail.',
                'catalogx'
            ),
            modeWarning: __(
                'Advanced recording is on, so the log grows quickly. Switch back to Basic when you are done troubleshooting.',
                'catalogx'
            ),
            modeLabels: {
                on: __('Advanced', 'catalogx'),
                off: __('Basic', 'catalogx'),
            },
            pluginLabel: __('CatalogX', 'catalogx'),
            apiLink: 'logs',
            fileName: 'error.txt',
        },
    ],
};
