import { __ } from '@wordpress/i18n';

export default {
    id: 'enquiry-quote-exclusion',
    priority: 6,

    headerTitle: __('Access Rules', 'woocommerce-catalog-enquiry'),

    headerDescription: __(
        'Exclude catalog viewing, enquiries, and quotes by role, name, product, category, tag or brand.',
        'woocommerce-catalog-enquiry'
    ),

    headerIcon: 'exclude',
    groupBySections: true,
    hideSettingHeader: true,
    submitUrl: 'settings',

    modal: [
        {
            key: 'exclusions_section',
            type: 'section',
            icon: 'exclude',
            title: __('Exclusions', 'woocommerce-catalog-enquiry'),
            desc: __(
                'Leave user roles, users or products out of catalog mode, enquiries or quotes. Anything you pick under a column is excluded from that feature.',
                'woocommerce-catalog-enquiry'
            ),
        },
        {
            key: 'exclusion',
            type: 'multi-checkbox-table',
            storeSetting: true,
            label: '',
            classes: 'full-width access-rules-table',
            columns: [
                {
                    key: 'catalog_exclusion',
                    label: __('Catalog', 'woocommerce-catalog-enquiry'),
                    moduleEnabled: 'catalog'
                },
                {
                    key: 'enquiry_exclusion',
                    label: __('Enquiry', 'woocommerce-catalog-enquiry'),
                    moduleEnabled: 'enquiry'
                },
                {
                    key: 'quote_exclusion',
                    label: __('Quote', 'woocommerce-catalog-enquiry'),
                    moduleEnabled: 'quote'
                },
            ],

            rows: [
                {
                    key: 'userroles_list',
                    label: __('User Role', 'woocommerce-catalog-enquiry'),

                    fields: [
                        {
                            key: 'value',
                            type: 'multi-select',
                            placeholder: __('Select...', 'woocommerce-catalog-enquiry'),
                            options: catalogxAppLocalizer.role_array,
                            maxVisibleItems: 1,
                            enableOverflowPopup: true,
                            popupTitle: __('Selected user roles', 'woocommerce-catalog-enquiry'),
                            popupWidth: 28,
                            isClearable: true,
                        },
                    ],
                },

                {
                    key: 'user_list',
                    label: __('User Name', 'woocommerce-catalog-enquiry'),

                    fields: [
                        {
                            key: 'value',
                            type: 'multi-select',
                            placeholder: __('Select...', 'woocommerce-catalog-enquiry'),
                            options: catalogxAppLocalizer.users_data,
                            maxVisibleItems: 1,
                            enableOverflowPopup: true,
                            popupTitle: __('Selected users', 'woocommerce-catalog-enquiry'),
                            popupWidth: 28,
                            isClearable: true,
                        },
                    ],
                },

                {
                    key: 'product_list',
                    label: __('Product', 'woocommerce-catalog-enquiry'),

                    fields: [
                        {
                            key: 'value',
                            type: 'multi-select',
                            placeholder: __('Select...', 'woocommerce-catalog-enquiry'),
                            options: catalogxAppLocalizer.products_data,
                            maxVisibleItems: 1,
                            enableOverflowPopup: true,
                            popupTitle: __('Selected products', 'woocommerce-catalog-enquiry'),
                            popupWidth: 28,
                            isClearable: true,
                        },
                    ],
                },

                {
                    key: 'category_list',
                    label: __('Category', 'woocommerce-catalog-enquiry'),

                    fields: [
                        {
                            key: 'value',
                            type: 'multi-select',
                            placeholder: __('Select...', 'woocommerce-catalog-enquiry'),
                            options: catalogxAppLocalizer.all_product_categories,
                            maxVisibleItems: 1,
                            enableOverflowPopup: true,
                            popupTitle: __('Selected categories', 'woocommerce-catalog-enquiry'),
                            popupWidth: 28,
                            isClearable: true,
                        },
                    ],
                },

                {
                    key: 'tag_list',
                    label: __('Tag', 'woocommerce-catalog-enquiry'),

                    fields: [
                        {
                            key: 'value',
                            type: 'multi-select',
                            placeholder: __('Select...', 'woocommerce-catalog-enquiry'),
                            options: catalogxAppLocalizer.all_product_tag,
                            maxVisibleItems: 1,
                            enableOverflowPopup: true,
                            popupTitle: __('Selected tags', 'woocommerce-catalog-enquiry'),
                            popupWidth: 28,
                            isClearable: true,
                        },
                    ],
                },

                {
                    key: 'brand_list',
                    label: __('Brand', 'woocommerce-catalog-enquiry'),

                    fields: [
                        {
                            key: 'value',
                            type: 'multi-select',
                            placeholder: __('Select...', 'woocommerce-catalog-enquiry'),
                            options: catalogxAppLocalizer.product_brands,
                            maxVisibleItems: 1,
                            enableOverflowPopup: true,
                            popupTitle: __('Selected brands', 'woocommerce-catalog-enquiry'),
                            popupWidth: 28,
                            isClearable: true,
                        },
                    ],
                },
            ],
        },
    ],
};