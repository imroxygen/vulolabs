import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import PendingReportAbuse from './PendingAbuseReports';
import { getApiLink } from '@zyra/core';

addFilter(
	'multivendorx_compliance_api_configs',
	'multivendorx/report-abuse-api',
	(configs, { multivendorxAppLocalizer }) => {
		configs.push({
			id: 'report-abuse',
			module: 'marketplace-compliance',
			url: getApiLink(multivendorxAppLocalizer, 'compliance/report-abuse'),
			params: { page: 1, row: 1 },
			header: 'x-wp-total',
		});

		return configs;
	}
);

addFilter(
	'multivendorx_compliance_tab',
	'multivendorx/report-abuse-tab',
	(settingContent) => {
		settingContent.push({
			type: 'file',
			module: 'marketplace-compliance',
			content: {
				id: 'report-abuse',
				headerTitle: __('Flagged', 'dc-woocommerce-multi-vendor'),
				headerDescription: __(
					'Product reported for assessment',
					'dc-woocommerce-multi-vendor'
				),
				settingTitle: __(
					'Flagged products awaiting action',
					'dc-woocommerce-multi-vendor'
				),
				settingSubTitle: __(
					'Review reports and maintain quality.',
					'dc-woocommerce-multi-vendor'
				),
				headerIcon: 'storefront indigo',
			},
		});

		return settingContent;
	}
);

addFilter(
	'multivendorx_compliance_tab_content',
	'multivendorx/report-abuse-tab-content',
	(defaultForm, { tabId }) => {
		if (tabId === 'report-abuse') {
			return <PendingReportAbuse />;
		}

		return defaultForm;
	}
);
