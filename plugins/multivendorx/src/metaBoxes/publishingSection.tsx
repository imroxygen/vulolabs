/* global multivendorxAppLocalizer */
import { addFilter } from '@wordpress/hooks';
import { useRef, useState, useEffect } from 'react';
import { CardComponent, FormGroupComponent, FormGroupWrapperComponent } from '@zyra/components';
import { SelectInput } from '@zyra/inputs';
import { __ } from '@wordpress/i18n';
import { formatDate } from '@/services/commonFunction';

const PublishingSection = ({ product, setProduct, handleChange }) => {
	const [isEditingVisibility, setIsEditingVisibility] = useState(false);
	const [isEditingStatus, setIsEditingStatus] = useState(false);
	const visibilityRef = useRef<HTMLDivElement | null>(null);
	const [starFill, setStarFill] = useState(false);

	useEffect(() => {
		setStarFill(product.featured);
	}, []);

	useEffect(() => {
		setProduct((prev) => ({
			...prev,
			featured: starFill,
		}));
	}, [starFill]);

	const VISIBILITY_LABELS: Record<string, string> = {
		visible: __('Shop and search results', 'dc-woocommerce-multi-vendor'),
		catalog: __('Shop only', 'dc-woocommerce-multi-vendor'),
		search: __('Search results only', 'dc-woocommerce-multi-vendor'),
		hidden: __('Hidden', 'dc-woocommerce-multi-vendor'),
	};

	const STATUS_LABELS: Record<string, string> = {
		draft: __('Draft', 'dc-woocommerce-multi-vendor'),
		publish: __('Published', 'dc-woocommerce-multi-vendor'),
		pending: __('Submit', 'dc-woocommerce-multi-vendor'),
	};


	return (
		<CardComponent
			title={__('Publishing', 'dc-woocommerce-multi-vendor')}
			titleIcon="publish"
			desc="Manage your product’s visibility and publishing status."
			action={
				<>
					<label
						onClick={() => setStarFill((prev) => !prev)}
						style={{ cursor: 'pointer' }}
						className="field-wrapper"
					>
						{__('Featured product', 'dc-woocommerce-multi-vendor')}
						<i
							className={`star-icon ${starFill || product?.featured ? 'adminfont-star' : 'adminfont-star-o'}`}
						/>
					</label>
				</>
			}
		>
			<FormGroupWrapperComponent>
				<FormGroupComponent
					row
					label={__('Catalog Visibility', 'dc-woocommerce-multi-vendor')}
					htmlFor="catalog-visibility"
				>
					<div ref={visibilityRef}>
						<div className="catalog-visibility">
							{!isEditingVisibility && (
								<div
									onClick={() => {
										setIsEditingVisibility((prev) => !prev);
										setIsEditingStatus(false);
									}}
								>
									<span className="catalog-visibility-value">
										{
											VISIBILITY_LABELS[
												product.catalog_visibility
											]
										}
									</span>
									<i className="adminfont-arrow-down-up" />
								</div>
							)}
							{isEditingVisibility && (
								<SelectInput
									name="catalog_visibility"
									size="14rem"
									options={[
										{
											key: 'visible',
											value: 'visible',
											label: __(
												'Shop and search results',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											key: 'catalog',
											value: 'catalog',
											label: __(
												'Shop only',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											key: 'search',
											value: 'search',
											label: __(
												'Search results only',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											key: 'hidden',
											value: 'hidden',
											label: __('Hidden', 'dc-woocommerce-multi-vendor'),
										},
									]}
									value={product.catalog_visibility}
									onChange={(value) => {
										handleChange(
											'catalog_visibility',
											value
										);
										setIsEditingVisibility(false);
									}}
								/>
							)}
						</div>
					</div>
				</FormGroupComponent>
				<FormGroupComponent
					row
					label={__('Product Status', 'dc-woocommerce-multi-vendor')}
					htmlFor="status"
				>
					<div ref={visibilityRef}>
						<div className="catalog-visibility">
							{!isEditingStatus && (
								<div
									onClick={() => {
										setIsEditingStatus((prev) => !prev);
										setIsEditingVisibility(false);
									}}
								>
									<span className="catalog-visibility-value">
										{STATUS_LABELS[product.status]}
									</span>
									<i className="adminfont-arrow-down-up" />
								</div>
							)}
							{isEditingStatus && (
								<SelectInput
									name="status"
									wrapperClass="fit-content"
									options={[
										...(multivendorxAppLocalizer.current_user?.allcaps
											?.publish_products
											? [
													{
														key: 'publish',
														value: 'publish',
														label: __(
															'Published',
															'dc-woocommerce-multi-vendor'
														),
													},
												]
											: []),
										{
											key: 'draft',
											value: 'draft',
											label: __('Draft', 'dc-woocommerce-multi-vendor'),
										},
										{
											key: 'pending',
											value: 'pending',
											label: __('Submit', 'dc-woocommerce-multi-vendor'),
										},
									]}
									value={product.status}
									onChange={(value) => {
										handleChange('status', value);
										setIsEditingStatus(false);
									}}
								/>
							)}
						</div>
					</div>
				</FormGroupComponent>

				<FormGroupComponent
					row
					label={__('Cataloged at', 'dc-woocommerce-multi-vendor')}
					htmlFor="status"
				>
					<div className="catalog-visibility">
						<span className="catalog-visibility-value">
							{formatDate(product?.date_created)}
							{/* <i className="adminfont-arrow-down-up" /> */}
						</span>
					</div>
				</FormGroupComponent>
			</FormGroupWrapperComponent>
		</CardComponent>
	);
};

addFilter(
	'multivendorx_add_product_right_section',
	'multivendorx/publishing_section',
	(content, product, setProduct, handleChange) => {
		return (
			<>
				{content}
				<PublishingSection
					product={product}
					setProduct={setProduct}
					handleChange={handleChange}
				/>
			</>
		);
	},
	20
);
