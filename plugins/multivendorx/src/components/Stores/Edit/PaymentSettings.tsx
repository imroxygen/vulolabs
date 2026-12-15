/* global multivendorxAppLocalizer */
import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import {
	ContainerComponent,
	ColumnComponent,
	CardComponent,
	FormGroupWrapperComponent,
	FormGroupComponent,
	NoticeComponent,
	NoticeManager,
} from '@zyra/components';
import { TextInput, ExpandablePanelInput } from '@zyra/inputs';
import { __, sprintf } from '@wordpress/i18n';
import type { SetupProgress } from './StoreTabLayout';

interface PaymentField {
	key: string;
	html?: string | TrustedHTML;
	name?: string;
	type?: string;
	label: string;
	placeholder?: string;
	options?: Array<{ key: string; label: string; value: string }>; // Added for clarity
}

interface PaymentProvider {
	id: string;
	label: string;
	fields?: PaymentField[];
	formFields?: PaymentField[];
}

interface StorePaymentConfig {
	[key: string]: PaymentProvider;
}
interface StoreData {
	payment_methods?: Record<string, Record<string, unknown>>;
	commission_fixed?: string | number;
	commission_percentage?: string | number;
	[key: string]: unknown;
}

interface PaymentSettingsProps {
	id: string | null;
	data: StoreData | null;
	/** Tells the page's setup checklist whether the store now has a withdrawal method. */
	onProgress?: (saved: SetupProgress) => void;
}

const toPanelFields = (provider: PaymentProvider): PaymentField[] =>
	(provider.fields || provider.formFields || []).map((field) => ({
		...field,
		key: `${field.key}`,
	}));

const PaymentSettings: React.FC<PaymentSettingsProps> = ({
	id,
	data,
	onProgress,
}) => {
	const [formData, setFormData] = useState<StoreData>({});

	const storePayment: StorePaymentConfig =
		(multivendorxAppLocalizer.store_payment_settings as StorePaymentConfig) || {};

	const filteredStorePayment = Object.fromEntries(
		Object.entries(storePayment).filter(([_, value]) => value !== null)
	);

	const paymentAddNewOptions = Object.values(filteredStorePayment).map(
		(provider) => ({
			value: provider.id,
			label: provider.label,
			template: {
				label: provider.label,
				formFields: toPanelFields(provider),
			},
		})
	);

	useEffect(() => {
		if (!id) {
			return;
		}

		if (data) {
			setFormData(data);
		}
	}, [id, data]);

	const handleChange = (name: string, value: unknown) => {
		setFormData((prev) => {
			const updated = {
				...(prev || {}),
				[name]: value ?? '',
			};
			autoSave(updated);
			return updated;
		});
	};

	const autoSave = (updatedData: { [key: string]: unknown }) => {
		axios({
			method: 'POST',
			url: getApiLink(multivendorxAppLocalizer, `stores/${id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: updatedData,
		})
			.then((res) => {
				if (res.data.success) {
					onProgress?.({
						payout:
							Object.keys(updatedData.payment_methods || {})
								.length > 0,
					});
					NoticeManager.add({
						title: __('Success', 'dc-woocommerce-multi-vendor'),
						message: __(
							'Store saved successfully!',
							'dc-woocommerce-multi-vendor'
						),
						type: 'success',
						position: 'float',
					});
				}
			})
			.catch(() => {
				NoticeManager.add({
					title: __('Error', 'dc-woocommerce-multi-vendor'),
					message: __(
						'Failed to save store settings. Please try again.',
						'dc-woocommerce-multi-vendor'
					),
					type: 'error',
					position: 'float',
				});
			});
	};
	return (
		<>
			<ContainerComponent>
				<ColumnComponent grid={8}>
					<CardComponent
						title={__('Withdrawal methods', 'dc-woocommerce-multi-vendor')}
						titleIcon="withdraw"
						desc={__(
							'Where this store’s earnings are paid out. The primary method is used first.',
							'dc-woocommerce-multi-vendor'
						)}
					>
						{paymentAddNewOptions.length > 0 &&
							0 ===
								Object.keys(formData.payment_methods || {})
									.length && (
								<p className="mvx-store-empty">
									{__(
										'No withdrawal methods yet. Add one so the store can be paid.',
										'dc-woocommerce-multi-vendor'
									)}
								</p>
							)}
						{paymentAddNewOptions.length === 0 && (
							<NoticeComponent
								type="info"
								displayPosition="inline-notice"
								message={sprintf(
									/* translators: %s: link to payment integration settings */
									__(
										'You haven’t enabled any payment methods yet. Configure payout options <a href="%s">from here</a> to allow stores to receive their earnings.',
										'dc-woocommerce-multi-vendor'
									),
									'?page=multivendorx#&tab=settings&subtab=withdrawal-methods'
								)}
							/>
						)}
						<ExpandablePanelInput
							name="payment_methods"
							methods={[]}
							value={formData.payment_methods || {}}
							onChange={(
								value: Record<string, Record<string, unknown>>
							) => handleChange('payment_methods', value)}
							canAccess={true}
							addNewBtn
							addNewOptions={paymentAddNewOptions}
							addNewTemplate={{
								showPrimaryCheckbox: true,
								editableFields: {
									title: false,
									description: false,
								},
							}}
						/>
					</CardComponent>
				</ColumnComponent>
				{/* Commission Amount */}
				<ColumnComponent grid={4}>
					<CardComponent
						title={__('Store-specific commission', 'dc-woocommerce-multi-vendor')}
						titleIcon="commission"
						desc={__(
							'A rate for this store only, in place of the marketplace’s.',
							'dc-woocommerce-multi-vendor'
						)}
					>
						{/* One setting, one row: what the marketplace keeps from each sale, as a fixed amount plus a percentage. */}
						<FormGroupWrapperComponent>
							<FormGroupComponent
								label={__('Commission', 'dc-woocommerce-multi-vendor')}
								htmlFor="commission_fixed"
								desc={
									<>
										{__(
											'What the marketplace keeps from each sale. Empty: the ',
											'dc-woocommerce-multi-vendor'
										)}
										<a
											href={`${multivendorxAppLocalizer.admin_dashboard_url}#&tab=settings&subtab=store-commissions`}
										>
											{__(
												'global commission',
												'dc-woocommerce-multi-vendor'
											)}
										</a>
										{__(' applies.', 'dc-woocommerce-multi-vendor')}
									</>
								}
							>
								<div className="mvx-commission-input">
									<TextInput
										preText={multivendorxAppLocalizer.currency_symbol}
										name="commission_fixed"
										value={formData.commission_fixed}
										onChange={(value) =>
											handleChange(
												'commission_fixed',
												value
											)
										}
									/>
									<span aria-hidden="true">+</span>
									<TextInput
										postText="%"
										name="commission_percentage"
										value={formData.commission_percentage}
										onChange={(value) =>
											handleChange(
												'commission_percentage',
												value
											)
										}
									/>
								</div>
							</FormGroupComponent>
						</FormGroupWrapperComponent>
					</CardComponent>
				</ColumnComponent>
			</ContainerComponent>
		</>
	);
};

export default PaymentSettings;