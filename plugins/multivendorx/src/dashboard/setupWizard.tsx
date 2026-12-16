/* global multivendorxAppLocalizer */
import React, { useState, useRef } from 'react';
import { ExpandablePanelInput } from '@zyra/inputs';
import { __ } from '@wordpress/i18n';

interface WizardData {
	marketplace_setup: {
		store_selling_mode: string;
		[key: string]: unknown;
	};
	commission_setup: {
		disbursement_order_status: string[];
		[key: string]: unknown;
	};
	store_setup: {
		approve_store: string;
		[key: string]: unknown;
	};
	[key: string]: unknown;
}

const SetupWizard: React.FC = () => {
	// Required state for ExpandablePanel
	const [value, setValue] = useState({
		marketplace_setup: {
			store_selling_mode: 'default',
		},
		commission_setup: {
			disbursement_order_status: ['completed'],
		},
		store_setup: {
			approve_store: 'manually',
		},
	});
	const settingChanged = useRef(false);

	const inputField = {
		key: 'setup_wizard',
		proSetting: false,
		apiLink: 'settings',
		moduleEnabled: true,
		dependentSetting: '',
		dependentPlugin: '',
		modal: [],
		buttonEnable: true,
	};

	const methods = [
		{
			id: 'marketplace_setup',
			label: __('Store Profile', 'dc-woocommerce-multi-vendor'),
			icon: 'storefront',
			desc: __('Set up how your store appears', 'dc-woocommerce-multi-vendor'),
			countBtn: true,
			isWizardMode: true,
			openForm: true,
			formFields: [
				{
					key: 'store_name',
					type: 'text',
					label: __('Store name', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'The name shown on your store page and product listings.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'store_description',
					type: 'textarea',
					label: __('Store description', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Describe your store to help customers understand your business.',
						'dc-woocommerce-multi-vendor'
					),
				},
				{
					key: 'store_dashboard_site_logo',
					type: 'attachment',
					label: __('Store logo', 'dc-woocommerce-multi-vendor'),
					size: 'small',
				},
				{
					key: 'store_dashboard_banner',
					type: 'attachment',
					label: __('Banner image (optional)', 'dc-woocommerce-multi-vendor'),
					size: 'small',
				},
				{
					key: 'contact_phone',
					type: 'text',
					label: __('Contact phone', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'dc-woocommerce-multi-vendor'),
							color: 'red',
							action: 'back',
						},
						{
							label: __('Next', 'dc-woocommerce-multi-vendor'),
							action: 'next',
						},
					],
				},
			],
		},
		{
			id: 'store_setup',
			label: __('Configure Your Store', 'dc-woocommerce-multi-vendor'),
			icon: 'storefront',
			desc: __('How stores sell on your marketplace.', 'dc-woocommerce-multi-vendor'),
			countBtn: true,
			isWizardMode: true,
			openForm: true,
			formFields: [
				{
					key: 'store_country',
					type: 'select',
					label: __('Country', 'dc-woocommerce-multi-vendor'),
					options: [
						{
							label: __('United States', 'dc-woocommerce-multi-vendor'),
							value: 'us',
						},
						{
							label: __('United Kingdom', 'dc-woocommerce-multi-vendor'),
							value: 'uk',
						},
						{ label: __('Canada', 'dc-woocommerce-multi-vendor'), value: 'ca' },
						{ label: __('Australia', 'dc-woocommerce-multi-vendor'), value: 'au' },
					],
				},
				{
					key: 'store_address',
					type: 'textarea',
					label: __('Address', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'store_city',
					type: 'text',
					label: __('City', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'store_postcode',
					type: 'text',
					label: __('Postcode / ZIP', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'dc-woocommerce-multi-vendor'),
							action: 'back',
						},
						{
							label: __('Next', 'dc-woocommerce-multi-vendor'),
							action: 'next',
						},
					],
				},
			],
		},
		{
			id: 'commission_setup',
			label: __('Payout Method', 'dc-woocommerce-multi-vendor'),
			icon: 'storefront',
			desc: __('Choose how you receive earnings', 'dc-woocommerce-multi-vendor'),
			countBtn: true,
			isWizardMode: true,
			openForm: true,
			formFields: [
				{
					key: 'bank_transfer',
					type: 'button',
					name: __('Setup', 'dc-woocommerce-multi-vendor'),
					label: __('Bank Transfer', 'dc-woocommerce-multi-vendor'),
					desc: __('Click to configure', 'dc-woocommerce-multi-vendor'),
					onClick: () => {
						window.open(
							`${multivendorxAppLocalizer.admin_url}admin.php?page=multivendorx#&tab=settings&subtab=commissions`
						);
					},
				},
				{
					key: 'paypal',
					type: 'button',
					name: __('Setup', 'dc-woocommerce-multi-vendor'),
					label: __('PayPal', 'dc-woocommerce-multi-vendor'),
					desc: __('Click to configure', 'dc-woocommerce-multi-vendor'),
					onClick: () => {
						window.open(
							`${multivendorxAppLocalizer.admin_url}admin.php?page=multivendorx#&tab=settings&subtab=commissions`
						);
					},
				},
				{
					key: 'stripe',
					type: 'button',
					name: __('Setup', 'dc-woocommerce-multi-vendor'),
					label: __('Stripe', 'dc-woocommerce-multi-vendor'),
					desc: __('Click to configure', 'dc-woocommerce-multi-vendor'),
					onClick: () => {
						window.open(
							`${multivendorxAppLocalizer.admin_url}admin.php?page=multivendorx#&tab=settings&subtab=commissions`
						);
					},
				},
				{
					key: 'other_methods',
					type: 'button',
					name: __('Setup', 'dc-woocommerce-multi-vendor'),
					label: __('Other Methods', 'dc-woocommerce-multi-vendor'),
					desc: __('Click to configure', 'dc-woocommerce-multi-vendor'),
					onClick: () => {
						window.open(
							`${multivendorxAppLocalizer.admin_url}admin.php?page=multivendorx#&tab=settings&subtab=commissions`
						);
					},
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'dc-woocommerce-multi-vendor'),
							action: 'back',
						},
						{
							label: __('Next', 'dc-woocommerce-multi-vendor'),
							action: 'next',
						},
					],
				},
			],
		},
		{
			id: 'migration',
			label: __('Store Policies', 'dc-woocommerce-multi-vendor'),
			icon: 'storefront',
			desc: __('Set your selling rules.', 'dc-woocommerce-multi-vendor'),
			countBtn: true,
			isWizardMode: true,
			openForm: true,
			formFields: [
				{
					key: 'refund_policy',
					type: 'textarea',
					label: __('Refund & return policy', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'shipping_terms',
					type: 'textarea',
					label: __('Shipping terms', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'store_terms',
					type: 'textarea',
					label: __('Store terms and conditions', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'dc-woocommerce-multi-vendor'),
							action: 'back',
						},
						{
							label: __('Next', 'dc-woocommerce-multi-vendor'),
							action: 'next',
						},
					],
				},
			],
		},
		{
			id: 'more_settings',
			label: __('Identity Verification', 'dc-woocommerce-multi-vendor'),
			icon: 'storefront',
			desc: __(
				"You're all set with the basics! Use the quick links below to fine-tune your marketplace now — or come back later anytime.",
				'dc-woocommerce-multi-vendor'
			),
			countBtn: true,
			isWizardMode: true,
			openForm: true,
			formFields: [
				{
					key: 'government_id',
					type: 'file',
					label: __('Government-issued ID', 'dc-woocommerce-multi-vendor'),
					size: 'small',
				},
				{
					key: 'address_proof',
					type: 'file',
					label: __('Business address proof', 'dc-woocommerce-multi-vendor'),
					size: 'small',
				},
				{
					key: 'tax_document',
					type: 'file',
					label: __('Registration or tax documents', 'dc-woocommerce-multi-vendor'),
					size: 'small',
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'dc-woocommerce-multi-vendor'),
							action: 'back',
						},
						{
							label: __('Next', 'dc-woocommerce-multi-vendor'),
							action: 'next',
						},
					],
				},
			],
		},
		{
			id: 'more_settings',
			label: __('First Product', 'dc-woocommerce-multi-vendor'),
			icon: 'storefront',
			desc: __('Add at least one item', 'dc-woocommerce-multi-vendor'),
			countBtn: true,
			isWizardMode: true,
			openForm: true,
			formFields: [
				{
					key: 'product_title',
					type: 'text',
					label: __('Product title', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'product_description',
					type: 'textarea',
					label: __('Product description', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'product_price',
					type: 'number',
					label: __('Price', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'product_inventory',
					type: 'number',
					label: __('Inventory', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'product_images',
					type: 'file',
					label: __('Product images', 'dc-woocommerce-multi-vendor'),
					size: 'small',
				},
				{
					key: 'wizardButtons',
					type: 'button',
					position: 'right',
					options: [
						{
							label: __('Back', 'dc-woocommerce-multi-vendor'),
							action: 'back',
							color: 'red',
						},
						{
							label: __('Finish', 'dc-woocommerce-multi-vendor'),
							action: 'next',
							redirect: `${multivendorxAppLocalizer.dashboard_slug}/dashboard/`,
						},
					],
				},
			],
		},
	];

	const updateSetting = (key: string, data: WizardData) => {
		setValue(data);
	};

	return (
		<div className="wizard-container">
			<div className="welcome-wrapper">
				<h4 className="wizard-title">
					{__('Welcome to the MultivendorX family!', 'dc-woocommerce-multi-vendor')}
				</h4>
				<div className="des">
					{__(
						'Thank you for choosing MultiVendorX! This quick setup wizard will help you configure the basic settings and have your marketplace ready in no time. It’s completely optional and shouldn’t take longer than five minutes.',
						'dc-woocommerce-multi-vendor'
					)}
				</div>
			</div>
			<ExpandablePanelInput
				key={inputField.key}
				name={inputField.key}
				apilink={String(inputField.apiLink)}
				multivendorxAppLocalizer={multivendorxAppLocalizer}
				methods={methods}
				value={value}
				onChange={(data) => {
					settingChanged.current = true;
					updateSetting(inputField.key, data);
				}}
				isWizardMode={true}
				canAccess={true}
			/>

			{/* <div className="welcome-wrapper">
				<div className="wizard-title">! Well Done</div>
				<div className="des">Thank you for choosing MultiVendorX!</div>
			</div> */}
		</div>
	);
};

export default SetupWizard;
