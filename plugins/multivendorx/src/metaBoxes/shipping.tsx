/* global multivendorxAppLocalizer */
import { useEffect, useState } from 'react';
import axios from 'axios';
import { addFilter, applyFilters } from '@wordpress/hooks';
import { CardComponent, FormGroupComponent, FormGroupWrapperComponent, SectionComponent } from '@zyra/components';
import { TextInput, SelectInput, ToggleInput } from '@zyra/inputs';
import { useModules } from '@zyra/core';
import { __ } from '@wordpress/i18n';

const ShippingCard = ({
	product,
	setProduct,
	handleChange,
	productFields,
	typeFields,
}) => {
	const { modules } = useModules();
	const [shippingClasses, setShippingClasses] = useState([]);
	const [productType, setProductType] = useState(['physical']);

	useEffect(() => {
		const selectedTypes = [];

		if (product.downloadable) {
			selectedTypes.push('downloadable');
		}

		if (product.virtual) {
			selectedTypes.push('digital_product_service');
		}

		if (selectedTypes.length === 0) {
			selectedTypes.push('physical');
		}

		setProductType(selectedTypes);
	}, [product.downloadable, product.virtual]);

	useEffect(() => {
		axios
			.get(`${multivendorxAppLocalizer.apiUrl}/wc/v3/products/shipping_classes`, {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: {
					meta_key: 'multivendorx_store_id',
					meta_value: multivendorxAppLocalizer.store_id,
					per_page: 100,
				},
			})
			.then((res) => {
				const options = res.data.map((cls) => ({
					value: cls.slug,
					label: cls.name,
				}));

				setShippingClasses(options);
			});
	}, []);

	return (
		(
			<CardComponent
				title={__('How will this be delivered?', 'dc-woocommerce-multi-vendor')}
				titleIcon="shipping"
				className="full-width"
				desc={__(
					'Choose how customers receive this product after purchase.',
					'dc-woocommerce-multi-vendor'
				)}
			>
				{/* Dimensions */}
				<FormGroupWrapperComponent>
					<FormGroupComponent className="full-width">
						<ToggleInput
							width="49%"
							multiSelect={true}
							options={applyFilters(
								'multivendorx_product_delivery_type_options',
								[
									{
										key: 'physical',
										value: 'physical',
										label: __(
											'Physical - I pack and post it',
											'dc-woocommerce-multi-vendor'
										),
										desc: __(
											'Item is packed and shipped to the customer address.',
											'dc-woocommerce-multi-vendor'
										),
										icon: 'delivery-person'
									},
									...(typeFields.includes('downloadable')
										? [
											{
												key: 'downloadable',
												value: 'downloadable',
												label: __(
													'Downloadable',
													'dc-woocommerce-multi-vendor'
												),
												desc: __(
													'Customer receives digital file - e.g. a PDF, software etc.',
													'dc-woocommerce-multi-vendor'
												),
												icon: 'download'
											},
										]
										: []),
									...(typeFields.includes('virtual')
										? [
											{
												key: 'digital_product_service',
												value: 'digital_product_service',
												label: __(
													'Digital service - Delivered online',
													'dc-woocommerce-multi-vendor'
												),
												desc: __(
													'Remote service only. No shipping or downloadable files.',
													'dc-woocommerce-multi-vendor'
												),
												icon: 'digital-service'
											},
										]
										: []),
									{
										key: 'others',
										value: 'others',
										label: __('Something else', 'dc-woocommerce-multi-vendor'),
										desc: __(
											"Anything that does not fit the above.",
											'dc-woocommerce-multi-vendor'
										),
										icon: 'link'
									},
								],
								typeFields
							)}
							custom={true}
							value={productType}
							onChange={(val) => {
								let selectedTypes = val.filter(
									(type) => type !== 'physical' && type !== 'others'
								);

								if (selectedTypes.length === 0) {
									selectedTypes = ['physical'];
								}

								setProductType(selectedTypes);

								handleChange(
									'downloadable',
									selectedTypes.includes('downloadable')
								);

								handleChange(
									'virtual',
									selectedTypes.includes('digital_product_service')
								);
							}}
						/>
					</FormGroupComponent>
					{productType.includes('physical') &&
						<>
							<SectionComponent
								title={__(
									'Package dimensions & weight',
									'dc-woocommerce-multi-vendor'
								)}
								desc={__(
									'Used to calculate accurate shipping rates at checkout.',
									'dc-woocommerce-multi-vendor'
								)}
							/>
							{/* Weight & Shipping class */}
							<FormGroupComponent
								cols={6}
								label={__('Weight (kg)', 'dc-woocommerce-multi-vendor')}
								htmlFor="Weight"
							>
								<TextInput
									name="weight"
									value={product.weight}
									onChange={(value) => {
										handleChange('weight', value);
									}}
								/>
							</FormGroupComponent>
							<FormGroupComponent
								cols={6}
								label={__(
									'Shipping classes',
									'dc-woocommerce-multi-vendor'
								)}
								htmlFor="shipping-classes"
							>
								<SelectInput
									name="shipping_class"
									options={shippingClasses}
									value={product.shipping_class}
									onChange={(value) =>
										handleChange(
											'shipping_class',
											value
										)
									}
								/>
							</FormGroupComponent>
							<FormGroupComponent
								cols={4}
								label={`${__('Length', 'dc-woocommerce-multi-vendor')} (${multivendorxAppLocalizer.dimension_unit})`}
							>
								<TextInput
									name="product_length"
									value={product.dimensions?.length || ''}
									placeholder={__(
										'Length',
										'dc-woocommerce-multi-vendor'
									)}
									onChange={(value) =>
										handleChange('dimensions', {
											...product.dimensions,
											length: value,
										})
									}
								/>
							</FormGroupComponent>

							<FormGroupComponent
								cols={4}
								label={`${__('Width', 'dc-woocommerce-multi-vendor')} (${multivendorxAppLocalizer.dimension_unit})`}
							>
								<TextInput
									name="product_width"
									value={product.dimensions?.width}
									placeholder={__(
										'Width',
										'dc-woocommerce-multi-vendor'
									)}
									onChange={(value) =>
										handleChange('dimensions', {
											...product.dimensions,
											width: value,
										})
									}
								/>
							</FormGroupComponent>

							<FormGroupComponent
								cols={4}
								label={`${__('Height', 'dc-woocommerce-multi-vendor')} (${multivendorxAppLocalizer.dimension_unit})`}
							>
								<TextInput
									name="product_height"
									value={product.dimensions?.height}
									placeholder={__(
										'Height',
										'dc-woocommerce-multi-vendor'
									)}
									onChange={(value) =>
										handleChange('dimensions', {
											...product.dimensions,
											height: value,
										})
									}
								/>
							</FormGroupComponent>
							{applyFilters(
								'multivendorx_product_shipping_meta',
								null,
								product,
								modules
							)}
						</>
					}
					{productType.includes('downloadable') &&
						applyFilters(
							'product_downloadable',
							null,
							product,
							setProduct,
							handleChange
						)}
				</FormGroupWrapperComponent>
			</CardComponent>
		)
	);
};

addFilter(
	'multivendorx_add_product_middle_section',
	'multivendorx/shipping',
	(content, product, setProduct, handleChange, productFields, typeFields) => {
		return (
			<>
				{content}
				<ShippingCard
					product={product}
					setProduct={setProduct}
					handleChange={handleChange}
					productFields={productFields}
					typeFields={typeFields}
				/>
			</>
		);
	},
	20
);
