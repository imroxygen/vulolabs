/* global notifimaAppLocalizer */
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { CardComponent, FormGroupComponent, FormGroupWrapperComponent } from '@zyra/components';
import { TextInput } from '@zyra/inputs';
import { FormPreview, useVuloFormPreview } from 'zyra';
import '../Popup/locked-preview.scss';

/** Settings → Subscription Form Designer: default email field shown when VuloForm isn't active. */
const DefaultSubscriptionField: React.FC = () => (
	<CardComponent
		title={__('Subscription form', 'woocommerce-product-stock-alert')}
		titleIcon="bell"
		desc={__(
			'Collects an email address to notify a visitor when this product is back in stock.',
			'woocommerce-product-stock-alert'
		)}
	>
		<FormGroupWrapperComponent>
			<FormGroupComponent row label={__('Email', 'woocommerce-product-stock-alert')}>
				<TextInput value="" disabled onChange={() => {}} />
			</FormGroupComponent>
		</FormGroupWrapperComponent>

		<div className="nf-locked" style={{ minHeight: '20rem' }}>
			<div
				className="nf-locked-preview"
				style={{ maxHeight: '20rem' }}
				aria-hidden="true"
				{...({ inert: '' } as Record<string, unknown>)}
			>
				<FormGroupWrapperComponent>
					<FormGroupComponent
						row
						label={__('Phone (for SMS alerts)', 'woocommerce-product-stock-alert')}
					>
						<TextInput value="" disabled onChange={() => {}} />
					</FormGroupComponent>
					<FormGroupComponent
						row
						label={__('Message to shopper', 'woocommerce-product-stock-alert')}
					>
						<TextInput value="" disabled onChange={() => {}} />
					</FormGroupComponent>
					<FormGroupComponent
						row
						label={__('Marketing consent', 'woocommerce-product-stock-alert')}
					>
						<TextInput value="" disabled onChange={() => {}} />
					</FormGroupComponent>
				</FormGroupWrapperComponent>
			</div>

			<div className="nf-locked-overlay">
				<div className="nf-locked-card">
					<span className="nf-locked-icon" aria-hidden="true">
						<i className="adminfont-form" />
					</span>
					<h2>{__('Catch every restock sale', 'woocommerce-product-stock-alert')}</h2>
					<p>
						{__(
							'An email gets the alert out. Install VuloForm for free to also collect a phone number for SMS, customize the wording, and edit this form yourself -- no code needed.',
							'woocommerce-product-stock-alert'
						)}
					</p>
					<div className="nf-locked-actions">
						<a
							className="nf-locked-button"
							href={notifimaAppLocalizer.vuloform.plugin_url}
						>
							{notifimaAppLocalizer.vuloform.can_activate
								? __('Activate VuloForm', 'woocommerce-product-stock-alert')
								: __('Install VuloForm for free', 'woocommerce-product-stock-alert')}
						</a>
						<a
							className="nf-locked-link"
							href="https://wordpress.org/plugins/vuloform/"
							target="_blank"
							rel="noopener noreferrer"
						>
							{__('See what it adds', 'woocommerce-product-stock-alert')}
						</a>
					</div>
				</div>
			</div>
		</div>
	</CardComponent>
);

/** Settings → Subscription Form Designer: a preview of the VuloForm subscription form. */
const VuloFormPanel: React.FC = () => {
	const loadErrorMessage = __(
		'The subscription form could not be loaded.',
		'woocommerce-product-stock-alert'
	);
	const { data: embed, error } = useVuloFormPreview(
		notifimaAppLocalizer.apiUrl,
		notifimaAppLocalizer.vuloform.form_id,
		notifimaAppLocalizer.vuloform.installed,
		loadErrorMessage
	);

	if (!notifimaAppLocalizer.vuloform.installed) {
		return <DefaultSubscriptionField />;
	}

	return (
		<FormPreview
			adminUrl={notifimaAppLocalizer.admin_url}
			installed={notifimaAppLocalizer.vuloform.installed}
			pluginUrl={notifimaAppLocalizer.vuloform.plugin_url}
			canActivate={notifimaAppLocalizer.vuloform.can_activate}
			formId={notifimaAppLocalizer.vuloform.form_id}
			embed={embed}
			error={error}
			companionTitle={__('Enable VuloForm', 'woocommerce-product-stock-alert')}
			companionDesc={__(
				'The back in stock subscription form is built with VuloForm. Activate the plugin to show the form on your products and edit it here.',
				'woocommerce-product-stock-alert'
			)}
			activateLabel={__('Activate VuloForm', 'woocommerce-product-stock-alert')}
			installLabel={__('Install VuloForm for free', 'woocommerce-product-stock-alert')}
			editLabel={__('Edit form', 'woocommerce-product-stock-alert')}
			noticeText={sprintf(
				/* translators: %s: VuloForm link. */
				__(
					'This form is editable in %s. Use Edit form to change its fields and settings. Changes show here after you save the form and reload this page.',
					'woocommerce-product-stock-alert'
				),
				'<a href="https://wordpress.org/plugins/vuloform/" target="_blank" rel="noopener noreferrer"><strong>VuloForm</strong></a>'
			)}
		/>
	);
};

export default VuloFormPanel;
