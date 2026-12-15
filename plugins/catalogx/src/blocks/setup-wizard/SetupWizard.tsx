/* global catalogxAppLocalizer */
import React, { useState } from 'react';
import { SetupWizardInput } from '@zyra/inputs';
import { __ } from '@wordpress/i18n';
import './SetupWizard.scss';

const SetupWizard: React.FC = () => {
	// Required state for ExpandablePanel
	const [value, setValue] = useState({
		product_enquiry: {
			enquiry_user_permission: 'everyone',
			is_enable_out_of_stock: 'all_products',
		},
		quotation_requests: {
			quote_user_permission: 'everyone',
		},
	});

	const methods = [
		{
			id: 'product_enquiry',
			label: __(
				'Set up product enquiries',
				'woocommerce-catalog-enquiry'
			),
			desc: __(
				'Choose how customers can submit enquiries for your products.',
				'woocommerce-catalog-enquiry'
			),
			formFields: [
				{
					key: 'enquiry_user_permission',
					type: 'choice-toggle',

					label: __(
						'Restrict product enquiries for logged-in users only',
						'woocommerce-catalog-enquiry'
					),

					desc: __(
						'Only authenticated customers can send enquiries.',
						'woocommerce-catalog-enquiry'
					),

					options: [
						{
							key: 'logged_in_only',
							label: __('Logged in only', 'woocommerce-catalog-enquiry'),
							value: 'logged_in_only',
						},
						{
							key: 'everyone',
							label: __('Everyone', 'woocommerce-catalog-enquiry'),
							value: 'everyone',
						},
					],
				},
				{
					key: 'is_enable_out_of_stock',
					type: 'choice-toggle',

					label: __(
						'Enquiry for out-of-stock products only',
						'woocommerce-catalog-enquiry'
					),

					desc: __(
						'Limit enquiries to products currently unavailable for purchase.',
						'woocommerce-catalog-enquiry'
					),

					options: [
						{
							key: 'all_products',
							label: __('All products', 'woocommerce-catalog-enquiry'),
							value: 'all_products',
						},
						{
							key: 'is_enable_out_of_stock',
							label: __('Out-of-stock products only', 'woocommerce-catalog-enquiry'),
							value: 'is_enable_out_of_stock',
						},
					],
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Next', 'woocommerce-catalog-enquiry'),
							action: 'next',
						},
					],
				},
			],
		},
		{
			id: 'quotation_requests',
			label: __('Set up quotation requests', 'woocommerce-catalog-enquiry'),
			desc: __('Allow customers to request quotations and define how long quotes remain valid.', 'woocommerce-catalog-enquiry'),
			formFields: [
				{
					key: 'quote_user_permission',
					type: 'choice-toggle',

					label: __(
						'Who can request quotations',
						'woocommerce-catalog-enquiry'
					),

					desc: __(
						'Control whether quotation requests are available to all visitors or only logged-in users.',
						'woocommerce-catalog-enquiry'
					),

					options: [
						{
							key: 'logged_in_only',
							label: __('Logged in only', 'woocommerce-catalog-enquiry'),
							value: 'logged_in_only',
						},
						{
							key: 'everyone',
							label: __('Everyone', 'woocommerce-catalog-enquiry'),
							value: 'everyone',
						},
					],
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'woocommerce-catalog-enquiry'),
							color: 'purple-bg',
							action: 'back',
						},
						{
							label: __('Next', 'woocommerce-catalog-enquiry'),
							action: 'next',
						},
					],
				},
			],
		},
		{
			id: 'enquiry_form_tabs',
			label: __('Build your enquiry form', 'woocommerce-catalog-enquiry'),
			desc: __('Customize the information customers provide when submitting enquiries and quote requests.', 'woocommerce-catalog-enquiry'),
			formFields: [
				{
					key: 'free_enquiry_form',
					type: 'button',
					name: __('Setup', 'woocommerce-catalog-enquiry'),
					label: __('Setup', 'woocommerce-catalog-enquiry'),
					onClick: () => {
						window.open(
							`${catalogxAppLocalizer.admin_url}admin.php?page=catalogx#&tab=settings&subtab=enquiry-form-customization`,
							'_blank'
						);
					},
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'woocommerce-catalog-enquiry'),
							color: 'purple-bg',
							action: 'back',
						},
						{
							label: __('Finish', 'woocommerce-catalog-enquiry'),
							action: 'next',
							color: 'green',
							redirect: `${catalogxAppLocalizer.admin_url}admin.php?page=catalogx#&tab=modules`,
						},
					],
				},
			],
		},
	];

	const intro = (
		<div className="welcome-wrapper">
			<div className="wizard-title">
				{__('Welcome to the CatalogX family!', 'woocommerce-catalog-enquiry')}
			</div>
			<div className="des">
				{__(
					`This quick setup wizard will help you configure enquiries and quotations for your products. It shouldn't take longer than two minutes.`,
					'woocommerce-catalog-enquiry'
				)}
			</div>
		</div>
	);

	return (
		<div className="wizard-container">
			<SetupWizardInput
				brandName={__('CatalogX', 'woocommerce-catalog-enquiry')}
				apilink="settings"
				methods={methods}
				value={value}
				onChange={setValue}
				canAccess={true}
				intro={intro}
			/>
		</div>
	);
};

export default SetupWizard;
