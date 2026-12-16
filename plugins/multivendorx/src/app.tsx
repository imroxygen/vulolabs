/* global multivendorxAppLocalizer */
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useEffect, useState } from 'react';
import { FormGroupComponent, FormGroupWrapperComponent, PopupComponent, NoticeComponent, TourComponent, HeaderComponent } from '@zyra/components';
import { TaskExecutorInput } from '@zyra/inputs';

import Brand from './assets/images/multivendorx-logo.png';
import { searchIndex, SearchItem } from './searchIndex';
import { __ } from '@wordpress/i18n';
import { getTourSteps } from './components/Tour/Tours';
import NotificationTabContent from './components/Notifications/HeaderNotifications';
import './routeRegistry';
import './routes';
// The admin's look (design system, tables, settings). Only the admin app loads it; the store dashboard doesn't.
import './styles/admin.scss';
// Registers the `builderform-email` settings field, which zyra 1.0.65 no longer registers itself.
import './components/Settings/Notification/EmailTemplateField';

// Auto-load all modules src folder.
const modulesContext = require.context(
	'../modules',
	true,
	/\/src\/index\.(ts|tsx)$/
);

modulesContext.keys().forEach(modulesContext);

localStorage.setItem('force_multivendorx_context_reload', 'true');

const Route = () => {
	const location = useLocation();
	const navigate = useNavigate();
	const [routes, setRoutes] = useState([...window.MULTIVENDORX_ROUTES]);

	useEffect(() => {
		const complianceStore = window.multivendorxComplianceStore;
		const approvalStore = window.multivendorxStore;
		const commissions = window.multivendorxCommissionStore;
		const customers = window.multivendorxCustomerStore;

		const unsubscribeCompliance = complianceStore?.subscribe((counts) => {
			const el = document.querySelector(
				`.multivendorx-count[data-tab="compliance"]`
			);
			if (!el) {
				return;
			}
			let value = counts || 0;
			if (typeof value === 'object') {
				value = Object.values(value).reduce((sum, v) => sum + v, 0);
			}
			el.innerText = value;
		});

		const unsubscribeApproval = approvalStore?.subscribe((counts) => {
			const el = document.querySelector(
				`.multivendorx-count[data-tab="approval-queue"]`
			);
			if (!el) {
				return;
			}
			let value = counts || 0;
			if (typeof value === 'object') {
				value = Object.values(value).reduce((sum, v) => sum + v, 0);
			}
			el.innerText = value;
		});

		const unsubscribeCommissions = commissions?.subscribe((counts) => {
			const el = document.querySelector(
				`.multivendorx-count[data-tab="commissions"]`
			);
			if (!el) {
				return;
			}
			let value = counts || 0;
			if (typeof value === 'object') {
				value = Object.values(value).reduce((sum, v) => sum + v, 0);
			}
			el.innerText = value;
		});

		const unsubscribeCustomers = customers?.subscribe((counts) => {
			const el = document.querySelector(
				`.multivendorx-count[data-tab="customers"]`
			);
			if (!el) {
				return;
			}
			let value = counts || 0;
			if (typeof value === 'object') {
				value = Object.values(value).reduce((sum, v) => sum + v, 0);
			}
			el.innerText = value;
		});

		return () => {
			unsubscribeCompliance && unsubscribeCompliance();
			unsubscribeApproval && unsubscribeApproval();
			unsubscribeCommissions && unsubscribeCommissions();
			unsubscribeCustomers && unsubscribeCustomers();
		};
	}, [routes]);

	useEffect(() => {
		const updateRoutes = () => {
			setRoutes([...window.MULTIVENDORX_ROUTES]);
		};

		window.addEventListener('multivendorx-routes', updateRoutes);

		return () =>
			window.removeEventListener('multivendorx-routes', updateRoutes);
	}, []);

	const tab = new URLSearchParams(location.hash).get('tab') || 'dashboard';
	const route = routes.find((r) => r.tab === tab);
	const Component = route?.component;

	if (!Component) {
		return null;
	}

	return (
		<Component
			id={tab}
			location={location}
			navigate={navigate}
			Link={Link}
		/>
	);
};

const App = () => {
	const currentTabParams = new URLSearchParams(useLocation().hash);
	const [openFeaturePopup, setOpenFeaturePopup] = useState(false);
	const [results, setResults] = useState<SearchItem[]>([]);
	const [activeModal, setActiveModal] = useState<string | null>(null);
	const [dummyOwners,setDummyOwners] = useState<any[]>([]);

	const handleOpenFeaturePopup = () => {
		setOpenFeaturePopup(true);
	};
	const handleCloseFeaturePopup = () => {
		setOpenFeaturePopup(false);
	};

	// Highlight active tab in sidebar
	useEffect(() => {
		document
			.querySelectorAll('#toplevel_page_multivendorx>ul>li>a')
			.forEach((menuItem) => {
				const menuItemUrl = new URL(
					(menuItem as HTMLAnchorElement).href
				);
				const menuItemHashParams = new URLSearchParams(
					menuItemUrl.hash.substring(1)
				);

				if (menuItem.parentNode) {
					(menuItem.parentNode as HTMLElement).classList.remove(
						'current'
					);
				}
				if (
					menuItemHashParams.get('tab') ===
					currentTabParams.get('tab')
				) {
					(menuItem.parentNode as HTMLElement).classList.add(
						'current'
					);
				}
			});
	}, [currentTabParams]);

	const handleQueryUpdate = ({
		searchValue,
		searchAction,
	}: {
		searchValue: string;
		searchAction?: string;
	}) => {
		if (!searchValue.trim()) {
			setResults([]);
			return;
		}

		const lower = searchValue.toLowerCase();

		const filtered = searchIndex.filter((item) => {
			// Ignore action if "all"
			if (
				searchAction &&
				searchAction !== 'all' &&
				item.tab !== searchAction
			) {
				return false;
			}

			return (
				item.name?.toLowerCase().includes(lower) ||
				item.desc?.toLowerCase().includes(lower)
			);
		});

		setResults(filtered);
	};

	const handleResultClick = (item: SearchItem) => {
		window.location.hash = item.link;
	};

	const profileItems = [
		{
			title: __("What's New", 'dc-woocommerce-multi-vendor'),
			icon: 'new',
			link: 'https://multivendorx.com/release/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx',
			targetBlank: true,
		},
		{
			title: __('Get Support', 'dc-woocommerce-multi-vendor'),
			icon: 'customer-support',
			link: 'https://multivendorx.com/support-forum/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx',
			targetBlank: true,
		},
		{
			title: __('Community', 'dc-woocommerce-multi-vendor'),
			icon: 'global-community',
			link: 'https://multivendorx.com/community/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx',
			targetBlank: true,
		},
		{
			title: __('Documentation', 'dc-woocommerce-multi-vendor'),
			icon: 'knowledgebase',
			link: 'https://multivendorx.com/docs/knowledgebase/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx',
			targetBlank: true,
		},
		{
			title: __('Request a Feature', 'dc-woocommerce-multi-vendor'),
			icon: 'blocks',
			link: 'https://github.com/multivendorx/multivendorx/issues',
			targetBlank: true,
		},
		{
			title: __('Import Dummy Data', 'dc-woocommerce-multi-vendor'),
			icon: 'export',
			action: handleOpenFeaturePopup,
		},
	];
	const bannerItem = [
		__(
			'<b>Earn from store memberships:</b> Create paid plans and charge stores to join or access special features on your marketplace.',
			'dc-woocommerce-multi-vendor'
		),
		__(
			'<b>Automatic tax invoices:</b> Generate clear invoices for orders, commissions, and payouts so your records stay organized.',
			'dc-woocommerce-multi-vendor'
		),
		__(
			'<b>Franchise marketplaces:</b> Let partners operate their own local version of your marketplace under your brand.',
			'dc-woocommerce-multi-vendor'
		),
		__(
			'<b>Earn recurring income:</b> Allow stores to sell subscription products and generate regular monthly or yearly revenue.',
			'dc-woocommerce-multi-vendor'
		),
		__(
			'<b>Sell services and bookings:</b> Let stores accept bookings for services, appointments, rentals, or experiences.',
			'dc-woocommerce-multi-vendor'
		),
		__(
			'<b>Create a rental marketplace:</b> Allow products to be rented for specific dates instead of being purchased permanently.',
			'dc-woocommerce-multi-vendor'
		),
		__(
			'<b>Verified stores:</b> Verify store identities using documents and badges to help customers trust your marketplace.',
			'dc-woocommerce-multi-vendor'
		),
		__(
			'<b>Vacation mode for stores:</b> Stores can temporarily pause orders during holidays while keeping their products visible.',
			'dc-woocommerce-multi-vendor'
		),
	];
	const utilityListWithTab = [
		{
			toggleIcon: 'notification',
			tooltipName: __('Notifications', 'dc-woocommerce-multi-vendor'),
			tabs: [
				{
					id: 'notifications',
					label: __('Notifications', 'dc-woocommerce-multi-vendor'),
					icon: 'notification',
					content: <NotificationTabContent type="notification" />,
					footer: {
						url: '?page=multivendorx#&tab=notifications&subtab=notifications',
						icon: 'adminfont-eye',
						text: __('View all notifications', 'dc-woocommerce-multi-vendor'),
					},
				},
				{
					id: 'activities',
					label: __('Activities', 'dc-woocommerce-multi-vendor'),
					icon: 'storefront',
					content: <NotificationTabContent type="activity" />,
					footer: {
						url: '?page=multivendorx#&tab=notifications&subtab=activities',
						icon: 'adminfont-eye',
						text: __('View all activities', 'dc-woocommerce-multi-vendor'),
					},
				},
			],
		},
	];

	const utilityList = [
		{
			toggleIcon: 'admin-icon adminfont-user-circle',
			tooltipName: __('Support', 'dc-woocommerce-multi-vendor'),
			tooltipPosition: 'bottom-right',
			items: profileItems,
		},
	];

	const isBannerDismissed = !!multivendorxAppLocalizer.is_data_populated || localStorage.getItem('banner_dismissed') === 'true';

	useEffect(() => {
		const handler = (e: any) => {
			if (e.detail?.type === 'open_modal') {
				setActiveModal(e.detail.key);
			}
		};

		window.addEventListener('multivendorx:action', handler);

		return () => {
			window.removeEventListener('multivendorx:action', handler);
		};
	}, []);

	return (
		<>
			<HeaderComponent
				brandImg={Brand}
				results={results}
				search={{
					placeholder: __('Search...', 'dc-woocommerce-multi-vendor'),
					options: [
						{
							value: 'all',
							label: __('Modules & Settings', 'dc-woocommerce-multi-vendor'),
						},
						{
							value: 'modules',
							label: __('Modules', 'dc-woocommerce-multi-vendor'),
						},
						{
							value: 'settings',
							label: __('Settings', 'dc-woocommerce-multi-vendor'),
						},
					],
				}}
				onQueryUpdate={handleQueryUpdate}
				onResultClick={handleResultClick}
				free={multivendorxAppLocalizer.freeVersion}
				pro={multivendorxAppLocalizer.pro_data.version}
				utilityList={utilityList}
				utilityListWithTab={utilityListWithTab}
			/>

			<PopupComponent
				open={openFeaturePopup}
				onClose={handleCloseFeaturePopup}
				width={31.25}
				height={50}
				className="popup-drawer"
				header={{
					icon: 'database',
					title: __('Import Dummy Data', 'dc-woocommerce-multi-vendor'),
					description: __(
						'Get a hands-on feel of your marketplace in minutes.',
						'dc-woocommerce-multi-vendor'
					),
				}}
			>
				<FormGroupWrapperComponent>
					<FormGroupComponent
						label={__('Import Dummy Data', 'dc-woocommerce-multi-vendor')}
					></FormGroupComponent>
					<div className="desc">
						{__(
							'Get a hands-on feel of your marketplace in minutes. Import demo stores, store owners, products, and commission data to see how everything works together.',
							'dc-woocommerce-multi-vendor'
						)}
						<b>{__('Important:', 'dc-woocommerce-multi-vendor')} </b>
						{__(
							'Delete all demo data before going live so your real marketplace data stays clean and reliable.',
							'dc-woocommerce-multi-vendor'
						)}
					</div>
					<TaskExecutorInput
						buttonText={__('Import Dummy Data', 'dc-woocommerce-multi-vendor')}
						apilink="dummy-data"
						interval={1000}
						multivendorxAppLocalizer={multivendorxAppLocalizer}
						successMessage={__(
							'Dummy data imported successfully!',
							'dc-woocommerce-multi-vendor'
						)}
						failureMessage={__(
							'Failed to import dummy data.',
							'dc-woocommerce-multi-vendor'
						)}
						tasks={[
							{
								action: 'import_store_owners',
								message: __(
									'Importing store owners...',
									'dc-woocommerce-multi-vendor'
								),
								successMessage: __(
									'Store owners imported',
									'dc-woocommerce-multi-vendor'
								),
								failureMessage: __(
									'Failed to import store owners',
									'dc-woocommerce-multi-vendor'
								),
							},
							{
								action: 'import_stores',
								message: __(
									'Creating stores...',
									'dc-woocommerce-multi-vendor'
								),
								successMessage: __(
									'Stores created',
									'dc-woocommerce-multi-vendor'
								),
								failureMessage: __(
									'Failed to create stores',
									'dc-woocommerce-multi-vendor'
								),
							},
							{
								action: 'import_products',
								message: __(
									'Importing products...',
									'dc-woocommerce-multi-vendor'
								),
								successMessage: __(
									'Products imported',
									'dc-woocommerce-multi-vendor'
								),
								failureMessage: __(
									'Failed to import products',
									'dc-woocommerce-multi-vendor'
								),
							},
							{
								action: 'import_commissions',
								message: __(
									'Creating commissions...',
									'dc-woocommerce-multi-vendor'
								),
								successMessage: __(
									'Commissions created',
									'dc-woocommerce-multi-vendor'
								),
								failureMessage: __(
									'Failed to create commissions',
									'dc-woocommerce-multi-vendor'
								),
							},
							{
								action: 'import_orders',
								message: __(
									'Creating orders...',
									'dc-woocommerce-multi-vendor'
								),
								successMessage: __(
									'Orders created',
									'dc-woocommerce-multi-vendor'
								),
								failureMessage: __(
									'Failed to create orders',
									'dc-woocommerce-multi-vendor'
								),
							},
							{
								action: 'import_reviews',
								message: __(
									'Creating reviews...',
									'dc-woocommerce-multi-vendor'
								),
								successMessage: __(
									'Reviews created',
									'dc-woocommerce-multi-vendor'
								),
								failureMessage: __(
									'Failed to create reviews',
									'dc-woocommerce-multi-vendor'
								),
							},
						]}
						onTaskComplete={(task, response: any) => {
							if (task.action === 'import_store_owners') {
								setDummyOwners(response.data);
							}
						}}
						onError={(error) => {
							console.error('Import failed', error);
						}}
					/>
					{dummyOwners.length > 0 && (
						<div>
							<h3>Dummy Store Owners</h3>
							<ul>
								{dummyOwners.map((owner, index) => (
									<li key={index}>
										<strong>{owner.username}</strong> |
										Email: {owner.email} |
										Password: {owner.password}
									</li>
								))}
							</ul>
						</div>
					)}
				</FormGroupWrapperComponent>
			</PopupComponent>

			<TourComponent
				multivendorxAppLocalizer={multivendorxAppLocalizer}
				steps={getTourSteps(multivendorxAppLocalizer)}
			/>
			{!isBannerDismissed && (
				<NoticeComponent
					uniqueKey="banner"
					type="banner"
					validity="lifetime"
					displayPosition="banner"
					message={bannerItem}
					actionLabel="Upgrade Now"
					onAction={() => {
						window.location.href = multivendorxAppLocalizer.shop_url;
					}}
				/>
			)}

			{activeModal === 'migrate' && (
				<>
					<PopupComponent
						open={activeModal}
						onClose={() => setActiveModal(null)}
						width={31.25}
						height={50}
						className="popup-drawer"
						header={{
							icon: 'knowledgebase',
							title: __('Migration', 'dc-woocommerce-multi-vendor'),
							description: __(
								'Get a hands-on feel of your marketplace in minutes.',
								'dc-woocommerce-multi-vendor'
							),
						}}
					>
						<FormGroupWrapperComponent>
							<FormGroupComponent
								label={__('Migration', 'dc-woocommerce-multi-vendor')}
							></FormGroupComponent>
							<div className="desc">
								{multivendorxAppLocalizer.multivendor_plugin ||
									'No multivendor plugin active currently'}
							</div>
							<TaskExecutorInput
								buttonText={__('Import', 'dc-woocommerce-multi-vendor')}
								apilink="migration"
								interval={1000}
								multivendorxAppLocalizer={multivendorxAppLocalizer}
								successMessage={__(
									'Migrate successfully!',
									'dc-woocommerce-multi-vendor'
								)}
								failureMessage={__(
									'Failed to migrate.',
									'dc-woocommerce-multi-vendor'
								)}
								tasks={[
									{
										action: 'import_stores',
										message: __(
											'Creating stores...',
											'dc-woocommerce-multi-vendor'
										),
										successMessage: __(
											'Stores created',
											'dc-woocommerce-multi-vendor'
										),
										failureMessage: __(
											'Failed to create stores',
											'dc-woocommerce-multi-vendor'
										),
									},
									{
										action: 'import_products',
										message: __(
											'Importing products...',
											'dc-woocommerce-multi-vendor'
										),
										successMessage: __(
											'Products imported',
											'dc-woocommerce-multi-vendor'
										),
										failureMessage: __(
											'Failed to import products',
											'dc-woocommerce-multi-vendor'
										),
									},
								]}
							/>
						</FormGroupWrapperComponent>
					</PopupComponent>
				</>
			)}

			<Route />
		</>
	);
};

export default App;