import { addFilter } from '@wordpress/hooks';
import { CardComponent, FormGroupComponent, FormGroupWrapperComponent } from '@zyra/components';
import { MultiCheckboxInput, SelectInput, TextInput } from '@zyra/inputs';
import { __ } from '@wordpress/i18n';
// eslint-disable-next-line @typescript-eslint/no-unused-vars
const Inventory = ({ product, setProduct, handleChange }) => {
	const stockStatusOptions = [
		{ value: '', label: 'Stock Status' },
		{ value: 'instock', label: 'In Stock' },
		{ value: 'outofstock', label: 'Out of Stock' },
		{ value: 'onbackorder', label: 'On Backorder' },
	];

	const backorderOptions = [
		{ label: 'Do not allow', value: 'no' },
		{ label: 'Allow, but notify customer', value: 'notify' },
		{ label: 'Allow', value: 'yes' },
	];

	return (
		<CardComponent
			title={__('Stock & inventory', 'dc-woocommerce-multi-vendor')}
			titleIcon="out-of-stock"
			desc={__(
				"Track your available quantity and let customers know what's in stock.",
				'dc-woocommerce-multi-vendor'
			)}
			action={
				<>
					<div className="field-wrapper">
						{__('Stock management', 'dc-woocommerce-multi-vendor')}
						<MultiCheckboxInput
							value={product.manage_stock ? ['manage_stock'] : []}
							look='toggle'
							options={[
								{
									key: 'manage_stock',
									value: 'manage_stock',
								},
							]}
							onChange={(val: string[]) => {
								const isChecked = val.includes('manage_stock');

								handleChange('manage_stock', isChecked);
							}}
						/>
					</div>
				</>
			}
		>
			<FormGroupWrapperComponent>
				<FormGroupComponent
					cols={6}
					label={__('SKU', 'dc-woocommerce-multi-vendor')}
					desc={__(
						'Used to identify this product in your inventory.',
						'dc-woocommerce-multi-vendor'
					)}
				>
					<TextInput
						name="sku"
						value={product.sku}
						onChange={(value) => handleChange('sku', value)}
					/>
				</FormGroupComponent>
				<FormGroupComponent
					cols={6}
					label={__('GTIN, UPC, EAN, or ISBN', 'dc-woocommerce-multi-vendor')}
					desc={__(
						'Enter the product identifier (GTIN, UPC, EAN, or ISBN).',
						'dc-woocommerce-multi-vendor'
					)}
				>
					<TextInput
						name="global_unique_id"
						value={product.global_unique_id || ''}
						onChange={(value) =>
							handleChange('global_unique_id', value)
						}
					/>
				</FormGroupComponent>

				{!product.manage_stock && (
					<FormGroupComponent
						cols={6}
						label={__('Stock Status', 'dc-woocommerce-multi-vendor')}
					>
						<SelectInput
							name="stock_status"
							options={stockStatusOptions}
							value={product.stock_status}
							onChange={(selected) =>
								handleChange('stock_status', selected)
							}
						/>
					</FormGroupComponent>
				)}
				{product.manage_stock && (
					<>
						<FormGroupComponent
							cols={6}
							label={__('Quantity', 'dc-woocommerce-multi-vendor')}
						>
							<TextInput
								name="stock"
								value={product.stock_quantity}
								onChange={(value) =>
									handleChange('stock_quantity', value)
								}
							/>
						</FormGroupComponent>
						<FormGroupComponent
							cols={6}
							label={__('Allow backorders?', 'dc-woocommerce-multi-vendor')}
						>
							<SelectInput
								name="backorders"
								options={backorderOptions}
								value={product.backorders}
								onChange={(selected) =>
									handleChange('backorders', selected)
								}
							/>
						</FormGroupComponent>
						<FormGroupComponent
							cols={6}
							label={__('Low stock threshold', 'dc-woocommerce-multi-vendor')}
						>
							<TextInput
								name="low_stock_amount"
								value={product.low_stock_amount}
								onChange={(value) =>
									handleChange('low_stock_amount', value)
								}
							/>
						</FormGroupComponent>
					</>
				)}
			</FormGroupWrapperComponent>
		</CardComponent>
	);
};

addFilter(
	'multivendorx_add_product_middle_section',
	'multivendorx/inventory',
	(content, product, setProduct, handleChange, productFields) => {
		return (
			<>
				{content}
				{productFields.includes('inventory') && (
					<Inventory
						product={product}
						setProduct={setProduct}
						handleChange={handleChange}
					/>
				)}
			</>
		);
	},
	10
);
