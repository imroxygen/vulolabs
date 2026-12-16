import { __ } from '@wordpress/i18n';

export default {
	id: 'tax-compliance',
	priority: 6,
	headerTitle: __('Tax Compliance', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Stores must provide valid bank account details and tax documents (PAN, GST, VAT, TIN) to receive payouts. Payment processor verification may be required. Non-compliant stores may be restricted from payouts.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'tax-compliance',
	submitUrl: 'settings',
	modal: [
		{
			key: 'bank_documents',
			type: 'checkbox',
			label: __('Bank account details', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Documents required to verify vendor bank account details.',
				'dc-woocommerce-multi-vendor'
			),
			proSetting: true,
			options: [
				{
					key: 'bank_statement',
					label: __(
						'Bank account statement (last 3–6 months)',
						'dc-woocommerce-multi-vendor'
					),
					value: 'bank_statement',
					edit: true,
				},
				{
					key: 'cancelled_cheque',
					label: __(
						'Cancelled cheque (with account holder name)',
						'dc-woocommerce-multi-vendor'
					),
					value: 'cancelled_cheque',
					edit: true,
				},
				{
					key: 'bank_passbook',
					label: __('Bank passbook copy', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'bank_passbook',
				},
				{
					key: 'bank_verification_letter',
					label: __(
						'Account verification letter from bank',
						'dc-woocommerce-multi-vendor'
					),
					value: 'bank_verification_letter',
					edit: true,
				},
				{
					key: 'void_cheque',
					label: __(
						'Void cheque / direct deposit form',
						'dc-woocommerce-multi-vendor'
					),
					edit: true,
					value: 'void_cheque',
				},
			],
			selectDeselect: true,
		},
		{
			key: 'tax_documents',
			type: 'checkbox',
			label: __('Tax identification documents', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Documents required for tax verification of the business.',
				'dc-woocommerce-multi-vendor'
			),
			proSetting: true,

			options: [
				{
					key: 'gst_certificate',
					label: __('GST registration certificate', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'gst_certificate',
				},
				{
					key: 'vat_certificate',
					label: __('VAT registration certificate', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'vat_certificate',
				},
				{
					key: 'pan_card',
					label: __('PAN card (India)', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'pan_card',
				},
				{
					key: 'ein_letter',
					label: __('EIN confirmation letter (US)', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'ein_letter',
				},
				{
					key: 'tin_document',
					label: __('TIN / SSN / ITIN document', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'tin_document',
				},
			],
			selectDeselect: true,
		},
		{
			key: 'business_documents',
			type: 'checkbox',
			label: __('Business registration', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'Documents required to verify business registration.',
				'dc-woocommerce-multi-vendor'
			),
			proSetting: true,

			options: [
				{
					key: 'incorporation_certificate',
					label: __('Certificate of incorporation', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'incorporation_certificate',
				},
				{
					key: 'business_registration',
					label: __(
						'Business registration certificate',
						'dc-woocommerce-multi-vendor'
					),
					edit: true,
					value: 'business_registration',
				},
				{
					key: 'trade_license',
					label: __('Trade license / shop license', 'dc-woocommerce-multi-vendor'),
					edit: true,
					value: 'trade_license',
				},
				{
					key: 'moa',
					label: __(
						'Memorandum of Association (MOA)',
						'dc-woocommerce-multi-vendor'
					),
					edit: true,
					value: 'moa',
				},
				{
					key: 'partnership_deed',
					label: __(
						'Partnership deed / LLP agreement',
						'dc-woocommerce-multi-vendor'
					),
					edit: true,
					value: 'partnership_deed',
				},
			],
			selectDeselect: true,
		},
	],
};
