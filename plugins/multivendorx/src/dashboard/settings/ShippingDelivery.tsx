/* global multivendorxAppLocalizer */
import axios from 'axios';
import { useEffect, useState } from 'react';
import { getApiLink } from '@zyra/core';
import {
	ColumnComponent,
	ContainerComponent,
	FormGroupComponent,
	FormGroupWrapperComponent,
	NoticeManager,
	SectionComponent,
} from '@zyra/components';
import { TextInput, DynamicRowInput, ToggleInput } from '@zyra/inputs';
import ShippingRatesByCountry from './ShippingRatesByCountry';
import DistanceByZoneShipping from './DistanceByZoneShipping';
import { __ } from '@wordpress/i18n';
interface FormData {
	shipping_options?: string;
	multivendorx_shipping_type_price?: string;
	multivendorx_additional_product?: string;
	multivendorx_additional_qty?: string;
	free_shipping_amount?: string;
	local_pickup_cost?: string;
	distance_default_cost?: string;
	distance_type?: string;
	distance_max?: string;
	distance_local_pickup_cost?: string;
	distance_rules?: Array<{ max_distance: string; cost: string }>;
	[key: string]:
		| string
		| Array<{ max_distance: string; cost: string }>
		| undefined;
}
interface DistanceRule {
	max_distance: string;
	cost: string;
}
const SettingsGroup = ({
	icon,
	title,
	desc,
	children,
}: {
	icon: string;
	title: string;
	desc?: string;
	children: React.ReactNode;
}) => (
	<div className="settings-section-group">
		<div className="settings-left-section">
			<SectionComponent icon={icon} title={title} desc={desc} />
		</div>
		<div className="settings-right-section">
			<FormGroupWrapperComponent>{children}</FormGroupWrapperComponent>
		</div>
	</div>
);

const ShippingDelivery = () => {
	const [formData, setFormData] = useState<FormData>({});

	useEffect(() => {
		if (!multivendorxAppLocalizer.store_id) {
			return;
		}

		axios
			.get(getApiLink(multivendorxAppLocalizer, `stores/${multivendorxAppLocalizer.store_id}`), {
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
	}, [multivendorxAppLocalizer.store_id]);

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
			url: getApiLink(multivendorxAppLocalizer, `stores/${multivendorxAppLocalizer.store_id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: updatedData,
		}).then((res) => {
			if (res.data.success) {
				NoticeManager.add({
					title: __('Great!', 'dc-woocommerce-multi-vendor'),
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
		<>
			{/* Only show ChoiceToggle if shipping_methods has options */}
			{multivendorxAppLocalizer.shipping_methods &&
			multivendorxAppLocalizer.shipping_methods.length > 0 ? (
				<ContainerComponent>
					<ColumnComponent>
						<>
							<SettingsGroup
								icon="shipping"
								title={__('Shipping', 'dc-woocommerce-multi-vendor')}
								desc={__(
									'Manage your store’s shipping method, pricing rules, and location-based rates.',
									'dc-woocommerce-multi-vendor'
								)}
							>
							<FormGroupComponent
								row
								label={__('Method Type', 'dc-woocommerce-multi-vendor')}
								htmlFor="shipping_options"
								desc={__(
									'Choose your preferred shipping method.',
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
							</SettingsGroup>

							{/* Zone by Shipping */}
							{formData.shipping_options === 'shipping_by_zone' &&
								selectedMethodExists && (
									<DistanceByZoneShipping />
								)}

							{/* Country-wise shipping */}
							{formData.shipping_options ===
								'shipping_by_country' &&
								selectedMethodExists && (
									<>
										<SettingsGroup
											icon="dollar"
											title={__(
												'Default Shipping Rules',
												'dc-woocommerce-multi-vendor'
											)}
											desc={__(
												'Set base rates that apply to all orders',
												'dc-woocommerce-multi-vendor'
											)}
										>
										<FormGroupComponent
											row
											label={__(
												`Default Shipping Price (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="multivendorx_shipping_type_price"
											desc={__(
												'This is the shipping cost applied to every order.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="multivendorx_shipping_type_price"
												placeholder="0.00"
												value={
													formData.multivendorx_shipping_type_price ||
													''
												}
												onChange={(value) =>
													handleChange(
														'multivendorx_shipping_type_price',
														value
													)
												}
											/>
										</FormGroupComponent>

										<FormGroupComponent
											row
											label={__(
												`Per Product Additional Price (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="multivendorx_additional_product"
											desc={__(
												'This amount will be added to the Default Shipping Price for each additional product type in the cart.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="multivendorx_additional_product"
												placeholder="0.00"
												value={
													formData.multivendorx_additional_product ||
													''
												}
												onChange={(value) =>
													handleChange(
														'multivendorx_additional_product',
														value
													)
												}
											/>
										</FormGroupComponent>

										<FormGroupComponent
											row
											label={__(
												`Per Qty Additional Price (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="multivendorx_additional_qty"
											desc={__(
												'This amount will be added to the Default Shipping Price for each additional quantity of the same product.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="multivendorx_additional_qty"
												placeholder="0.00"
												value={
													formData.multivendorx_additional_qty ||
													''
												}
												onChange={(value) =>
													handleChange(
														'multivendorx_additional_qty',
														value
													)
												}
											/>
										</FormGroupComponent>

										<FormGroupComponent
											row
											label={__(
												`Free Shipping Minimum Order Amount (${multivendorxAppLocalizer.currency_symbol})`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="free_shipping_amount"
											desc={__(
												"If the customer's order total exceeds this amount, shipping becomes free. Leave empty if you do not want to offer free shipping.",
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="free_shipping_amount"
												placeholder={__(
													'NO Free Shipping',
													'dc-woocommerce-multi-vendor'
												)}
												value={
													formData.free_shipping_amount ||
													''
												}
												onChange={(value) =>
													handleChange(
														'free_shipping_amount',
														value
													)
												}
											/>
										</FormGroupComponent>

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
												placeholder="0.00"
												value={
													formData.local_pickup_cost ||
													''
												}
												onChange={(value) =>
													handleChange(
														'local_pickup_cost',
														value
													)
												}
											/>
										</FormGroupComponent>
										</SettingsGroup>

										<SettingsGroup
											icon="global-community"
											title={__(
												'Country-Specific Rates',
												'dc-woocommerce-multi-vendor'
											)}
											desc={__(
												'Country-specific rates will be added to the Default Shipping Price. If state/region rates are defined, the final shipping cost will be State Rate + Default Shipping Price.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<ShippingRatesByCountry />
										</SettingsGroup>
									</>
								)}

							{/* Distance-based Shipping */}
							{formData.shipping_options ===
								'shipping_by_distance' &&
								selectedMethodExists && (
									<>
										<SettingsGroup
											icon="dollar"
											title={__(
												'Distance-wise Shipping Configuration',
												'dc-woocommerce-multi-vendor'
											)}
											desc={__(
												"Manage your store's shipping rate per delivery distance.",
												'dc-woocommerce-multi-vendor'
											)}
										>
										{/* Default Cost */}
										<FormGroupComponent
											row
											label={__(
												`Default Cost (${multivendorxAppLocalizer.currency_symbol}) *`,
												'dc-woocommerce-multi-vendor'
											)}
											htmlFor="distance_default_cost"
											desc={__(
												'Apply default shipping charge to orders that do not match any configured distance-based shipping range.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="distance_default_cost"
												placeholder="0.00"
												value={
													formData.distance_default_cost ||
													''
												}
												onChange={(value) =>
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
											htmlFor="distance_type"
											desc={__(
												'Choose kilometers or miles based on your region so shipping charges are calculated correctly.',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<ToggleInput
												options={[
													{
														key: 'K',
														label: __(
															'Kilometers (km)',
															'dc-woocommerce-multi-vendor'
														),
														value: 'K',
													},
													{
														key: 'M',
														label: __(
															'Miles (mi)',
															'dc-woocommerce-multi-vendor'
														),
														value: 'M',
													},
												]}
												value={
													formData.distance_type || ''
												}
												onChange={(value: string) =>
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
											desc={__(
												'Set how far you are willing to deliver orders (leave blank to deliver everywhere).',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="distance_max"
												placeholder="0"
												value={
													formData.distance_max || ''
												}
												onChange={(value) =>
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
											desc={__(
												'Set the fee for customers who pick up their order themselves (use 0 for free pickup, or leave blank to turn it off).',
												'dc-woocommerce-multi-vendor'
											)}
										>
											<TextInput
												type="number"
												name="distance_local_pickup_cost"
												placeholder="0.00"
												value={
													formData.distance_local_pickup_cost ||
													''
												}
												onChange={(value) =>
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
												'Distance–Cost Rules',
												'dc-woocommerce-multi-vendor'
											)}
											desc={__(
												'Create custom shipping rates based on distance ranges. <br> For example, charge $5 for 0–10 km, $10 for 11–25 km, and $15 for 26–50 km. These rates replace the default fee so customers pay according to their delivery distance',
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
															label: __(
																'Up to',
																'dc-woocommerce-multi-vendor'
															),
															placeholder: __(
																'Up to',
																'dc-woocommerce-multi-vendor'
															),
															step: '0.1',
															min: '0',
														},
														{
															key: 'cost',
															type: 'number',
															label: __(
																`Cost (${multivendorxAppLocalizer.currency_symbol})`,
																'dc-woocommerce-multi-vendor'
															),
															placeholder: __(
																`Cost ${multivendorxAppLocalizer.currency_symbol}`,
																'dc-woocommerce-multi-vendor'
															),
															step: '0.01',
															min: '0',
														},
													],
												}}
												onChange={(
													updatedRules: DistanceRule[]
												) => {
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
										</SettingsGroup>
									</>
								)}
						</>
					</ColumnComponent>
				</ContainerComponent>
			) : (
				<div className="desc">
					{__(
						'No shipping methods are available at the moment.',
						'dc-woocommerce-multi-vendor'
					)}
				</div>
			)}
		</>
	);
};

export default ShippingDelivery;
