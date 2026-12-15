import { __ } from '@wordpress/i18n';

export default {
    id: 'pages-shortcodes',
    priority: 1,
    headerTitle: __('Pages & Shortcodes', 'woocommerce-catalog-enquiry'),
    headerDescription: __(
        'Manage the endpoints for all pages on the site, ensuring proper routing and access.',
        'woocommerce-catalog-enquiry'
    ),
    groupBySections: true,
    hideSettingHeader: true,
    headerIcon: 'web-page-website',
    submitUrl: 'settings',
    modal: [
        {
            key: 'pages_section',
            type: 'section',
            icon: 'web-page-website',
            title: __('Pages', 'woocommerce-catalog-enquiry'),
            desc: __(
                'Manage the endpoints for all pages on the site, ensuring proper routing and access.',
                'woocommerce-catalog-enquiry'
            ),
        },
        {
            key: 'set_enquiry_cart_page',
            type: 'select',
            label: __('Set enquiry cart page', 'woocommerce-catalog-enquiry'),
            size: 20,
            settingDescription: __(
                'Select the page on which you have inserted <code>[catalogx_enquiry_cart]</code> shortcode.',
                'woocommerce-catalog-enquiry'
            ),
            options: catalogxAppLocalizer.pages_data,
            proSetting: true,
        },
        {
            key: 'set_request_quote_page',
            type: 'select',
            label: __('Set request quote page', 'woocommerce-catalog-enquiry'),
            size: 20,
            settingDescription: __(
                'Select the page on which you have inserted <code>[catalogx_request_quote]</code> shortcode.',
                'woocommerce-catalog-enquiry'
            ),
            options: catalogxAppLocalizer.pages_data,
            proSetting: true,
        },
        {
            key: 'set_wholesale_products_page',
            type: 'select',
            size: 20,
            label: __('Set wholesale products page', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Select the page on which you have inserted <code>[catalogx_wholesale_products]</code> shortcode.',
                'woocommerce-catalog-enquiry'
            ),
            options: catalogxAppLocalizer.pages_data,
            proSetting: true,
        },
        {
            key: 'shortcode_library_section',
            type: 'section',
            icon: 'shortcode',
            title: __('Shortcode library', 'woocommerce-catalog-enquiry'),
            desc: __(
                'View the available CatalogX shortcodes for adding enquiry, quote, wholesale, and product functionality to your store.',
                'woocommerce-catalog-enquiry'
            ),
        },
        {
            key: 'shortCode',
            type: 'shortcode-table',
            classes: "full-width",
            optionLabel: [
                __('Argument', 'woocommerce-catalog-enquiry'),
                __('Description', 'woocommerce-catalog-enquiry'),
                __('Accepted values', 'woocommerce-catalog-enquiry'),
                __('Example', 'woocommerce-catalog-enquiry'),
            ],
            options: [
                {
                    key: '',
                    label: '[catalogx_enquiry_cart]',
                    name: 'Enquiry Cart Page',
                    desc: __(
                        'Let users review all enquiry cart items and send a single enquiry for multiple products.',
                        'woocommerce-catalog-enquiry'
                    ),
                },
                {
                    key: '',
                    label: '[catalogx_request_quote]',
                    name: 'Display Quote Cart',
                    desc: __(
                        'Let users review their selected products and submit a quotation request.',
                        'woocommerce-catalog-enquiry'
                    ),
                },
                {
                    key: '',
                    label: '[catalogx_wholesale_products]',
                    name: 'Display Wholesale Products',
                    desc: __(
                        'Provide approved wholesale users with a dedicated page to browse and purchase wholesale products.',
                        'woocommerce-catalog-enquiry'
                    ),
                },
                {
                    key: '',
                    label: '[catalogx_enquiry_cart_button]',
                    name: 'Add to Enquiry Cart',
                    desc: __(
                        'Allow users to add products to an enquiry cart and send a combined enquiry.',
                        'woocommerce-catalog-enquiry'
                    ),
                },
                {
                    key: '',
                    label: '[catalogx_enquiry_button]',
                    name: 'Display Enquiry Cart Button',
                    desc: __(
                        'Displays the "Send an Enquiry" button for specific products',
                        'woocommerce-catalog-enquiry'
                    ),
                    arguments: [
                        {
                            attribute: 'product_id',
                            accepted: 'product_id',
                            default: '[catalogx_enquiry_button product_id="4"]',
                            description: __('Specify the product ID for which the enquiry button should be displayed.', 'woocommerce-catalog-enquiry'),
                        }
                    ],
                },
                {
                    key: '',
                    label: '[catalogx_quote_button]',
                    name: 'Show Quote Button',
                    desc: __(
                        'Displays the "Add to Quote" button for specific products.',
                        'woocommerce-catalog-enquiry'
                    ),
                    arguments: [
                        {
                            attribute: 'product_id',
                            accepted: 'product_id',
                            default: '[catalogx_quote_button product_id="4"]',
                            description: __('Specify the product ID for which the quote button should be displayed.', 'woocommerce-catalog-enquiry'),
                        }
                    ],
                },
                {
                    key: '',
                    label: '[catalogx_excluded_products]',
                    name: 'Excluded Products',
                    desc: __(
                        'Displays the excluded products page with optional include types.',
                        'woocommerce-catalog-enquiry'
                    ),
                    arguments: [
                        {
                            attribute: 'include_types',
                            accepted: 'products, categories, tags, brands',
                            default:
                                '[catalogx_excluded_products include_types="products,categories"]',
                            description: __(
                                'Specify a comma-separated list of entity types to include. Available values: products, categories, tags, brands.',
                                'woocommerce-catalog-enquiry'
                            ),
                        },
                    ],
                },
            ],
        },
    ],
};
