import { __ } from '@wordpress/i18n';

export default {
    id: 'notifications',
    priority: 3,
    headerTitle: __('Notifications', 'woocommerce-product-stock-alert'),
    headerDescription: __('Control subscriber notifications, manage blocked email lists, and connect Notifima with your favorite marketing platforms.', 'woocommerce-product-stock-alert'),
    headerIcon: 'mail',
    groupBySections: true,
    hideSettingHeader: true,
    proDependent: true,
    submitUrl: 'settings',
    modal: [
        {
            key: 'section',
            type: 'section',
            icon: 'mail',
            title: __('Notifications', 'woocommerce-product-stock-alert'),
            desc: __('Manage email restrictions and control which customers can subscribe to restock alerts.', 'woocommerce-product-stock-alert')
        },
        {
            key: 'ban_email_domains',
            type: 'textarea',
            label: __('Block email domains', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Specify email domains that are not allowed to subscribe for stock notifications. Enter multiple domains separated by commas.',
                'woocommerce-product-stock-alert'
            ),
            proSetting: true,
        },
        {
            key: 'ban_email_domain_text',
            type: 'textarea',
            label: __('Blocked domain alert message', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the message shown when a subscription is rejected due to a blocked email domain.',
                'woocommerce-product-stock-alert'
            ),
            proSetting: true,
        },
        {
            key: 'ban_email_addresses',
            type: 'textarea',
            label: __('Blocked email addresses', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Specify email addresses that are not allowed to subscribe for stock notifications. Enter multiple addresses separated by commas.',
                'woocommerce-product-stock-alert'
            ),
            proSetting: true,
        },
        {
            key: 'ban_email_address_text',
            type: 'textarea',
            label: __('Blocked email alert message', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the message shown when a subscription is rejected due to a blocked email address.',
                'woocommerce-product-stock-alert'
            ),
            proSetting: true,
        },
        {
            key: 'note_blocktext',
            type: 'notice',
            noticeType: 'info',
            displayPosition: 'notice',
            message:
                'Disclaimer – Loco Translator Compatibility: This plugin allows you to customize certain frontend text settings and descriptions. Default texts are Loco Translator-ready, but any changes made in the corresponding custom text box will no longer be available for translation via Loco Translator. Hence, please enter the customized text in your desired language only.',
        },
        //new 
        {
            key: 'section',
            type: 'section',
            icon: 'person',
            title: __('Admin Notifications', 'woocommerce-product-stock-alert'),
            desc: __('Choose who on your team gets notified about new restock subscriptions.', 'woocommerce-product-stock-alert'),
        },
        {
            key: 'additional_alert_email',
            type: 'textarea',
            label: __('Recipient email for new subscriber', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Set the email addresses that receive notifications when customers subscribe for restock alerts. Separate multiple email addresses with commas.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'subscriber_report_frequency',
            type: 'choice-toggle',
            label: __('Subscriber report frequency', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose how often to receive subscriber reports.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'never',
                    label: __('Never', 'woocommerce-product-stock-alert'),
                    value: 'never',
                },
                {
                    key: 'daily',
                    label: __('Daily', 'woocommerce-product-stock-alert'),
                    value: 'daily',
                },
                {
                    key: 'weekly',
                    label: __('Weekly', 'woocommerce-product-stock-alert'),
                    value: 'weekly',
                },
                {
                    key: 'biweekly',
                    label: __('Every 2 weeks', 'woocommerce-product-stock-alert'),
                    value: 'biweekly',
                },
                {
                    key: 'monthly',
                    label: __('Monthly', 'woocommerce-product-stock-alert'),
                    value: 'monthly',
                },
                {
                    key: 'quarterly',
                    label: __('Quarterly', 'woocommerce-product-stock-alert'),
                    value: 'quarterly',
                },
            ],
        },
    ],
};
