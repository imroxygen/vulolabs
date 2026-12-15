/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { FormGroupComponent } from '@zyra/components';
import { DynamicRowInput } from '@zyra/inputs';
import { __ } from '@wordpress/i18n';

interface ShippingStateRate {
	state: string;
	cost: string;
}

interface ShippingCountryRate {
	country: string;
	cost: string;
	states: ShippingStateRate[];
}
interface CountryItem {
	label?:
		| {
				label?: string;
				value?: string;
		  }
		| string;
	value?: string;
}
interface ShippingRatesByCountryProps {
	storeId?: number | string;
}
const ShippingRatesByCountry: React.FC<ShippingRatesByCountryProps> = ({
	storeId,
}) => {
	storeId = multivendorxAppLocalizer?.store_id || storeId;
	const [rates, setRates] = useState<ShippingCountryRate[]>([]);

	const countries = multivendorxAppLocalizer?.country_list || {};
	const statesByCountry = multivendorxAppLocalizer?.state_list || {};
	useEffect(() => {
		if (!storeId) {
			return;
		}

		const fetchShippingRates = async () => {
			try {
				const response = await axios.get(
					getApiLink(multivendorxAppLocalizer, `stores/${storeId}`),
					{ headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce } }
				);

				let shippingRates = [];
				try {
					shippingRates =
						typeof response.data.multivendorx_shipping_rates ===
						'string'
							? JSON.parse(
									response.data.multivendorx_shipping_rates
								)
							: response.data.multivendorx_shipping_rates || [];
				} catch {
					shippingRates = [];
				}

				setRates(
					shippingRates.map((r: ShippingCountryRate) => ({
						country: r.country || '',
						cost: r.cost || '',
						states: Array.isArray(r.states) ? r.states : [],
					}))
				);
			} catch (error) {
				console.error(error);
			}
		};

		fetchShippingRates();
	}, []);

	const autoSave = async (updatedRates: ShippingCountryRate[]) => {
		setRates(updatedRates);
		try {
			await axios.post(
				getApiLink(multivendorxAppLocalizer, `stores/${storeId}`),
				{
					multivendorx_shipping_rates: JSON.stringify(updatedRates),
				},
				{
					headers: {
						'X-WP-Nonce': multivendorxAppLocalizer.nonce,
						'Content-Type': 'application/json',
					},
				}
			);
		} catch (error) {
			console.error(error);
		}
	};

	/** FIX COUNTRY OPTIONS */
	const countryOptions = Array.isArray(countries)
		? countries.map((item: CountryItem) => ({
				label: item.label?.label || item.label,
				value: item.label?.value || item.value,
			}))
		: Object.entries(countries).map(([value, label]) => ({
				label,
				value,
			}));

	const countryTemplate = {
		fields: [
			{
				key: 'country',
				type: 'select',
				label: __('Country', 'dc-woocommerce-multi-vendor'),
				placeholder: __('Select Country', 'dc-woocommerce-multi-vendor'),
				size: '14rem',
				options: [
					{
						label: __('Everywhere Else', 'dc-woocommerce-multi-vendor'),
						value: 'everywhere',
					},
					...countryOptions,
				],
			},
			{
				key: 'cost',
				type: 'number',
				size: '8rem',
				label: __('Cost', 'dc-woocommerce-multi-vendor'),
				placeholder: '0.00',
			},
		],
	};

	const stateTemplate = {
		fields: [
			{
				key: 'state',
				type: 'select',
				size: '14rem',
				label: __('State', 'dc-woocommerce-multi-vendor'),
				placeholder: __('Select State', 'dc-woocommerce-multi-vendor'),
				options: [],
			},
			{
				key: 'cost',
				type: 'number',
				label: __('Cost', 'dc-woocommerce-multi-vendor'),
				placeholder: '0.00',
			},
		],
	};

	return (
		<>
			{/* {error && 
				<Notice
					type="error"
					message={ error }
					displayPosition="notice"
				/>
			} */}
			<FormGroupComponent>
				<DynamicRowInput
					keyName="country-rates"
					template={countryTemplate}
					value={rates}
					addLabel={__('Add Country', 'dc-woocommerce-multi-vendor')}
					onChange={(updatedCountries: ShippingCountryRate[]) => {
						const fixed = updatedCountries.map((r) => ({
							...r,
							states: r.states || [],
						}));
						autoSave(fixed);
					}}
					/** Render nested states inside the country row */
					childrenRenderer={(
						countryRow: ShippingCountryRate,
						countryIndex: string | number
					) => {
						const code = countryRow.country?.toUpperCase() || '';
						const raw = statesByCountry[code];

						const stateOptions = raw
							? Object.entries(raw).map(([value, label]) => ({
									value,
									label,
								}))
							: [];

						if (stateOptions.length === 0) {
							return null;
						}

						return (
							<div className="state-inner-box">
								<div className="state-title">
									{__('State / Region Rates', 'dc-woocommerce-multi-vendor')}
								</div>

								<DynamicRowInput
									keyName={`state-rates-${countryIndex}`}
									template={{
										fields: [
											{
												...stateTemplate.fields[0],
												options: stateOptions,
											},
											stateTemplate.fields[1],
										],
									}}
									value={countryRow.states}
									addLabel={__(
										'Add State/Region',
										'dc-woocommerce-multi-vendor'
									)}
									onChange={(
										updatedStates: ShippingStateRate[]
									) => {
										const clone = [...rates];
										clone[countryIndex].states =
											updatedStates;
										autoSave(clone);
									}}
								/>
							</div>
						);
					}}
				/>
			</FormGroupComponent>
		</>
	);
};

export default ShippingRatesByCountry;
