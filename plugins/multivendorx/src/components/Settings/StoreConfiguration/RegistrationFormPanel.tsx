/* global multivendorxAppLocalizer */
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import {
	CardComponent,
	FormGroupComponent,
	FormGroupWrapperComponent,
	NoticeComponent,
} from '@zyra/components';
import { TextInput } from '@zyra/inputs';
import { FormPreview, useVuloFormPreview } from 'zyra';
import '../../Popup/locked-preview.scss';

/** Settings → Registration: default store name/email fields shown when VuloForm isn't active. */
const DefaultRegistrationFields: React.FC = () => (
	<>
		<CardComponent
			title={__('Registration form', 'dc-woocommerce-multi-vendor')}
			titleIcon="form"
			desc={__(
				'Store name and store email are collected by default.',
				'dc-woocommerce-multi-vendor'
			)}
		>
			<NoticeComponent
				type="info"
				displayPosition="inline-notice"
				message={__(
					'MultiVendorX requires WooCommerce login/registration before a visitor can apply for a store -- applicants log in or create an account first. This step is always shown before the form on the frontend registration page.',
					'dc-woocommerce-multi-vendor'
				)}
			/>

			<FormGroupWrapperComponent>
				<FormGroupComponent
					row
					label={__('Store name', 'dc-woocommerce-multi-vendor')}
				>
					<TextInput value="" disabled onChange={() => {}} />
				</FormGroupComponent>
				<FormGroupComponent
					row
					label={__('Store email', 'dc-woocommerce-multi-vendor')}
				>
					<TextInput value="" disabled onChange={() => {}} />
				</FormGroupComponent>
			</FormGroupWrapperComponent>

			<div className="mvx-locked" style={{ minHeight: '24rem' }}>
				<div
					className="mvx-locked-preview"
					style={{ maxHeight: '24rem' }}
					aria-hidden="true"
					{...({ inert: '' } as Record<string, unknown>)}
				>
					<FormGroupWrapperComponent>
						<FormGroupComponent
							row
							label={__('Store description', 'dc-woocommerce-multi-vendor')}
						>
							<TextInput value="" disabled onChange={() => {}} />
						</FormGroupComponent>
						<FormGroupComponent
							row
							label={__('Phone', 'dc-woocommerce-multi-vendor')}
						>
							<TextInput value="" disabled onChange={() => {}} />
						</FormGroupComponent>
						<FormGroupComponent
							row
							label={__('PayPal email', 'dc-woocommerce-multi-vendor')}
						>
							<TextInput value="" disabled onChange={() => {}} />
						</FormGroupComponent>
						<FormGroupComponent
							row
							label={__('Address', 'dc-woocommerce-multi-vendor')}
						>
							<TextInput value="" disabled onChange={() => {}} />
						</FormGroupComponent>
					</FormGroupWrapperComponent>
				</div>

				<div className="mvx-locked-overlay">
					<div className="mvx-locked-card">
						<span className="mvx-locked-icon" aria-hidden="true">
							<i className="adminfont-form" />
						</span>
						<h2>
							{__(
								'Set the bar for new stores',
								'dc-woocommerce-multi-vendor'
							)}
						</h2>
						<p>
							{__(
								'Store name and email are enough to get in the door. Install VuloForm to ask for tax IDs, store policies or ID verification upfront, so every new store is ready to sell from day one.',
								'dc-woocommerce-multi-vendor'
							)}
						</p>
						<div className="mvx-locked-actions">
							<a
								className="mvx-locked-button"
								href={multivendorxAppLocalizer.vuloform.plugin_url}
							>
								{multivendorxAppLocalizer.vuloform.can_activate
									? __(
											'Activate VuloForm',
											'dc-woocommerce-multi-vendor'
										)
									: __('Install VuloForm for free', 'dc-woocommerce-multi-vendor')}
							</a>
							<a
								className="mvx-locked-link"
								href="https://wordpress.org/plugins/vuloform/"
								target="_blank"
								rel="noopener noreferrer"
							>
								{__('See what it adds', 'dc-woocommerce-multi-vendor')}
							</a>
						</div>
					</div>
				</div>
			</div>
		</CardComponent>
	</>
);

/** Settings → Registration: a preview of the VuloForm store registration form. */
const RegistrationFormPanel: React.FC = () => {
	const loadErrorMessage = __(
		'The form could not be loaded.',
		'dc-woocommerce-multi-vendor'
	);
	const { data: embed, error } = useVuloFormPreview(
		multivendorxAppLocalizer.apiUrl,
		multivendorxAppLocalizer.vuloform.form_id,
		multivendorxAppLocalizer.vuloform.installed,
		loadErrorMessage
	);

	if ( ! multivendorxAppLocalizer.vuloform.installed ) {
		return <DefaultRegistrationFields />;
	}

	return (
		<FormPreview
			adminUrl={multivendorxAppLocalizer.admin_url}
			installed={multivendorxAppLocalizer.vuloform.installed}
			pluginUrl={multivendorxAppLocalizer.vuloform.plugin_url}
			canActivate={multivendorxAppLocalizer.vuloform.can_activate}
			formId={multivendorxAppLocalizer.vuloform.form_id}
			embed={embed}
			error={error}
			companionTitle={__('Enable VuloForm', 'dc-woocommerce-multi-vendor')}
			companionDesc={__(
				'This form is built with VuloForm. Activate the plugin to show it and edit it here.',
				'dc-woocommerce-multi-vendor'
			)}
			activateLabel={__('Activate VuloForm', 'dc-woocommerce-multi-vendor')}
			installLabel={__('Install VuloForm for free', 'dc-woocommerce-multi-vendor')}
			editLabel={__('Edit form', 'dc-woocommerce-multi-vendor')}
			noticeText={sprintf(
				/* translators: %s: VuloForm link. */
				__(
					'This form is editable in %s. Use Edit form to change its fields and settings. Changes show here after you save the form and reload this page.',
					'dc-woocommerce-multi-vendor'
				),
				'<a href="https://wordpress.org/plugins/vuloform/" target="_blank" rel="noopener noreferrer"><strong>VuloForm</strong></a>'
			)}
		/>
	);
};

export default RegistrationFormPanel;
