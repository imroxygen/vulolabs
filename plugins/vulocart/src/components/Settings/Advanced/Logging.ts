import { __ } from '@wordpress/i18n';

/**
 * Settings → Advanced → Logs: log viewer plus the Basic/Advanced recording level (`toggle: true`, stored under the
 * field's key as `enable_debug_logging` — same checkbox-array flag `Utill::log()` already reads).
 */
export default {
	id: 'debug-log',
	priority: 1,
	headerTitle: __( 'Logs', 'vulocart' ),
	headerDescription: __( 'Recent errors recorded by VuloCart.', 'vulocart' ),
	groupBySections: true,
	hideSettingHeader: true,
	headerIcon: 'tools',
	submitUrl: 'settings',
	modal: [
		{
			key: 'enable_debug_logging',
			type: 'log',
			classes: 'log-section full-width row',
			toggle: true,
			modeTitle: __( 'What to record', 'vulocart' ),
			modeDesc: __(
				'Basic records usual messages and errors. Advanced also records detailed debug output for every module.',
				'vulocart'
			),
			modeWarning: __(
				'Advanced recording is on, so the log grows quickly. Switch back to Basic when you are done troubleshooting.',
				'vulocart'
			),
			modeLabels: {
				on: __( 'Advanced', 'vulocart' ),
				off: __( 'Basic', 'vulocart' ),
			},
			pluginLabel: __( 'VuloCart', 'vulocart' ),
			apiLink: 'logs',
			fileName: 'vulocart-debug.log',
		},
	],
};
