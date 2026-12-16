import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	useBlockProps,
	BlockControls,
	AlignmentToolbar,
} from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	ToggleControl,
	SelectControl,
	ToolbarGroup,
} from '@wordpress/components';

// Local placeholder avatar for the editor preview - no remote request.
const PLACEHOLDER_AVATAR =
	'data:image/svg+xml;utf8,' +
	encodeURIComponent(
		'<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96"><rect width="96" height="96" fill="#dcdcde"/><circle cx="48" cy="38" r="18" fill="#a7aaad"/><path d="M14 90c3-22 20-34 34-34s31 12 34 34" fill="#a7aaad"/></svg>'
	);

registerBlockType('multivendorx/store-review', {
	attributes: {
		reviewsToShow: {
			type: 'number',
			default: 3,
		},
		showImages: {
			type: 'boolean',
			default: true,
		},
		showAdminReply: {
			type: 'boolean',
			default: true,
		},
		sortOrder: {
			type: 'string',
			default: 'DESC',
		},
	},

	edit: ({ attributes, setAttributes }) => {
		const { reviewsToShow, showImages, showAdminReply, sortOrder } =
			attributes;

		const blockProps = useBlockProps();

		return (
			<>
				<BlockControls>
					<ToolbarGroup>
						<AlignmentToolbar />
					</ToolbarGroup>
				</BlockControls>

				<InspectorControls>
					<PanelBody title={__('Review Settings')} initialOpen={true}>
						<RangeControl
							label={__('Number of Reviews to Show')}
							value={reviewsToShow}
							onChange={(value) =>
								setAttributes({ reviewsToShow: value })
							}
							min={1}
							max={10}
						/>

						<SelectControl
							label={__('Sort Order')}
							value={sortOrder}
							options={[
								{
									label: __('Newest First', 'dc-woocommerce-multi-vendor'),
									value: 'DESC',
								},
								{
									label: __('Oldest First', 'dc-woocommerce-multi-vendor'),
									value: 'ASC',
								},
							]}
							onChange={(value) =>
								setAttributes({ sortOrder: value })
							}
						/>

						<ToggleControl
							label={__('Show Images')}
							checked={showImages}
							onChange={() =>
								setAttributes({ showImages: !showImages })
							}
						/>

						<ToggleControl
							label={__('Show Admin Replies')}
							checked={showAdminReply}
							onChange={() =>
								setAttributes({
									showAdminReply: !showAdminReply,
								})
							}
						/>
					</PanelBody>
				</InspectorControls>

				<div {...blockProps}>
					<ul className="wc-block-review-list wc-block-components-review-list">
						{/* Review 1 - New Product */}
						<li
							className="wc-block-review-list-item__item wc-block-components-review-list-item__item wc-block-components-review-list-item__item--has-image"
							aria-hidden="false"
						>
							<div className="wc-block-review-list-item__info wc-block-components-review-list-item__info">
								<div className="wc-block-review-list-item__image wc-block-components-review-list-item__image">
									<img
										aria-hidden="true"
										alt=""
										src={PLACEHOLDER_AVATAR}
									/>
								</div>

								<div className="wc-block-review-list-item__meta wc-block-components-review-list-item__meta">
									<div
										id="review-1"
										aria-label={__(
											'new product Rated 4 out of 5',
											'dc-woocommerce-multi-vendor'
										)}
										className="wc-block-review-list-item__rating wc-block-components-review-list-item__rating"
									>
										<div
											aria-hidden="true"
											className="wc-block-review-list-item__rating__stars wc-block-components-review-list-item__rating__stars wc-block-review-list-item__rating__stars--4"
											role="img"
										>
											<span style={{ width: '80%' }}>
												{__('Rated', 'dc-woocommerce-multi-vendor')}{' '}
												<strong className="rating">
													4
												</strong>{' '}
												{__('out of 5', 'dc-woocommerce-multi-vendor')}
											</span>
										</div>
									</div>

									<div className="wc-block-review-list-item__product wc-block-components-review-list-item__product">
										<a
											href="http://localhost:8889/product/new-product/"
											aria-labelledby="review-1"
										>
											{__('new product', 'dc-woocommerce-multi-vendor')}
										</a>
									</div>

									<div className="wc-block-review-list-item__author wc-block-components-review-list-item__author">
										{__('admin', 'dc-woocommerce-multi-vendor')}
									</div>

									<time
										className="wc-block-review-list-item__published-date wc-block-components-review-list-item__published-date"
										dateTime="2026-03-05T13:47:31"
									>
										{__('March 5, 2026', 'dc-woocommerce-multi-vendor')}
									</time>
								</div>
							</div>

							<div className="wc-block-review-list-item__text wc-block-components-review-list-item__text">
								<div>
									<div>
										<p>{__('dd', 'dc-woocommerce-multi-vendor')}</p>
									</div>
								</div>
							</div>
						</li>

						{/* Review 2 - Hat */}
						<li
							className="wc-block-review-list-item__item wc-block-components-review-list-item__item wc-block-components-review-list-item__item--has-image"
							aria-hidden="false"
						>
							<div className="wc-block-review-list-item__info wc-block-components-review-list-item__info">
								<div className="wc-block-review-list-item__image wc-block-components-review-list-item__image">
									<img
										aria-hidden="true"
										alt=""
										src={PLACEHOLDER_AVATAR}
									/>
								</div>

								<div className="wc-block-review-list-item__meta wc-block-components-review-list-item__meta">
									<div
										id="review-2"
										aria-label={__(
											'Hat Rated 4 out of 5',
											'dc-woocommerce-multi-vendor'
										)}
										className="wc-block-review-list-item__rating wc-block-components-review-list-item__rating"
									>
										<div
											aria-hidden="true"
											className="wc-block-review-list-item__rating__stars wc-block-components-review-list-item__rating__stars wc-block-review-list-item__rating__stars--4"
											role="img"
										>
											<span style={{ width: '80%' }}>
												{__('Rated', 'dc-woocommerce-multi-vendor')}{' '}
												<strong className="rating">
													4
												</strong>{' '}
												{__('out of 5', 'dc-woocommerce-multi-vendor')}
											</span>
										</div>
									</div>

									<div className="wc-block-review-list-item__product wc-block-components-review-list-item__product">
										<a
											href="http://localhost:8889/product/hat/"
											aria-labelledby="review-2"
										>
											{__('Hat', 'dc-woocommerce-multi-vendor')}
										</a>
									</div>

									<div className="wc-block-review-list-item__author wc-block-components-review-list-item__author">
										{__('admin', 'dc-woocommerce-multi-vendor')}
									</div>

									<time
										className="wc-block-review-list-item__published-date wc-block-components-review-list-item__published-date"
										dateTime="2026-03-02T13:52:43"
									>
										{__('March 2, 2026', 'dc-woocommerce-multi-vendor')}
									</time>
								</div>
							</div>

							<div className="wc-block-review-list-item__text wc-block-components-review-list-item__text">
								<div>
									<div>
										<p>{__('dgdggdd', 'dc-woocommerce-multi-vendor')}</p>
									</div>
								</div>
							</div>
						</li>

						{/* Review 3 - T-shirt (New Static Review) */}
						<li
							className="wc-block-review-list-item__item wc-block-components-review-list-item__item wc-block-components-review-list-item__item--has-image"
							aria-hidden="false"
						>
							<div className="wc-block-review-list-item__info wc-block-components-review-list-item__info">
								<div className="wc-block-review-list-item__image wc-block-components-review-list-item__image">
									<img
										aria-hidden="true"
										alt=""
										src={PLACEHOLDER_AVATAR}
									/>
								</div>

								<div className="wc-block-review-list-item__meta wc-block-components-review-list-item__meta">
									<div
										id="review-3"
										aria-label={__(
											'T-shirt Rated 5 out of 5',
											'dc-woocommerce-multi-vendor'
										)}
										className="wc-block-review-list-item__rating wc-block-components-review-list-item__rating"
									>
										<div
											aria-hidden="true"
											className="wc-block-review-list-item__rating__stars wc-block-components-review-list-item__rating__stars wc-block-review-list-item__rating__stars--5"
											role="img"
										>
											<span style={{ width: '100%' }}>
												{__('Rated', 'dc-woocommerce-multi-vendor')}{' '}
												<strong className="rating">
													5
												</strong>{' '}
												{__('out of 5', 'dc-woocommerce-multi-vendor')}
											</span>
										</div>
									</div>

									<div className="wc-block-review-list-item__product wc-block-components-review-list-item__product">
										<a aria-labelledby="review-3">
											{__('T-shirt', 'dc-woocommerce-multi-vendor')}
										</a>
									</div>

									<div className="wc-block-review-list-item__author wc-block-components-review-list-item__author">
										{__('johndoe', 'dc-woocommerce-multi-vendor')}
									</div>

									<time
										className="wc-block-review-list-item__published-date wc-block-components-review-list-item__published-date"
										dateTime="2026-03-10T09:15:22"
									>
										{__('March 10, 2026', 'dc-woocommerce-multi-vendor')}
									</time>
								</div>
							</div>

							<div className="wc-block-review-list-item__text wc-block-components-review-list-item__text">
								<div>
									<div>
										<p>
											{__(
												'Great quality t-shirt, fits perfectly and the material is super comfortable! Highly recommended.',
												'dc-woocommerce-multi-vendor'
											)}
										</p>
									</div>
								</div>
							</div>
						</li>
					</ul>
				</div>
			</>
		);
	},

	save: ({ attributes }) => {
		const { reviewsToShow, showImages, showAdminReply, sortOrder } =
			attributes;
		const blockProps = useBlockProps.save();

		return (
			<div
				{...blockProps}
				className="multivendorx-review-list"
				data-reviews-to-show={reviewsToShow}
				data-show-images={showImages}
				data-show-admin-reply={showAdminReply}
				data-sort-order={sortOrder}
			/>
		);
	},
});
