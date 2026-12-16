import { __ } from '@wordpress/i18n';

export default {
	id: 'developer-tools',
	priority: 3,
	headerTitle: __('Developer Tools', 'dc-woocommerce-multi-vendor'),
	tabTitle: 'Dashboard Caching',
	headerDescription: __(
		'Site errors and events are logged for easy troubleshooting.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'database',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'section',
			type: 'section',
			icon: 'database',
			title: __('Cache & Database Tools', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Clear cached data and reset stored statistics.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'transients',
			type: 'button',
			name: __('Clear Transients', 'dc-woocommerce-multi-vendor'),
			label: __('Dashbaord transients', 'dc-woocommerce-multi-vendor'),
			position: 'left',
			color: 'red',
			desc: __(
				'Clear all store dashboards transient cache.',
				'dc-woocommerce-multi-vendor'
			),
			apilink: 'status',
			method: 'POST',
		},
		{
			key: 'visitor',
			type: 'button',
			position: 'left',
			name: __('Reset Database', 'dc-woocommerce-multi-vendor'),
			label: __('Reset visitors stats table', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Clear all the table data of MultivendorX visitors stats.',
				'dc-woocommerce-multi-vendor'
			),
			apilink: 'status',
			method: 'POST',
		},
		{
			key: 'separator_content_maintenance_tools',
			type: 'section',
			icon: 'tools',
			title: __('Maintenance Tools', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Recreate the MultiVendorX pages and turn on detailed logging.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'default_pages',
			type: 'button',
			position: 'left',
			name: __('Create Default MultiVendorX Page', 'dc-woocommerce-multi-vendor'),
			label: __('MultiVendorX page', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'This tool will install all the missing MultiVendorX pages. Pages already defined and set up will not be replaced.',
				'dc-woocommerce-multi-vendor'
			),
			apilink: 'status',
			method: 'GET',
		},
		{
			key: 'multivendorx_adv_log',
			type: 'checkbox',
			label: __('Developer log', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'View system logs related to MultiVendorX to help identify errors, warnings, and debugging information.',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'multivendorx_adv_log',
					value: 'multivendorx_adv_log',
				},
			],
			look: 'toggle',
		},
		{
			key: 'separator_content_version_control',
			type: 'section',
			icon: 'version-control',
			title: __('Version Control', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Go back to an earlier MultiVendorX version if an update causes trouble.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'store_registration_page',
			type: 'select',
			label: __('Rollback version', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Choose the previous MultiVendorX version you want to switch to.<br>Use this option if you are facing issues after an update and need to restore an earlier version.',
				'dc-woocommerce-multi-vendor'
			),

			size: '30rem',
			options: [
				{
					key: 'kilometers',
					label: __('5.0.0', 'dc-woocommerce-multi-vendor'),
					value: 'kilometers',
				},
			],
		},
		{
			key: 'separator_content_notification_events_handling',
			type: 'section',
			icon: 'notification',
			wrapperClass: 'danger',
			title: __('Notification Events Handling', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'How long notifications are kept, and which of their fields stores can change.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'clear_notifications',
			type: 'number',
			wrapperClass: 'red-text',
			label: __('Notification storage period', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'<ul>MultiVendorX stores system notifications for both admins and stores.<br>By default, notifications are saved for 180 days. Only notifications within this period are retained; older notifications are automatically deleted.<br>You can set a custom retention period, which will override the default.',
				'dc-woocommerce-multi-vendor'
			),
			size: 7,
			postText: __('days', 'dc-woocommerce-multi-vendor'),
		},
		{
			key: 'sync_notifications',
			type: 'choice-toggle',
			label: __('Notification events rules', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'MultiVendorX includes predefined notification events by default. Additional notification events added via custom code are not listed automatically. Select a synchronization rules below to define how notifications are synced, then click Sync.<ul>\
                        <li><strong>Restore default</strong> - Clears all existing events and inserts the full default event list.<br></li>\
                        <li><strong>Overwrite and update</strong> - Allows selective overriding of predefined events:<br> When a field is selected, its value will be replaced with the default value during sync.<br> Fields not selected will remain unchanged.<br> Any newly added events will automatically appear in the event list.<br></li>\
                    </ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'sync_only_new_entry',
					label: __('Restore Default', 'dc-woocommerce-multi-vendor'),
					value: 'sync_only_new_entry',
				},
				{
					key: 'sync_existing_entry',
					label: __('Overwrite and Update', 'dc-woocommerce-multi-vendor'),
					value: 'sync_existing_entry',
				},
			],
		},
		{
			key: 'override_existing_fields',
			type: 'checkbox',
			label: __('Fields available for override', 'dc-woocommerce-multi-vendor'),

			options: [
				{
					key: 'override_notifiers',
					label: __('Recipients', 'dc-woocommerce-multi-vendor'),
					value: 'override_notifiers',
					desc: __(
						'Sync the assigned recipients for the notification. Options: Store, Admin.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'override_custom',
					label: __('Additional Emails', 'dc-woocommerce-multi-vendor'),
					value: 'override_custom',
					desc: __(
						'any additional email addresses added to the notification.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'override_email_content',
					label: __('Email Content', 'dc-woocommerce-multi-vendor'),
					value: 'override_email_content',
					desc: __('Subject and body of the email.', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'override_sms_content',
					label: __('SMS Content', 'dc-woocommerce-multi-vendor'),
					value: 'override_sms_content',
					desc: __(
						'Text message content sent via SMS.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'override_system_content',
					label: __('System Content', 'dc-woocommerce-multi-vendor'),
					value: 'override_system_content',
					desc: __(
						'Notification message displayed in the system.',
						'dc-woocommerce-multi-vendor'
					),
				},
			],
			selectDeselect: true,
			dependent: {
				key: 'sync_notifications',
				set: true,
				value: 'sync_existing_entry',
			},
		},
		{
			key: 'sync_table',
			type: 'button',
			position: 'left',
			label: ' ',
			name: __('Sync Now', 'dc-woocommerce-multi-vendor'),
			apilink: 'notifications',
			method: 'POST',
			dependent: {
				key: 'sync_notifications',
				set: true,
			},
		},
	],
};
