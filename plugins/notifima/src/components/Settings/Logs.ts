import { __ } from '@wordpress/i18n';

/**
 * Settings → Logs: log viewer plus the Basic/Advanced recording level (`toggle: true`, stored under the field's key as
 * ['notifima_adv_log'] on, [] off).
 */
export default {
	id: 'logs',
	priority: 5,
	headerTitle: __('Logs', 'woocommerce-product-stock-alert'),
	headerDescription: __('Recent errors recorded by Notifima.', 'woocommerce-product-stock-alert'),
	groupBySections: true,
	hideSettingHeader: true,
	headerIcon: 'info',
	submitUrl: 'settings',
	modal: [
		{
			key: 'logs-section',
			type: 'section',
			icon: 'info',
			title: __('Logs', 'woocommerce-product-stock-alert'),
			desc: __(
				'Messages and errors Notifima has recorded. Filter them by severity or date, then copy or download them to share with support.',
				'woocommerce-product-stock-alert'
			),
		},
		{
			key: 'notifima_adv_log',
			type: 'log',
			classes: 'log-section full-width row',
			toggle: true,
			modeTitle: __('What to record', 'woocommerce-product-stock-alert'),
			modeDesc: __(
				'Basic records usual messages and errors. Advanced also records every notification send attempt (recipient, product, result).',
				'woocommerce-product-stock-alert'
			),
			modeWarning: __(
				'Advanced recording is on, so the log grows quickly. Switch back to Basic when you are done troubleshooting.',
				'woocommerce-product-stock-alert'
			),
			modeLabels: {
				on: __('Advanced', 'woocommerce-product-stock-alert'),
				off: __('Basic', 'woocommerce-product-stock-alert'),
			},
			pluginLabel: __('Notifima', 'woocommerce-product-stock-alert'),
			apiLink: 'logs',
			fileName: 'error.txt',
		},
	],
};
