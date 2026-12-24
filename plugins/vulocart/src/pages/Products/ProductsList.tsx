/* global vulocartLocalizer */
import { useEffect, useRef, useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { ContainerComponent, ColumnComponent, NavigatorHeaderComponent, PopupComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';
import { TableRow, QueryProps } from '@zyra/table';
import { TableCard, type EmptyAction } from '../../components/TableCard/TableCard';
import { useUndoableDelete } from '../../components/TableCard/UndoToast';
import { showErrorToast } from '../../lib/rest-errors';
import { downloadCSV } from '../../lib/utils';
import { formatMoney } from '../../blocks/shared/money';
import './products-page.scss';
import './products-list.scss';
import { ViewsMenu, useViewsConfig } from '../../components/ViewsMenu/ViewsMenu';
import { PRODUCT_TYPE_OPTIONS } from './typeProfiles';

const STOCK_STATUS_OPTIONS = [
	{ label: __('In stock', 'vulocart'), value: 'in_stock' },
	{ label: __('Out of stock', 'vulocart'), value: 'out_of_stock' },
	{ label: __('On backorder', 'vulocart'), value: 'backorder' },
];

const STATUS_OPTIONS = [
	{ label: __('Draft', 'vulocart'), value: 'draft' },
	{ label: __('Published', 'vulocart'), value: 'published' },
	{ label: __('Archived', 'vulocart'), value: 'archived' },
];

interface CategoryOption {
	id: number;
	name: string;
	slug: string;
}

interface ProductMeta {
	sale_price?: number | null;
	stock_status?: string;
	stock_quantity?: number | null;
}

/**
 * Deliberately not `extends TableRow` - `TableRow`'s index signature is
 * `string | number | boolean | React.ReactNode`, which `meta` (a nested
 * object) doesn't satisfy. Every row this app hands to `ProductQuickEdit`
 * is cast `as unknown as QuickEditRow` (same pattern TermsPage.tsx already
 * uses for its own `row as unknown as Term` cast) rather than structurally
 * typed against `TableRow`.
 */
interface QuickEditRow {
	id: number;
	title: string;
	sku?: string | null;
	status: string;
	price: number | null;
	meta?: ProductMeta;
}

interface SavedView {
	name: string;
	params: {
		status: string;
		type: string;
		category: string;
		search: string;
		view?: string;
	};
}

const NO_FILTERS = { status: '', type: '', category: '', search: '' };

/**
 * Built-in views: ready-made shortcuts shown ahead of the merchant's own saved ones. They force their own
 * filters (type, or a server-side `view` such as featured / out of stock), so they work the same for everyone.
 */
const BUILT_IN_VIEWS: {
	id: string;
	label: string;
	hint: string;
	params: SavedView['params'];
}[] = [
	{
		id: 'featured',
		label: __('Featured', 'vulocart'),
		hint: __('Products you have starred', 'vulocart'),
		params: { ...NO_FILTERS, view: 'featured' },
	},
	{
		id: 'out_of_stock',
		label: __('Out of stock', 'vulocart'),
		hint: __('Marked out of stock', 'vulocart'),
		params: { ...NO_FILTERS, view: 'out_of_stock' },
	},
	{
		id: 'no_price',
		label: __('No price', 'vulocart'),
		hint: __('Cannot be bought yet - no price set', 'vulocart'),
		params: { ...NO_FILTERS, view: 'no_price' },
	},
	{
		id: 'hidden',
		label: __('Hidden', 'vulocart'),
		hint: __('Not shown in the shop or search', 'vulocart'),
		params: { ...NO_FILTERS, view: 'hidden' },
	},
	{
		id: 'physical',
		label: __('Physical', 'vulocart'),
		hint: __('Products that ship', 'vulocart'),
		params: { ...NO_FILTERS, type: 'physical' },
	},
	{
		id: 'digital',
		label: __('Digital', 'vulocart'),
		hint: __('Downloads', 'vulocart'),
		params: { ...NO_FILTERS, type: 'digital' },
	},
	{
		id: 'subscription',
		label: __('Subscriptions', 'vulocart'),
		hint: __('Recurring products', 'vulocart'),
		params: { ...NO_FILTERS, type: 'subscription' },
	},
	{
		id: 'service',
		label: __('Services', 'vulocart'),
		hint: __('Services and bookings', 'vulocart'),
		params: { ...NO_FILTERS, type: 'service' },
	},
];

const SAVED_VIEWS_STORAGE_KEY = 'vulocart_products_saved_views';

/**
 * Reads/writes named filter presets to `localStorage` - deliberately not a
 * new DB table/REST endpoint: a "saved view" here is just a bookmark of
 * this admin's own status/type/category/search combo, scoped to their own
 * browser, the same low-stakes tradeoff a browser bookmark already is. If
 * cross-device/shared saved views are ever wanted, that's a real new
 * entity (Suppliers/Pricing-Rules-shaped, `classes/Domain/...` + REST),
 * not this.
 */
function loadSavedViews(): SavedView[] {
	try {
		const raw = window.localStorage.getItem(SAVED_VIEWS_STORAGE_KEY);
		return raw ? JSON.parse(raw) : [];
	} catch {
		return [];
	}
}

/**
 * Saves the product list's saved filters in this browser; silently skipped when storage is unavailable.
 */
function persistSavedViews(views: SavedView[]) {
	try {
		window.localStorage.setItem(SAVED_VIEWS_STORAGE_KEY, JSON.stringify(views));
	} catch {
		// localStorage unavailable (private browsing, quota) - saved views
		// just don't persist across reloads; not worth surfacing an error
		// for a convenience feature.
	}
}

/**
 * "Quick edit" - the handful of things changed most often, in a popup over the list: name, status, SKU, price and sale
 * price, stock, featured and catalog visibility. "Open full editor" is one click away for everything else.
 *
 * Not built on the table's own inline cell editing: the installed zyra build never enters edit mode there. And it sends
 * the product's whole existing `meta` back, because the API replaces meta wholesale - sending only the changed keys
 * would wipe categories, descriptions and everything else the popup doesn't show.
 */
function ProductQuickEdit({ row, onClose, onSaved }: { row: QuickEditRow; onClose: () => void; onSaved: () => void }) {
	const meta = (row.meta || {}) as Record<string, unknown>;
	const tracked = !!meta.stock_management;
	const text = (value: unknown) => (null === value || undefined === value ? '' : String(value));

	const [title, setTitle] = useState(row.title);
	const [sku, setSku] = useState(text(row.sku));
	const [price, setPrice] = useState(text(row.price));
	const [salePrice, setSalePrice] = useState(text(meta.sale_price));
	const [status, setStatus] = useState(row.status);
	const [stockStatus, setStockStatus] = useState(text(meta.stock_status) || 'in_stock');
	const [stockQuantity, setStockQuantity] = useState(text(meta.stock_quantity));
	const [featured, setFeatured] = useState(!!meta.featured);
	const [visibility, setVisibility] = useState(text(meta.catalog_visibility) || 'shop_and_search');
	const [isSaving, setIsSaving] = useState(false);
	const [error, setError] = useState('');

	const onSale = '' !== salePrice && '' !== price && Number(salePrice) < Number(price);
	const saleTooHigh = '' !== salePrice && '' !== price && Number(salePrice) >= Number(price);
	const canSave = title.trim() && !saleTooHigh;

	const save = () => {
		if (!canSave) {
			return;
		}

		setIsSaving(true);
		setError('');

		axios
			.patch(
				getApiLink(vulocartLocalizer, `products/${row.id}`),
				{
					title: title.trim(),
					status,
					sku,
					price: '' === price ? undefined : Number(price),
					meta: {
						...meta,
						sale_price: '' === salePrice ? null : Number(salePrice),
						featured,
						catalog_visibility: visibility,
						...(tracked
							? {
									stock_status: stockStatus,
									stock_quantity: '' === stockQuantity ? null : Number(stockQuantity),
								}
							: { stock_status: stockStatus }),
					},
				},
				{ headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } }
			)
			.then(() => {
				onSaved();
				onClose();
			})
			.catch((reason) => setError(reason?.response?.data?.message || __('Could not save this product.', 'vulocart')))
			.finally(() => setIsSaving(false));
	};

	return (
		<PopupComponent
			open
			onClose={onClose}
			width={34}
			height="auto"
			position="lightbox"
			header={{ icon: 'edit', title: __('Quick edit', 'vulocart') }}
			footer={
				<div className="vulocart-qe-footer">
					<a href={`admin.php?page=products&action=edit&id=${row.id}`}>
						{__('Open full editor', 'vulocart')} <i className="adminfont-pagination-next-arrow" aria-hidden="true" />
					</a>
					<ButtonInput
						buttons={[
							{
								text: __('Cancel', 'vulocart'),
								color: 'purple',
								onClick: onClose,
							},
							{
								text: isSaving ? __('Saving…', 'vulocart') : __('Save changes', 'vulocart'),
								icon: 'check',
								onClick: save,
								disabled: isSaving || !canSave,
							},
						]}
					/>
				</div>
			}
		>
			<div className="vulocart-qe">
				<label className="vulocart-qe-field">
					<span>{__('Name', 'vulocart')}</span>
					<input type="text" value={title} onChange={(event) => setTitle(event.target.value)} />
				</label>

				<div className="vulocart-qe-field">
					<span>{__('Status', 'vulocart')}</span>
					<div className="vulocart-qe-segment" role="radiogroup" aria-label={__('Status', 'vulocart')}>
						{STATUS_OPTIONS.map((option) => (
							<button
								key={option.value}
								type="button"
								role="radio"
								aria-checked={status === option.value}
								className={status === option.value ? `is-active is-${option.value}` : ''}
								onClick={() => setStatus(option.value)}
							>
								{option.label}
							</button>
						))}
					</div>
				</div>

				<div className="vulocart-qe-grid">
					<label className="vulocart-qe-field">
						<span>{__('SKU', 'vulocart')}</span>
						<input type="text" value={sku} onChange={(event) => setSku(event.target.value)} />
					</label>
					<label className="vulocart-qe-field">
						<span>{__('Catalog visibility', 'vulocart')}</span>
						<select value={visibility} onChange={(event) => setVisibility(event.target.value)}>
							<option value="shop_and_search">{__('Shop and search', 'vulocart')}</option>
							<option value="shop_only">{__('Shop only', 'vulocart')}</option>
							<option value="search_only">{__('Search only', 'vulocart')}</option>
							<option value="hidden">{__('Hidden', 'vulocart')}</option>
						</select>
					</label>
				</div>

				<div className="vulocart-qe-grid">
					<label className="vulocart-qe-field">
						<span>{__('Regular price', 'vulocart')}</span>
						<input type="number" min={0} step="any" value={price} onChange={(event) => setPrice(event.target.value)} />
					</label>
					<label className="vulocart-qe-field">
						<span>
							{__('Sale price', 'vulocart')}
							{onSale && <em>{`-${Math.round((1 - Number(salePrice) / Number(price)) * 100)}%`}</em>}
						</span>
						<input type="number" min={0} step="any" className={saleTooHigh ? 'has-error' : ''} value={salePrice} onChange={(event) => setSalePrice(event.target.value)} />
						{saleTooHigh && <small className="vulocart-qe-error">{__('Must be lower than the regular price.', 'vulocart')}</small>}
					</label>
				</div>

				<div className="vulocart-qe-grid">
					<label className="vulocart-qe-field">
						<span>{__('Availability', 'vulocart')}</span>
						<select value={stockStatus} onChange={(event) => setStockStatus(event.target.value)}>
							{STOCK_STATUS_OPTIONS.map((option) => (
								<option key={option.value} value={option.value}>
									{option.label}
								</option>
							))}
						</select>
					</label>
					{tracked ? (
						<label className="vulocart-qe-field">
							<span>{__('Units in stock', 'vulocart')}</span>
							<input type="number" min={0} value={stockQuantity} onChange={(event) => setStockQuantity(event.target.value)} />
						</label>
					) : (
						<div className="vulocart-qe-field">
							<span>{__('Units in stock', 'vulocart')}</span>
							<p className="vulocart-qe-note">{__('Stock tracking is off.', 'vulocart')}</p>
						</div>
					)}
				</div>

				<label className="vulocart-qe-switch">
					<button type="button" role="switch" aria-checked={featured} className={`vulocart-switch${featured ? ' is-on' : ''}`} onClick={() => setFeatured(!featured)}>
						<span aria-hidden="true" />
					</button>
					<div>
						<strong>{__('Featured', 'vulocart')}</strong>
						<small>{__('Highlight it in featured sections of your store.', 'vulocart')}</small>
					</div>
				</label>

				{error && (
					<p className="vulocart-qe-error" role="alert">
						{error}
					</p>
				)}
			</div>
		</PopupComponent>
	);
}

/** Names the current filters as a saved view - a lightbox in place of `window.prompt()`. */
function SavedViewName({ onClose, onSave }: { onClose: () => void; onSave: (name: string) => void }) {
	const [name, setName] = useState('');
	const trimmed = name.trim();

	return (
		<PopupComponent
			open
			onClose={onClose}
			width={26}
			height="auto"
			position="lightbox"
			header={{
				icon: 'plus',
				title: __('Save view', 'vulocart'),
				description: __('Keeps the current status, type, category and search.', 'vulocart'),
			}}
			footer={
				<ButtonInput
					buttons={[
						{
							text: __('Cancel', 'vulocart'),
							color: 'purple',
							onClick: onClose,
						},
						{
							text: __('Save view', 'vulocart'),
							icon: 'check',
							onClick: () => onSave(trimmed),
							disabled: !trimmed,
						},
					]}
				/>
			}
		>
			<div className="vulocart-qe">
				<label className="vulocart-qe-field">
					<span>{__('View name', 'vulocart')}</span>
					<input
						type="text"
						autoFocus
						value={name}
						onChange={(event) => setName(event.target.value)}
						onKeyDown={(event) => {
							if ('Enter' === event.key && trimmed) {
								onSave(trimmed);
							}
						}}
					/>
				</label>
			</div>
		</PopupComponent>
	);
}

/**
 * Bulk edit: one popup for the selected products. Every field starts as "No change" - only what you fill in is
 * applied, through the same bulk endpoints the list always used (status / price / stock), so nothing else is touched.
 */
function ProductBulkEdit({ ids, onClose, onDone }: { ids: number[]; onClose: () => void; onDone: () => void }) {
	const [status, setStatus] = useState('');
	const [price, setPrice] = useState('');
	const [salePrice, setSalePrice] = useState('');
	const [stockStatus, setStockStatus] = useState('');
	const [stockQuantity, setStockQuantity] = useState('');
	const [isSaving, setIsSaving] = useState(false);
	const [error, setError] = useState('');

	const changes = [status, price, salePrice, stockStatus, stockQuantity].filter((value) => '' !== value).length;
	const salePriceTooHigh = '' !== price && '' !== salePrice && Number(salePrice) >= Number(price);

	const apply = () => {
		const headers = { 'X-WP-Nonce': vulocartLocalizer.nonce };
		const calls: Promise<unknown>[] = [];

		if ('' !== status) {
			calls.push(axios.patch(getApiLink(vulocartLocalizer, 'products/bulk-status'), { ids, status }, { headers }));
		}

		if ('' !== price || '' !== salePrice) {
			calls.push(
				axios.patch(
					getApiLink(vulocartLocalizer, 'products/bulk-price'),
					{
						ids,
						...('' !== price ? { price: Number(price) } : {}),
						...('' !== salePrice ? { sale_price: Number(salePrice) } : {}),
					},
					{ headers }
				)
			);
		}

		if ('' !== stockStatus || '' !== stockQuantity) {
			calls.push(
				axios.patch(
					getApiLink(vulocartLocalizer, 'products/bulk-stock'),
					{
						ids,
						...('' !== stockStatus ? { stock_status: stockStatus } : {}),
						...('' !== stockQuantity ? { stock_quantity: Number(stockQuantity) } : {}),
					},
					{ headers }
				)
			);
		}

		setIsSaving(true);
		setError('');

		Promise.all(calls)
			.then(() => {
				onDone();
				onClose();
			})
			.catch((reason) => setError(reason?.response?.data?.message || __('Could not update the selected products.', 'vulocart')))
			.finally(() => setIsSaving(false));
	};

	return (
		<PopupComponent
			open
			onClose={onClose}
			width={36}
			height="auto"
			position="lightbox"
			header={{
				icon: 'setting',
				title: sprintf(/* translators: %d: number of products. */ _n('Edit %d product', 'Edit %d products', ids.length, 'vulocart'), ids.length),
			}}
			footer={
				<div className="vulocart-qe-footer">
					<span className="vulocart-qe-note">
						{0 === changes
							? __('Fill in only what you want to change.', 'vulocart')
							: sprintf(/* translators: %d: number of fields. */ _n('%d change will be applied.', '%d changes will be applied.', changes, 'vulocart'), changes)}
					</span>
					<ButtonInput
						buttons={[
							{
								text: __('Cancel', 'vulocart'),
								color: 'purple',
								onClick: onClose,
							},
							{
								text: isSaving ? __('Applying…', 'vulocart') : __('Apply to selected', 'vulocart'),
								icon: 'check',
								onClick: apply,
								disabled: isSaving || 0 === changes || salePriceTooHigh,
							},
						]}
					/>
				</div>
			}
		>
			<div className="vulocart-qe">
				<div className="vulocart-qe-field">
					<span>{__('Status', 'vulocart')}</span>
					<div className="vulocart-qe-segment" role="radiogroup" aria-label={__('Status', 'vulocart')}>
						{[{ label: __('No change', 'vulocart'), value: '' }, ...STATUS_OPTIONS].map((option) => (
							<button
								key={option.value || 'none'}
								type="button"
								role="radio"
								aria-checked={status === option.value}
								className={status === option.value ? `is-active${option.value ? ` is-${option.value}` : ''}` : ''}
								onClick={() => setStatus(option.value)}
							>
								{option.label}
							</button>
						))}
					</div>
				</div>

				<div className="vulocart-qe-grid">
					<label className="vulocart-qe-field">
						<span>{__('Regular price', 'vulocart')}</span>
						<input type="number" min={0} step="any" placeholder={__('No change', 'vulocart')} value={price} onChange={(event) => setPrice(event.target.value)} />
					</label>
					<label className="vulocart-qe-field">
						<span>{__('Sale price', 'vulocart')}</span>
						<input
							type="number"
							min={0}
							step="any"
							className={salePriceTooHigh ? 'has-error' : ''}
							placeholder={__('No change', 'vulocart')}
							value={salePrice}
							onChange={(event) => setSalePrice(event.target.value)}
						/>
						{salePriceTooHigh && <small className="vulocart-qe-error">{__('Must be lower than the regular price.', 'vulocart')}</small>}
					</label>
				</div>

				<div className="vulocart-qe-grid">
					<label className="vulocart-qe-field">
						<span>{__('Availability', 'vulocart')}</span>
						<select value={stockStatus} onChange={(event) => setStockStatus(event.target.value)}>
							<option value="">{__('No change', 'vulocart')}</option>
							{STOCK_STATUS_OPTIONS.map((option) => (
								<option key={option.value} value={option.value}>
									{option.label}
								</option>
							))}
						</select>
					</label>
					<label className="vulocart-qe-field">
						<span>{__('Units in stock', 'vulocart')}</span>
						<input type="number" min={0} placeholder={__('No change', 'vulocart')} value={stockQuantity} onChange={(event) => setStockQuantity(event.target.value)} />
					</label>
				</div>

				{error && (
					<p className="vulocart-qe-error" role="alert">
						{error}
					</p>
				)}
			</div>
		</PopupComponent>
	);
}

/**
 * Product list: `GET /products` (ProductService, WPDBProductRepository, `vulocart_products`) as a table or a grid of
 * cards. "Add product" and each row's "Edit" are plain links to `admin.php?page=products&action=add` /
 * `...&action=edit&id={id}` (a full page load, not a popup). Products.tsx routes between this component and
 * ProductEdit.tsx from the URL's `action`, `id` and `view`.
 *
 * One row of pills above the list does what used to take two (status chips and "Views"): All, Published, Drafts,
 * Archived, the built-in views (Featured, Out of stock…) and the merchant's saved views, each with its count. A pill
 * with nothing in it hides, unless it is the one picked. Type and Category are the table's filter pills; Product and
 * Price sort. Bulk actions are Edit (a popup for status, price / sale price and stock; see `ProductBulkEdit`) and
 * Delete.
 */
const PRODUCT_STATUSES = ['published', 'draft', 'archived'];

const LAYOUT_KEY = 'vulocart_products_layout';

/** Soft tile colours for products without a photo: one per product, from its id. */
const TILES = ['#e7f3ec', '#efe6dc', '#fdf1e3', '#e6edfb', '#efece4', '#eeeff3', '#f5e8ef', '#f6f0dc'];

type Pill = {
	id: string;
	label: string;
	hint?: string;
	dot?: 'bad' | 'warn';
	params: Partial<SavedView['params']>;
	always?: boolean;
	saved?: SavedView;
};

const readLayout = (): 'list' | 'grid' => {
	try {
		return 'grid' === window.localStorage.getItem(LAYOUT_KEY) ? 'grid' : 'list';
	} catch {
		return 'list';
	}
};

/** The `orderby` the products endpoint takes, from the column zyra sorts by. */
const sortParam = (query: QueryProps): string => {
	const ascending = 'asc' === String(query.order).toLowerCase();

	if ('product' === query.orderby) {
		return ascending ? 'title' : 'title_desc';
	}

	if ('price' === query.orderby) {
		return ascending ? 'price_asc' : 'price_desc';
	}

	return '';
};

type ProductRow = TableRow & { meta?: Record<string, unknown> };

const metaOf = (row: ProductRow) => (row.meta || {}) as Record<string, unknown>;

/** The product's photo, or a soft tile with its first letter. */
function Thumb({ row, large = false }: { row: ProductRow; large?: boolean }) {
	const image = (metaOf(row).featured_image as { url?: string } | null | undefined)?.url;

	return (
		<span className={`vc-prod-thumb${large ? ' is-large' : ''}${image ? '' : ' is-empty'}`} style={image ? undefined : { background: TILES[Number(row.id) % TILES.length] }} aria-hidden="true">
			{image ? (
				<img src={image} alt="" loading="lazy" />
			) : (
				String(row.title || '?')
					.trim()
					.charAt(0)
					.toUpperCase()
			)}
		</span>
	);
}

/** Stock as a number, "3 · Low", "Out of stock", or "Not tracked". */
function Stock({ row, compact = false }: { row: ProductRow; compact?: boolean }) {
	const meta = metaOf(row);
	const threshold = Number(vulocartLocalizer.low_stock_threshold ?? 5);
	const tracked = !!meta.stock_management && null !== meta.stock_quantity && undefined !== meta.stock_quantity;
	const quantity = Number(meta.stock_quantity);

	if ('out_of_stock' === meta.stock_status || (tracked && quantity <= 0)) {
		return <span className="vc-stock is-out">{__('Out of stock', 'vulocart')}</span>;
	}

	if (tracked && quantity <= threshold) {
		return (
			<span className="vc-stock is-low">
				{compact ? sprintf(/* translators: %d: units. */ __('%d left · Low', 'vulocart'), quantity) : sprintf(/* translators: %d: units. */ __('%d · Low', 'vulocart'), quantity)}
			</span>
		);
	}

	if (tracked) {
		return <span className="vc-stock">{compact ? sprintf(/* translators: %d: units. */ __('%d in stock', 'vulocart'), quantity) : quantity}</span>;
	}

	if ('backorder' === meta.stock_status) {
		return <span className="vc-stock is-muted">{__('On backorder', 'vulocart')}</span>;
	}

	return <span className="vc-stock is-muted">{__('Not tracked', 'vulocart')}</span>;
}

export function ProductsList({ status: initialStatus = null }: { status?: string | null } = {}) {
	// The status the list opens on, when a link asks for one (the Dashboard's "finish your drafts").
	const initialView = initialStatus && PRODUCT_STATUSES.includes(initialStatus) ? `status:${initialStatus}` : 'all';
	const [isLoading, setIsLoading] = useState(false);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [rows, setRows] = useState<ProductRow[]>([]);
	const [totalRows, setTotalRows] = useState(0);
	const [counts, setCounts] = useState<Record<string, number>>({});
	const [categoryFilterOptions, setCategoryFilterOptions] = useState<{ label: string; value: string }[]>([]);
	const [quickEditRow, setQuickEditRow] = useState<QuickEditRow | null>(null);
	const [bulkEditIds, setBulkEditIds] = useState<number[]>([]);
	const [isNamingView, setIsNamingView] = useState(false);
	const [savedViews, setSavedViews] = useState<SavedView[]>(loadSavedViews());
	const [activeView, setActiveView] = useState<string>(initialView);
	const [layout, setLayout] = useState<'list' | 'grid'>(readLayout);
	const [viewsConfig, setViewsConfig, restoreViews] = useViewsConfig('vulocart_products_views_config');
	const [lastQuery, setLastQuery] = useState<QueryProps>({});
	const activeRef = useRef(initialView);

	// Anything that adds products from outside the table (an import) asks the list to reload.
	const lastQueryRef = useRef(lastQuery);
	lastQueryRef.current = lastQuery;
	useEffect(() => {
		const reload = () => {
			doRefreshTableData(lastQueryRef.current);
			refreshCounts();
		};
		window.addEventListener('vulocart-products-changed', reload);
		return () => window.removeEventListener('vulocart-products-changed', reload);
		// eslint-disable-next-line react-hooks/exhaustive-deps -- the handler reads the latest query through the ref.
	}, []);

	useEffect(() => {
		axios
			.get<CategoryOption[]>(getApiLink(vulocartLocalizer, 'categories'), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
			})
			.then((response) =>
				setCategoryFilterOptions(
					response.data.map((term) => ({
						label: term.name,
						value: term.slug,
					}))
				)
			);
	}, []);

	// The pills: statuses first, then the built-in views the merchant keeps (Views menu), then their saved views.
	const pills: Pill[] = [
		{ id: 'all', label: __('All', 'vulocart'), params: {}, always: true },
		{
			id: 'status:published',
			label: __('Published', 'vulocart'),
			params: { status: 'published' },
			always: true,
		},
		{
			id: 'status:draft',
			label: __('Drafts', 'vulocart'),
			params: { status: 'draft' },
			always: true,
		},
		...(viewsConfig.enabled
			? BUILT_IN_VIEWS.filter((view) => !viewsConfig.hidden.includes(view.id)).map((view): Pill => ({
					id: `builtin:${view.id}`,
					label: view.label,
					hint: view.hint,
					dot: {
						out_of_stock: 'bad' as const,
						no_price: 'warn' as const,
					}[view.id as 'out_of_stock' | 'no_price'],
					params: { view: view.params.view, type: view.params.type },
				}))
			: []),
		{
			id: 'status:archived',
			label: __('Archived', 'vulocart'),
			params: { status: 'archived' },
		},
		...savedViews.map((view): Pill => ({
			id: `saved:${view.name}`,
			label: view.name,
			params: view.params,
			saved: view,
			always: true,
		})),
	];

	const refreshCounts = () => {
		Promise.all(
			pills
				.filter((pill) => !pill.saved)
				.map((pill) =>
					axios
						.get(getApiLink(vulocartLocalizer, 'products'), {
							headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
							params: {
								status: '',
								type: '',
								view: '',
								...pill.params,
								per_page: 1,
							},
						})
						.then((response): [string, number] => [pill.id, Number(response.headers['x-wp-total']) || 0])
						.catch((): [string, number] => [pill.id, 0])
				)
		).then((entries) => setCounts(Object.fromEntries(entries)));
	};

	useEffect(refreshCounts, [viewsConfig.enabled, viewsConfig.hidden.join(',')]);

	/** The request for the current pill, filters, search and sort. A saved view brings its own filters. */
	const buildQueryParams = (query: QueryProps, includePagination: boolean) => {
		const pill = pills.find((item) => item.id === activeRef.current);
		const own = pill?.params ?? {};
		const params: Record<string, unknown> = pill?.saved
			? {
					status: own.status || '',
					type: own.type || '',
					category: own.category || '',
					search: own.search || '',
					view: own.view || '',
				}
			: {
					status: own.status || '',
					type: own.type || query.filter?.type || '',
					category: query.filter?.category || '',
					search: query.searchValue || '',
					view: own.view || '',
				};

		params.orderby = sortParam(query);

		if (includePagination) {
			params.page = query.paged || 1;
			params.per_page = 'grid' === layout ? 48 : query.per_page || 20;
		}

		return params;
	};

	const doRefreshTableData = (query: QueryProps) => {
		setLastQuery(query);
		setIsLoading(true);

		axios
			.get(getApiLink(vulocartLocalizer, 'products'), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				params: buildQueryParams(query, true),
			})
			.then((response) => {
				const items: ProductRow[] = response.data || [];
				const total = Number(response.headers['x-wp-total']) || 0;

				setRowIds(items.map((item) => Number(item.id)));
				setRows(items);
				setTotalRows(total);
				setIsLoading(false);
			})
			.catch(() => {
				setRows([]);
				setTotalRows(0);
				setIsLoading(false);
			});
	};

	/** After a change to products: the rows and every pill's count. */
	const reload = () => {
		doRefreshTableData(lastQuery);
		refreshCounts();
	};

	const pickView = (id: string) => {
		activeRef.current = id;
		setActiveView(id);
		doRefreshTableData({ ...lastQuery, paged: 1 });
	};

	// The grid has no table to ask for rows: it loads them itself when shown.
	useEffect(() => {
		try {
			window.localStorage.setItem(LAYOUT_KEY, layout);
		} catch {
			// Storage blocked; the layout just isn't remembered.
		}

		// Runs when the layout changes, with the query as it is.
		if ('grid' === layout) {
			doRefreshTableData({ ...lastQuery, paged: 1 });
		}
	}, [layout]);

	// The grid's own search box (the list's lives in the table card): typing waits a beat, then reloads from page 1.
	const [gridSearch, setGridSearch] = useState('');
	const gridSearchTimer = useRef<number | undefined>(undefined);
	const searchGrid = (value: string) => {
		setGridSearch(value);
		window.clearTimeout(gridSearchTimer.current);
		gridSearchTimer.current = window.setTimeout(
			() =>
				doRefreshTableData({
					...lastQueryRef.current,
					searchValue: value,
					paged: 1,
				}),
			300
		);
	};

	// Delete with Undo: the rows leave the list at once, and the delete is only sent once the Undo toast has gone (or
	// the merchant leaves the page). `fetch`, not axios, so a delete sent while the page unloads still arrives.
	const {
		hidden: deletedIds,
		schedule: deleteLater,
		toast: undoToast,
	} = useUndoableDelete({
		commit: (ids, keepalive) =>
			fetch(getApiLink(vulocartLocalizer, 'products/bulk-delete'), {
				method: 'DELETE',
				keepalive,
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': vulocartLocalizer.nonce },
				body: JSON.stringify({ ids }),
			}).then(
				(response) => {
					if (!response.ok) {
						showErrorToast(__('The products could not be deleted.', 'vulocart'));
						throw new Error(String(response.status));
					}

					if (!keepalive) {
						reload();
					}
				},
				(error) => {
					showErrorToast(__('The products could not be deleted.', 'vulocart'));
					throw error;
				}
			),
		message: (count) => sprintf(/* translators: %d: number of products. */ _n('%d product deleted', '%d products deleted', count, 'vulocart'), count),
	});

	const visibleRows = deletedIds.length ? rows.filter((row) => !deletedIds.includes(Number(row.id))) : rows;
	const visibleIds = deletedIds.length ? rowIds.filter((id) => !deletedIds.includes(id)) : rowIds;

	const handleBulkAction = (action: string, selectedIds: number[]) => {
		if (!action || !selectedIds.length) {
			return;
		}

		const [field] = action.split(':');

		if ('edit' === field) {
			setBulkEditIds(selectedIds);
			return;
		}

		if ('delete' === field) {
			deleteLater(selectedIds);
		}
	};

	const STATUS_LABELS: Record<string, string> = {
		published: __('Published', 'vulocart'),
		draft: __('Draft', 'vulocart'),
		archived: __('Archived', 'vulocart'),
	};

	const typeLabel = (type: unknown) => PRODUCT_TYPE_OPTIONS.find((option) => option.value === type)?.label ?? String(type).replace('_', ' ');
	const categoryNames = (row: ProductRow) => ((metaOf(row).categories as string[] | undefined) ?? []).map((slug) => categoryFilterOptions.find((option) => option.value === slug)?.label ?? slug);

	/** What a CSV export holds, in plain columns - the table below merges several of these into one cell. */
	const csvHeaders = {
		title: { label: __('Title', 'vulocart') },
		type: { label: __('Type', 'vulocart') },
		sku: { label: __('SKU', 'vulocart') },
		status: { label: __('Status', 'vulocart') },
		published_at: { label: __('Published', 'vulocart') },
		price: { label: __('Price', 'vulocart') },
		currency: { label: __('Currency', 'vulocart') },
	};

	// Actions other modules add: `{ label, icon, color?, onClick( row ) }` each.
	const extraActions = applyFilters('vulocart_product_row_action_items', []) as {
		label: string;
		icon: string;
		color?: string;
		onClick: (row: Record<string, unknown>) => void;
	}[];

	const editLink = (row: { id?: unknown }) => `admin.php?page=products&action=edit&id=${row.id}`;

	const rowActions = [
		{
			label: __('Edit', 'vulocart'),
			icon: 'edit',
			onClick: (row: Record<string, unknown>) => {
				window.location.href = editLink(row);
			},
		},
		{
			label: __('Quick edit', 'vulocart'),
			icon: 'setting',
			onClick: (row: Record<string, unknown>) => setQuickEditRow(row as unknown as QuickEditRow),
		},
		{
			label: __('Duplicate', 'vulocart'),
			icon: 'copy',
			onClick: (row: Record<string, unknown>) => duplicateProduct(Number(row.id)),
		},
		...extraActions,
		{
			label: __('Delete', 'vulocart'),
			icon: 'delete',
			onClick: (row: Record<string, unknown>) => deleteLater([Number(row.id)]),
		},
	];

	const headers = {
		product: {
			label: __('Product', 'vulocart'),
			isSortable: true,
			required: true,
			render: (row?: TableRow) => {
				if (!row) {
					return null;
				}

				const product = row as ProductRow;

				// The photo, the name (a star when featured), then SKU and type: enough to tell rows apart at a glance.
				return (
					<a className="vc-prod" href={editLink(product)}>
						<Thumb row={product} />
						<span className="vc-prod-text">
							<span className="vc-prod-title">
								{String(product.title)}
								{!!metaOf(product).featured && (
									<span className="vc-prod-star" title={__('Featured', 'vulocart')}>
										★
									</span>
								)}
							</span>
							<span className="vc-prod-sub">
								{product.sku ? String(product.sku) : __('No SKU', 'vulocart')} · {typeLabel(product.type)}
							</span>
						</span>
					</a>
				);
			},
		},
		status: {
			label: __('Status', 'vulocart'),
			render: (row?: TableRow) => {
				const status = String(row?.status ?? '');

				return <span className={`vc-status is-${status}`}>{STATUS_LABELS[status] ?? status}</span>;
			},
		},
		stock: {
			label: __('Stock', 'vulocart'),
			render: (row?: TableRow) => (row ? <Stock row={row as ProductRow} /> : null),
		},
		category: {
			label: __('Category', 'vulocart'),
			render: (row?: TableRow) => {
				const names = row ? categoryNames(row as ProductRow) : [];

				return names.length ? <span className="vc-muted-cell">{names.join(', ')}</span> : <span className="vc-muted-cell">—</span>;
			},
		},
		price: {
			label: __('Price', 'vulocart'),
			isSortable: true,
			isNumeric: true,
			render: (row?: TableRow) =>
				row?.price !== null && row?.price !== undefined ? (
					<strong className="vc-price">{formatMoney(Number(row.price), row.currency as string | null)}</strong>
				) : (
					<span className="vc-muted-cell">{__('No price', 'vulocart')}</span>
				),
		},
		actions: {
			label: __('Actions', 'vulocart'),
			type: 'action' as const,
			actions: rowActions,
		},
	};

	const duplicateProduct = (id: number) => axios.post(getApiLink(vulocartLocalizer, `products/${id}/duplicate`), {}, { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } }).then(reload);

	const downloadSelectedCSV = (selectedIds: number[]) => {
		const selectedRows = rows.filter((row) => selectedIds.includes(Number(row.id)));
		downloadCSV(csvHeaders, selectedRows, `vulocart-products-selected-${new Date().toISOString().slice(0, 10)}.csv`);
	};

	const downloadAllCSV = (query: QueryProps) => {
		axios
			.get(getApiLink(vulocartLocalizer, 'products'), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				params: { ...buildQueryParams(query, false), per_page: 1000 },
			})
			.then((response) => {
				downloadCSV(csvHeaders, response.data || [], `vulocart-products-${new Date().toISOString().slice(0, 10)}.csv`);
			});
	};

	// Only offer to save a view once something narrows the list (a filter, a search, or a pill other than All) and
	// it is not already one of the merchant's saved views: saving "everything" would just be a second "All".
	const currentParams = buildQueryParams(lastQuery, false);
	const canSaveView = !activeView.startsWith('saved:') && ('all' !== activeView || ['type', 'category', 'search'].some((key) => Boolean(currentParams[key])));

	const saveCurrentView = (name: string) => {
		const params = buildQueryParams(lastQuery, false) as unknown as SavedView['params'];
		const next = [...savedViews.filter((view) => view.name !== name), { name, params }];
		setSavedViews(next);
		persistSavedViews(next);
		setIsNamingView(false);
		activeRef.current = `saved:${name}`;
		setActiveView(`saved:${name}`);
	};

	const deleteSavedView = (name: string) => {
		const next = savedViews.filter((view) => view.name !== name);
		setSavedViews(next);
		persistSavedViews(next);
		if (activeView === `saved:${name}`) {
			pickView('all');
		}
	};

	// Buttons other modules add to the header (Pro's CSV import): `{ label, icon?, color?, onClick() }` each.
	const listButtons = applyFilters('vulocart_product_list_buttons', []) as {
		label: string;
		icon?: string;
		color?: string;
		onClick: () => void;
	}[];

	const total = counts.all;

	// No products at all yet: the table says what to do first, with the same buttons as the header.
	const firstRun =
		0 === total
			? {
					icon: 'add-product',
					title: __('Add your first product', 'vulocart'),
					description: listButtons.length
						? __('Start from scratch, or bring the products you already sell over in one go.', 'vulocart')
						: __('Pick what you sell, then give it a name, a price and a photo.', 'vulocart'),
					actions: [
						{ label: __('Add product', 'vulocart'), icon: 'plus', href: 'admin.php?page=products&action=add', primary: true },
						...listButtons.map((button): EmptyAction => ({ label: button.label, icon: button.icon, onClick: button.onClick })),
					],
			  }
			: undefined;
	const attention = (counts['builtin:no_price'] ?? 0) + (counts['builtin:out_of_stock'] ?? 0);
	let summary = __('Physical, digital and service products.', 'vulocart');

	if (undefined !== total) {
		summary = sprintf(/* translators: %d: number of products. */ _n('%d product', '%d products', total, 'vulocart'), total);

		if (attention) {
			summary += ` · ${sprintf(/* translators: %d: products missing a price or out of stock. */ _n('%d needs attention', '%d need attention', attention, 'vulocart'), attention)}`;
		}
	}

	return (
		<ContainerComponent general>
			<ColumnComponent>
				<NavigatorHeaderComponent
					headerIcon="product"
					headerCustomContent={
						<>
							<ButtonInput
								buttons={[
									...listButtons.map((button) => ({
										text: button.label,
										icon: button.icon,
										color: button.color,
										onClick: button.onClick,
									})),
									{
										text: __('Export', 'vulocart'),
										icon: 'download',
										color: 'purple',
										onClick: () => downloadAllCSV(lastQuery),
									},
									{
										text: __('Add product', 'vulocart'),
										icon: 'plus',
										color: '',
										onClick: () => {
											window.location.href = 'admin.php?page=products&action=add';
										},
									},
								]}
							/>
							<ViewsMenu
								builtIns={BUILT_IN_VIEWS}
								config={viewsConfig}
								onChange={(next) => {
									setViewsConfig(next);
									if (activeView.startsWith('builtin:') && (!next.enabled || next.hidden.includes(activeView.slice(8)))) {
										pickView('all');
									}
								}}
								onRestore={restoreViews}
							/>
						</>
					}
					headerTitle={__('Products', 'vulocart')}
					headerDescription={summary}
				/>

				{/* Statuses and views in one row; a saved view keeps its own filters (TableCard can't show them in its pills). */}
				<div className="vc-pills-row">
					<div className="vc-pills" role="tablist" aria-label={__('Views', 'vulocart')}>
						{pills
							.filter((pill) => pill.always || pill.id === activeView || (counts[pill.id] ?? 0) > 0)
							.map((pill) => (
								<span key={pill.id} className={`vc-pill${pill.id === activeView ? ' is-active' : ''}`}>
									<button type="button" role="tab" aria-selected={pill.id === activeView} title={pill.hint} onClick={() => pickView(pill.id)}>
										{pill.dot && <i className={`vc-pill-dot is-${pill.dot}`} aria-hidden="true" />}
										{pill.label}
										{undefined !== counts[pill.id] && <span className="vc-pill-count">{counts[pill.id]}</span>}
									</button>
									{pill.saved && (
										<button
											type="button"
											className="vc-pill-remove"
											aria-label={sprintf(/* translators: %s: view name. */ __('Delete the saved view %s', 'vulocart'), pill.label)}
											onClick={() => deleteSavedView(pill.label)}
										>
											<i className="adminfont-close" aria-hidden="true" />
										</button>
									)}
								</span>
							))}
						{canSaveView && (
							<button type="button" className="vc-pill-save" onClick={() => setIsNamingView(true)}>
								+ {__('Save view', 'vulocart')}
							</button>
						)}
					</div>

					<div className="vc-layout-toggle" role="group" aria-label={__('Layout', 'vulocart')}>
						<button type="button" aria-pressed={'list' === layout} className={'list' === layout ? 'is-on' : ''} onClick={() => setLayout('list')}>
							{__('List', 'vulocart')}
						</button>
						<button type="button" aria-pressed={'grid' === layout} className={'grid' === layout ? 'is-on' : ''} onClick={() => setLayout('grid')}>
							{__('Grid', 'vulocart')}
						</button>
					</div>
				</div>

				{'list' === layout ? (
					<TableCard
						headers={headers}
						rows={visibleRows}
						totalRows={totalRows - (rows.length - visibleRows.length)}
						isLoading={isLoading}
						onQueryUpdate={doRefreshTableData}
						ids={visibleIds}
						search={{
							placeholder: __('Search name or SKU', 'vulocart'),
						}}
						filters={[
							{
								key: 'type',
								label: __('Type', 'vulocart'),
								type: 'select',
								size: 4,
								options: PRODUCT_TYPE_OPTIONS,
							},
							{
								key: 'category',
								label: __('Category', 'vulocart'),
								type: 'select',
								size: 4,
								options: categoryFilterOptions,
							},
						]}
						bulkActions={[
							{
								label: __('Edit', 'vulocart'),
								value: 'edit:popup',
							},
							{
								label: __('Delete', 'vulocart'),
								value: 'delete:confirm',
							},
						]}
						onBulkActionApply={(action: string, selectedIds: number[]) => handleBulkAction(action, selectedIds)}
						onSelectCsvDownloadApply={downloadSelectedCSV}
						emptyMessage={__('No products here yet.', 'vulocart')}
						emptyState={firstRun}
						noun={__('products', 'vulocart')}
					/>
				) : (
					<>
						<label className="vc-grid-search">
							<i className="adminfont-search" aria-hidden="true" />
							<input
								type="search"
								value={gridSearch}
								placeholder={__('Search name or SKU', 'vulocart')}
								aria-label={__('Search products', 'vulocart')}
								onChange={(event) => searchGrid(event.target.value)}
							/>
						</label>
						{!isLoading && !visibleRows.length && gridSearch && <p className="vc-prod-grid-more">{__('Nothing matches. Try another search.', 'vulocart')}</p>}
						<ul className={`vc-prod-grid${isLoading ? ' is-loading' : ''}`}>
							{visibleRows.map((row) => (
								<li key={String(row.id)} className="vc-prod-card">
									<a className="vc-prod-card-link" href={editLink(row)}>
										<Thumb row={row} large />
										<span className={`vc-status is-${String(row.status)} is-badge`}>{STATUS_LABELS[String(row.status)] ?? String(row.status)}</span>
										{!!metaOf(row).featured && <span className="vc-prod-featured">★ {__('Featured', 'vulocart')}</span>}
										<span className="vc-prod-card-body">
											<span className="vc-prod-title">{String(row.title)}</span>
											<span className="vc-prod-card-line">
												<strong className="vc-price">
													{null !== row.price && undefined !== row.price ? formatMoney(Number(row.price), row.currency as string | null) : __('No price', 'vulocart')}
												</strong>
												<Stock row={row} compact />
											</span>
										</span>
									</a>
									<span className="vc-prod-card-actions">
										{rowActions.map((action) => (
											<button
												key={action.label}
												type="button"
												title={action.label}
												aria-label={`${action.label}: ${String(row.title)}`}
												onClick={() => action.onClick(row as Record<string, unknown>)}
											>
												<i className={`adminfont-${action.icon}`} aria-hidden="true" />
											</button>
										))}
									</span>
								</li>
							))}
							<li className="vc-prod-card is-add">
								<a href="admin.php?page=products&action=add">
									<span aria-hidden="true">+</span>
									{__('Add product', 'vulocart')}
								</a>
							</li>
						</ul>
					</>
				)}
				{'grid' === layout && totalRows > rows.length && (
					<p className="vc-prod-grid-more">
						{sprintf(/* translators: 1: products shown, 2: all products. */ __('Showing %1$d of %2$d. Switch to the list to page through and filter.', 'vulocart'), rows.length, totalRows)}
					</p>
				)}
			</ColumnComponent>

			{undoToast}

			{isNamingView && <SavedViewName onClose={() => setIsNamingView(false)} onSave={saveCurrentView} />}

			{applyFilters('vulocart_product_list_overlay', null) as ReactNode}

			{bulkEditIds.length > 0 && <ProductBulkEdit ids={bulkEditIds} onClose={() => setBulkEditIds([])} onDone={reload} />}

			{quickEditRow && <ProductQuickEdit row={quickEditRow} onClose={() => setQuickEditRow(null)} onSaved={reload} />}
		</ContainerComponent>
	);
}

export default ProductsList;
