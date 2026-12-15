import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { LICENSES, ProPopupDialog } from '../Popup/Popup';
import './free-vs-pro.scss';

interface Feature {
	name: string;
	free: boolean | string;
	pro: boolean | string;
}

interface Section {
	title: string;
	features: Feature[];
}
const sections: Section[] = [
	{
		title: __('Core features', 'woocommerce-catalog-enquiry'),
		features: [
			{
				name: __('Enquiry management', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Catalog mode', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Quotation management', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Wholesale pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Dynamic pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Live page builder', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Form builder', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
		],
	},
	{
		title: __('Blocks & shortcodes', 'woocommerce-catalog-enquiry'),
		features: [
			{
				name: __('Enquiry button', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Quote button', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Enquiry cart', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Quote cart', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Multi enquiry button', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Wholesale pricing block', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Dynamic pricing block', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Live page builder', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Form builder', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
		],
	},
	{
		title: __('Enquiry features', 'woocommerce-catalog-enquiry'),
		features: [
			{
				name: __('Flexible enquiry form display', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Product links in enquiry emails', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('WPML compatibility', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Custom enquiry form position', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Multi enquiry support', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Enquiry cart', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Enquiry email templates', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Form builder', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Enquiry management dashboard', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Combined selling and enquiry mode', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
		],
	},
	{
		title: __('Quotation features', 'woocommerce-catalog-enquiry'),
		features: [
			{
				name: __('Add to quote button', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Variable product support', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Universal quote access', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Cart to quote conversion', 'woocommerce-catalog-enquiry'),
				free: true,
				pro: true,
			},
			{
				name: __('Customizable quote button', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('PDF quote viewing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Custom thank you page', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Custom quote creation', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Quote acceptance and rejection', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Admin quote notifications', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('User quote management', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Quote expiration', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
		],
	},
	{
		title: __('Wholesale pricing', 'woocommerce-catalog-enquiry'),
		features: [
			{
				name: __('Wholesale customer role', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Show or hide retail prices', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Wholesale pricing fields', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Coupon restrictions for wholesalers', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Hide products without wholesale pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Global wholesale pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Minimum cart quantity', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Per-product minimum quantity', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Wholesale order form', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Percentage discounts', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Fixed amount discounts', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Per-user wholesale pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
		],
	},
	{
		title: __('Dynamic pricing', 'woocommerce-catalog-enquiry'),
		features: [
			{
				name: __('Role-based pricing rules', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Customer-specific pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Fixed pricing adjustments', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Discounts and markups', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Bulk pricing adjustments', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Quantity-based pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Replace product prices with markups', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Custom user roles', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Drag-and-drop rule priority', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Product-level pricing rules', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Multi-tier pricing', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
			{
				name: __('Category-based pricing rules', 'woocommerce-catalog-enquiry'),
				free: false,
				pro: true,
			},
		],
	},
];

/** Counts, for the hero: what Free includes, and how many more Pro adds on top. */
// A feature can be listed under more than one section (Form builder, Enquiry cart…); count it once.
const allFeatures = [
	...new Map(
		sections
			.flatMap((section) => section.features)
			.map((feature): [string, Feature] => [feature.name, feature])
	).values(),
];
const freeCount = allFeatures.filter((feature) => feature.free).length;
const proOnlyCount = allFeatures.length - freeCount;

/** A Free/Pro cell: a mark for sighted readers, and the words for screen readers. */
const Cell: React.FC<{ value: boolean | string; pro?: boolean }> = ({
	value,
	pro = false,
}) => {
	if ('string' === typeof value) {
		return <>{value}</>;
	}

	return value ? (
		<span className={`cx-fvp-yes${pro ? ' is-pro' : ''}`}>
			<i className="adminfont-check" aria-hidden="true" />
			<span className="screen-reader-text">
				{__('Included', 'woocommerce-catalog-enquiry')}
			</span>
		</span>
	) : (
		<span className="cx-fvp-no">
			<span aria-hidden="true">—</span>
			<span className="screen-reader-text">
				{__('Not included', 'woocommerce-catalog-enquiry')}
			</span>
		</span>
	);
};

/**
 * Dashboard → Free vs Pro (free sites only): what Pro adds, feature by feature. One upgrade button at the top and one
 * at the end, both opening the Pro popup (features, plans, buy) like every other upgrade button in CatalogX.
 */
const FreeVsProTab: React.FC = () => {
	const [open, setOpen] = useState(false);
	const lowestPrice = LICENSES[0]?.price;

	const upgradeButton = (className = '') => (
		<button
			type="button"
			className={`admin-btn cx-upgrade-btn cx-fvp-upgrade ${className}`.trim()}
			onClick={() => setOpen(true)}
		>
			<i className="adminfont-pro-tag" aria-hidden="true" />
			{__('Upgrade to Pro', 'woocommerce-catalog-enquiry')}
		</button>
	);

	return (
		<div className="cx-fvp">
			<section className="cx-fvp-hero">
				<div className="cx-fvp-hero-text">
					<span className="cx-fvp-pill">
						<i className="adminfont-pro-tag" aria-hidden="true" />
						{__('CatalogX Pro', 'woocommerce-catalog-enquiry')}
					</span>
					<h2>
						{__(
							'Everything in Free, plus quotations, wholesale selling and pricing rules',
							'woocommerce-catalog-enquiry'
						)}
					</h2>
					<p>
						{__(
							'Keep every product, enquiry and setting you have today. Pro adds an enquiry inbox, professional quotes and B2B selling on top.',
							'woocommerce-catalog-enquiry'
						)}
					</p>
					<div className="cx-fvp-hero-actions">
						{upgradeButton('is-large')}
						{lowestPrice && (
							<span className="cx-fvp-price">
								{sprintf(
									/* translators: %s: lowest Pro license price, e.g. $129. */
									__('Plans from %s', 'woocommerce-catalog-enquiry'),
									lowestPrice
								)}
							</span>
						)}
					</div>
					<p className="cx-fvp-guarantee">
						<i className="adminfont-security" aria-hidden="true" />
						{__('15-day money-back guarantee', 'woocommerce-catalog-enquiry')}
					</p>
				</div>
				<dl className="cx-fvp-stats">
					<div>
						<dt>{__('Included in Free', 'woocommerce-catalog-enquiry')}</dt>
						<dd>{freeCount}</dd>
					</div>
					<div className="is-pro">
						<dt>{__('More with Pro', 'woocommerce-catalog-enquiry')}</dt>
						<dd>+{proOnlyCount}</dd>
					</div>
				</dl>
			</section>

			<section
				className="cx-fvp-compare"
				aria-labelledby="cx-fvp-compare-title"
			>
				<header className="cx-fvp-compare-head">
					<h3 id="cx-fvp-compare-title">
						{__('Compare feature by feature', 'woocommerce-catalog-enquiry')}
					</h3>
					<p>
						{__(
							'Pro includes every Free feature. Rows marked Pro only are what you unlock.',
							'woocommerce-catalog-enquiry'
						)}
					</p>
				</header>
				<table className="cx-fvp-table">
					<thead>
						<tr>
							<th scope="col">
								<span className="screen-reader-text">
									{__('Feature', 'woocommerce-catalog-enquiry')}
								</span>
							</th>
							<th scope="col">{__('Free', 'woocommerce-catalog-enquiry')}</th>
							<th scope="col" className="is-pro">
								{__('Pro', 'woocommerce-catalog-enquiry')}
							</th>
						</tr>
					</thead>
					{sections.map((section) => {
						const added = section.features.filter(
							(feature) => !feature.free
						).length;

						return (
							<tbody key={section.title}>
								<tr className="cx-fvp-group">
									<th scope="rowgroup" colSpan={2}>
										{section.title}
										{added > 0 && (
											<span className="cx-fvp-added">
												{sprintf(
													/* translators: %d: number of features only in Pro. */
													__(
														'+%d with Pro',
														'woocommerce-catalog-enquiry'
													),
													added
												)}
											</span>
										)}
									</th>
									<td className="is-pro" aria-hidden="true" />
								</tr>
								{section.features.map((feature) => (
									<tr
										key={feature.name}
										className={
											feature.free ? '' : 'is-pro-only'
										}
									>
										<th scope="row">
											{feature.name}
											{!feature.free && (
												<span className="cx-fvp-tag">
													{__(
														'Pro only',
														'woocommerce-catalog-enquiry'
													)}
												</span>
											)}
										</th>
										<td>
											<Cell value={feature.free} />
										</td>
										<td className="is-pro">
											<Cell value={feature.pro} pro />
										</td>
									</tr>
								))}
							</tbody>
						);
					})}
				</table>
			</section>

			<section className="cx-fvp-cta">
				<div>
					<h3>
						{sprintf(
							/* translators: %d: number of features only in Pro. */
							__('Unlock all %d Pro features today', 'woocommerce-catalog-enquiry'),
							proOnlyCount
						)}
					</h3>
					<p>
						{__(
							'Every plan includes every Pro feature. Plans differ only in how many sites you activate.',
							'woocommerce-catalog-enquiry'
						)}
					</p>
				</div>
				{upgradeButton('is-light')}
			</section>

			{open && (
				<ProPopupDialog onClose={() => setOpen(false)} />
			)}
		</div>
	);
};

export default FreeVsProTab;
