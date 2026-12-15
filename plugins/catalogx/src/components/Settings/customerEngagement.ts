import { __, sprintf } from '@wordpress/i18n';
import { CountryCodes } from '@zyra/core';

export default {
    id: 'customer-engagement',
    priority: 4,
    headerTitle: __('Enquiry & Quote', 'woocommerce-catalog-enquiry'),
    settingTitle: __('Purchase experience', 'woocommerce-catalog-enquiry'),
    headerDescription: __(
        'Define how customers move from product browsing to purchasing across your store.',
        'woocommerce-catalog-enquiry'
    ),
    groupBySections: true,
    hideSettingHeader: true,
    headerIcon: 'cart',
    submitUrl: 'settings',
    modal: [
        //shopping
        {
            key: 'enquiry_access_section',
            type: 'section',
            icon: 'question',
            title: __('Who can enquire', 'woocommerce-catalog-enquiry'),
            desc: __(
                'Decide who sees the enquiry option and on which products.',
                'woocommerce-catalog-enquiry'
            ),
        },
        {
            key: 'enable_cart_checkout',
            type: 'choice-toggle',
            label: __('Store experience', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Choose whether customers can browse products as a catalog or purchase them through your store.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'catalog_only',
                    label: __('Browse products only', 'woocommerce-catalog-enquiry'),
                    value: 'catalog_only',
                },
                {
                    key: 'buy_mode',
                    label: __('Browse & purchase products', 'woocommerce-catalog-enquiry'),
                    value: 'buy_mode',
                },
            ],
            proSetting: true,
            look: 'toggle',
            moduleEnabled: 'catalog',
        },
        {
            key: 'redirect_cart_page',
            type: 'select',
            label: __('Cart and checkout redirect page', 'woocommerce-catalog-enquiry'),
            size: 15,
            options: [
                {
                    value: '',
                    label: 'Home',
                    key: '',
                },
                ...catalogxAppLocalizer.pages_data,
            ],
            dependent: {
                key: 'enable_cart_checkout',
                set: true,
                value: 'catalog_only',
            },
            settingDescription: sprintf(
                /* translators: %s will be replaced with a link to CatalogX Pro */
                __(
                    'By default, customers are redirected to the homepage when they access the cart or checkout pages. Select a different page to customize this behavior. An upgrade to %s is required.',
                    'woocommerce-catalog-enquiry'
                ),
                '<a href="' +
                catalogxAppLocalizer.pro_url +
                '" target="_blank">CatalogX Pro</a>'
            ),

            proSetting: true,
            moduleEnabled: 'catalog',
        },
        {
            key: 'hide_product_price',
            type: 'choice-toggle',
            label: __('Product price visibility', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Choose whether prices are displayed for products covered by the Catalog module.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'visible',
                    label: __('Show product prices', 'woocommerce-catalog-enquiry'),
                    value: 'visible',
                },
                {
                    key: 'hidden',
                    label: __('Hide product prices', 'woocommerce-catalog-enquiry'),
                    value: 'hidden',
                },
            ],
            moduleEnabled: 'catalog',
        },
        //enquiry
        {
            key: 'enquiry_user_permission',
            type: 'choice-toggle',
            label: __(
                'Who can submit enquiries',
                'woocommerce-catalog-enquiry'
            ),
            settingDescription: __('Control whether enquiries are available to all visitors or only logged-in customers.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'logged_in_only',
                    label: __('Logged in only', 'woocommerce-catalog-enquiry'),
                    value: 'logged_in_only',
                },
                {
                    key: 'everyone',
                    label: __('Everyone', 'woocommerce-catalog-enquiry'),
                    value: 'everyone',
                },
            ],
            moduleEnabled: 'enquiry',
        },
        {
            key: 'is_enable_out_of_stock',
            type: 'choice-toggle',
            label: __(
                'Show enquiry button for',
                'woocommerce-catalog-enquiry'
            ),
            settingDescription: __(
                'Limit enquiries to products currently unavailable for purchase.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'all_products',
                    label: __('All products', 'woocommerce-catalog-enquiry'),
                    value: 'all_products',
                },
                {
                    key: 'is_enable_out_of_stock',
                    label: __('Out-of-stock products only', 'woocommerce-catalog-enquiry'),
                    value: 'is_enable_out_of_stock',
                },
            ],
            moduleEnabled: 'enquiry',
        },
        // popup - propopup, modulepopup
        {
            key: 'notify_me_button',
            type: 'checkbox',
            label: __('In-stock notify me button', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Allow customers to receive notifications when out-of-stock products become available.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'notify_me_button',
                    label: __('', 'woocommerce-catalog-enquiry'),
                    value: 'notify_me_button',
                },
            ],
            look: 'toggle',
            proSetting: true,
            dependentPlugin: [
                {
                    plugin: 'woocommerce-product-stock-alert/product_stock_alert.php',
                    name: 'Notifima',
                    link: 'https://wordpress.org/plugins/woocommerce-product-stock-alert/',
                }
            ]
        },
        {
            key: 'enquiry_form_section',
            type: 'section',
            icon: 'form',
            title: __('Form behaviour', 'woocommerce-catalog-enquiry'),
            desc: __(
                `How the enquiry form is presented and what happens after it's sent.`,
                'woocommerce-catalog-enquiry'
            ),
        },
        {
            key: 'is_disable_popup',
            type: 'choice-toggle',
            label: __('Display enquiry form as', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'A popup window, or inline on the product page.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'popup',
                    value: 'popup',
                    label: 'Popup',
                },
                {
                    key: 'inline',
                    value: 'inline',
                    label: 'Inline In-page',
                },
            ],
            moduleEnabled: 'enquiry',
        },
        {
            key: 'is_page_redirect',
            type: 'choice-toggle',
            label: __('What happens after enquiry submission?', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Keep the shopper on this page, or send them somewhere else.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'current_page',
                    label: __('Stay on current page', 'woocommerce-catalog-enquiry'),
                    value: 'current_page',
                },
                {
                    key: 'dedicated_page',
                    label: __('Redirect to another page', 'woocommerce-catalog-enquiry'),
                    value: 'dedicated_page',
                },
            ],
            moduleEnabled: 'enquiry'
        },
        {
            key: 'redirect_page_id',
            type: 'select',
            label: __('Post enquiry submission redirect page', 'woocommerce-catalog-enquiry'),
            settingDescription: __('Select page where user will be redirected after successful enquiry.', 'woocommerce-catalog-enquiry'),
            options: catalogxAppLocalizer.pages_data,
            dependent: {
                key: 'is_page_redirect',
                set: true,
                value: 'dedicated_page',
            },
            moduleEnabled: 'enquiry'
        },
        {
            key: 'enquiry_recipients_section',
            type: 'section',
            icon: 'enquiry',
            title: __('Where enquiries are sent', 'woocommerce-catalog-enquiry'),
            desc: __(
                'Email and WhatsApp routing for incoming enquiries.',
                'woocommerce-catalog-enquiry'
            ),
        },
        {
            key: 'additional_alert_email',
            type: 'text',
            settingDescription: __(
                "Separate several addresses with commas. Your admin address is included by default.",
                'woocommerce-catalog-enquiry'
            ),
            label: __('Recipient email for product enquiries', 'woocommerce-catalog-enquiry'),
            moduleEnabled: 'enquiry',
        },
        {
            key: 'enquiry_report_frequency',
            type: 'choice-toggle',
            label: __('Enquiry report frequency', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Choose how often to receive product enquiry reports.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'daily',
                    label: __('Daily', 'woocommerce-catalog-enquiry'),
                    value: 'daily',
                },
                {
                    key: 'weekly',
                    label: __('Weekly', 'woocommerce-catalog-enquiry'),
                    value: 'weekly',
                },
                {
                    key: 'biweekly',
                    label: __('Every 2 weeks', 'woocommerce-catalog-enquiry'),
                    value: 'biweekly',
                },
                {
                    key: 'monthly',
                    label: __('Monthly', 'woocommerce-catalog-enquiry'),
                    value: 'monthly',
                },
                {
                    key: 'quarterly',
                    label: __('Quarterly', 'woocommerce-catalog-enquiry'),
                    value: 'quarterly',
                },
            ],
            moduleEnabled: 'enquiry',
        },
        //whatsapp section
        {
            key: 'enable_whatsapp',
            type: 'checkbox',
            label: __('Enable WhatsApp enquiries', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Allow customers to contact you directly through WhatsApp for product enquiries.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'enable_whatsapp',
                    label: __('', 'woocommerce-catalog-enquiry'),
                    value: 'enable_whatsapp',
                },
            ],
            look: 'toggle',
            moduleEnabled: 'enquiry',
            proSetting: true,

        },
        {
            key: 'whatsapp_number',
            type: 'text',
            size: 12,
            label: __('WhatsApp contact number', 'woocommerce-catalog-enquiry'),
            placeholder: __('9000012345', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'The WhatsApp number that will receive product enquiries. Use country code followed by phone number.',
                'woocommerce-catalog-enquiry'
            ),
            beforeElement: {
                type: 'select',
                key: 'whatsapp_country_code',
                size: 12,
                options: CountryCodes,
            },
            dependent: {
                key: 'enable_whatsapp',
                set: true,
                value: 'enable_whatsapp',
            },
            moduleEnabled: 'enquiry',
            proSetting: true,
        },
        {
            key: 'whatsapp_message_template',
            type: 'textarea',
            label: __('WhatsApp enquiry message template', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Define the message that will be pre-filled when customers send a product enquiry through WhatsApp.',
                'woocommerce-catalog-enquiry'
            ),
            desc: __(
                'Use {site_name} to display the site name, {product_name} to display the product name, and {product_url} to display the product URL in the pre-filled message. You can edit the message text, but keep the placeholders if you want these details filled in automatically.',
                'woocommerce-catalog-enquiry'
            ),
            moduleEnabled: 'enquiry',
            proSetting: true,
            dependent: {
                key: 'enable_whatsapp',
                set: true,
                value: 'enable_whatsapp',
            },
        },
        //quote
        {
            key: 'quote_access_section',
            type: 'section',
            icon: 'quote',
            desc: __('Who can ask for a quote, and how long it stays valid.',
                'woocommerce-catalog-enquiry'
            ),
            title: __('Requests', 'woocommerce-catalog-enquiry'),
        },
        {
            key: 'quote_user_permission',
            type: 'choice-toggle',
            label: __(
                'Who can request quotations',
                'woocommerce-catalog-enquiry'
            ),
            settingDescription: __(
                'Anyone, or logged-in customers only.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'everyone',
                    label: __('Everyone', 'woocommerce-catalog-enquiry'),
                    value: 'everyone',
                },
                {
                    key: 'logged_in_only',
                    label: __('Logged-in users', 'woocommerce-catalog-enquiry'),
                    value: 'logged_in_only',
                },
            ],
            moduleEnabled: 'quote',
            tour: 'quote-permission',
        },

        {
            key: 'quotation_validity',
            type: 'choice-toggle',
            label: __('Quotation validity period', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Quotes stand forever, or expire after a set number of days.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'lifetime',
                    label: __('Lifetime', 'woocommerce-catalog-enquiry'),
                    value: 'lifetime',
                },
                {
                    key: 'fixed_duration',
                    label: __('Fixed duration', 'woocommerce-catalog-enquiry'),
                    value: 'fixed_duration',
                },
            ],
            proSetting: true,
            moduleEnabled: 'quote',
        },
        {
            key: 'set_expiry_time',
            type: 'number',
            label: __('Duration', 'woocommerce-catalog-enquiry'),
            size: 10,
            settingDescription: __(
                'Specify the number of days a quotation remains valid.',
                'woocommerce-catalog-enquiry'
            ),
            postText: __('days', 'woocommerce-catalog-enquiry'),
            proSetting: true,
            moduleEnabled: 'quote',
            dependent: {
                key: 'quotation_validity',
                set: true,
                value: 'fixed_duration',
            },
        },
        //extra
        {
            key: 'pdf_delivery_section',
            type: 'section',
            icon: 'customer-support',
            desc: __('Whether customers can download enquiry and quote PDFs, get them by email, or both.',
                'woocommerce-catalog-enquiry'
            ),
            title: __('PDF documents', 'woocommerce-catalog-enquiry'),
        },
        {
            key: 'display_pdf',
            type: 'multi-checkbox-table',
            storeSetting: true,
            label: __('PDF delivery mode', 'woocommerce-catalog-enquiry'),
            settingDescription: __('Select the preferred delivery method for generated PDF documents.',
                'woocommerce-catalog-enquiry'
            ),
            classes: 'gridTable',
            rows: [
                {
                    key: 'allow_download_pdf',
                    label: __('Available as download', 'woocommerce-catalog-enquiry'),
                },
                {
                    key: 'attach_pdf_to_email',
                    label: __('Attached to customer email', 'woocommerce-catalog-enquiry'),
                },
            ],
            columns: [
                {
                    key: 'enquiry_pdf_permission',
                    label: __('Enquiry', 'woocommerce-catalog-enquiry'),
                    type: 'checkbox',
                    moduleEnabled: 'enquiry',
                },
                {
                    key: 'quote_pdf_permission',
                    label: __('Quote', 'woocommerce-catalog-enquiry'),
                    type: 'checkbox',
                    moduleEnabled: 'quote',
                },
            ],
            proSetting: true,
        },

    ],
};
