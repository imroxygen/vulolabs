
import { __ } from '@wordpress/i18n';

export default {
	id: 'synchronize-company',
	priority: 40,
	headerTitle: __('Companies', 'moowoodle'),
	headerDescription: __(
		'Manage how IOMAD companies and company licences sync into WooCommerce.',
		'moowoodle'
	),
	headerIcon: 'bulk-course-sync',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'synchronize-company-section',
			type: 'section',
			icon: 'company',
			title: __('Company synchronization', 'moowoodle'),
			desc: __(
				'Choose how Moodle companies become products, then run the synchronization.',
				'moowoodle'
			),
		},
		{
			key: 'sync_company_options',
			type: 'checkbox',
			settingDescription: __(
				'Company licence information is synchronized between Moodle and WordPress.',
				'moowoodle-pro'
			),
			label: __('Company licence mapping', 'moowoodle-pro'),
			selectDeselect: true,
			options: [
				{
					key: 'sync_company_licenses',
					label: __('Company licences', 'moowoodle-pro'),
					hints: __(
						'Fetches company licence details from Moodle and synchronizes them with WordPress.',
						'moowoodle-pro'
					),
					value: 'sync_company_licenses',
					proSetting: true,
				},
			],
		},
		{
			key: 'company_sync_option',
			type: 'checkbox',
			settingDescription: __(
				'Moodle company data is mapped to WordPress products, allowing new products to be created or existing ones to be updated with company details.',
				'moowoodle'
			),
			label: __('Company & product synchronization', 'moowoodle'),
			selectDeselect: true,
			options: [
				{
					key: 'create',
					label: __('Create new products along with', 'moowoodle'),
					hints: __(
						'This will additionally create new products based on Moodle companies fetched, if they do not already exist in WordPress.',
						'moowoodle'
					),
					value: 'create',
					proSetting: true,
				},
				{
					key: 'update',
					label: __(
						'Update existing products along with',
						'moowoodle'
					),
					hints: __(
						'Update product information based on Moodle company data. <br><span class="highlighted-part">Caution: This will overwrite all existing product details with those from Moodle company details.</span>',
						'moowoodle'
					),
					value: 'update',
					proSetting: true,
				},
			],
		},
		{
			key: 'sync_company_btn',
			label: __('On-demand company synchronization', 'moowoodle'),
			settingDescription: __(
				'Fetch companies and company licences from IOMAD and synchronize them with WordPress.',
				'moowoodle'
			),
			type: 'sequential-task-executor',
			buttonText: __('Synchronize companies now!', 'moowoodle'),
			buttonIcon: 'bulk-course-sync',
			apilink: 'synchronization',
			parameter: 'company',
			interval: 2500,
			successMessage: __(
				'Companies synchronized successfully!',
				'moowoodle'
			),
			failureMessage: __(
				'Failed to synchronize companies.',
				'moowoodle'
			),
			desc: __(
				"Initiate the immediate synchronization of companies and company licences from IOMAD to WordPress.<br><span class='highlighted-part'><br>You can choose whether to create new companies or update existing company records.<br>Through the 'Company information mapping' feature, you can select which company details and users should be synchronized.</span>",
				'moowoodle'
			),
		},
	],
};
