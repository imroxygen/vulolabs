import { __ } from '@wordpress/i18n';

export default {
    id: 'wholesale',
    priority: 5,
    headerTitle: __('Wholesale', 'woocommerce-catalog-enquiry'),
    headerDescription: __('Wholesale sign up and registration management.', 'woocommerce-catalog-enquiry'),
    headerIcon: 'wholesale',
    groupBySections: true,
    hideSettingHeader: true,
    submitUrl: 'settings',
    modal: [
        {
            key: 'wholesale_signup_section',
            type: 'section',
            icon: 'wholesale',
            title: __('Sign-up & offers', 'woocommerce-catalog-enquiry'),
            desc: __('How new wholesale buyers get approved, and how their offers are handled.', 'woocommerce-catalog-enquiry'),
        },
        {
            key: 'approve_wholesaler',
            type: 'choice-toggle',
            label: __(
                'Approval of wholesale users',
                'woocommerce-catalog-enquiry'
            ),
            settingDescription: __(
                'Review each signup yourself, or approve them the moment they register.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'manual',
                    label: __('Manual', 'woocommerce-catalog-enquiry'),
                    value: 'manual',
                },
                {
                    key: 'automatic',
                    label: __('Automatic', 'woocommerce-catalog-enquiry'),
                    value: 'automatic',
                },
            ],
            proSetting: true,
            moduleEnabled: 'wholesale',
        },
        {
            key: 'disable_coupon_for_wholesale',
            type: 'choice-toggle',
            label: __('How should coupons work with wholesale', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Let wholesale discounts stack with coupons, or keep them separate.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'restricted',
                    label: __('Wholesale discount only', 'woocommerce-catalog-enquiry'),
                    value: 'restricted',
                },
                {
                    key: 'allowed',
                    label: __('Wholesale discount + Coupons', 'woocommerce-catalog-enquiry'),
                    value: 'allowed',
                },
            ],
            proSetting: true,
            moduleEnabled: 'wholesale',
        },
        {
            key: 'show_wholesale_price',
            type: 'choice-toggle',
            label: __('Wholesale offer visibility', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Keep wholesale pricing private, or show it to regular shoppers to encourage sign-ups.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'hidden',
                    label: __('Keep wholesale offers private', 'woocommerce-catalog-enquiry'),
                    value: 'hidden',
                },
                {
                    key: 'visible',
                    label: __('Promote wholesale savings', 'woocommerce-catalog-enquiry'),
                    value: 'visible',
                },
            ],
            proSetting: true,
            look: 'toggle',
            moduleEnabled: 'wholesale',
        },
        {
            key: 'wholesale_pricing_section',
            type: 'section',
            icon: 'catalog',
            title: __('Catalog & pricing', 'woocommerce-catalog-enquiry'),
            desc: __('How wholesale products are browsed and priced.', 'woocommerce-catalog-enquiry'),
        },
        {
            key: 'enable_order_form',
            type: 'choice-toggle',
            label: __('Product browsing experience', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Show wholesale products inside the regular catalog, or on a dedicated page.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'shared',
                    label: __('Shared Product Catalog', 'woocommerce-catalog-enquiry'),
                    value: 'shared',
                },
                {
                    key: 'dedicated',
                    label: __('Dedicated Wholesale Catalog', 'woocommerce-catalog-enquiry'),
                    value: 'dedicated',
                },
            ],
            proSetting: true,
            look: 'toggle',
            moduleEnabled: 'wholesale',
        },
        {
            key: 'enable_global_wholesale',
            type: 'choice-toggle',
            label: __('How wholesale pricing is managed', 'woocommerce-catalog-enquiry'),
            settingDescription: __(
                'Set pricing per product, or apply one discount across everything.',
                'woocommerce-catalog-enquiry'
            ),
            options: [
                {
                    key: 'product_level',
                    label: __('Set prices for each product', 'woocommerce-catalog-enquiry'),
                    value: 'product_level',
                },
                {
                    key: 'global_rule',
                    label: __('Apply one discount to all products', 'woocommerce-catalog-enquiry'),
                    value: 'global_rule',
                },
            ],
            proSetting: true,
            look: 'toggle',
            moduleEnabled: 'wholesale',
        },
        {
            key: 'wholesale_amount',
            label: __('Discount rule', 'woocommerce-catalog-enquiry'),
            type: 'number',
            placeholder: 'Discount value',
            beforeElement: {
                key: 'wholesale_discount_type',
                type: 'select',
                options: [
                    {
                        value: 'fixed_amount',
                        label: 'Fixed Amount',
                    },
                    {
                        value: 'percentage_amount',
                        label: 'Percentage Amount',
                    },
                ],
            },
            afterElement: {
                key: 'minimum_quantity',
                type: 'number',
                placeholder: 'Minimum quantity',
            },
            moduleEnabled: 'wholesale',
            proSetting: true,
            dependent: {
                key: 'enable_global_wholesale',
                set: true,
                value: 'global_rule',
            },
        },
    ],
};
