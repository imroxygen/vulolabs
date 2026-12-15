import { __, sprintf } from '@wordpress/i18n';

/**
 * Every `FormPreview` label/copy prop, shared by every VuloForm-powered settings panel in this
 * folder (`EnquiryFormPanel`, `WholesaleFormPanel`) -- they're otherwise identical.
 */
export function vuloFormPreviewLabels() {
	return {
		companionTitle: __('Enable VuloForm', 'woocommerce-catalog-enquiry'),
		companionDesc: __(
			'This form is built with VuloForm. Activate the plugin to show it and edit it here.',
			'woocommerce-catalog-enquiry'
		),
		activateLabel: __('Activate VuloForm', 'woocommerce-catalog-enquiry'),
		installLabel: __('Install VuloForm for free', 'woocommerce-catalog-enquiry'),
		editLabel: __('Edit form', 'woocommerce-catalog-enquiry'),
		noticeText: sprintf(
			/* translators: %s: VuloForm link. */
			__(
				'This form is editable in %s. Use Edit form to change its fields and settings. Changes show here after you save the form and reload this page.',
				'woocommerce-catalog-enquiry'
			),
			'<a href="https://wordpress.org/plugins/vuloform/" target="_blank" rel="noopener noreferrer"><strong>VuloForm</strong></a>'
		),
	};
}
