/* global multivendorxAppLocalizer */
import React, { useState } from 'react';
import { ButtonInput } from '@zyra/inputs';
import { PopupComponent } from '@zyra/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import '../Popup/Popup.scss';

/** The page or feature the upgrade was asked from, shown first in the Pro popup. */
export interface ProFeature {
	title: string;
	description: string;
	icon?: string;
}

interface PopupProps {
	/** What the upgrade was asked from; the Pro popup names it first. */
	feature?: ProFeature;
	moduleName?: string;
	wooSetting?: string;
	wooLink?: string;
	confirmMode?: boolean;
	title?: string;
	confirmMessage?: string;
	confirmYesText?: string;
	confirmNoText?: string;
	onConfirm?: () => void;
	onCancel?: () => void;
	plugin?: string;
}

const formatModuleName = (name: string): string => {
	return name
		.split('-')
		.map((word) => word.charAt(0).toUpperCase() + word.slice(1))
		.join(' ');
};

const proPopupContent = {
	messages: [
		{
			icon: 'commission',
			text: __('Membership Rewards & Commission', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Charge your sellers a monthly or yearly membership fee to sell on your marketplace - predictable revenue every month.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'store-policy',
			text: __('Verified Stores Only', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Screen stores with document verification and approval - build a trusted marketplace from day one.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'marketplace',
			text: __('Diversified Marketplace', 'dc-woocommerce-multi-vendor'),
			des: __(
				' Enable bookings, subscriptions, and auctions to boost sales and engagement.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'store-inventory',
			text: __('Vacation Mode for Stores', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Stores can pause their stores temporarily with automatic buyer notifications - no missed messages.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'out-of-stock',
			text: __('Never Run Out of Stock', 'dc-woocommerce-multi-vendor'),
			des: __(
				' Real-time inventory tracking with automatic low-stock alerts keeps sellers prepared and buyers happy.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'notification',
			text: __('Autopilot Notifications', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Automatic emails and alerts for every order, refund, and payout - everyone stays in the loop.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'staff-manager',
			text: __('Staff Manager', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Empower stores to manage their team with role-based access and permissions.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'business-hours',
			text: __('Business Hours', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Let stores set their operating hours for better customer expectations.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'wholesale',
			text: __('Wholesale', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Enable bulk pricing and wholesale options to attract B2B buyers.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'paypal-marketplace',
			text: __('PayPal Marketplace', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Split payments automatically to stores via PayPal - seamless payouts.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'stripe-marketplace',
			text: __('Stripe Marketplace', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Instant vendor payouts with Stripe Connect - fast and secure.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'facilitator',
			text: __('Facilitator', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Manage complex commission structures with advanced calculation rules.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'user-network-icon',
			text: __('Franchises', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Create multi-location marketplace networks with centralized control.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			icon: 'franchises-module',
			text: __('Invoice & Packing Slip', 'dc-woocommerce-multi-vendor'),
			des: __(
				'Professional invoices and packing slips for every order - build trust and credibility.',
				'dc-woocommerce-multi-vendor'
			),
		},
	],
	btnLink: [
		{
			site: '1',
			price: '$299',
			link: 'https://multivendorx.com/cart/?add-to-cart=143434&variation_id=143443&attribute_pa_site-license=1-site-yearly&utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx',
		},
		{
			site: '3',
			price: '$399',
			link: 'https://multivendorx.com/cart/?add-to-cart=143434&variation_id=143445&attribute_pa_site-license=3-site-yearly&utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx',
		},
		{
			site: '10',
			price: '$499',
			link: 'https://multivendorx.com/cart/?add-to-cart=143434&variation_id=143440&attribute_pa_site-license=10-site-yearly&utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx',
		},
	],
};

/** The Pro plans the popup offers, cheapest first: sites, price and the add-to-cart link. */
export const LICENSES = proPopupContent.btnLink;

const ShowProPopup: React.FC<PopupProps> = (props) => {
	const [license, setLicense] = useState(proPopupContent.btnLink[0]);
	if (props.plugin) {
		const pluginData =
			typeof props.plugin === 'string'
				? {
						slug: props.plugin,
						pluginName: props.plugin.split('/')[0],
						pluginLink: `${multivendorxAppLocalizer.admin_url}plugins.php`,
					}
				: {
						slug: props.plugin.requiredPlugin,
						pluginName: props.plugin.pluginName || props.plugin.key,
						pluginLink:
							props.plugin.pluginLink ||
							`${multivendorxAppLocalizer.admin_url}plugins.php`,
					};

		return (
			<div className="popup-wrapper">
				<div className="popup-header">
					<i className={`adminfont-${pluginData.pluginName}`} />
				</div>
				<div className="popup-body">
					<div className="module-name">
						{sprintf(
							/* translators: %s: Plugin name. */
							__('Plugin Required: %s', 'dc-woocommerce-multi-vendor'),
							pluginData.pluginName
						)}
					</div>
					<div className="module-desc">
						{sprintf(
							/* translators: %s: Plugin name. */
							__(
								'This feature requires the "%s" plugin to be active.',
								'dc-woocommerce-multi-vendor'
							),
							pluginData.pluginName
						)}
					</div>
					<ButtonInput
						position="center"
						buttons={[
							{
								icon: 'eye',
								text: __('Activate Plugin', 'dc-woocommerce-multi-vendor'),
								onClick: () => {
									window.open(
										pluginData.pluginLink,
										'_blank'
									);
								},
							},
						]}
					/>
				</div>
			</div>
		);
	}
	return (
		<>
			{props.confirmMode ? (
				<div className="popup-confirm">
					<i className="popup-icon adminfont-suspended admin-badge red"></i>
					<div className="title">{props.title || 'Confirmation'}</div>
					<div className="desc">{props.confirmMessage}</div>
					<ButtonInput
						position="center"
						buttons={[
							{
								icon: 'close',
								text: props.confirmNoText || 'Cancel',
								color: 'red',
								onClick: props.onCancel,
							},
							{
								icon: 'delete',
								text: props.confirmYesText || 'Confirm',
								onClick: props.onConfirm,
							},
						]}
					/>
				</div>
			) : props.moduleName ? (
				<div className="popup-wrapper">
					<div className="popup-header">
						<i className={`adminfont-${props.moduleName}`} />
					</div>
					<div className="popup-body">
						<div className="module-name">
							{sprintf(
								/* translators: %s: Module name. */
								__('Activate %s', 'dc-woocommerce-multi-vendor'),
								formatModuleName(props.moduleName)
							)}
						</div>
						<div className="module-desc">
							{sprintf(
								/* translators: %s: Module name. */
								__(
									'This feature is currently unavailable. To activate it, please enable the %s',
									'dc-woocommerce-multi-vendor'
								),
								formatModuleName(props.moduleName)
							)}
						</div>

						<ButtonInput
							position="center"
							buttons={[
								{
									icon: 'eye',
									text: __('Enable Now', 'dc-woocommerce-multi-vendor'),
									onClick: () => {
										window.open(
											`${multivendorxAppLocalizer.admin_url}admin.php?page=multivendorx#&tab=settings&subtab=modules&module=${props.moduleName}`
										);
									},
								},
							]}
						/>
					</div>
				</div>
			) : (
				// The Pro upgrade popup: what was asked for, everything Pro adds, and the license picker with the buy
				// button, always in view. Same design as Notifima's, MooWoodle's and CatalogX's Pro popups.
				<div className="mvx-pro-popup">
					<div className="mvx-pro-popup-head">
						<span className="mvx-pro-popup-pill">
							<i
								className="adminfont-pro-tag"
								aria-hidden="true"
							/>
							{__('MultiVendorX Pro', 'dc-woocommerce-multi-vendor')}
						</span>
						<h2>
							{__(
								'Upgrade every marketplace needs',
								'dc-woocommerce-multi-vendor'
							)}
						</h2>
						<p>
							{__(
								'Recurring revenue for you, more ways for stores to sell, and operations that run themselves.',
								'dc-woocommerce-multi-vendor'
							)}
						</p>
						{props.feature && (
							<div className="mvx-pro-popup-feature">
								<span className="mvx-pro-popup-icon">
									<i
										className={`adminfont-${props.feature.icon ?? 'pro-tag'}`}
										aria-hidden="true"
									/>
								</span>
								<span>
									<strong>
										{sprintf(
											/* translators: %s: feature name, e.g. "Direct transactions". */
											__(
												'%s is included',
												'dc-woocommerce-multi-vendor'
											),
											props.feature.title
										)}
									</strong>
									{props.feature.description}
								</span>
								<i
									className="adminfont-check mvx-pro-popup-check"
									aria-hidden="true"
								/>
							</div>
						)}
					</div>
					<div className="mvx-pro-popup-body">
						<div className="mvx-pro-popup-label">
							{__('Everything in Pro', 'dc-woocommerce-multi-vendor')}
						</div>
						<ul>
							{proPopupContent.messages.map((message) => (
								<li key={message.text}>
									<span className="mvx-pro-popup-icon">
										<i
											className={`adminfont-${message.icon}`}
											aria-hidden="true"
										/>
									</span>
									<span>
										<strong>{message.text}</strong>
										<span>{message.des.trim()}</span>
									</span>
								</li>
							))}
						</ul>
					</div>
					<div className="mvx-pro-popup-foot">
						<label className="mvx-pro-popup-license">
							<span className="mvx-pro-popup-price">
								{license.price}
							</span>
							<select
								value={license.link}
								aria-label={__('License size', 'dc-woocommerce-multi-vendor')}
								onChange={(event) => {
									const chosen = proPopupContent.btnLink.find(
										(item) =>
											item.link === event.target.value
									);

									if (chosen) {
										setLicense(chosen);
									}
								}}
							>
								{proPopupContent.btnLink.map((item) => (
									<option key={item.link} value={item.link}>
										{sprintf(
											/* translators: %s: number of sites. */
											_n(
												'%s site',
												'%s sites',
												Number(item.site),
												'dc-woocommerce-multi-vendor'
											),
											item.site
										)}
									</option>
								))}
							</select>
							<span>{__('license', 'dc-woocommerce-multi-vendor')}</span>
						</label>
						<a
							className="mvx-pro-popup-buy"
							href={license.link}
							target="_blank"
							rel="noreferrer"
						>
							{__('Upgrade to Pro', 'dc-woocommerce-multi-vendor')}
							<i
								className="adminfont-arrow-right"
								aria-hidden="true"
							/>
						</a>
					</div>
				</div>
			)}
		</>
	);
};

/**
 * The Pro popup in its lightbox, as every "Upgrade to Pro" button opens it. With Pro active and a `moduleName`, it asks
 * to switch that module on instead.
 */
export const ProPopupDialog: React.FC<{
	onClose: () => void;
	moduleName?: string;
}> = ({ onClose, moduleName }) => (
	<PopupComponent
		position="lightbox"
		open
		onClose={onClose}
		width={46}
		height="auto"
	>
		<ShowProPopup moduleName={moduleName} />
	</PopupComponent>
);

export default ShowProPopup;
