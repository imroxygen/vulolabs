/* global catalogxAppLocalizer */
import React from 'react';
import { __ } from '@wordpress/i18n';
import { CardComponent, FormGroupComponent, FormGroupWrapperComponent } from '@zyra/components';
import { TextInput } from '@zyra/inputs';
import { FormPreview, useVuloFormPreview } from 'zyra';
import { vuloFormPreviewLabels } from '../../../services/vuloFormPreviewLabels';
import '../../Popup/locked-preview.scss';

const DefaultEnquiryFields: React.FC = () => (
	<CardComponent
		title={__('Enquiry form', 'woocommerce-catalog-enquiry')}
		titleIcon="form"
		desc={__(
			'Name and email are collected by default on every "Send an enquiry" form.',
			'woocommerce-catalog-enquiry'
		)}
	>
		<FormGroupWrapperComponent>
			<FormGroupComponent row label={__('Name', 'woocommerce-catalog-enquiry')}>
				<TextInput value="" disabled onChange={() => {}} />
			</FormGroupComponent>
			<FormGroupComponent row label={__('Email', 'woocommerce-catalog-enquiry')}>
				<TextInput value="" disabled onChange={() => {}} />
			</FormGroupComponent>
		</FormGroupWrapperComponent>

		<div className="cx-locked" style={{ minHeight: '20rem' }}>
			<div
				className="cx-locked-preview"
				style={{ maxHeight: '20rem' }}
				aria-hidden="true"
				{...({ inert: '' } as Record<string, unknown>)}
			>
				<FormGroupWrapperComponent>
					<FormGroupComponent row label={__('Quantity', 'woocommerce-catalog-enquiry')}>
						<TextInput value="" disabled onChange={() => {}} />
					</FormGroupComponent>
					<FormGroupComponent row label={__('Budget', 'woocommerce-catalog-enquiry')}>
						<TextInput value="" disabled onChange={() => {}} />
					</FormGroupComponent>
					<FormGroupComponent
						row
						label={__('Spec sheet upload', 'woocommerce-catalog-enquiry')}
					>
						<TextInput value="" disabled onChange={() => {}} />
					</FormGroupComponent>
				</FormGroupWrapperComponent>
			</div>

			<div className="cx-locked-overlay">
				<div className="cx-locked-card">
					<span className="cx-locked-icon" aria-hidden="true">
						<i className="adminfont-form" />
					</span>
					<h2>
						{__('Turn browsers into buyers', 'woocommerce-catalog-enquiry')}
					</h2>
					<p>
						{__(
							'A quick name and email gets the enquiry in. Install VuloForm for free to ask shoppers what they actually need -- quantity, budget, a spec sheet upload -- and customize or edit this form yourself, no code needed.',
							'woocommerce-catalog-enquiry'
						)}
					</p>
					<div className="cx-locked-actions">
						<a
							className="cx-locked-button"
							href={catalogxAppLocalizer.vuloform_enquiry.plugin_url}
						>
							{catalogxAppLocalizer.vuloform_enquiry.can_activate
								? __('Activate VuloForm', 'woocommerce-catalog-enquiry')
								: __('Install VuloForm for free', 'woocommerce-catalog-enquiry')}
						</a>
						<a
							className="cx-locked-link"
							href="https://wordpress.org/plugins/vuloform/"
							target="_blank"
							rel="noopener noreferrer"
						>
							{__('See what it adds', 'woocommerce-catalog-enquiry')}
						</a>
					</div>
				</div>
			</div>
		</div>
	</CardComponent>
);

const EnquiryFormPanel: React.FC = () => {
	const loadErrorMessage = __('The form could not be loaded.', 'woocommerce-catalog-enquiry');
	const { data: embed, error } = useVuloFormPreview(
		catalogxAppLocalizer.apiUrl,
		catalogxAppLocalizer.vuloform_enquiry.form_id,
		catalogxAppLocalizer.vuloform_enquiry.installed,
		loadErrorMessage
	);

	if (!catalogxAppLocalizer.vuloform_enquiry.installed) {
		return <DefaultEnquiryFields />;
	}

	return (
		<FormPreview
			adminUrl={catalogxAppLocalizer.url}
			installed={catalogxAppLocalizer.vuloform_enquiry.installed}
			pluginUrl={catalogxAppLocalizer.vuloform_enquiry.plugin_url}
			canActivate={catalogxAppLocalizer.vuloform_enquiry.can_activate}
			formId={catalogxAppLocalizer.vuloform_enquiry.form_id}
			embed={embed}
			error={error}
			{...vuloFormPreviewLabels()}
		/>
	);
};

export default EnquiryFormPanel;
