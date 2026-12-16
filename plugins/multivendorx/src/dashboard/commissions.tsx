/* global multivendorxAppLocalizer */
import React, { useState } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';


import { getApiLink, useModules } from '@zyra/core';
import { ListComponent, NavigatorHeaderComponent } from '@zyra/components';
import { CategoryCount, QueryProps, TableCard, TableRow } from '@zyra/table';

import ViewCommission from './viewCommission';
import {
	dashNavigate,
	downloadCSV,
	formatCurrency,
	formatDate,
	formatLocalDate,
	formatStatusLabel,
} from '../services/commonFunction';
import { useNavigate } from 'react-router-dom';

type CommissionRow = {
	id: number;
	orderId: number;
	totalOrderAmount: string;
	commissionAmount: string;
	shippingAmount: string;
	taxAmount: string;
	commissionTotal: string;
	status: 'paid' | 'unpaid' | string;
};

const StoreCommission: React.FC = () => {
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [isLoading, setIsLoading] = useState(false);
	const [totalRows, setTotalRows] = useState<number>(0);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [categoryCounts, setCategoryCounts] = useState<
		CategoryCount[] | null
	>(null);
	const [modalCommission, setModalCommission] =
		useState<CommissionRow | null>(null);
	const navigate = useNavigate();
	const { modules } = useModules();

	const rawHeaders = {
		// Everything below folds into this one info column; the plain
		// `tableDisplay: false` columns stay only for the CSV export.
		commission_title: {
			label: __('Commission', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			descriptionKey: 'info_descriptions',
			badgesKey: 'info_badges',
			width: '50%',
			csvDisplay: false,
		},
		commission_amounts: {
			label: __('Amounts', 'dc-woocommerce-multi-vendor'),
			width: '20%',
			csvDisplay: false,
			render: (row: any) => (
				<ListComponent
					className="price-list"
					items={[
						{
							id: 'order-amount',
							title: __('Order Amount', 'dc-woocommerce-multi-vendor'),
							value: formatCurrency(row.total_order_amount),
						},
						{
							id: 'total-earned',
							title: __('Total Earned', 'dc-woocommerce-multi-vendor'),
							value: formatCurrency(row.store_payable),
						},
					]}
				/>
			),
		},
		id: {
			label: __('ID', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
		},
		order_id: {
			label: __('Order', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
		},
		total_order_amount: {
			label: __('Order Amount', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
		},
		store_payable: {
			label: __('Total Earned', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
		},
		tax_amount: {
			label: __('Tax Amount', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
			condition: multivendorxAppLocalizer.taxes_enabled === 'yes',
		},
		shipping_tax_amount: {
			label: __('Shipping Tax', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
			condition: modules.includes('store-shipping'),
		},
		shipping_amount: {
			label: __('Shipping Amount', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
			condition: modules.includes('store-shipping'),
		},
		platform_fee: {
			label: __('Platform Fee', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
			condition: modules.includes('marketplace-fee'),
		},
		facilitator_fee: {
			label: __('Facilitator Fee', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
			condition: modules.includes('facilitator'),
		},
		gateway_fee: {
			label: __('Gateway Fee', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
			condition: modules.includes('payment-gateway-charge'),
		},
		created_at: {
			label: __('Date', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
		},
		status: {
			label: __('Status', 'dc-woocommerce-multi-vendor'),
			tableDisplay: false,
		},
		action: {
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			type: 'action',
			actions: [
				{
					label: __('View Commission', 'dc-woocommerce-multi-vendor'),
					icon: 'eye',
					onClick: (row) => {
						setModalCommission(row);
					},
				},
			],
			csvDisplay: false
		},
	};

	const headers = Object.fromEntries(
		Object.entries(rawHeaders).filter(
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
				const ids = items
					.filter((item) => item?.id != null)
					.map((item) => item.id);

				setRowIds(ids);
				setRows(items);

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
				params: { ids: selectedIds, store_id: multivendorxAppLocalizer.store_id },
			})
			.then((response) => {
				const rows = response.data || [];
				downloadCSV(
					headers,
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
					headers,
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
			store_id: multivendorxAppLocalizer.store_id,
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

	const infoRows = rows.map((row: any) => ({
		...row,
		commission_title: `#${row.id}`,
		info_icon: 'commission',
		info_descriptions: [
			{
				label: __('Order', 'dc-woocommerce-multi-vendor'),
				icon: 'order',
				value: (
					<span
						className="link-item"
						onClick={() =>
							dashNavigate(navigate, [
								'orders',
								'view',
								String(row.order_id),
							])
						}
					>
						#{row.order_id}
					</span>
				),
			},
		],
		info_badges: [
			{
				text: formatStatusLabel(row.status),
				color: `badge-${row.status}`,
			},
			{ text: formatDate(row.created_at), color: 'blue' },
		],
	}));

	return (
		<>
			<NavigatorHeaderComponent
				headerTitle={__('Commission', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Details of commissions earned by your store for every order, including order amount, commission rate and payout status.',
					'dc-woocommerce-multi-vendor'
				)}
			/>

			<TableCard
				headers={headers}
				variant="transparent"
				rows={infoRows}
				totalRows={totalRows}
				isLoading={isLoading}
				onQueryUpdate={doRefreshTableData}
				ids={rowIds}
				categoryCounts={categoryCounts}
				search={{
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
				}}
				filters={filters}
				buttonActions={buttonActions}
				bulkActions={[]}
				onSelectCsvDownloadApply={downloadCommissionsCSV}
				format={multivendorxAppLocalizer.date_format}
				currency={{
					currencySymbol: multivendorxAppLocalizer.currency_symbol,
					priceDecimals: multivendorxAppLocalizer.price_decimals,
					decimalSeparator: multivendorxAppLocalizer.decimal_separator,
					thousandSeparator: multivendorxAppLocalizer.thousand_separator,
					currencyPosition: multivendorxAppLocalizer.currency_position,
				}}
			/>

			{modalCommission && (
				<ViewCommission
					open={!!modalCommission}
					onClose={() => setModalCommission(null)}
					commissionId={modalCommission.id}
				/>
			)}
		</>
	);
};

export default StoreCommission;
