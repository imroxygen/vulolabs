/* global multivendorxAppLocalizer */

import { useModules } from '@zyra/core';
import {
	ContainerComponent,
	ColumnComponent,
	ModuleGuardComponent,
	NavigatorComponent,
} from '@zyra/components';
import '../AdminDashboard/AdminDashboard.scss';
import { useState, useEffect } from 'react';
import { applyFilters } from '@wordpress/hooks';
import { fetchQueueCounts } from '../../services/queueCounts';
import { useLocation, Link } from 'react-router-dom';
import { __ } from '@wordpress/i18n';

if (!window.multivendorxCustomerStore) {
	window.multivendorxCustomerStore = {
		counts: {},
		listeners: [],
		setCount(id, count) {
			if (this.counts[id] === count) {
				return;
			}
			this.counts[id] = count;
			this.listeners.forEach((fn) => fn(this.counts));
		},
		subscribe(fn) {
			this.listeners.push(fn);
			return () => {
				this.listeners = this.listeners.filter((l) => l !== fn);
			};
		},
	};
}

const CustomersFeedback = () => {
	const [counts, setCounts] = useState<Record<string, number>>({});

	useEffect(() => {
		const store = window.multivendorxCustomerStore;

		// initial
		setCounts({ ...store.counts });

		// subscribe
		return store.subscribe((newCounts) => {
			setCounts({ ...newCounts });
		});
	}, []);

	useEffect(() => {
		const store = window.multivendorxCustomerStore;

		let apiConfigs: any[] = [];

		apiConfigs = applyFilters(
			'multivendorx_customer_api_configs',
			apiConfigs,
			{ multivendorxAppLocalizer }
		);

		fetchQueueCounts(apiConfigs, (id, count) => store.setCount(id, count));
	}, []);

	const { modules } = useModules();
	const location = new URLSearchParams(useLocation().hash.substring(1));

	const settingContent = applyFilters(
		'multivendorx_customers_tab',
		[]
	).filter((tab) => !tab.module || modules.includes(tab.module));

	const settingContentWithCounts = settingContent.map((tab) => ({
		...tab,
		content: {
			...tab.content,
			count: counts[tab.content.id] || 0,
		},
	}));

	const getForm = (tabId: string) => {
		return (
			applyFilters('multivendorx_customers_tab_content', null, {
				tabId,
			}) || <div />
		);
	};
	return (
		<>
			{settingContent.length > 0 ? (
				<NavigatorComponent
					settingContent={settingContentWithCounts}
					currentSetting={location.get('subtab') as string}
					getForm={getForm}
					prepareUrl={(subTab: string) =>
						`?page=multivendorx#&tab=customers&subtab=${subTab}`
					}
					multivendorxAppLocalizer={multivendorxAppLocalizer}
					Link={Link}
					variant={'card'}
					menuIcon={true}
					headerIcon="customer-service"
					headerTitle={__('Customer Support', 'dc-woocommerce-multi-vendor')}
					headerDescription={__(
						'Manage store reviews, support requests, financial transactions, and reported issues.',
						'dc-woocommerce-multi-vendor'
					)}
				/>
			) : (
				<ContainerComponent general>
					<ColumnComponent>
						<ModuleGuardComponent
							title={__(
								'Looks like customer support isn’t set up yet!',
								'dc-woocommerce-multi-vendor'
							)}
							desc={__(
								'Turn on a support module to start assisting your customers.',
								'dc-woocommerce-multi-vendor'
							)}
							buttonText={__('Enable Now', 'dc-woocommerce-multi-vendor')}
							buttonLink={`${multivendorxAppLocalizer.admin_dashboard_url}#&tab=settings&subtab=modules&module=customer-queries`}
						/>
					</ColumnComponent>
				</ContainerComponent>
			)}
		</>
	);
};

export default CustomersFeedback;
