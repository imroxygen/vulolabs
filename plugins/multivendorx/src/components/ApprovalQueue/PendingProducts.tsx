/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';
import { PopupComponent } from '@zyra/components';
import { ButtonInput, TextAreaInput } from '@zyra/inputs';
import { TableCard, TableRow, QueryProps } from '@zyra/table';
import {
	formatCurrency,
	formatDate,
	getUrl,
	toWcIsoDate,
} from '@/services/commonFunction';
import ListGate from '../Popup/ListGate';
import useNoRecordsYet from '../Popup/useNoRecordsYet';
import { SAMPLE_PENDING_PRODUCTS } from '../Popup/sampleRows';

type StoreOption = {
	label: string;
	value: number;
};
const PendingProducts: React.FC<object> = () => {
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [isLoading, setIsLoading] = useState(false);
	const [totalRows, setTotalRows] = useState<number>(0);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [rejectPopupOpen, setRejectPopupOpen] = useState(false);
	const [rejectReason, setRejectReason] = useState('');
	const [rejectProductId, setRejectProductId] = useState<number | null>(null);
	const [isSubmitting, setIsSubmitting] = useState(false);
	const [store, setStore] = useState<StoreOption[] | null>(null);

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

	const handleSingleAction = (action: string, productId: number) => {
		if (!productId && !action) {
			return;
		}

		if (action === 'reject') {
			setRejectProductId(productId);
			setRejectPopupOpen(true);
			return;
		}

		axios
			.post(
				`${multivendorxAppLocalizer.apiUrl}/wc/v3/products/${productId}`,
				{ status: action },
				{ headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce } }
			)
			.then(() => {
				doRefreshTableData({});
			})
			.catch(console.error);
	};

	const submitReject = () => {
		if (!rejectProductId || isSubmitting) {
			return;
		}

		setIsSubmitting(true);

		axios
			.post(
				`${multivendorxAppLocalizer.apiUrl}/wc/v3/products/${rejectProductId}`,
				{
					status: 'draft',
					meta_data: [
						{ key: '_reject_note', value: rejectReason || '' }, // allow empty string
					],
				},
				{ headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce } }
			)
			.then(() => {
				setRejectPopupOpen(false);
				setRejectReason('');
				setRejectProductId(null);
				doRefreshTableData({});
			})
			.catch(console.error)
			.finally(() => setIsSubmitting(false)); // enable button again
	};

	const headers = {
		name: {
			label: __('Product Name', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			titleLinkKey: 'info_link',
			descriptionKey: 'info_descriptions',
			badgesKey: 'info_badges',
		},
		action: {
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			render: (row) => {
				return (
					<ButtonInput
						buttons={[
							{
								icon: 'check',
								text: __('Approve', 'dc-woocommerce-multi-vendor'),
								color: 'purple',
								onClick: () =>
									handleSingleAction('publish', row.id),
							},
							{
								icon: 'close',
								text: __('Reject', 'dc-woocommerce-multi-vendor'),
								color: 'red',
								onClick: () =>
									handleSingleAction('reject', row.id),
							},
						]}
					/>
				);
			},
		},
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

	const doRefreshTableData = (query: QueryProps) => {
		setIsLoading(true);
		axios
			.get(`${multivendorxAppLocalizer.apiUrl}/wc/v3/products`, {
				headers: {
					'X-WP-Nonce': multivendorxAppLocalizer.nonce,
				},
				params: {
					page: query.paged,
					per_page: query.per_page,
					search: query.searchValue,
					orderby: 'date',
					order: query.order,
					meta_key: 'multivendorx_store_id',
					value: query?.filter?.store_id,
					after: query.filter?.created_at?.startDate
						? toWcIsoDate(
								query.filter.created_at.startDate,
								'start'
							)
						: undefined,

					before: query.filter?.created_at?.endDate
						? toWcIsoDate(query.filter.created_at.endDate, 'end')
						: undefined,
					status: 'pending',
				},
			})
			.then((response) => {
				const products = Array.isArray(response.data)
					? response.data
					: [];

				const ids = products.map((product) => product.id);
				setRowIds(ids);

				setRows(products);
				setTotalRows(Number(response.headers['x-wp-total']) || 0);
				window.multivendorxStore?.setCount(
					'products',
					Number(response.headers['x-wp-total']) || 0
				);
				setIsLoading(false);
			})
			.catch((error) => {
				console.error('Product fetch failed:', error);
				setRows([]);
				setTotalRows(0);
				setIsLoading(false);
			});
	};

	/** A record as a table row; the sample rows go through it too, so they look like real ones. */
	const toInfoRow = (row: any) => ({
		...row,
		info_icon: 'single-product',
		info_link: getUrl(row.id, 'product') || '',
		info_descriptions: [
			{
				label: __('SKU', 'dc-woocommerce-multi-vendor'),
				icon: 'single-product',
				value: row.sku || '—',
			},
			{
				label: __('By', 'dc-woocommerce-multi-vendor'),
				icon: 'storefront',
				value: row.store_name || '—',
			},
			{
				label: __('Price', 'dc-woocommerce-multi-vendor'),
				icon: 'dollar',
				value: formatCurrency(row.price),
			},
		],
		info_badges: [
			{ text: formatDate(row.date_created), color: 'blue' },
			...(row.categories || []).map((cat) => ({
				text: cat.name,
				color: 'purple',
			})),
		],
	});
	const infoRows = rows.map(toInfoRow);

	const sampleRowsData = SAMPLE_PENDING_PRODUCTS;
	const { props: gatedProps, hasNoRecords } = useNoRecordsYet({
		rows: infoRows,
		isLoading,
		onQueryUpdate: doRefreshTableData,
	});

	return (
		<>
			<ListGate
				feature={{
					title: __('Products awaiting review', 'dc-woocommerce-multi-vendor'),
					description: '',
					icon: 'single-product',
				}}
				sample={
					<TableCard
						headers={headers}
						variant="transparent"
						search={{
							placeholder: __('Search products…', 'dc-woocommerce-multi-vendor'),
						}}
						filters={filters}
						format={multivendorxAppLocalizer.date_format}
						currency={{
							currencySymbol: multivendorxAppLocalizer.currency_symbol,
							priceDecimals: multivendorxAppLocalizer.price_decimals,
							decimalSeparator: multivendorxAppLocalizer.decimal_separator,
							thousandSeparator: multivendorxAppLocalizer.thousand_separator,
							currencyPosition: multivendorxAppLocalizer.currency_position,
						}}
						rows={sampleRowsData.map(toInfoRow)}
						totalRows={sampleRowsData.length}
					/>
				}
				isEmpty={hasNoRecords}
				empty={{
					heading: __(
						'No products waiting for review',
						'dc-woocommerce-multi-vendor'
					),
					description: __(
						'When stores need approval to publish, each product they submit waits here until you publish or reject it.',
						'dc-woocommerce-multi-vendor'
					),
					actions: (
						<>
							<a
								className="mvx-locked-button"
								href={'#&tab=settings&subtab=store-permissions'}
							>
								{__('Store permissions', 'dc-woocommerce-multi-vendor')}
							</a>
							<a
								className="mvx-locked-link"
								href={`${multivendorxAppLocalizer.admin_url}edit.php?post_type=product`}
							>
								{__('View products', 'dc-woocommerce-multi-vendor')}
							</a>
						</>
					),
					note: __(
						'A preview with sample products. Submissions show here.',
						'dc-woocommerce-multi-vendor'
					),
				}}
			>
				<TableCard
					headers={headers}
					variant="transparent"
					rows={infoRows}
					totalRows={totalRows}
					isLoading={isLoading}
					onQueryUpdate={gatedProps.onQueryUpdate}
					ids={rowIds}
					search={{
						placeholder: __('Search products…', 'dc-woocommerce-multi-vendor'),
					}}
					filters={filters}
					format={multivendorxAppLocalizer.date_format}
					currency={{
						currencySymbol: multivendorxAppLocalizer.currency_symbol,
						priceDecimals: multivendorxAppLocalizer.price_decimals,
						decimalSeparator: multivendorxAppLocalizer.decimal_separator,
						thousandSeparator: multivendorxAppLocalizer.thousand_separator,
						currencyPosition: multivendorxAppLocalizer.currency_position,
					}}
				/>
			</ListGate>
			{/* Reject Product Popup */}
			{rejectPopupOpen && (
				<PopupComponent
					open={rejectPopupOpen}
					onClose={() => {
						setRejectPopupOpen(false);
						setRejectReason('');
						setIsSubmitting(false);
					}}
					width={31.25}
					className="popup-drawer"
					header={{
						icon: 'cart',
						title: __('Reason', 'dc-woocommerce-multi-vendor'),
					}}
					footer={
						<ButtonInput
							buttons={[
								{
									icon: 'close',
									text: __('Cancel', 'dc-woocommerce-multi-vendor'),
									color: 'red',
									onClick: () => {
										setRejectPopupOpen(false);
										setRejectReason('');
										setIsSubmitting(false);
									},
								},
								{
									icon: 'cross',
									text: isSubmitting
										? __('Submitting...', 'dc-woocommerce-multi-vendor')
										: __('Reject', 'dc-woocommerce-multi-vendor'),
									disabled: isSubmitting,
									onClick: submitReject,
								},
							]}
						/>
					}
				>
					<div className="form-group">
						<TextAreaInput
							name="reject_reason"
							value={rejectReason}
							onChange={(value: string) => setRejectReason(value)}
							placeholder={__(
								'Enter reason for rejecting this product...',
								'dc-woocommerce-multi-vendor'
							)}
							rows={4}
						/>
					</div>
				</PopupComponent>
			)}
		</>
	);
};

export default PendingProducts;
