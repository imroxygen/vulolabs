/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';


import { getApiLink, useModules } from '@zyra/core';
import { NoticeComponent, NavigatorHeaderComponent } from '@zyra/components';
import { TableCard, TableRow, QueryProps, CategoryCount } from '@zyra/table';
import { useNavigate } from 'react-router-dom';
import axios from 'axios';
import {
	toWcIsoDate,
	dashNavigate,
	formatDate,
	formatStatusLabel,
} from '../services/commonFunction';
import { applyFilters } from '@wordpress/hooks';

const STATUS_LABELS: Record<string, string> = {
	all: __('All', 'dc-woocommerce-multi-vendor'),
	publish: __('Published', 'dc-woocommerce-multi-vendor'),
	draft: __('Draft', 'dc-woocommerce-multi-vendor'),
	pending: __('Pending', 'dc-woocommerce-multi-vendor'),
	private: __('Private', 'dc-woocommerce-multi-vendor'),
	trash: __('Trash', 'dc-woocommerce-multi-vendor'),
};
interface Language {
	code: string;
	name: string;
	flag_url?: string;
	[key: string]: unknown;
}
interface ProductRow {
	id: number;
	name: string;
	price: string;
	stock_status: string;
	categories?: Array<{ id: number; name: string }>;
	date_created: string;
	status: string;
	permalink: string;
	[key: string]: unknown;
}

const AllProduct: React.FC = () => {
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [isLoading, setIsLoading] = useState(false);
	const [totalRows, setTotalRows] = useState<number>(0);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [categoryCounts, setCategoryCounts] = useState<
		CategoryCount[] | null
	>(null);
	const [languageCounts, setLanguageCounts] = useState<CategoryCount[]>([]);
	const [categoriesList, setCategoriesList] = useState<
		{ id: number; name: string }[]
	>([]);
	const [newProductId, setNewProductId] = useState<number | null>(null);
	const [prevQuery, setPrevQuery] = useState<QueryProps>({});
	const [bulkActionContent, setBulkActionContent] = useState<React.ReactNode>(null);
	const [errorMsg, setErrorMsg] = useState('');

	const { modules } = useModules();
	const navigate = useNavigate();

	const createAutoDraftProduct = () => {
		const validation = applyFilters(
			'multivendorx_product_create_limit',
			{ allowed: true, message: '' });

		if (!validation.allowed) {
			setErrorMsg(validation.message);
			return;
		}
		axios
			.post(
				`${multivendorxAppLocalizer.apiUrl}/wc/v3/products/`,
				{
					name: __('Auto Draft', 'dc-woocommerce-multi-vendor'),
					status: 'draft',
					meta_data: [{ key: '_is_auto_draft', value: true }, { key: 'multivendorx_store_id', value: multivendorxAppLocalizer.store_id }],
				},
				{ headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce } }
			)
			.then((res) => setNewProductId(res.data.id))
			.catch((err) =>
				console.error('Error creating auto draft product:', err)
			);
	};

	useEffect(() => {
		if (!newProductId) {
			return;
		}
		dashNavigate(navigate, ['products', 'edit', String(newProductId)]);
	}, [newProductId]);

	const fetchCategories = async () => {
		try {
			const response = await axios.get(
				`${multivendorxAppLocalizer.apiUrl}/wc/v3/products/categories`,
				{ headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce } }
			);
			setCategoriesList(response.data);
		} catch (error) {
			console.error(error);
		}
	};

	const fetchProductStatusCounts = async () => {
		try {
			const statuses = Object.keys(STATUS_LABELS);

			const results = await Promise.allSettled(
				statuses.map(async (status) => {
					const params = {
						per_page: 1,
						meta_key: 'multivendorx_store_id',
						value: multivendorxAppLocalizer.store_id,
					};
					if (status !== 'all') {
						params.status = status;
					}

					const res = await axios.get(
						`${multivendorxAppLocalizer.apiUrl}/wc/v3/products`,
						{
							headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
							params,
						}
					);

					return {
						value: status,
						label: STATUS_LABELS[status],
						count: parseInt(res.headers['x-wp-total'] || '0'),
					};
				})
			);

			setCategoryCounts(
				results.map((result, index) =>
					result.status === 'fulfilled'
						? result.value
						: {
							value: statuses[index],
							label: STATUS_LABELS[statuses[index]],
							count: 0,
						}
				)
			);
		} catch (error) {
			console.error('Error fetching product status counts:', error);
		}
	};

	const fetchWpmlTranslations = () => {
		if (!modules.includes('wpml')) {
			return;
		}

		axios
			.get(getApiLink(multivendorxAppLocalizer, 'wpml'), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			})
			.then((response) => {
				const langs = response.data || [];
				if (langs.length) {
					fetchLanguageWiseProductCounts(langs);
				}
			})
			.catch((err) =>
				console.error('Error fetching WPML translations:', err)
			);
	};

	const fetchLanguageWiseProductCounts = async (langs: Language[]) => {
		if (!langs?.length) {
			return;
		}

		const fetchCount = async (lang: Language) => {
			try {
				const res = await axios.get(
					`${multivendorxAppLocalizer.apiUrl}/wc/v3/products`,
					{
						headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
						params: {
							per_page: 1,
							lang: lang.code,
							meta_key: 'multivendorx_store_id',
							value: multivendorxAppLocalizer.store_id,
						},
					}
				);
				return parseInt(res.headers['x-wp-total'] || '0');
			} catch {
				return 0;
			}
		};

		const counts = await Promise.all(
			langs.map(async (lang) => ({
				value: lang.code,
				label: lang.name,
				count: await fetchCount(lang),
			}))
		);

		const languageItems = counts.filter((l) => l.count > 0);
		if (!languageItems.length) {
			return;
		}

		const totalCount = languageItems.reduce((sum, l) => sum + l.count, 0);

		setLanguageCounts((prev) => [
			...(prev || []).filter(
				(item) =>
					item.value !== 'all' &&
					!langs.some((lang) => lang.code === item.value)
			),
			{
				value: 'all',
				label: __('All Languages', 'dc-woocommerce-multi-vendor'),
				count: totalCount,
			},
			...languageItems,
		]);
	};

	useEffect(() => {
		fetchCategories();
		fetchProductStatusCounts();
		fetchWpmlTranslations();
	}, []);

	const handleDelete = async (productId: number) => {
		const product = rows.find((row: any) => row.id === productId);
		await axios.delete(
			`${multivendorxAppLocalizer.apiUrl}/wc/v3/products/${productId}`,
			{
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: {
					force: product?.status === 'trash',
				},
			}
		);
		doRefreshTableData({});
	};

	const handleBulkAction = (action: string, selectedIds: []) => {
		if (action === 'delete') {
			axios
				.post(
					`${multivendorxAppLocalizer.apiUrl}/wc/v3/products/batch`,
					{ delete: selectedIds },
					{ headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce } }
				)
				.then(() => {
					fetchCategories();
					fetchProductStatusCounts();
					fetchWpmlTranslations();
					doRefreshTableData({});
				});
			return;
		}

		const result = applyFilters(
			'multivendorx_products_bulk_action_handler',
			null,
			action,
			selectedIds,
			multivendorxAppLocalizer,
		);
		setBulkActionContent(result);
	};

	const doRefreshTableData = (query: QueryProps) => {
		setIsLoading(true);
		axios
			.get(`${multivendorxAppLocalizer.apiUrl}/wc/v3/products`, {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: {
					page: query.paged || 1,
					row: query.per_page || 10,
					search: query.searchValue || '',
					status:
						query.categoryFilter === 'all'
							? 'any'
							: query.categoryFilter,
					lang:
						query.languageFilter && query.languageFilter !== 'all'
							? query.languageFilter
							: undefined,
					type: query.filter?.productType,
					category: query.filter?.category,
					stock_status: query.filter?.stockStatus,
					after: query.filter?.created_at?.startDate
						? toWcIsoDate(
							query.filter.created_at.startDate,
							'start'
						)
						: undefined,
					before: query.filter?.created_at?.endDate
						? toWcIsoDate(query.filter.created_at.endDate, 'end')
						: undefined,
					meta_key: 'multivendorx_store_id',
					value: multivendorxAppLocalizer.store_id,
				},
			})
			.then((response) => {
				const items = response.data || [];
				setRowIds(
					items
						.filter((item) => item?.id != null)
						.map((item) => item.id)
				);
				setRows(items);
				setTotalRows(Number(response.headers['x-wp-total']) || 0);
				setIsLoading(false);
			})
			.catch(() => {
				setRows([]);
				setTotalRows(0);
				setIsLoading(false);
			});
	};

	const bulkActions = applyFilters(
		'multivendorx_products_bulk_actions',
		[{ label: 'Delete', value: 'delete' }],
		modules
	);

	const filters = [
		{
			key: 'category',
			type: 'select',
			label: __('Select Category', 'dc-woocommerce-multi-vendor'),
			options: categoriesList.map((cat) => ({
				value: cat.id,
				label: cat.name,
			})),
		},
		{
			key: 'productType',
			type: 'select',
			label: __('Select Product Type', 'dc-woocommerce-multi-vendor'),
			options: [
				{
					value: 'simple',
					label: __('Simple Product', 'dc-woocommerce-multi-vendor'),
				},
				{
					value: 'variable',
					label: __('Variable Product', 'dc-woocommerce-multi-vendor'),
				},
				{
					value: 'grouped',
					label: __('Grouped Product', 'dc-woocommerce-multi-vendor'),
				},
				{
					value: 'external',
					label: __('External/Affiliate Product', 'dc-woocommerce-multi-vendor'),
				},
			],
		},
		{
			key: 'stockStatus',
			type: 'select',
			label: __('Select Stock Status', 'dc-woocommerce-multi-vendor'),
			options: [
				{ value: 'instock', label: __('In Stock', 'dc-woocommerce-multi-vendor') },
				{
					value: 'outofstock',
					label: __('Out of Stock', 'dc-woocommerce-multi-vendor'),
				},
				{
					value: 'onbackorder',
					label: __('On Backorder', 'dc-woocommerce-multi-vendor'),
				},
			],
		},
		{
			key: 'created_at',
			label: __('Created Date', 'dc-woocommerce-multi-vendor'),
			type: 'date',
		},
	];

	const headers = {
		name: {
			label: __('Product Name', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			imageKey: 'info_image',
			descriptionKey: 'info_descriptions',
			badgesKey: 'info_badges',
			width: '50%',
		},
		price: {
			label: __('Price', 'dc-woocommerce-multi-vendor'),
			type: 'labeled',
			valueType: 'currency',
		},
		action: {
			type: 'action',
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			actions: applyFilters(
				'multivendorx_products_table_actions',
				[
					{
						label: __('Edit', 'dc-woocommerce-multi-vendor'),
						icon: 'edit',
						onClick: (row: ProductRow) =>
							dashNavigate(navigate, [
								'products',
								'edit',
								String(row.id),
							]),
					},
					{
						label: __('View', 'dc-woocommerce-multi-vendor'),
						icon: 'eye',
						onClick: (row: ProductRow) =>
							window.location.assign(row.permalink),
					},
					{
						label: __('Copy URL', 'dc-woocommerce-multi-vendor'),
						icon: 'copy',
						onClick: (row: ProductRow) =>
							navigator.clipboard
								.writeText(row.permalink)
								.catch(() => { }),
					},
					{
						label: __('Delete', 'dc-woocommerce-multi-vendor'),
						icon: 'delete delete',
						onClick: (row: ProductRow) => handleDelete(row.id),
					},
				],
				modules,
				doRefreshTableData,
			),
		},
	};

	const infoRows = rows.map((row: any) => {
		const badge = applyFilters('multivendorx_product_badge', '', row);
		return {
			...row,
			info_icon: 'single-product',
			info_image: row.images?.[0]?.src || '',
			info_descriptions: [
				...(badge ? [{ value: badge }] : []),
				{
					label: __('SKU', 'dc-woocommerce-multi-vendor'),
					icon: 'single-product',
					value: row.sku || '—',
				},
				{
					label: __('Categories', 'dc-woocommerce-multi-vendor'),
					icon: 'category',
					value:
						Array.isArray(row.categories) && row.categories.length
							? row.categories.map((c) => c.name).join(', ')
							: '—',
				},
			],
			info_badges: [
				{
					text: formatStatusLabel(row.status),
					color: `badge-${row.status}`,
				},
				...(row.stock_status
					? [
						{
							text: formatStatusLabel(row.stock_status),
							color: `badge-${row.stock_status}`,
						},
					]
					: []),
				{ text: formatDate(row.date_created), color: 'blue' },
			],
		};
	});

	const handleQueryUpdate = (query: QueryProps) => {
		const prevLang = prevQuery.languageFilter || 'all';
		const prevStatus = prevQuery.categoryFilter || 'all';

		const currLang = query.languageFilter || 'all';
		const currStatus = query.categoryFilter || 'all';

		let newQuery = { ...query };

		if (currLang !== prevLang) {
			delete newQuery.categoryFilter;
		} else if (currStatus !== prevStatus) {
			delete newQuery.languageFilter;
		}

		setPrevQuery(newQuery);
		doRefreshTableData(newQuery);
	};

	return (
		<>
			<NavigatorHeaderComponent
				headerTitle={__('All Products', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Products are created, updated, and managed for your store.',
					'dc-woocommerce-multi-vendor'
				)}
				buttons={applyFilters(
					'multivendorx_product_list_header_buttons',
					[
						{
							label: __('Add New', 'dc-woocommerce-multi-vendor'),
							icon: 'plus',
							onClick: () => {
								if (
									modules.includes('shared-listing') &&
									multivendorxAppLocalizer.admin_settings
										.onboarding?.store_selling_mode ==
									'shared_listing'
								) {
									dashNavigate(navigate, ['products', 'add']);
								} else {
									createAutoDraftProduct();
								}
							},
						},
					],
					modules,
					dashNavigate,
					navigate
				)}
			/>
			{applyFilters(
				'multivendorx_product_list_header_middle_section',
				null,
				modules
			)}
			{errorMsg && (
				<NoticeComponent
					type="error"
					validity={2000}
					displayPosition="notice"
					message={errorMsg}
				/>
			)}
			<TableCard
				headers={headers}
				variant="transparent"
				cardColumns={3}
				rows={infoRows}
				totalRows={totalRows}
				isLoading={isLoading}
				onQueryUpdate={handleQueryUpdate}
				ids={rowIds}
				categoryCounts={categoryCounts}
				languageFilterCounts={languageCounts}
				search={{}}
				filters={filters}
				bulkActions={bulkActions}
				onBulkActionApply={(action: string, selectedIds: []) =>
					handleBulkAction(action, selectedIds)
				}
				format={multivendorxAppLocalizer.date_format}
				currency={{
					currencySymbol: multivendorxAppLocalizer.currency_symbol,
					priceDecimals: multivendorxAppLocalizer.price_decimals,
					decimalSeparator: multivendorxAppLocalizer.decimal_separator,
					thousandSeparator: multivendorxAppLocalizer.thousand_separator,
					currencyPosition: multivendorxAppLocalizer.currency_position,
				}}
			/>
			{bulkActionContent}
		</>
	);
};

export default AllProduct;
