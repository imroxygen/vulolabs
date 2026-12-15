/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';

import { getApiLink, useModules } from '@zyra/core';
import {
	ContainerComponent,
	ColumnComponent,
	ListComponent,
	NavigatorHeaderComponent,
} from '@zyra/components';
import { TableCard, TableRow, QueryProps, CategoryCount } from '@zyra/table';
import ViewCommission from './ViewCommission';
import ListGate from '../Popup/ListGate';
import useNoRecordsYet from '../Popup/useNoRecordsYet';
import { SAMPLE_COMMISSIONS, sampleCategoryCounts } from '../Popup/sampleRows';
import {
	downloadCSV,
	formatCurrency,
	formatDate,
	formatLocalDate,
	formatStatusLabel,
	getUrl,
} from '../../services/commonFunction';
type StoreOption = {
	label: string;
	value: number;
};

if (!window.multivendorxCommissionStore) {
	window.multivendorxCommissionStore = {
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

const Commission: React.FC = () => {
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [isLoading, setIsLoading] = useState(false);
	const [totalRows, setTotalRows] = useState<number>(0);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [categoryCounts, setCategoryCounts] = useState<
		CategoryCount[] | null
	>(null);
	const [store, setStore] = useState<StoreOption[] | null>(null);
	const [viewCommission, setViewCommission] = useState(false);
	const [selectedCommissionId, setSelectedCommissionId] = useState<
		number | string | null
	>(null);
	const { modules } = useModules();

	const handleSingleAction = (action: string, row) => {
		if (!row.id) {
			return;
		}
		axios({
			method: 'POST',
			url: getApiLink(multivendorxAppLocalizer, `commissions/${row.order_id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: { action, order_id: row.order_id },
		})
			.then(() => {
				doRefreshTableData({});
			})
			.catch(console.error);
	};

	useEffect(() => {
		axios
			.get(getApiLink(multivendorxAppLocalizer, 'stores'), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: { options: true },
			})
			.then((response) => {
				const options = (response.data || []).map((store) => ({
					label: store.store_name,
					value: store.id,
				}));

				setStore(options);
				setIsLoading(false);
			})
			.catch(() => {
				setStore([]);
				setIsLoading(false);
			});
	}, []);

	const rawHeaders = {
		order_info: {
			label: __('Order', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			width: 40,
			titleLinkKey: 'order_link',
			descriptionKey: 'order_descriptions',
			badgesKey: 'order_badges',
		},
		commission_summary: {
			label: __('Commission Summary', 'dc-woocommerce-multi-vendor'),
			width: 20,
			render: (row) => {
				const earningItems = [
					{
						title: 'Store Earning',
						display: true,
						value: formatCurrency(row.store_earning),
					},
					{
						title: 'Shipping Amount',
						display: modules.includes('store-shipping'),
						value: '+' + formatCurrency(row.shipping_amount),
					},
					{
						title: 'Tax Amount',
						display: multivendorxAppLocalizer.taxes_enabled === 'yes',
						value: '+' + formatCurrency(row.tax_amount),
					},
					{
						title: 'Gateway Fee',
						display: modules.includes('payment-gateway-charge'),
						value: '-' + formatCurrency(row.gateway_fee),
					},
					{
						title: 'Marketplace Commission',
						display: true,
						value: '-' + formatCurrency(row.marketplace_commission),
					},
					{
						title: 'Store Discount',
						display: Number(row.store_discount) !== 0,
						value: '-' + formatCurrency(row.store_discount),
					},
					{
						title: 'Admin Discount',
						display: Number(row.admin_discount) !== 0,
						value: formatCurrency(row.admin_discount),
					},
				].filter((item) => item.display !== false);

				return (
					// Same markup zyra's `type: 'labeled'` cell renders, for a
					// value that needs a custom component.
					<div className="admin-labeled-cell">
						<span className="admin-labeled-cell-label">
							{__('Commission Summary', 'dc-woocommerce-multi-vendor')}
						</span>
						<ListComponent
							className="price-list"
							items={earningItems}
						/>
					</div>
				);
			},
		},
		total_order_amount: {
			label: __('Order Amount', 'dc-woocommerce-multi-vendor'),
			isSortable: true,
			type: 'labeled',
			valueType: 'currency',
		},
		action: {
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			type: 'action',
			actions: [
				{
					label: __('View Commission', 'dc-woocommerce-multi-vendor'),
					icon: 'eye',
					onClick: (row) => {
						setSelectedCommissionId(row.id);
						setViewCommission(true);
					},
				},
				{
					label: __('Regenerate Commission', 'dc-woocommerce-multi-vendor'),
					icon: 'refresh',
					onClick: (row) => {
						handleSingleAction('regenerate', row);
					},
				},
			],
		},
	};

	const headers = Object.fromEntries(
		Object.entries(rawHeaders).filter(
			([_, config]) => config.condition !== false
		)
	);

	// The table folds most fields into the `order_info`/`commission_summary`
	// info columns, so CSV export lists its columns explicitly instead of
	// reusing `headers` — anything with `tableDisplay: false` here would
	// still render an (unfiltered) extra <td> in every table row, since
	// zyra's Table only applies that flag to the <thead>, not the body.
	const rawCsvHeaders = {
		id: { label: __('ID', 'dc-woocommerce-multi-vendor') },
		order_id: { label: __('Order', 'dc-woocommerce-multi-vendor') },
		store_name: { label: __('Store Name', 'dc-woocommerce-multi-vendor') },
		total_order_amount: { label: __('Order Amount', 'dc-woocommerce-multi-vendor') },
		store_payable: { label: __('Store Earning', 'dc-woocommerce-multi-vendor') },
		marketplace_payable: {
			label: __('Marketplace Earning', 'dc-woocommerce-multi-vendor'),
		},
		status: { label: __('Status', 'dc-woocommerce-multi-vendor') },
		tax_amount: {
			label: __('Tax Amount', 'dc-woocommerce-multi-vendor'),
			condition: multivendorxAppLocalizer.taxes_enabled === 'yes',
		},
		shipping_tax_amount: {
			label: __('Shipping Tax', 'dc-woocommerce-multi-vendor'),
			condition: modules.includes('store-shipping'),
		},
		shipping_amount: {
			label: __('Shipping Amount', 'dc-woocommerce-multi-vendor'),
			condition: modules.includes('store-shipping'),
		},
		platform_fee: {
			label: __('Platform Fee', 'dc-woocommerce-multi-vendor'),
			condition: modules.includes('marketplace-fee'),
		},
		facilitator_fee: {
			label: __('Facilitator Fee', 'dc-woocommerce-multi-vendor'),
			condition: modules.includes('facilitator'),
		},
		gateway_fee: {
			label: __('Gateway Fee', 'dc-woocommerce-multi-vendor'),
			condition: modules.includes('payment-gateway-charge'),
		},
		created_at: { label: __('Date', 'dc-woocommerce-multi-vendor') },
	};

	const csvHeaders = Object.fromEntries(
		Object.entries(rawCsvHeaders).filter(
			([_, config]) => config.condition !== false
		)
	);

	const doRefreshTableData = (query: QueryProps) => {
		setIsLoading(true);

		axios
			.get(getApiLink(multivendorxAppLocalizer, 'commissions'), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: buildCommissionQueryParams(query),
			})
			.then((response) => {
				const items = response.data || [];
				const ids = items.map((item) => {
					return item.id;
				});
				setRowIds(ids);

				setRows(items);
				window.multivendorxCommissionStore?.setCount(
					'unpaid',
					Number(response.headers['x-wp-status-unpaid']) || 0
				);
				setCategoryCounts([
					{
						value: 'all',
						label: __('All', 'dc-woocommerce-multi-vendor'),
						count: Number(response.headers['x-wp-total']) || 0,
					},
					{
						value: 'paid',
						label: __('Paid', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-paid']) || 0,
					},
					{
						value: 'unpaid',
						label: __('Unpaid', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-unpaid']) || 0,
					},
					{
						value: 'refunded',
						label: __('Refunded', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-refunded']) ||
							0,
					},
					{
						value: 'partially_refunded',
						label: __('Partially Refunded', 'dc-woocommerce-multi-vendor'),
						count:
							Number(
								response.headers[
								'x-wp-status-partially-refunded'
								]
							) || 0,
					},
					{
						value: 'cancelled',
						label: __('Cancelled', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-cancelled']) ||
							0,
					},
				]);
				setTotalRows(Number(response.headers['x-wp-total']) || 0);
				setIsLoading(false);
			})
			.catch((error) => {
				setRows([]);
				setTotalRows(0);
				setIsLoading(false);
				console.error(error);
			});
	};

	const filters = [
		{
			key: 'store_id',
			label: __('Select Stores', 'dc-woocommerce-multi-vendor'),
			type: 'select',
			options: store,
		},
		{
			key: 'created_at',
			label: __('Created Date', 'dc-woocommerce-multi-vendor'),
			type: 'date',
		},
	];

	const downloadCommissionsCSV = (selectedIds: number[]) => {
		if (!selectedIds) {
			return;
		}

		axios
			.get(getApiLink(multivendorxAppLocalizer, 'commissions'), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: { ids: selectedIds },
			})
			.then((response) => {
				const rows = response.data || [];
				downloadCSV(
					csvHeaders,
					rows,
					`selected-commissions-${formatLocalDate(new Date())}.csv`
				);
			})
			.catch((error) => {
				console.error('CSV download failed:', error);
			});
	};
	const downloadCommissionsCSVByQuery = (query: QueryProps) => {
		// Call the API
		axios
			.get(getApiLink(multivendorxAppLocalizer, 'commissions'), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: buildCommissionQueryParams(query, false),
			})
			.then((response) => {
				const rows = response.data || [];

				downloadCSV(
					csvHeaders,
					rows,
					`commissions-${formatLocalDate(new Date())}.csv`
				);
			})
			.catch((error) => {
				console.error('CSV download failed:', error);
			});
	};

	const buildCommissionQueryParams = (
		query: QueryProps,
		includePagination: boolean = true
	) => {
		const params = {
			status: query.categoryFilter === 'all' ? '' : query.categoryFilter,
			search_action: query.searchAction || 'commission_id',
			search_value: query.searchValue || '',
			start_date: query.filter?.created_at?.startDate
				? formatLocalDate(query.filter.created_at.startDate)
				: '',
			end_date: query.filter?.created_at?.endDate
				? formatLocalDate(query.filter.created_at.endDate)
				: '',
			store_id: query.filter?.store_id || '',
			order_by: query.orderby,
			order: query.order,
		};

		if (includePagination) {
			params.page = query.paged || 1;
			params.row = query.per_page || 10;
		}

		return params;
	};

	const buttonActions = [
		{
			label: __('Download CSV', 'dc-woocommerce-multi-vendor'),
			icon: 'download',
			onClickWithQuery: downloadCommissionsCSVByQuery,
		},
	];

	/** A `/commissions` record as a table row; the sample commissions go through it too. */
	const toInfoRow = (row: any) => ({
		...row,
		order_info: `#${row.order_id} - ${row.store_name || '-'}`,
		order_link: getUrl(row.order_id, 'order'),
		order_badges: [
			{
				text: `#${row.id}`,
				color: 'blue',
				onClick: () => {
					setSelectedCommissionId(row.id ?? null);
					setViewCommission(true);
				},
			},
			{
				text: formatStatusLabel(row.status),
				color: `badge-${row.status}`,
			},
			{ text: formatDate(row.created_at), color: 'blue' },
		],
		order_descriptions: [
			{
				label: __('Store Earning', 'dc-woocommerce-multi-vendor'),
				icon: 'wallet-in',
				value: formatCurrency(row.store_payable),
			},
			{
				label: __('Marketplace Earning', 'dc-woocommerce-multi-vendor'),
				icon: 'commission',
				value: formatCurrency(row.marketplace_payable),
			},
		],
	});
	const infoRows = rows.map(toInfoRow);

	const { props: gatedProps, hasNoRecords } = useNoRecordsYet({
		rows: infoRows,
		isLoading,
		onQueryUpdate: doRefreshTableData,
	});

	const tableProps = {
		headers,
		hideHeader: true,
		search: {
			placeholder: __('Search...', 'dc-woocommerce-multi-vendor'),
			options: [
				{
					label: __('Commission Id', 'dc-woocommerce-multi-vendor'),
					value: 'commission_id',
				},
				{
					label: __('Order Id', 'dc-woocommerce-multi-vendor'),
					value: 'order_id',
				},
			],
		},
		filters,
		format: multivendorxAppLocalizer.date_format,
		currency: {
			currencySymbol: multivendorxAppLocalizer.currency_symbol,
			priceDecimals: multivendorxAppLocalizer.price_decimals,
			decimalSeparator: multivendorxAppLocalizer.decimal_separator,
			thousandSeparator: multivendorxAppLocalizer.thousand_separator,
			currencyPosition: multivendorxAppLocalizer.currency_position,
		},
	};

	return (
		<>
			<NavigatorHeaderComponent
				headerIcon="commission"
				headerTitle={__('Commissions', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Details of commissions earned by each store for every order, including order amount, commission rate, and payout status.',
					'dc-woocommerce-multi-vendor'
				)}
			/>
			<ContainerComponent general>
				<ColumnComponent>
					<ListGate
						feature={{
							title: __('Commissions', 'dc-woocommerce-multi-vendor'),
							description: '',
							icon: 'commission',
						}}
						sample={
							<TableCard
								{...tableProps}
								rows={SAMPLE_COMMISSIONS.map(toInfoRow)}
								totalRows={SAMPLE_COMMISSIONS.length}
								categoryCounts={sampleCategoryCounts(
									SAMPLE_COMMISSIONS,
									{
										paid: __('Paid', 'dc-woocommerce-multi-vendor'),
										unpaid: __('Unpaid', 'dc-woocommerce-multi-vendor'),
										refunded: __(
											'Refunded',
											'dc-woocommerce-multi-vendor'
										),
									},
									__('All', 'dc-woocommerce-multi-vendor')
								)}
							/>
						}
						isEmpty={hasNoRecords}
						empty={{
							heading: __('No commissions yet', 'dc-woocommerce-multi-vendor'),
							description: __(
								'Every order a store fulfils records a commission: the store’s earning and your marketplace’s share. They show here after the first sale.',
								'dc-woocommerce-multi-vendor'
							),
							actions: (
								<>
									<a
										className="mvx-locked-button"
										href="#&tab=settings&subtab=commissions"
									>
										{__(
											'Set commission rates',
											'dc-woocommerce-multi-vendor'
										)}
									</a>
									<a
										className="mvx-locked-link"
										href="#&tab=stores"
									>
										{__('View stores', 'dc-woocommerce-multi-vendor')}
									</a>
								</>
							),
							note: __(
								'A preview with sample commissions. Yours show here once stores make sales.',
								'dc-woocommerce-multi-vendor'
							),
						}}
					>
						<TableCard
							{...tableProps}
							rows={infoRows}
							totalRows={totalRows}
							isLoading={isLoading}
							onQueryUpdate={gatedProps.onQueryUpdate}
							ids={rowIds}
							categoryCounts={categoryCounts}
							buttonActions={buttonActions}
							bulkActions={[]}
							onSelectCsvDownloadApply={downloadCommissionsCSV}
						/>
					</ListGate>
				</ColumnComponent>
			</ContainerComponent>
			<ViewCommission
				open={viewCommission}
				onClose={() => setViewCommission(false)}
				commissionId={selectedCommissionId}
			/>
		</>
	);
};

export default Commission;
