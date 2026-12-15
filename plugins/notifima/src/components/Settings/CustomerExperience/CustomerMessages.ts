import { __ } from '@wordpress/i18n';

export default {
    id: 'customer-messages',
    priority: 2,
    headerTitle: __('Customer Messages', 'woocommerce-product-stock-alert'),
    headerDescription: __('Control how the subscription form and customer messages appear throughout your store.', 'woocommerce-product-stock-alert'),
    headerIcon: 'person',
    submitUrl: 'settings',
    modal: [
        {
            key: 'alert_success',
            type: 'textarea',
            label: __('Successful form submission', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the message displayed after a customer successfully subscribes to stock notifications.',
                'woocommerce-product-stock-alert'
            ),
            desc: __(
                'Use <code>%product_title%</code> to display the product name and <code>%customer_email%</code> to display the subscriber\'s email address.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'alert_email_exist',
            type: 'textarea',
            label: __('Repeated subscription alert', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the message displayed when a customer attempts to subscribe to a product they have already subscribed to.',
                'woocommerce-product-stock-alert'
            ),
            desc: __(
                'Use <code>%product_title%</code> to display the product name and <code>%customer_email%</code> to display the subscriber\'s email address.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'valid_email',
            type: 'textarea',
            label: __('Email validation error', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the message displayed when a customer enters an invalid email address.',
                'woocommerce-product-stock-alert'
            ),
            desc: __(
                'This message is shown when the entered email address is missing or does not have a valid format.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'alert_unsubscribe_message',
            type: 'textarea',
            label: __('Unsubscribe confirmation', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the confirmation message displayed after a customer successfully unsubscribes.',
                'woocommerce-product-stock-alert'
            ),
            desc: __(
                'This message is shown once the unsubscribe request has been completed successfully.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'note_blocktext',
            type: 'notice',
            noticeType: 'info',
            displayPosition: 'notice',
            message:
                'Disclaimer – Loco Translator Compatibility: This plugin allows you to customize certain frontend text settings and descriptions. Default texts are Loco Translator-ready, but any changes made in the corresponding custom text box will no longer be available for translation via Loco Translator. Hence, please enter the customized text in your desired language only.',
        },
    ],
};
