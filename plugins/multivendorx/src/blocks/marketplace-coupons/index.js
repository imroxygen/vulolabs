import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl, SelectControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { BrowserRouter } from 'react-router-dom';
import StoreCouponList from './StoreCouponList';
import { __ } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';

/* global couponList */

registerBlockType('multivendorx/marketplace-coupons', {
	apiVersion: 3,
	title: __('Store Coupons', 'dc-woocommerce-multi-vendor'),
	icon: 'tickets-alt',
	category: 'multivendorx',

	attributes: {
		perPage: {
			type: 'number',
			default: 5,
		},
		orderBy: {
			type: 'string',
			default: 'date',
		},
		order: {
			type: 'string',
			default: 'DESC',
		},
		storeId: {
			type: 'number',
			default: 0,
		},
	},

	edit({ attributes, setAttributes }) {
		const blockProps = useBlockProps();
		const [stores, setStores] = useState([]);

		useEffect(() => {
			axios({
				method: 'GET',
				url: getApiLink(couponList, 'stores'),
				headers: { 'X-WP-Nonce': couponList.nonce },
				params: { options: true },
			})
				.then((response) => {
					setStores(response.data || []);
				})
				.catch(() => {
					setStores([]);
				});
		}, []);

		const storeOptions = [
			{ label: __('Select Store', 'dc-woocommerce-multi-vendor'), value: 0 },
			...stores.map((store) => ({
				label: store.store_name,
				value: store.id,
			})),
		];

		return (
			<div {...blockProps}>
				<InspectorControls>
					<PanelBody
						title={__('Coupon Settings', 'dc-woocommerce-multi-vendor')}
						initialOpen={true}
					>
						<SelectControl
							label={__('Select Store', 'dc-woocommerce-multi-vendor')}
							value={attributes.storeId}
							options={storeOptions}
							onChange={(value) =>
								setAttributes({
									storeId: parseInt(value, 10),
								})
							}
						/>

						<TextControl
							label={__('Coupons Per Page', 'dc-woocommerce-multi-vendor')}
							type="number"
							value={attributes.perPage}
							onChange={(value) =>
								setAttributes({
									perPage: parseInt(value, 10) || 5,
								})
							}
						/>

						<SelectControl
							label={__('Order By', 'dc-woocommerce-multi-vendor')}
							value={attributes.orderBy}
							options={[
								{
									label: __('Date', 'dc-woocommerce-multi-vendor'),
									value: 'date',
								},
								{
									label: __('ID', 'dc-woocommerce-multi-vendor'),
									value: 'id',
								},
								{
									label: __('Title', 'dc-woocommerce-multi-vendor'),
									value: 'title',
								},
								{
									label: __('Code', 'dc-woocommerce-multi-vendor'),
									value: 'code',
								},
								{
									label: __('Modified', 'dc-woocommerce-multi-vendor'),
									value: 'modified',
								},
							]}
							onChange={(value) =>
								setAttributes({ orderBy: value })
							}
						/>

						<SelectControl
							label={__('Order', 'dc-woocommerce-multi-vendor')}
							value={attributes.order}
							options={[
								{
									label: __('Descending', 'dc-woocommerce-multi-vendor'),
									value: 'DESC',
								},
								{
									label: __('Ascending', 'dc-woocommerce-multi-vendor'),
									value: 'ASC',
								},
							]}
							onChange={(value) =>
								setAttributes({ order: value })
							}
						/>
					</PanelBody>
				</InspectorControls>

				<BrowserRouter>
					<StoreCouponList
						{...attributes}
						storeId={attributes.storeId}
						isPreview={true}
					/>
				</BrowserRouter>
			</div>
		);
	},

	save({ attributes }) {
		const blockProps = useBlockProps.save();

		return (
			<div
				{...blockProps}
				id="marketplace-coupons"
				data-attributes={JSON.stringify(attributes)}
			></div>
		);
	},
});

