/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';

import { ButtonInput, ExpandablePanelInput } from '@zyra/inputs';
import {
	AnalyticsComponent,
	CardComponent,
	ColumnComponent,
	ContainerComponent,
	ListComponent,
	NoticeComponent,
	NavigatorComponent,
} from '@zyra/components';

const Compliance = (React.FC = () => {
	const SimpleLink = ({ to, children, onClick, className }) => (
		<a href={to} onClick={onClick} className={className}>
			{children}
		</a>
	);

	const getCurrentTabFromUrl = () => {
		const hash = window.location.hash.replace(/^#/, '');
		const hashParams = new URLSearchParams(hash);
		return hashParams.get('subtab') || 'product-compliance';
	};

	const [currentTab, setCurrentTab] = useState(getCurrentTabFromUrl());

	useEffect(() => {
		const handleHashChange = () => setCurrentTab(getCurrentTabFromUrl());
		window.addEventListener('hashchange', handleHashChange);
		return () => window.removeEventListener('hashchange', handleHashChange);
	}, []);

	// Build hash URL for a given tab
	const prepareUrl = (tabId: string) => `#subtab=${tabId}`;

	const settingContent = [
		{
			type: 'file',
			content: {
				id: 'product-compliance',
				headerTitle: __('Product Compliance', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'tools',
			},
		},
		{
			type: 'file',
			content: {
				id: 'tax-compliance',
				headerTitle: __('Tax Compliance ', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'tools',
			},
		},
		{
			type: 'file',
			content: {
				id: 'my-products',
				headerTitle: __('My Products ', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'announcement',
			},
		},
		{
			type: 'file',
			content: {
				id: 'store-verification',
				headerTitle: __('Store Verification', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'announcement',
			},
		},
		{
			type: 'file',
			content: {
				id: 'legal-compliance',
				headerTitle: __('Legal Compliance', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'announcement',
			},
		},
	];
	const overviewData = [
		{
			id: 'total_order_amount',
			label: __('Total Products', 'dc-woocommerce-multi-vendor'),
			count: 24,
			icon: 'order',
		},
		{
			id: 'facilitator_fee',
			label: __('Issues Found', 'dc-woocommerce-multi-vendor'),
			count: 5,
			icon: 'facilitator',
			module: 'facilitator',
		},
		{
			id: 'gateway_fee',
			label: __('Compliant', 'dc-woocommerce-multi-vendor'),
			count: 20,
			icon: 'credit-card',
			condition: false,
		},
	];

	// expendable
	const [value] = useState({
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

	const inputField = {
		key: 'setup_wizard',
		proSetting: false,
		apiLink: 'settings',
		modal: [],
	};

	const methods = [
		{
			id: 'marketplace_setup',
			label: __(
				'Choose what kind of marketplace you are building',
				'dc-woocommerce-multi-vendor'
			),
			icon: 'storefront',
			desc: __(
				'This helps us tailor features for your business.',
				'dc-woocommerce-multi-vendor'
			),
			disableBtn: true,
			formFields: [
				{
					key: 'marketplace_model',
					type: 'multi-select',
					label: __(
						'What kind of marketplace you are building',
						'dc-woocommerce-multi-vendor'
					),
					options: [
						{
							key: 'general',
							label: __('General marketplace', 'dc-woocommerce-multi-vendor'),
							value: 'general',
						},
						{
							key: 'product',
							label: __('Product marketplace', 'dc-woocommerce-multi-vendor'),
							value: 'product',
						},
						{
							key: 'rental',
							label: __('Rental marketplace', 'dc-woocommerce-multi-vendor'),
							value: 'rental',
						},
						{
							key: 'auction',
							label: __('Auction marketplace', 'dc-woocommerce-multi-vendor'),
							value: 'auction',
						},
						{
							key: 'subscription',
							label: __(
								'Subscription marketplace',
								'dc-woocommerce-multi-vendor'
							),
							value: 'subscription',
						},
						{
							key: 'service',
							label: __('Service marketplace', 'dc-woocommerce-multi-vendor'),
							value: 'service',
						},
						{
							key: 'mixed',
							label: __('Mixed marketplace', 'dc-woocommerce-multi-vendor'),
							value: 'mixed',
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
			formFields: [
				{
					key: 'approve_store',
					type: 'choice-toggle',

					label: __('Store registration approval', 'dc-woocommerce-multi-vendor'),

					options: [
						{
							key: 'manually',
							label: __('Manual', 'dc-woocommerce-multi-vendor'),
							value: 'manually',
						},
						{
							key: 'automatically',
							label: __('Automatic', 'dc-woocommerce-multi-vendor'),
							value: 'automatically',
						},
					],
				},
			],
		},
		{
			id: 'commission_setup',
			label: __(
				'How marketplace commission is calculated',
				'dc-woocommerce-multi-vendor'
			),
			icon: 'storefront',
			desc: __(
				'Decide how your marketplace earns money.',
				'dc-woocommerce-multi-vendor'
			),
			formFields: [
				{
					key: 'commission_type',
					type: 'choice-toggle',
					label: __('How commission is calculated', 'dc-woocommerce-multi-vendor'),
					settingDescription: __(
						'Choose how marketplace commission is applied.',
						'dc-woocommerce-multi-vendor'
					),
					desc: `<ul>
                                <li>${__('Store order based - Calculated on the full order amount of each store.', 'dc-woocommerce-multi-vendor')}</li>
                                <li>${__('Per item based - Applied to each product in the order.', 'dc-woocommerce-multi-vendor')}</li>
                                </ul>`,
					options: [
						{
							key: 'store_order',
							label: __('Store order based', 'dc-woocommerce-multi-vendor'),
							value: 'store_order',
						},
						{
							key: 'per_item',
							label: __('Per item based', 'dc-woocommerce-multi-vendor'),
							value: 'per_item',
						},
					],
				},
			],
		},
		{
			id: 'more_settings',
			label: __('Want to configure more settings?', 'dc-woocommerce-multi-vendor'),
			icon: 'storefront',
			desc: __(
				"You're all set with the basics! Use the quick links below to fine-tune your marketplace now — or come back later anytime.",
				'dc-woocommerce-multi-vendor'
			),
			formFields: [
				{
					key: 'commission_settings',
					type: 'button',
					name: __('Setup', 'dc-woocommerce-multi-vendor'),
					desc: __(
						'Adjust commission rules and payout behavior.',
						'dc-woocommerce-multi-vendor'
					),
					onClick: () => {
						window.open(
							`${multivendorxAppLocalizer.admin_url}admin.php?page=multivendorx#&tab=settings&subtab=commissions`,
							'_blank'
						);
					},
				},
			],
		},
	];
	const getForm = (tabId: string) => {
		switch (tabId) {
			case 'product-compliance':
				return (
					<ContainerComponent>
						<NoticeComponent
							type="info"
							displayPosition="inline-notice"
							message={__(
								'All product listings must follow platform guidelines. Branded or regulated products require authenticity certificates. Upload the required documents to keep your listings active.',
								'dc-woocommerce-multi-vendor'
							)}
						/>
						<ColumnComponent row>
							<CardComponent
								title={__(
									'Product Images & Descriptions',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="product"
								// desc={__('Each product listing must have at least one clear image and an accurate description matching the actual item being sold.', 'dc-woocommerce-multi-vendor')}
								action={
									<>
										<span className="admin-badge red">
											Incomplete
										</span>
									</>
								}
							>
								<NoticeComponent
									type="warning"
									displayPosition="inline-notice"
									message={__(
										'3 of your products are missing descriptions or have low-quality images. Fix them to avoid listing suspension.',
										'dc-woocommerce-multi-vendor'
									)}
								/>
							</CardComponent>
							<CardComponent
								title={__(
									'Product Authenticity Certificates',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="product"
								desc="Upload certificates to verify product authenticity and build customer trust."
							>
								<ListComponent
									className="mini-card"
									// background
									border
									items={[
										{
											title: __(
												'Nike Air Max — Authenticity Certificate',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'Brand: Nike · Added Mar 12, 2026',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge green">
														{__(
															'Verified',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
										{
											title: __(
												'Nike Air Max — Authenticity Certificate',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'Brand: Nike · Added Mar 12, 2026',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge red">
														{__(
															'Missing',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Upload',
																	'dc-woocommerce-multi-vendor'
																),
															},
														]}
													/>
												</>
											),
										},
									]}
								/>
							</CardComponent>
						</ColumnComponent>

						<ColumnComponent row>
							<CardComponent
								title={__(
									'Safety Certifications',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="section"
								desc="Upload safety certificates to demonstrate product compliance and safety standards."
								action={
									<>
										<span className="admin-badge yellow">
											{__('Not Uploaded', 'dc-woocommerce-multi-vendor')}
										</span>
									</>
								}
							>
								<ListComponent
									className="mini-card"
									// background
									border
									items={[
										{
											title: __(
												'Safety / Quality Certification',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'e.g. CE, BIS, ISO, FDA — PDF or image, max 10MB',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge blue">
														{__(
															'Optional',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
									]}
								/>
								<NoticeComponent
									type="info"
									displayPosition="inline-notice"
									message={__(
										'Recommended for electronics, cosmetics, and baby products to build buyer confidence.',
										'dc-woocommerce-multi-vendor'
									)}
								/>
							</CardComponent>

							<CardComponent
								title={__(
									'Product Abuse Reporting',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="product"
								desc="Allow customers to report products that violate marketplace policies."
							>
								<ListComponent
									className="badge-list"
									items={[
										{
											title: __(
												'Counterfeit / Fake item',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											title: __(
												'Incorrect description',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											title: __(
												'Prohibited category',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											title: __(
												'Offensive content',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											title: __(
												'Misleading images',
												'dc-woocommerce-multi-vendor'
											),
										},
									]}
								/>
								<NoticeComponent
									type="warning"
									displayPosition="inline-notice"
									message={__(
										'Multiple reports can result in product removal or account penalties. Ensure all listings comply with platform guidelines.',
										'dc-woocommerce-multi-vendor'
									)}
								/>
							</CardComponent>
						</ColumnComponent>
					</ContainerComponent>
				);
			case 'tax-compliance':
				return (
					<ContainerComponent>
						<NoticeComponent
							type="error"
							displayPosition="inline-notice"
							title={__(
								'Payouts Currently On Hold',
								'dc-woocommerce-multi-vendor'
							)}
							message={__(
								'Your bank account verification is pending. Payouts will be released within 2–3 business days once your bank details and tax documents are verified by our team.',
								'dc-woocommerce-multi-vendor'
							)}
						/>
						<ColumnComponent grid={6}>
							<CardComponent
								title={__(
									'Bank Account Details',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="profile"
								desc="Add bank details for payout processing and verification."
								action={
									<>
										<span className="admin-badge yellow">
											{__(
												'Pending Verification',
												'dc-woocommerce-multi-vendor'
											)}
										</span>
									</>
								}
							>
								<ListComponent
									className="mini-card"
									// background
									border
									items={[
										{
											title: __(
												'Cancelled Cheque / Bank Statement',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'Must show your name, account number, and IFSC / routing code',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge green">
														{__(
															'Under Review',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
									]}
								/>
							</CardComponent>
							<CardComponent
								title={__(
									'Business Registration',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="form"
								desc="Upload business registration documents to verify your business identity."
							>
								<ListComponent
									className="mini-card"
									// background
									border
									items={[
										{
											title: __(
												'Business Registration Certificate',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'biz_registration_2024.pdf · Uploaded Mar 9, 2026',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge green">
														{__(
															'Under Review',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
									]}
								/>
							</CardComponent>
						</ColumnComponent>

						<ColumnComponent grid={6}>
							<CardComponent
								title={__(
									'Tax Identification Documents ',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="tax-compliance"
								desc="Upload tax documents to verify your business tax details."
								action={
									<>
										<span className="admin-badge blue">
											{__('Under Review', 'dc-woocommerce-multi-vendor')}
										</span>
									</>
								}
							>
								<ListComponent
									className="mini-card"
									// background
									border
									items={[
										{
											title: __(
												'PAN CardComponent',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'pan_arjun_kumar.pdf · Uploaded Mar 8, 2026',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge blue">
														{__(
															'Optional',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
										{
											title: __(
												'GST Registration Certificate',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'gst_cert_2024.pdf · Uploaded Mar 9',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge blue">
														{__(
															'Under Review',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
										{
											title: __(
												'VAT / TIN / EIN',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'Only if applicable in your region',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge blue">
														{__(
															'Optional',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
									]}
								/>
							</CardComponent>
							<div> </div>
						</ColumnComponent>
					</ContainerComponent>
				);
			case 'my-products':
				return (
					<>
						<AnalyticsComponent
							cols={3}
							data={overviewData.map((item, idx) => ({
								icon: item.icon,
								iconClass: `admin-color${idx + 2}`,
								number: item.count,
								text: __(item.label, 'dc-woocommerce-multi-vendor'),
							}))}
						/>
						<NoticeComponent
							type="error"
							displayPosition="inline-notice"
							message={__(
								'5 products have compliance issues. Fix them to keep listings active and avoid restrictions.',
								'dc-woocommerce-multi-vendor'
							)}
						/>
					</>
				);
			case 'store-verification':
				return (
					<ContainerComponent>
						<ColumnComponent grid={6}>
							<CardComponent
								title={__(
									'Identity Verification',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="identity-verification"
								desc="Upload identity documents to verify your identity and build trust."
							>
								<ListComponent
									className="mini-card"
									// background
									border
									items={[
										{
											title: __(
												'Business Registration Certificate',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'Confirms the store is legally registered as a business entity.',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													<span className="admin-badge green">
														{__(
															'Under Review',
															'dc-woocommerce-multi-vendor'
														)}
													</span>
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
										{
											title: __(
												'Trade License or Permit',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'Validates the store is authorised to operate and conduct business legally.',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													{/* <span className="admin-badge green">
                                                        {__('Under Review', 'dc-woocommerce-multi-vendor')}
                                                    </span> */}
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Replace',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'red',
															},
														]}
													/>
												</>
											),
										},
										{
											title: __(
												'Address Proof of Business Location',
												'dc-woocommerce-multi-vendor'
											),
											desc: __(
												'Confirms the stores physical or operational business address.',
												'dc-woocommerce-multi-vendor'
											),
											tags: (
												<>
													{/* <span className="admin-badge green">
                                                        {__('Under Review', 'dc-woocommerce-multi-vendor')}
                                                    </span> */}
													<ButtonInput
														buttons={[
															{
																icon: 'export',
																text: __(
																	'Upload',
																	'dc-woocommerce-multi-vendor'
																),
																color: 'green',
															},
														]}
													/>
												</>
											),
										},
									]}
								/>
							</CardComponent>
						</ColumnComponent>

						<ColumnComponent grid={6}>
							<CardComponent
								title={__(
									'Social Verification',
									'dc-woocommerce-multi-vendor'
								)}
								titleIcon="identity-verification"
								desc="Link your social profiles to verify your online presence and build trust."
							>
								<ExpandablePanelInput
									key={inputField.key}
									name={inputField.key}
									// proSetting={isProSetting(inputField.proSetting ?? false)}
									// proSettingChanged={() =>
									// 	proSettingChanged(inputField.proSetting ?? false)
									// }
									apilink={String(inputField.apiLink)}
									multivendorxAppLocalizer={multivendorxAppLocalizer}
									methods={methods}
									buttonEnable={inputField.buttonEnable}
									moduleEnabled={inputField.moduleEnabled}
									value={value}
									onChange={(data: any) => {
										// if (hasAccess()) {
										// 	settingChanged.current = true;
										// 	updateSetting(inputField.key, data);
										// }
									}}
								/>
							</CardComponent>
						</ColumnComponent>
					</ContainerComponent>
				);
			case 'legal-compliance':
				return <div>store-verification</div>;
			default:
				return <div></div>;
		}
	};
	return (
		<>
			<NavigatorComponent
				settingContent={settingContent}
				currentSetting={currentTab}
				getForm={getForm}
				prepareUrl={prepareUrl}
				menuIcon={true}
				multivendorxAppLocalizer={multivendorxAppLocalizer}
				settingName="Compliance"
				variant={'compact'}
				Link={SimpleLink}
			/>
		</>
	);
});

export default Compliance;
