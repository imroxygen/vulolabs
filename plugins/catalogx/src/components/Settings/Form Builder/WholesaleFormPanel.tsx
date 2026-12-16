/* global catalogxAppLocalizer */
import React from 'react';
import { __ } from '@wordpress/i18n';
import { CardComponent, FormGroupComponent, FormGroupWrapperComponent, NoticeComponent } from '@zyra/components';
import { TextInput } from '@zyra/inputs';
import { FormPreview, useVuloFormPreview } from 'zyra';
import ShowProPopup from '../../Popup/Popup';
import { vuloFormPreviewLabels } from '../../../services/vuloFormPreviewLabels';
import '../../Popup/locked-preview.scss';

/** Settings → Wholesale: default name/email fields shown when VuloForm isn't active. */
const DefaultWholesaleFields: React.FC<{
	wholesale: { plugin_url: string; can_activate: boolean };
}> = ({ wholesale }) => (
	<CardComponent
		title={__('Wholesale registration form', 'woocommerce-catalog-enquiry')}
		titleIcon="form"
		desc={__('Name and email are collected by default.', 'woocommerce-catalog-enquiry')}
	>
		<NoticeComponent
			type="info"
			displayPosition="inline-notice"
			message={__(
				'No account or login is required to apply -- a visitor submits their name and email, and an account is created for them if they don’t already have one.',
				'woocommerce-catalog-enquiry'
			)}
		/>

		<FormGroupWrapperComponent>
			<FormGroupComponent row label={__('Name', 'woocommerce-catalog-enquiry')}>
				<TextInput value="" disabled onChange={() => {}} />
			</FormGroupComponent>
			<FormGroupComponent row label={__('Email', 'woocommerce-catalog-enquiry')}>
				<TextInput value="" disabled onChange={() => {}} />
			</FormGroupComponent>
		</FormGroupWrapperComponent>

		<div className="cx-locked" style={{ minHeight: '16rem' }}>
			<div
				className="cx-locked-preview"
				style={{ maxHeight: '16rem' }}
				aria-hidden="true"
				{...({ inert: '' } as Record<string, unknown>)}
			>
				<FormGroupWrapperComponent>
					<FormGroupComponent
						row
						label={__('Business/tax details', 'woocommerce-catalog-enquiry')}
					>
						<TextInput value="" disabled onChange={() => {}} />
					</FormGroupComponent>
					<FormGroupComponent
						row
						label={__('Expected order volume', 'woocommerce-catalog-enquiry')}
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
					<h2>{__('Qualify wholesale buyers upfront', 'woocommerce-catalog-enquiry')}</h2>
					<p>
						{__(
							'Name and email are enough to apply. Install VuloForm for free to ask for business/tax details or expected order volume, and to edit this form yourself -- no code needed.',
							'woocommerce-catalog-enquiry'
						)}
					</p>
					<div className="cx-locked-actions">
						<a className="cx-locked-button" href={wholesale.plugin_url}>
							{wholesale.can_activate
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

/**
 * Settings → Wholesale: VuloForm-powered form preview for Pro, same upgrade card Free already
 * sees elsewhere in CatalogX (`proSetting` fields) otherwise.
 */
const WholesaleFormPanel: React.FC = () => {
	const loadErrorMessage = __('The form could not be loaded.', 'woocommerce-catalog-enquiry');
	const wholesale = catalogxAppLocalizer.vuloform_wholesale;

	// Hooks must run unconditionally -- call it with a 0 form id (a no-op fetch) when there's
	// nothing to preview yet (no license, or the field isn't localized for a free-tier site).
	const { data: embed, error } = useVuloFormPreview(
		catalogxAppLocalizer.apiUrl,
		wholesale?.form_id ?? 0,
		Boolean(wholesale?.installed),
		loadErrorMessage
	);

	if (!catalogxAppLocalizer.is_data_populated || !wholesale) {
		return (
			<ShowProPopup
				feature={{
					title: __('Wholesale form builder', 'woocommerce-catalog-enquiry'),
					description: __(
						'Build and customize the wholesale registration form with VuloForm.',
						'woocommerce-catalog-enquiry'
					),
					icon: 'wholesale',
				}}
			/>
		);
	}

	if (!wholesale.installed) {
		return <DefaultWholesaleFields wholesale={wholesale} />;
	}

	return (
		<FormPreview
			adminUrl={catalogxAppLocalizer.url}
			installed={wholesale.installed}
			pluginUrl={wholesale.plugin_url}
			canActivate={wholesale.can_activate}
			formId={wholesale.form_id}
			embed={embed}
			error={error}
			{...vuloFormPreviewLabels()}
		/>
	);
};

export default WholesaleFormPanel;
