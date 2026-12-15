import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import MarketplaceStoreList from './marketplaceStoreList';
import {
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components'; // Add ToggleControl
import { __ } from '@wordpress/i18n';

const EditBlock = (props) => {
	const { attributes, setAttributes } = props;
	const blockProps = useBlockProps({
		className: 'stores-list-edit-panel',
	});

	return (
		<div {...blockProps}>
			<InspectorControls>
				<PanelBody title={__('Store Filters', 'dc-woocommerce-multi-vendor')}>
					<SelectControl
						label={__('Sort by', 'dc-woocommerce-multi-vendor')}
						value={attributes.orderby}
						options={[
							{
								label: __('Name', 'dc-woocommerce-multi-vendor'),
								value: 'name',
							},
							{
								label: __('Category', 'dc-woocommerce-multi-vendor'),
								value: 'category',
							},
							{
								label: __('Registered', 'dc-woocommerce-multi-vendor'),
								value: 'create-time',
							},
						]}
						onChange={(value) => setAttributes({ orderby: value })}
					/>

					<SelectControl
						label={__('Order', 'dc-woocommerce-multi-vendor')}
						value={attributes.order}
						options={[
							{
								label: __('Ascending', 'dc-woocommerce-multi-vendor'),
								value: 'asc',
							},
							{
								label: __('Descending', 'dc-woocommerce-multi-vendor'),
								value: 'desc',
							},
						]}
						onChange={(value) => setAttributes({ order: value })}
					/>

					<TextControl
						label={__('Category', 'dc-woocommerce-multi-vendor')}
						value={attributes.category}
						onChange={(value) => setAttributes({ category: value })}
					/>

					<TextControl
						label={__('Per page', 'dc-woocommerce-multi-vendor')}
						type="number"
						min={1}
						value={attributes.perpage}
						onChange={(value) =>
							setAttributes({
								perpage: parseInt(value, 12) || 5,
							})
						}
					/>

					<ToggleControl
						label={__('Show Map', 'dc-woocommerce-multi-vendor')}
						help={
							attributes.showMap
								? __('Map is visible', 'dc-woocommerce-multi-vendor')
								: __('Map is hidden', 'dc-woocommerce-multi-vendor')
						}
						checked={attributes.showMap}
						onChange={(value) => setAttributes({ showMap: value })}
					/>
					<ToggleControl
						label={__('Hide Empty Stores', 'dc-woocommerce-multi-vendor')}
						help={
							attributes.hideEmpty
								? __('Stores without products are hidden', 'dc-woocommerce-multi-vendor')
								: __('Stores without products are shown', 'dc-woocommerce-multi-vendor')
						}
						checked={attributes.hideEmpty}
						onChange={(value) => setAttributes({ hideEmpty: value })}
					/>
					<TextControl
						label={__('Exclude Store IDs', 'dc-woocommerce-multi-vendor')}
						help={__(
							'Enter store IDs separated by commas. Example: 1,2,5,10',
							'dc-woocommerce-multi-vendor'
						)}
						value={attributes.excludeIds}
						onChange={(value) =>
							setAttributes({
								excludeIds: value,
							})
						}
					/>
				</PanelBody>
			</InspectorControls>

			<MarketplaceStoreList
				orderby={attributes.orderby}
				order={attributes.order}
				perpage={attributes.perpage}
				excludeIds={attributes.excludeIds}
				hideEmpty={attributes.hideEmpty}
			/>
		</div>
	);
};

registerBlockType('multivendorx/marketplace-stores', {
	apiVersion: 3,
	title: __('Stores List', 'dc-woocommerce-multi-vendor'),
	icon: 'store',
	category: 'multivendorx-shortcodes',
	supports: { html: false },

	attributes: {
		orderby: { type: 'string', default: 'name' },
		order: { type: 'string', default: 'asc' },
		category: { type: 'string', default: '' },
		perpage: { type: 'number', default: 5 },
		showMap: { type: 'boolean', default: true },
		hideEmpty: { type: 'boolean', default: false },
		excludeIds: { type: 'string', default: '' },
	},

	edit: EditBlock,

	save({ attributes }) {
		return (
			<div
				id="marketplace-stores"
				data-attributes={JSON.stringify(attributes)}
			></div>
		);
	},
});

