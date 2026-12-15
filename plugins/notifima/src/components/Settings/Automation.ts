import { __ } from '@wordpress/i18n';
export default {
    id: 'automation',
    priority: 1,
    headerTitle: __('Automation', 'woocommerce-product-stock-alert'),
    headerDescription: __('Set the automation rules that control customer subscriptions, restock notifications, and lead time behavior.', 'woocommerce-product-stock-alert'),
    headerIcon: 'automation',
    groupBySections: true,
    hideSettingHeader: true,
    submitUrl: 'settings',
    modal: [
        {
            key: 'section',
            type: 'section',
            icon: 'automation',
            title: __('Automation', 'woocommerce-product-stock-alert'),
            desc: __('Control who can subscribe to restock alerts and when the subscription form is displayed.', 'woocommerce-product-stock-alert'),
        },
        {
            key: 'is_guest_subscriptions_enable',
            type: 'choice-toggle',
            label: __('Subscription access', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose who is allowed to sign up for restock alerts.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'everyone',
                    label: __('Everyone', 'woocommerce-product-stock-alert'),
                    value: 'everyone',
                },
                {
                    key: 'logged_in',
                    label: __('Logged-in customers only', 'woocommerce-product-stock-alert'),
                    value: 'logged_in',
                },
            ],
        },
        {
            key: 'is_enable_backorders',
            type: 'checkbox',
            label: __('Show subscription form for', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose when the "notify me" form appears on a product page.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'outofstock',
                    value: 'outofstock',
                    label: __('Out of stock', 'woocommerce-product-stock-alert'),
                },
                {
                    key: 'onbackorder',
                    value: 'onbackorder',
                    label: __('On backorder', 'woocommerce-product-stock-alert'),
                }
            ],
            selectDeselect: true,
        },
        {
            key: 'section',
            type: 'section',
            icon: 'clock',
            title: __('Expected Restock Time', 'woocommerce-product-stock-alert'),
            desc: __(
                'Control when and how the expected restock time is shown to shoppers.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'display_lead_times',
            type: 'checkbox',
            label: __('Product Stock Status', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose which products display an expected restock time.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'outofstock',
                    value: 'outofstock',
                    label: __('Out of stock', 'woocommerce-product-stock-alert'),
                },
                {
                    key: 'onbackorder',
                    value: 'onbackorder',
                    label: __('On backorder', 'woocommerce-product-stock-alert'),
                }
            ],
            selectDeselect: true,
        },
        {
            key: 'lead_time_format',
            type: 'choice-toggle',
            label: __('Restock Time Format', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose how the restock time message appears on product pages.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'display_lead_times',
                set: true,
            },
            // defaultValue: 'static',
            options: [
                {
                    key: 'static',
                    label: __('Static', 'woocommerce-product-stock-alert'),
                    value: 'static',
                },
                {
                    key: 'dynamic',
                    label: __('Dynamic', 'woocommerce-product-stock-alert'),
                    value: 'dynamic',
                    proSetting: true,
                },
            ],
        },
        {
            key: 'lead_time_static_text',
            type: 'text',
            label: __('Default Restock Message', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Set the message shown when a product doesn\'t have its own restock time.',
                'woocommerce-product-stock-alert'
            ),
            size: 20,
            dependent: [
                {
                    key: 'lead_time_format',
                    value: 'static',
                },
                {
                    key: 'display_lead_times',
                    set: true,
                },
            ],
        },
        {
            key: 'section',
            type: 'section',
            icon: 'subscriber',
            title: __('Subscription Experience', 'woocommerce-product-stock-alert'),
            desc: __(
                'Customize how customers sign up for and manage restock alerts.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'display_subscription_form_as',
            type: 'choice-toggle',
            label: __('Display subscription form as', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose how the sign-up form is shown to customers.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'popup',
                    value: 'popup',
                    label: __('Popup', 'woocommerce-product-stock-alert'),
                },
                {
                    key: 'inline',
                    value: 'inline',
                    label: __('Inline In-page', 'woocommerce-product-stock-alert'),
                },
            ],
        },
        {
            key: 'is_enable_no_interest',
            type: 'choice-toggle',
            label: __(
                'Subscriber visibility',
                'woocommerce-product-stock-alert'
            ),
            settingDescription: __(
                'Choose whether customers can see how many people have subscribed to a product.',
                'woocommerce-product-stock-alert'
            ),

            options: [
                {
                    key: 'hide_count',
                    label: __('Hide subscriber count', 'woocommerce-product-stock-alert'),
                    value: 'hide_count',
                },
                {
                    key: 'show_count',
                    label: __('Show subscriber count', 'woocommerce-product-stock-alert'),
                    value: 'show_count',
                },
            ],
        },
        {
            key: 'shown_interest_text',
            type: 'textarea',
            label: __('Subscriber count notification message', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the message shown with the subscriber count on product pages. Use <code>%no_of_subscribed%</code> to display the current subscriber count.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'is_enable_no_interest',
                set: true,
                value: 'show_count',
            },
        },
        {
            key: 'is_double_optin',
            type: 'choice-toggle',

            label: __('Subscription confirmation', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose how customer sign-ups are confirmed.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'subscribe_immediately',
                    label: __('Subscribe immediately', 'woocommerce-product-stock-alert'),
                    value: 'subscribe_immediately',
                },
                {
                    key: 'confirm_via_email',
                    label: __('Confirm via email', 'woocommerce-product-stock-alert'),
                    value: 'confirm_via_email',
                },
            ],
            proSetting: true,
        },

        {
            key: 'double_opt_in_success',
            type: 'textarea',
            label: __('Subscription confirmation message', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the message shown after a customer submits a subscription request.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'is_double_optin',
                set: true,
                value: 'confirm_via_email',
            },
            proSetting: true,
        },
        {
            key: 'unsubscribe_button_text',
            type: 'text',
            label: __("'Unsubscribe' Button Caption", 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'The text on the button subscribed customers click to stop alerts. If left blank, "Unsubscribe" is used.',
                'woocommerce-product-stock-alert'
            ),
            size: 20,
            placeholder: __('Unsubscribe', 'woocommerce-product-stock-alert'),
        },


        // mailchimp
        {
            key: 'section',
            type: 'section',
            icon: 'global-community',
            title: __('Audience Synchronization', 'woocommerce-product-stock-alert'),
            desc: __(`Choose where subscriber details are saved and whether they're sent to your marketing tools.`, 'woocommerce-product-stock-alert'),
        },
        {
            key: 'marketing_provider',
            type: 'choice-toggle',
            label: __('Marketing integration', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose whether to store subscribers locally or automatically sync them with your Mailchimp audience.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'store_only',
                    label: __('Store only', 'woocommerce-product-stock-alert'),
                    value: 'store_only',
                },
                {
                    key: 'mailchimp',
                    label: __('Mailchimp', 'woocommerce-product-stock-alert'),
                    value: 'mailchimp',
                },
                {
                    key: 'klaviyo',
                    label: __('Klaviyo', 'woocommerce-product-stock-alert'),
                    value: 'klaviyo',
                }
            ],
            proSetting: true,
        },
        {
            key: 'mailchimp_api',
            type: 'text',
            size: 25,
            label: __('Mailchimp API key', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Generate an API key from your Mailchimp account and paste it here to enable audience synchronization. <a href="https://admin.mailchimp.com/account/api/" target="_blank" rel="noopener noreferrer">Get your API key</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'marketing_provider',
                set: true,
                value: 'mailchimp'
            },
            proSetting: true,
        },
        {
            key: 'klaviyo_api',
            type: 'text',
            size: 25,
            label: __('Klaviyo Private API Key', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Generate a Private API Key from your Klaviyo account and paste it here to enable audience synchronization. <a href="https://www.klaviyo.com/settings/account/api-keys" target="_blank" rel="noopener noreferrer">Get your API key</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'marketing_provider',
                set: true,
                value: 'klaviyo'
            },
            proSetting: true,
        },
        {
            key: 'marketing_setup',
            type: 'sequential-task-executor',
            variant: true,
            apilink: 'subscriber-sync',
            buttonText: 'Start',
            buttonIcon: 'centralized-connections',
            label: __('Marketing integration setup', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Connect your selected marketing platform and choose the audience for new subscribers.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'marketing_provider',
                set: true,
                value: ['mailchimp', 'klaviyo']
            },
            proSetting: true,
        },
        {
            key: 'section',
            type: 'section',
            icon: 'live-chat',
            title: __('SMS & WhatsApp Notifications', 'woocommerce-product-stock-alert'),
            desc: __(
                'Set up text and WhatsApp messages to notify customers when a product is back in stock.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'notifima_notification_channel',
            type: 'choice-toggle',
            label: __('Notification Channel', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose how product restock notifications should be sent to subscribers.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'sms',
                    label: __('SMS', 'woocommerce-product-stock-alert'),
                    value: 'sms',
                },
                {
                    key: 'whatsapp',
                    label: __('WhatsApp', 'woocommerce-product-stock-alert'),
                    value: 'whatsapp',
                },
                {
                    key: 'both',
                    label: __('SMS & WhatsApp', 'woocommerce-product-stock-alert'),
                    value: 'both',
                },
            ],
            proSetting: true,
        },
        {
            key: 'notifima_service_provider',
            type: 'choice-toggle',
            label: __('Service Provider', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose the service provider you want to use for sending restock notifications.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'twilio',
                    label: __('Twilio', 'woocommerce-product-stock-alert'),
                    value: 'twilio',
                },
                {
                    key: 'vonage',
                    label: __('Vonage', 'woocommerce-product-stock-alert'),
                    value: 'vonage',
                },
            ],
            dependent: {
                key: 'notifima_notification_channel',
                set: true,
            },
            proSetting: true,
        },

        // Twilio
        {
            key: 'twilio_account_sid',
            type: 'text',
            size: 40,
            label: __('Account SID', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Your Twilio Account SID. Find it in your Twilio Console → Account Info. <a href="https://console.twilio.com/" target="_blank" rel="noopener noreferrer">Get it here</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'notifima_service_provider',
                value: 'twilio',
            },
            proSetting: true,
        },
        {
            key: 'twilio_auth_token',
            type: 'text',
            size: 40,
            label: __('Auth Token', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Private token used to authenticate API requests to your Twilio account. Find it in your Twilio Console → Account Info. <a href="https://console.twilio.com/" target="_blank" rel="noopener noreferrer">Get it here</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'notifima_service_provider',
                value: 'twilio',
            },
            proSetting: true,
        },
        {
            key: 'twilio_sms_sender_number',
            type: 'text',
            size: 25,
            label: __('SMS Sender Number', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Twilio phone number used to send SMS restock notifications.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'twilio',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['sms', 'both'],
                },
            ],
            proSetting: true,
        },
        {
            key: 'twilio_whatsapp_sender_number',
            type: 'text',
            size: 25,
            label: __('WhatsApp Sender Number', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'WhatsApp-enabled Twilio number used to send restock notifications.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'twilio',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['whatsapp', 'both'],
                },
            ],
            proSetting: true,
        },

        // Vonage SMS
        {
            key: 'vonage_sms_api_key',
            type: 'text',
            size: 40,
            label: __('API Key', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Vonage API key used to authenticate SMS API requests. <a href="https://dashboard.nexmo.com/" target="_blank" rel="noopener noreferrer">Get it here</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'vonage',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['sms', 'both'],
                },
            ],
            proSetting: true,
        },
        {
            key: 'vonage_sms_api_secret',
            type: 'text',
            size: 40,
            label: __('API Secret', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Vonage API secret used to authenticate SMS API requests. <a href="https://dashboard.nexmo.com/" target="_blank" rel="noopener noreferrer">Get it here</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'vonage',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['sms', 'both'],
                },
            ],
            proSetting: true,
        },
        {
            key: 'vonage_sms_sender',
            type: 'text',
            size: 25,
            label: __('SMS Sender', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Sender name or number used to send SMS restock notifications.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'vonage',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['sms', 'both'],
                },
            ],
            proSetting: true,
        },

        // Vonage WhatsApp
        {
            key: 'vonage_whatsapp_application_id',
            type: 'text',
            size: 40,
            label: __('Application ID', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Vonage Application ID used to authenticate WhatsApp Messages API requests. <a href="https://dashboard.nexmo.com/" target="_blank" rel="noopener noreferrer">Get it here</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'vonage',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['whatsapp', 'both'],
                },
            ],
            proSetting: true,
        },
        {
            key: 'vonage_whatsapp_private_key',
            type: 'textarea',
            size: 40,
            label: __('Private Key', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Private key for your Vonage Application, used to authenticate WhatsApp Messages API requests. <a href="https://dashboard.nexmo.com/" target="_blank" rel="noopener noreferrer">Get it here</a>.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'vonage',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['whatsapp', 'both'],
                },
            ],
            proSetting: true,
        },
        {
            key: 'vonage_whatsapp_sender_number',
            type: 'text',
            size: 25,
            label: __('WhatsApp Sender Number', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'WhatsApp-enabled Vonage number used to send restock notifications.',
                'woocommerce-product-stock-alert'
            ),
            dependent: [
                {
                    key: 'notifima_service_provider',
                    value: 'vonage',
                },
                {
                    key: 'notifima_notification_channel',
                    value: ['whatsapp', 'both'],
                },
            ],
            proSetting: true,
        },

        //
        {
            key: 'notifima_sms_message',
            type: 'textarea',
            label: __('SMS Message', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the back-in-stock message sent to subscribers. Available placeholders: {product_name}, {product_url}.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'notifima_notification_channel',
                value: ['sms', 'both'],
            },
            proSetting: true,
        },
        {
            key: 'notifima_whatsapp_message',
            type: 'textarea',
            label: __('WhatsApp Message', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Customize the WhatsApp back-in-stock message sent to subscribers. Available placeholders: {product_name}, {product_url}.',
                'woocommerce-product-stock-alert'
            ),
            dependent: {
                key: 'notifima_notification_channel',
                value: ['whatsapp', 'both'],
            },
            proSetting: true,
        },

        {
            key: 'section',
            type: 'section',
            icon: 'mail',
            title: __('Notification Delivery', 'woocommerce-product-stock-alert'),
            desc: __('Control how back-in-stock notifications are delivered to subscribers.', 'woocommerce-product-stock-alert'),
        },
        {
            key: 'notification_delivery_method',
            type: 'choice-toggle',
            label: __('Notification delivery', 'woocommerce-product-stock-alert'),
            settingDescription: __('Choose how back-in-stock notifications are sent to subscribers.', 'woocommerce-product-stock-alert'),
            options: [
                { key: 'all', label: __('Send all at once', 'woocommerce-product-stock-alert'), value: 'all' },
                { key: 'batch', label: __('Send in batches', 'woocommerce-product-stock-alert'), value: 'batch' },
            ],
        },
        {
            key: 'notification_batch_size',
            type: 'number',
            size: '17rem',
            label: __('Batch size per minute', 'woocommerce-product-stock-alert'),
            settingDescription: __('Choose how many subscriber notifications are sent each minute when batch delivery is enabled.', 'woocommerce-product-stock-alert'),
            dependent: {
                key: 'notification_delivery_method',
                set: true,
                value: 'batch',
            },
        },
        {
            key: 'notification_retry_enable',
            type: 'choice-toggle',
            label: __('Retry Failed Notifications', 'woocommerce-product-stock-alert'),
            settingDescription: __('Choose whether failed notification emails should be retried automatically.', 'woocommerce-product-stock-alert'),
            options: [
                { key: 'yes', label: __('Yes', 'woocommerce-product-stock-alert'), value: 'yes' },
                { key: 'no', label: __('No', 'woocommerce-product-stock-alert'), value: 'no' },
            ],
        },
        {
            key: 'notification_retry_interval',
            type: 'choice-toggle',
            label: __('Retry Interval', 'woocommerce-product-stock-alert'),
            settingDescription: __('Choose how often failed notification emails are retried.', 'woocommerce-product-stock-alert'),
            dependent: {
                key: 'notification_retry_enable',
                set: true,
                value: 'yes',
            },
            options: [
                { key: 'hourly', label: __('Every Hour', 'woocommerce-product-stock-alert'), value: 'hourly' },
                { key: 'six_hours', label: __('Every 6 Hours', 'woocommerce-product-stock-alert'), value: 'six_hours' },
                { key: 'daily', label: __('Once a Day', 'woocommerce-product-stock-alert'), value: 'daily' },
            ],
        },
        {
            key: 'notification_retry_max_attempts',
            type: 'number',
            label: __('Maximum Retry Attempts', 'woocommerce-product-stock-alert'),
            size: '17rem',
            settingDescription: __('Choose how many times a failed notification email should be retried.', 'woocommerce-product-stock-alert'),
            dependent: {
                key: 'notification_retry_enable',
                set: true,
                value: 'yes',
            },
        },
        {
            key: 'section',
            type: 'section',
            icon: 'automation',
            title: __('Subscriber Auto-Delete', 'woocommerce-product-stock-alert'),
            desc: __(
                'Configure automatic deletion of subscribers based on notification status and retention period.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'is_auto_delete_enable',
            type: 'choice-toggle',
            label: __('Auto-delete Subscriptions', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Enable automatic deletion of subscriber records based on the selected statuses and retention period.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'yes',
                    label: __('Yes', 'woocommerce-product-stock-alert'),
                    value: 'yes',
                },
                {
                    key: 'no',
                    label: __('No', 'woocommerce-product-stock-alert'),
                    value: 'no',
                },
            ],
            proSetting: true,
        },
        {
            key: 'auto_delete_subscriber_statuses',
            type: 'checkbox',
            label: __('Subscriber Statuses', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Select one or more subscriber statuses to include in the automatic cleanup process.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'subscribed',
                    value: 'subscribed',
                    label: __('Subscribed', 'woocommerce-product-stock-alert'),
                },
                {
                    key: 'unsubscribed',
                    value: 'unsubscribed',
                    label: __('Unsubscribed', 'woocommerce-product-stock-alert'),
                },
                {
                    key: 'notification_sent',
                    value: 'notification_sent',
                    label: __('Notification Sent', 'woocommerce-product-stock-alert'),
                },
                {
                    key: 'notification_failed',
                    value: 'notification_failed',
                    label: __('Notification Failed', 'woocommerce-product-stock-alert'),
                },
            ],
            proSetting: true,
            selectDeselect: true,
            dependent: {
                key: 'is_auto_delete_enable',
                set: true,
                value: 'yes',
            },
        },
        {
            key: 'auto_delete_after_days',
            type: 'number',
            size: '17rem',
            label: __('Delete Records After (Days)', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Specify how long to keep subscriber records before automatically deleting records that match the selected statuses.',
                'woocommerce-product-stock-alert'
            ),
            proSetting: true,
            dependent: {
                key: 'is_auto_delete_enable',
                set: true,
                value: 'yes',
            },
        },
        {
            key: 'auto_delete_frequency',
            type: 'choice-toggle',
            label: __('Cleanup Frequency', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Choose how often Notifima checks for subscriber records eligible for automatic deletion.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'daily',
                    label: __('Daily', 'woocommerce-product-stock-alert'),
                    value: 'daily',
                },
                {
                    key: 'weekly',
                    label: __('Weekly', 'woocommerce-product-stock-alert'),
                    value: 'weekly',
                }
            ],
            proSetting: true,
            dependent: {
                key: 'is_auto_delete_enable',
                set: true,
                value: 'yes',
            },
        },
        {
            key: 'section',
            type: 'section',
            icon: 'automation',
            title: __('Usage tracking', 'woocommerce-product-stock-alert'),
            desc: __(
                'Optionally share anonymous diagnostic data with the Notifima team to help improve the plugin. Nothing is sent unless this is enabled, and Notifima works exactly the same either way.',
                'woocommerce-product-stock-alert'
            ),
        },
        {
            key: 'is_usage_tracking_enable',
            type: 'choice-toggle',
            label: __('Enable usage tracking & updates', 'woocommerce-product-stock-alert'),
            settingDescription: __(
                'Shares your site URL, WordPress, PHP and WooCommerce versions, active theme and plugin list, and the administrator email address. Turning this off stops all tracking immediately.',
                'woocommerce-product-stock-alert'
            ),
            options: [
                {
                    key: 'yes',
                    label: __('Enabled', 'woocommerce-product-stock-alert'),
                    value: 'yes',
                },
                {
                    key: 'no',
                    label: __('Disabled', 'woocommerce-product-stock-alert'),
                    value: 'no',
                },
            ],
        },
    ],
};
