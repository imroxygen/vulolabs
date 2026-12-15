/* global multivendorxAppLocalizer */
import React, { useState } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';
import {
	InformationItemComponent,
	NavigatorHeaderComponent,
} from '@zyra/components';
import { TableCard, TableRow, QueryProps, CategoryCount } from '@zyra/table';
import TransactionDetailsModal from './TransactionDetailsModal';
import {
	downloadCSV,
	formatLocalDate,
	formatStatusLabel,
	normalizeText,
} from '../services/commonFunction';
import ViewCommission from './viewCommission';
import { applyFilters } from '@wordpress/hooks';

type TransactionRow = {
	id: number;
	date: string;
	order_details: string;
	transaction_type: string;
	payment_mode: string;
	credit: number;
	debit: number;
	balance: number;
	status: string;
};

const Transactions: React.FC = () => {
	let endpoint = applyFilters('multivendorx_store_dashboard_transactions_endpoint','transactions');
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [totalRows, setTotalRows] = useState(0);
	const [isLoading, setIsLoading] = useState(false);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [categoryCounts, setCategoryCounts] = useState<
		CategoryCount[] | null
	>(null);

	const [modalTransaction, setModalTransaction] =
		useState<TransactionRow | null>(null);
	const [modalCommission, setModalCommission] =
		useState<TransactionRow | null>(null);
	const transactionStatusColors: Record<string, string> = {
		completed: 'green',
		processed: 'blue',
		upcoming: 'yellow',
		failed: 'red',
	};

	const headers = {
		transaction_title: {
			label: __('Transaction', 'dc-woocommerce-multi-vendor'),
			width: 60,
			render: (row: any) => {
				const isCommissionLink =
					row.transaction_type?.toLowerCase() === 'commission' &&
					row.commission_id;

				return (
					<InformationItemComponent
						title={
							isCommissionLink
								? `Commission #${row.commission_id}`
								: normalizeText(row.narration)
						}
						avatar={{ iconClass: 'wallet' }}
						descriptions={[
							{
								label: __('ID', 'dc-woocommerce-multi-vendor'),
								icon: 'wallet',
								value: `#${row.id}`,
							},
						]}
						onClick={
							isCommissionLink
								? () => setModalCommission(row)
								: undefined
						}
						badges={[
							{
								text: formatStatusLabel(row.status),
								className:
									transactionStatusColors[
										row.status?.toLowerCase()
									] ?? 'blue',
							},
						]}
					/>
				);
			},
		},
		credit: {
			label: __('Credit', 'dc-woocommerce-multi-vendor'),
			isSortable: true,
			type: 'labeled',
			valueType: 'currency',
		},
		debit: {
			label: __('Debit', 'dc-woocommerce-multi-vendor'),
			isSortable: true,
			type: 'labeled',
			valueType: 'currency',
		},
		balance: {
			label: __('Balance', 'dc-woocommerce-multi-vendor'),
			isSortable: true,
			type: 'labeled',
			valueType: 'currency',
		},
		action: {
			type: 'action',
			label: 'Action',
			actions: [
				{
					label: __('View', 'dc-woocommerce-multi-vendor'),
					icon: 'eye',
					onClick: (row) => {
						setModalTransaction(row);
					},
				},
			],
		},
	};

	// The table folds these fields into one info column, so the CSV
	// export lists its columns explicitly instead of reusing `headers`.
	const csvHeaders = {
		id: { label: __('ID', 'dc-woocommerce-multi-vendor') },
		status: { label: __('Status', 'dc-woocommerce-multi-vendor') },
		created_at: { label: __('Date', 'dc-woocommerce-multi-vendor') },
		transaction_type: { label: __('Transaction Type', 'dc-woocommerce-multi-vendor') },
		credit: { label: __('Credit', 'dc-woocommerce-multi-vendor') },
		debit: { label: __('Debit', 'dc-woocommerce-multi-vendor') },
		balance: { label: __('Balance', 'dc-woocommerce-multi-vendor') },
	};

	const filters = [
		{
			key: 'transactionType',
			label: __('Select Transaction Type', 'dc-woocommerce-multi-vendor'),
			type: 'select',
			options: [
				{
					label: __('Commission', 'dc-woocommerce-multi-vendor'),
					value: 'Commission',
				},
				{
					label: __('Withdrawal', 'dc-woocommerce-multi-vendor'),
					value: 'Withdrawal',
				},
				{ label: __('Refund', 'dc-woocommerce-multi-vendor'), value: 'Refund' },
				{ label: __('Reversed', 'dc-woocommerce-multi-vendor'), value: 'Reversed' },
				{
					label: __('COD received', 'dc-woocommerce-multi-vendor'),
					value: 'COD received',
				},
			],
		},
		{
			key: 'transactionStatus',
			label: 'Financial Transactions',
			type: 'select',
			options: [
				{
					label: __('Financial Transactions', 'dc-woocommerce-multi-vendor'),
					value: '',
				},
				{ label: __('Credit', 'dc-woocommerce-multi-vendor'), value: 'Cr' },
				{ label: __('Debit', 'dc-woocommerce-multi-vendor'), value: 'Dr' },
			],
		},
		{
			key: 'created_at',
			label: 'Created Date',
			type: 'date',
		},
	];

	const doRefreshTableData = (query: QueryProps) => {
		setIsLoading(true);
		axios
			.get(getApiLink(multivendorxAppLocalizer, endpoint), {
				headers: {
					'X-WP-Nonce': multivendorxAppLocalizer.nonce,
				},
				params: buildQueryParams(query),
			})
			.then((response) => {
				const transactions = Array.isArray(response.data)
					? response.data
					: [];

				const ids: number[] = transactions.map((transaction) =>
					Number(transaction.id)
				);
				setRowIds(ids);

				setRows(transactions);
				setCategoryCounts([
					{
						value: 'all',
						label: __('All', 'dc-woocommerce-multi-vendor'),
						count: Number(response.headers['x-wp-total']) || 0,
					},
					{
						value: 'completed',
						label: __('Completed', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-completed']) ||
							0,
					},
					{
						value: 'processed',
						label: __('Processed', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-processed']) ||
							0,
					},
					{
						value: 'upcoming',
						label: __('Upcoming', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-upcoming']) ||
							0,
					},
					{
						value: 'failed',
						label: __('Failed', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-failed']) || 0,
					},
				]);

				setTotalRows(Number(response.headers['x-wp-total']) || 0);
				setIsLoading(false);
			})
			.catch((error) => {
				console.error('Product fetch failed:', error);
				setRows([]);
				setTotalRows(0);
				setIsLoading(false);
			});
	};
	const downloadTransactionCSV = (selectedIds: number[]) => {
		if (!selectedIds) {
			return;
		}

		axios
			.get(getApiLink(multivendorxAppLocalizer, endpoint), {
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

	const downloadTransactionCSVByQuery = (query: QueryProps) => {
		// Call the API
		axios
			.get(getApiLink(multivendorxAppLocalizer, endpoint), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: buildQueryParams(query, false),
			})
			.then((response) => {
				const rows = response.data || [];

				downloadCSV(
					csvHeaders,
					rows,
					`transaction-${formatLocalDate(new Date())}.csv`
				);
			})
			.catch((error) => {
				console.error('CSV download failed:', error);
			});
	};
	const buildQueryParams = (
		query: QueryProps,
		includePagination: boolean = true
	) => {
		const params = {
			store_id: multivendorxAppLocalizer.store_id,
			status: query.categoryFilter === 'all' ? '' : query.categoryFilter,
			search_value: query.searchValue,
			order_by: query.orderby,
			order: query.order,
			transaction_status: query?.filter?.transactionStatus,
			transaction_type: query?.filter?.transactionType,
			start_date: query.filter?.created_at?.startDate
				? formatLocalDate(query.filter.created_at.startDate)
				: '',
			end_date: query.filter?.created_at?.endDate
				? formatLocalDate(query.filter.created_at.endDate)
				: '',
		};

		if (includePagination) {
			params.page = query.paged || 1;
			params.row = query.per_page || 10;
		}

		return applyFilters('multivendorx_transactions_query_params',params,query,includePagination);
	};

	const buttonActions = [
		{
			label: __('Download CSV', 'dc-woocommerce-multi-vendor'),
			icon: 'download',
			onClickWithQuery: downloadTransactionCSVByQuery,
		},
	];
	return (
		<>
			<NavigatorHeaderComponent
				headerTitle={__('Transactions', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Track your earnings, withdrawals, and current balance at a glance.',
					'dc-woocommerce-multi-vendor'
				)}
			/>

			<TableCard
				headers={headers}
				variant="transparent"
				rows={rows}
				totalRows={totalRows}
				isLoading={isLoading}
				onQueryUpdate={doRefreshTableData}
				search={{ placeholder: 'Search...' }}
				filters={filters}
				buttonActions={buttonActions}
				ids={rowIds}
				categoryCounts={categoryCounts}
				bulkActions={[]}
				onSelectCsvDownloadApply={downloadTransactionCSV}
				format={multivendorxAppLocalizer.date_format}
				currency={{
					currencySymbol: multivendorxAppLocalizer.currency_symbol,
					priceDecimals: multivendorxAppLocalizer.price_decimals,
					decimalSeparator: multivendorxAppLocalizer.decimal_separator,
					thousandSeparator: multivendorxAppLocalizer.thousand_separator,
					currencyPosition: multivendorxAppLocalizer.currency_position,
				}}
			/>

			{modalTransaction && (
				<TransactionDetailsModal
					transaction={modalTransaction}
					onClose={() => setModalTransaction(null)}
				/>
			)}
			{modalCommission && (
				<ViewCommission
					open={!!modalCommission}
					onClose={() => setModalCommission(null)}
					commissionId={modalCommission.commission_id}
				/>
			)}
		</>
	);
};

export default Transactions;
