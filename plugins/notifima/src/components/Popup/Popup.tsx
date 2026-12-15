import React, { useState } from 'react';
import { ButtonInput } from '@zyra/inputs';
import { __, sprintf } from '@wordpress/i18n';
import './Popup.scss';
import { UTM } from '../../services/links';

/** The page or feature the upgrade was asked from, shown first in the Pro popup. */
export interface ProFeature {
	title: string;
	description: string;
	icon?: string;
}

/** What zyra passes for a field whose `dependentPlugin` is missing. */
interface RequiredPlugin {
	plugin: string;
	name: string;
	link?: string;
}

interface PopupProps {
	moduleName?: string;
	settings?: string;
	plugin?: RequiredPlugin | string;
	feature?: ProFeature;
}

/** Everything Notifima Pro adds, in the order the popup lists it. Also listed by Settings → License (ProPitch). */
export const PRO_FEATURES = [
	{
		icon: 'double-opt-in',
		name: __('Double Opt-in', 'woocommerce-product-stock-alert'),
		desc: __(
			'Confirm every signup via email for cleaner lists and better deliverability.',
			'woocommerce-product-stock-alert'
		),
	},
	{
		icon: 'ban-spam-mail',
		name: __('Ban Spam Mail', 'woocommerce-product-stock-alert'),
		desc: __(
			'Keep your subscriber list clean from bots and unwanted registrations.',
			'woocommerce-product-stock-alert'
		),
	},
	{
		icon: 'form-recaptcha',
		name: __('reCAPTCHA Support', 'woocommerce-product-stock-alert'),
		desc: __(
			'Protect waitlists from bots with built-in reCAPTCHA support.',
			'woocommerce-product-stock-alert'
		),
	},
	{
		icon: 'subscription-dashboard',
		name: __('Subscription Dashboard', 'woocommerce-product-stock-alert'),
		desc: __(
			'View all requests and demand trends from one centralized place.',
			'woocommerce-product-stock-alert'
		),
	},
	{
		icon: 'subscription-details',
		name: __('Subscription Details', 'woocommerce-product-stock-alert'),
		desc: __(
			'See who subscribed, which products are in demand, and track activity.',
			'woocommerce-product-stock-alert'
		),
	},
	{
		icon: 'export-subscribers',
		name: __('Export Subscribers', 'woocommerce-product-stock-alert'),
		desc: __(
			'Download waitlist data anytime for reporting, marketing, or backup.',
			'woocommerce-product-stock-alert'
		),
	},
	{
		icon: 'mailchimp',
		name: __('Mailchimp Integration', 'woocommerce-product-stock-alert'),
		desc: __(
			'Auto-sync subscribers for targeted email campaigns and nurture flows.',
			'woocommerce-product-stock-alert'
		),
	},
	{
		icon: 'export-import-stock',
		name: __('Inventory Manager', 'woocommerce-product-stock-alert'),
		desc: __(
			'Edit stock in one table, and import or export it with a CSV.',
			'woocommerce-product-stock-alert'
		),
	},
];

/** License tiers: how many sites, the price, and the add-to-cart link. */
export const LICENSES = [
	{
		id: 'one',
		label: __('1 site', 'woocommerce-product-stock-alert'),
		price: '$49',
		link: `https://notifima.com/cart/?add-to-cart=699&variation_id=836&${UTM}`,
	},
	{
		id: 'three',
		label: __('3 sites', 'woocommerce-product-stock-alert'),
		price: '$69',
		link: `https://notifima.com/cart/?add-to-cart=699&variation_id=807&${UTM}`,
	},
	{
		id: 'ten',
		label: __('10 sites', 'woocommerce-product-stock-alert'),
		price: '$99',
		link: `https://notifima.com/cart/?add-to-cart=699&variation_id=808&${UTM}`,
	},
];

/**
 * The popup zyra's InputRenderer opens when a locked field (`proSetting`, `dependentPlugin`) is clicked, passed as the
 * `Popup` prop of `<InputRenderer>` (components/SettingsNavigator), and the one every "Upgrade to Pro" button opens.
 *
 * The `plugin` branch says which plugin is required (zyra passes `{ plugin, name, link }`). The default branch is the
 * upgrade prompt: what was asked for first, then everything Pro adds, with the license picker and buy button always in
 * view.
 */
const ShowProPopup: React.FC<PopupProps> = (props) => {
	const [license, setLicense] = useState(LICENSES[0]);

	if (props.plugin) {
		const required: RequiredPlugin =
			'string' === typeof props.plugin
				? { plugin: props.plugin, name: props.plugin }
				: props.plugin;

		return (
			<div className="popup-wrapper">
				<div className="popup-header">
					<i className={`adminfont-${required.plugin}`} />
				</div>
				<div className="popup-body">
					<div className="module-name">
						{sprintf(
							/* translators: %s: Plugin name. */
							__('Plugin required: %s', 'woocommerce-product-stock-alert'),
							required.name
						)}
					</div>
					<div className="module-desc">
						{sprintf(
							/* translators: %s: Plugin name. */
							__(
								'This feature requires the "%s" plugin to be active.',
								'woocommerce-product-stock-alert'
							),
							required.name
						)}
					</div>
					<ButtonInput
						position="center"
						buttons={[
							{
								icon: 'eye',
								text: required.link
									? __('Get the plugin', 'woocommerce-product-stock-alert')
									: __('Manage plugins', 'woocommerce-product-stock-alert'),
								onClick: () => {
									// Every admin page lives under /wp-admin/, so `plugins.php` resolves to its plugins screen.
									window.open(
										required.link || 'plugins.php',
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
		<div className="nf-pro-popup">
			<div className="nf-pro-popup-head">
				<span className="nf-pro-popup-pill">
					<i className="adminfont-pro-tag" aria-hidden="true" />
					{__('Notifima Pro', 'woocommerce-product-stock-alert')}
				</span>
				<h2>{__('Never miss another sale', 'woocommerce-product-stock-alert')}</h2>
				<p>
					{__(
						'Double opt-in, spam protection, subscriber insights, Mailchimp and a full inventory manager, in the admin you already use.',
						'woocommerce-product-stock-alert'
					)}
				</p>
				{props.feature && (
					<div className="nf-pro-popup-feature">
						<span className="nf-pro-popup-icon">
							<i
								className={`adminfont-${props.feature.icon ?? 'pro-tag'}`}
								aria-hidden="true"
							/>
						</span>
						<span>
							<strong>
								{sprintf(
									/* translators: %s: feature name, e.g. "Subscribers". */
									__('%s is included', 'woocommerce-product-stock-alert'),
									props.feature.title
								)}
							</strong>
							{props.feature.description}
						</span>
						<i
							className="adminfont-check nf-pro-popup-check"
							aria-hidden="true"
						/>
					</div>
				)}
			</div>
			<div className="nf-pro-popup-body">
				<div className="nf-pro-popup-label">
					{__('Everything in Pro', 'woocommerce-product-stock-alert')}
				</div>
				<ul>
					{PRO_FEATURES.map((feature) => (
						<li key={feature.name}>
							<span className="nf-pro-popup-icon">
								<i
									className={`adminfont-${feature.icon}`}
									aria-hidden="true"
								/>
							</span>
							<span>
								<strong>{feature.name}</strong>
								<span>{feature.desc}</span>
							</span>
						</li>
					))}
				</ul>
			</div>
			<div className="nf-pro-popup-foot">
				<label className="nf-pro-popup-license">
					<span className="nf-pro-popup-price">{license.price}</span>
					<select
						value={license.id}
						aria-label={__('License size', 'woocommerce-product-stock-alert')}
						onChange={(event) => {
							const chosen = LICENSES.find(
								(item) => item.id === event.target.value
							);

							if (chosen) {
								setLicense(chosen);
							}
						}}
					>
						{LICENSES.map((item) => (
							<option key={item.id} value={item.id}>
								{item.label}
							</option>
						))}
					</select>
					<span>{__('license', 'woocommerce-product-stock-alert')}</span>
				</label>
				<a
					className="nf-pro-popup-buy"
					href={license.link}
					target="_blank"
					rel="noreferrer"
				>
					{__('Upgrade to Pro', 'woocommerce-product-stock-alert')}
					<i className="adminfont-arrow-right" aria-hidden="true" />
				</a>
			</div>
		</div>
	);
};

export default ShowProPopup;
