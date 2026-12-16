/* global multivendorxAppLocalizer */
import DistanceByZoneShipping from '@/dashboard/settings/DistanceByZoneShipping';
import ShippingRatesByCountry from '@/dashboard/settings/ShippingRatesByCountry';
import { __ } from '@wordpress/i18n';
import axios from 'axios';
import React, { useEffect, useState } from 'react';
import { getApiLink } from '@zyra/core';
import {
	CardComponent,
	ColumnComponent,
	ContainerComponent,
	FormGroupComponent,
	FormGroupWrapperComponent,
	ModuleGuardComponent,
	NoticeManager,
	SectionComponent,
} from '@zyra/components';
import { TextInput, DynamicRowInput, ToggleInput } from '@zyra/inputs';

interface ShippingRate {
	[key: string]: string | number;
}

interface StoreShippingData {
	shipping_options?: string;
	distance_rules?: ShippingRate[] | string;
	multivendorx_shipping_rates?: ShippingRate[] | string;
	[key: string]: string | number | boolean | ShippingRate[] | undefined;
}

interface ShippingSettingsProps {
	id: string | null;
	data: StoreShippingData | null;
}
const ShippingSettings: React.FC<ShippingSettingsProps> = ({ id, data }) => {
	const [formData, setFormData] = useState({});

	useEffect(() => {
		if (!id) {
			return;
		}

		axios
			.get(getApiLink(multivendorxAppLocalizer, `stores/${id}`), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			})
			.then((res) => {
				const data = res.data || {};

				// Step 2a: parse distance_rules
				if (typeof data.distance_rules === 'string') {
					try {
						data.distance_rules = JSON.parse(data.distance_rules);
					} catch (err) {
						data.distance_rules = []; // fallback to empty array
						console.error(err);
					}
				}

				// Optional: parse multivendorx_shipping_rates if needed
				if (typeof data.multivendorx_shipping_rates === 'string') {
					try {
						data.multivendorx_shipping_rates = JSON.parse(
							data.multivendorx_shipping_rates
						);
					} catch (err) {
						data.multivendorx_shipping_rates = [];
						console.error(err);
					}
				}

				setFormData((prev) => ({ ...prev, ...data }));
			});
	}, [id, data]);

	const handleChange = (key: string, value: string) => {
		const updated = { ...formData, [key]: value };
		setFormData(updated);
		autoSave(updated);
	};

	const handleToggleChange = (value: string, name?: string) => {
		setFormData((prev) => {
			const updated = {
				...(prev || {}),
				[name || 'shipping_options']: value,
			};
			autoSave(updated);
			return updated;
		});
	};

	const autoSave = (updatedData: Record<string, unknown>) => {
		axios({
			method: 'POST',
			url: getApiLink(multivendorxAppLocalizer, `stores/${id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: updatedData,
		}).then((res) => {
			if (res.data.success) {
				NoticeManager.add({
					title: __('Success', 'dc-woocommerce-multi-vendor'),
					message: __('Store saved successfully!', 'dc-woocommerce-multi-vendor'),
					type: 'success',
					position: 'float',
				});
			}
		});
	};
	const selectedMethodExists = multivendorxAppLocalizer.shipping_methods.some(
		(method) => method.value === formData.shipping_options
	);
	return (
		<ContainerComponent>
			{multivendorxAppLocalizer.shipping_methods &&
			multivendorxAppLocalizer.shipping_methods.length > 0 ? (
				<ColumnComponent>
					<CardComponent title={__('Method type', 'dc-woocommerce-multi-vendor')} titleIcon="section" desc="Choose how shipping rates are calculated for your store.">
						<FormGroupWrapperComponent>
							<FormGroupComponent
								row
								desc={__(
									'Choose your preferred payment method.',
									'dc-woocommerce-multi-vendor'
								)}
							>
								<ToggleInput
									options={multivendorxAppLocalizer.shipping_methods}
									value={formData.shipping_options || ''}
									onChange={(value: string) =>
										handleToggleChange(
											value,
											'shipping_options'
										)
									}
								/>
							</FormGroupComponent>

							{/* //zone by shipping */}
							{formData.shipping_options === 'shipping_by_zone' &&
								selectedMethodExists && (
									<DistanceByZoneShipping id={id} />
								)}

							{/* country wise shipping */}
							{formData.shipping_options ===
								'shipping_by_country' &&
								selectedMethodExists && (
									<>
										<SectionComponent
											title={__(
												'Default Shipping Rules',
												'dc-woocommerce-multi-vendor'
											)}
											desc={__(
												'Set base rates that apply to all orders',
												'dc-woocommerce-multi-vendor'
											)}
										/>

										{/* Default Shipping Price */}
										<FormGroupComponent
											label={__(
												`Default Shipping Price (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="multivendorx_shipping_type_price"
											desc={__(
												'This is the shipping cost applied to every order.',
												'dc-woocommerce-multi-vendor'
											)}
											row
										>
											<TextInput
												type="number"
												name="multivendorx_shipping_type_price"
												size={12}
												placeholder={__(
													'0.00',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.multivendorx_shipping_type_price ||
													''
												}
												onChange={(value: string) =>
													handleChange(
														'multivendorx_shipping_type_price',
														value
													)
												}
												desc={__(
													'This is the shipping cost applied to every order.',
													'dc-woocommerce-multi-vendor'
												)}
											/>
										</FormGroupComponent>
										{/* Per Product Additional Price */}
										<FormGroupComponent
											row
											label={__(
												`Per Product Additional Price (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="multivendorx_additional_product"
											desc={__(
												'This amount will be added to the Default Shipping Price for each additional product type in the cart. Example: If Default Shipping is $5 and this is set to $2, a customer buying Product A and Product B will pay $5 (for Product A) + $2 (for Product B) = $7 total shipping.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="multivendorx_additional_product"
												size={12}
												placeholder={__(
													'0.00',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.multivendorx_additional_product ||
													''
												}
												onChange={(value: string) =>
													handleChange(
														'multivendorx_additional_product',
														value
													)
												}
											/>
										</FormGroupComponent>

										{/* Per Qty Additional Price */}
										<FormGroupComponent
											row
											label={__(
												`Per Qty Additional Price (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="multivendorx_additional_qty"
											desc={__(
												'This amount will be added to the Default Shipping Price for each additional quantity of the same product. Example: If Default Shipping is $5 and this is set to $1, a customer buying 3 units of Product A will pay $5 (first unit) + $1 (second unit) + $1 (third unit) = $7 total shipping.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="multivendorx_additional_qty"
												size={12}
												placeholder={__(
													'0.00',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.multivendorx_additional_qty ||
													''
												}
												onChange={(value: string) =>
													handleChange(
														'multivendorx_additional_qty',
														value
													)
												}
											/>
										</FormGroupComponent>

										{/* Free Shipping Minimum Order Amount */}
										<FormGroupComponent
											row
											label={__(
												`Free Shipping Minimum Order Amount (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="free_shipping_amount"
											desc={__(
												"If the customer's order total exceeds this amount, shipping becomes free. Leave this field empty if you do not want to offer free shipping.",
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="free_shipping_amount"
												size={12}
												placeholder={__(
													'NO Free Shipping',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.free_shipping_amount ||
													''
												}
												onChange={(value: string) =>
													handleChange(
														'free_shipping_amount',
														value
													)
												}
											/>
										</FormGroupComponent>

										{/* Local Pickup Cost */}
										<FormGroupComponent
											row
											label={__(
												`Local Pickup Cost (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="local_pickup_cost"
											desc={__(
												'This is the fee customers need to pay if they choose Local Pickup as the delivery option.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="local_pickup_cost"
												size={12}
												placeholder={__(
													'0.00',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.local_pickup_cost ||
													''
												}
												onChange={(value: string) =>
													handleChange(
														'local_pickup_cost',
														value
													)
												}
											/>
										</FormGroupComponent>
										<SectionComponent
											title={__(
												'Country-Specific Rates',
												'dc-woocommerce-multi-vendor'
											)}
											desc={__(
												'Country-specific rates will be added to the Default Shipping Price. If state/region rates are defined, the final shipping cost will be State Rate + Default Shipping Price.',
												'dc-woocommerce-multi-vendor'
											)}
										/>

										<ShippingRatesByCountry storeId={id} />
									</>
								)}

							{formData.shipping_options ===
								'shipping_by_distance' &&
								selectedMethodExists && (
									<>
										<SectionComponent
											title={__(
												'Distance-wise Shipping Configuration',
												'dc-woocommerce-multi-vendor'
											)}
										/>

										{/* Default Cost */}
										<FormGroupComponent
											row
											label={__(
												`Default Cost (${multivendorxAppLocalizer.currency_symbol}) *`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="distance_default_cost"
										>
											<TextInput
												type="number"
												name="distance_default_cost"
												placeholder={__(
													'0.00',
													'dc-woocommerce-multi-vendor'
												)}
												size={'8rem'}
												value={
													formData.distance_default_cost ||
													''
												}
												onChange={(value: string) =>
													handleChange(
														'distance_default_cost',
														value
													)
												}
												min="0"
											/>
										</FormGroupComponent>

										{/* Distance Type */}
										<FormGroupComponent
											row
											label={__(
												'Distance Type',
												'dc-woocommerce-multi-vendor'
											)}
											desc={__(
												'Choose your preferred shipping method.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<ToggleInput
												options={[
													{
														key: 'K',
														label: 'Kilometers (km)',
														value: 'K',
													},
													{
														key: 'M',
														label: 'Miles (mi)',
														value: 'M',
													},
												]}
												value={
													formData.distance_type || ''
												}
												onChange={(value) =>
													handleToggleChange(
														value,
														'distance_type'
													)
												}
											/>
										</FormGroupComponent>

										{/* Max Distance */}
										<FormGroupComponent
											row
											label={__(
												'Max Distance',
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="distance_max"
										>
											<TextInput
												type="number"
												name="distance_max"
												size={'8rem'}
												placeholder={__(
													'0',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.distance_max || ''
												}
												onChange={(value: string) =>
													handleChange(
														'distance_max',
														value
													)
												}
												min="0"
											/>
										</FormGroupComponent>

										{/* Local Pickup Cost */}
										<FormGroupComponent
											row
											label={__(
												`Local Pickup Cost (${multivendorxAppLocalizer.currency_symbol}) (Optional)`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="distance_local_pickup_cost"
										>
											<TextInput
												type="number"
												name="distance_local_pickup_cost"
												size={'8rem'}
												placeholder={__(
													'0.00',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.distance_local_pickup_cost ||
													''
												}
												onChange={(value: string) =>
													handleChange(
														'distance_local_pickup_cost',
														value
													)
												}
												min="0"
											/>
										</FormGroupComponent>

										{/* Distance–Cost Rules */}
										<FormGroupComponent
											row
											label={__(
												'Distance-Cost Rules',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<DynamicRowInput
												keyName="distance_rules"
												addLabel={__(
													'Add Rule',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.distance_rules ||
													[]
												}
												template={{
													fields: [
														{
															key: 'max_distance',
															type: 'number',
															// label: __(
															// 	'Up to',
															// 	'multivendorx'
															// ),
															placeholder: __(
																'Up to',
																'dc-woocommerce-multi-vendor'
															),
															size: '8rem',
															step: '0.1',
															min: '0',
														},
														{
															key: 'cost',
															type: 'number',
															// label: __(
															// 	`Cost (${multivendorxAppLocalizer.currency_symbol})`,
															// 	'multivendorx'
															// ),
															placeholder: __(
																`Cost ${multivendorxAppLocalizer.currency_symbol}`,
																'dc-woocommerce-multi-vendor'
															),
															step: '0.01',
															size: '8rem',
															min: '0',
														},
													],
												}}
												onChange={(updatedRules) => {
													const updated = {
														...formData,
														distance_rules:
															updatedRules,
													};
													setFormData(updated);
													autoSave(updated);
												}}
											/>
										</FormGroupComponent>
									</>
								)}
						</FormGroupWrapperComponent>
					</CardComponent>
				</ColumnComponent>
			) : (
				<ModuleGuardComponent
					title={__(
						'No shipping methods are available at the moment.',
						'dc-woocommerce-multi-vendor'
					)}
					desc={__(
						'Please enable or configure shipping methods to continue.',
						'dc-woocommerce-multi-vendor'
					)}
				/>
			)}
		</ContainerComponent>
	);
};

export default ShippingSettings;
