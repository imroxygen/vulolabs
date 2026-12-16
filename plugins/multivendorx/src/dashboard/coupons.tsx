/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

import {
	ButtonInput,
	TextInput,
	SelectInput,
	TextAreaInput,
	ToggleInput,
	RandomkeyInput,
	EmailInput,
} from '@zyra/inputs';
import {
	FormGroupComponent,
	FormGroupWrapperComponent,
	PopupComponent,
	NoticeComponent,
	NavigatorHeaderComponent,
	TabsComponent,
} from '@zyra/components';
import { TableCard, TableRow, QueryProps, CategoryCount } from '@zyra/table';

import axios from 'axios';
import Popup from '../components/Popup/Popup';
import {
	formatCurrency,
	formatDate,
	formatStatusLabel,
	toWcIsoDate,
	truncateText,
} from '@/services/commonFunction';

const COUPON_STATUS_MAP: Record<string, string> = {
	all: __('All', 'dc-woocommerce-multi-vendor'),
	publish: __('Published', 'dc-woocommerce-multi-vendor'),
	draft: __('Draft', 'dc-woocommerce-multi-vendor'),
	pending: __('Pending', 'dc-woocommerce-multi-vendor'),
};
const discountOptions = [
	{ label: __('Percentage discount', 'dc-woocommerce-multi-vendor'), value: 'percent' },
	// { label: 'Fixed cart discount', value: 'fixed_cart' },
	{ label: __('Fixed product discount', 'dc-woocommerce-multi-vendor'), value: 'fixed_product' },
];

const formatDateForInput = (dateString?: string | null) => {
	if (!dateString) {
		return '';
	}
	const date = new Date(dateString);
	const year = date.getFullYear();
	const month = String(date.getMonth() + 1).padStart(2, '0');
	const day = String(date.getDate()).padStart(2, '0');
	return `${year}-${month}-${day}`;
};

const AllCoupon: React.FC = () => {
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [isLoading, setIsLoading] = useState(false);
	const [totalRows, setTotalRows] = useState<number>(0);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [categoryCounts, setCategoryCounts] = useState<
		CategoryCount[] | null
	>(null);

	const [validationErrors, setValidationErrors] = useState<{
		[key: string]: string;
	}>({});
	const [confirmOpen, setConfirmOpen] = useState(false);
	const [selectedCoupon, setSelectedCoupon] = useState<{ id: number } | null>(
		null
	);

	const handleConfirmDelete = () => {
		if (!selectedCoupon) {
			return;
		}

		axios
			.delete(
				`${multivendorxAppLocalizer.apiUrl}/wc/v3/coupons/${selectedCoupon.id}`,
				{
					headers: {
						'X-WP-Nonce': multivendorxAppLocalizer.nonce,
					},
					params: {
						force: true,
					},
				}
			)
			.then(() => {
				doRefreshTableData({});
			})
			.catch((err) => {
				console.error('Error deleting coupon:', err);
			})
			.finally(() => {
				setConfirmOpen(false);
				setSelectedCoupon(null);
			});
	};

	const validateForm = () => {
		const errors: { [key: string]: string } = {};
		const validation = applyFilters(
			'multivendorx_coupon_create_limit',
			{ allowed: true, message: '' });

		if (!validation.allowed) {
			errors.errorMsg = validation.message;
		}

		if (!formData.title.trim()) {
			errors.title = __('Coupon code is required', 'dc-woocommerce-multi-vendor');
		}

		if (!formData.discount_type.trim()) {
			errors.discount_type = __(
				'Discount type is required',
				'dc-woocommerce-multi-vendor'
			);
		}

		setValidationErrors(errors);
		return Object.keys(errors).length === 0;
	};

	const defaultFormData = {
		title: '',
		content: '',
		discount_type: '',
		coupon_amount: '',
		free_shipping: 'no',
		expiry_date: '',
		usage_limit: '',
		limit_usage_to_x_items: '',
		usage_limit_per_user: '',
		minimum_amount: '',
		maximum_amount: '',
		individual_use: 'no',
		exclude_sale_items: 'no',
		product_ids: [],
		exclude_product_ids: [],
		product_categories: [],
		exclude_product_categories: [],
		customer_email: '',
		id: undefined,
	};

	const [formData, setFormData] = useState({
		title: '',
		content: '',
		discount_type: '',
		coupon_amount: 0,
		free_shipping: 'no',
		expiry_date: '',
		usage_limit: 0,
		limit_usage_to_x_items: 0,
		usage_limit_per_user: 0,
		minimum_amount: 0,
		maximum_amount: 0,
		individual_use: 'no',
		exclude_sale_items: 'no',
		product_ids: [],
		exclude_product_ids: [],
		product_categories: [],
		exclude_product_categories: [],
		customer_email: '',
	});

	const [AddCoupon, setAddCoupon] = useState(false);

	const handleEditCoupon = (couponId: number) => {
		axios
			.get(`${multivendorxAppLocalizer.apiUrl}/wc/v3/coupons/${couponId}`, {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			})
			.then((res) => {
				const coupon = res.data;

				setFormData({
					title: coupon.code,
					content: coupon.description || '',
					discount_type: coupon.discount_type,
					coupon_amount: coupon.amount,
					free_shipping: coupon.free_shipping ? 'yes' : 'no',
					expiry_date: formatDateForInput(coupon.date_expires),
					usage_limit: coupon.usage_limit || '',
					limit_usage_to_x_items: coupon.limit_usage_to_x_items || '',
					usage_limit_per_user: coupon.usage_limit_per_user || '',
					minimum_amount: coupon.minimum_amount || 0,
					maximum_amount: coupon.maximum_amount || 0,
					individual_use: coupon.individual_use ? 'yes' : 'no',
					exclude_sale_items: coupon.exclude_sale_items
						? 'yes'
						: 'no',
					product_ids: coupon.product_ids || [],
					exclude_product_ids: coupon.excluded_product_ids || [],
					product_categories: coupon.product_categories || [],
					exclude_product_categories:
						coupon.excluded_product_categories || [],
					customer_email: (coupon.email_restrictions || []).join(','),
					id: coupon.id,
				});

				setAddCoupon(true);
			})
			.catch(() => {
				alert('Failed to fetch coupon details. Please try again.');
			});
	};

	const handleSave = (status: 'draft' | 'publish') => {
		if (!validateForm()) {
			return; // Stop submission if errors exist
		}

		const payload = {
			code: formData.title,
			description: formData.content,
			discount_type: formData.discount_type,
			amount: formData.coupon_amount,
			individual_use: formData.individual_use === 'yes',
			exclude_sale_items: formData.exclude_sale_items === 'yes',
			free_shipping: formData.free_shipping === 'yes',
			minimum_amount: formData.minimum_amount || 0,
			maximum_amount: formData.maximum_amount || 0,
			usage_limit: formData.usage_limit || 0,
			limit_usage_to_x_items: formData.limit_usage_to_x_items || 0,
			usage_limit_per_user: formData.usage_limit_per_user || 0,
			date_expires: formData.expiry_date || '',
			email_restrictions: formData.customer_email
				? formData.customer_email.split(',')
				: [],
			product_ids: formData.product_ids || [],
			excluded_product_ids: formData.exclude_product_ids || [],
			product_categories: formData.product_categories || [],
			excluded_product_categories:
				formData.exclude_product_categories || [],
			status: status,
			meta_data: [
				{
					key: 'multivendorx_store_id',
					value: multivendorxAppLocalizer.store_id,
				},
			],
		};

		const request = formData.id
			? axios.post(
				`${multivendorxAppLocalizer.apiUrl}/wc/v3/coupons/${formData.id}`,
				payload,
				{ headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce } }
			)
			: axios.post(`${multivendorxAppLocalizer.apiUrl}/wc/v3/coupons`, payload, {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			});

		request
			.then(() => {
				doRefreshTableData({});
				setAddCoupon(false);
				fetchCouponStatusCounts();
				setFormData({
					title: '',
					content: '',
					discount_type: '',
					coupon_amount: 0,
					free_shipping: 'no',
					expiry_date: '',
					usage_limit: 0,
					limit_usage_to_x_items: 0,
					usage_limit_per_user: 0,
					minimum_amount: 0,
					maximum_amount: 0,
					individual_use: 'no',
					exclude_sale_items: 'no',
					product_ids: [],
					exclude_product_ids: [],
					product_categories: [],
					exclude_product_categories: [],
					customer_email: '',
					id: null,
				});
			})
			.catch((err) => {
				console.error('Error saving coupon:', err);
			});
	};

	const tabs = [
		{
			id: 'general',
			label: __('General', 'dc-woocommerce-multi-vendor'),
			content: (
				<FormGroupWrapperComponent>
					<FormGroupComponent
						label={__('Discount type', 'dc-woocommerce-multi-vendor')}
						htmlFor="discount_type"
						notice={validationErrors.discount_type}
					>
						<SelectInput
							name="discount_type"
							value={formData.discount_type}
							options={discountOptions}
							onChange={(value) =>
								setFormData({
									...formData,
									discount_type: value || '',
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Coupon amount', 'dc-woocommerce-multi-vendor')}
						htmlFor="coupon_amount"
					>
						<TextInput
							type="number"
							name="coupon_amount"
							value={formData.coupon_amount}
							onChange={(value) =>
								setFormData({
									...formData,
									coupon_amount: value,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Allow free shipping', 'dc-woocommerce-multi-vendor')}
						htmlFor="free_shipping"
					>
						<ToggleInput
							options={[
								{
									key: 'yes',
									value: 'yes',
									label: __('Yes', 'dc-woocommerce-multi-vendor'),
								},
								{
									key: 'no',
									value: 'no',
									label: __('No', 'dc-woocommerce-multi-vendor'),
								},
							]}
							value={formData.free_shipping}
							onChange={(val) =>
								setFormData({
									...formData,
									free_shipping: val,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Coupon expiry date', 'dc-woocommerce-multi-vendor')}
						htmlFor="expiry_date"
					>
						<TextInput
							type="date"
							name="expiry_date"
							value={formData.expiry_date}
							onChange={(value) =>
								setFormData({
									...formData,
									expiry_date: value,
								})
							}
						/>
					</FormGroupComponent>
				</FormGroupWrapperComponent>
			),
		},
		{
			id: 'limits',
			label: __('Usage Limits', 'dc-woocommerce-multi-vendor'),
			content: (
				<FormGroupWrapperComponent>
					<FormGroupComponent
						label={__('Usage limit per coupon', 'dc-woocommerce-multi-vendor')}
						htmlFor="usage_limit"
					>
						<TextInput
							type="number"
							name="usage_limit"
							value={formData.usage_limit}
							onChange={(value) =>
								setFormData({
									...formData,
									usage_limit: value,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Limit usage to X items', 'dc-woocommerce-multi-vendor')}
						htmlFor="limit_usage_to_x_items"
					>
						<TextInput
							type="number"
							name="limit_usage_to_x_items"
							value={formData.limit_usage_to_x_items}
							onChange={(value) =>
								setFormData({
									...formData,
									limit_usage_to_x_items: value,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Usage limit per user', 'dc-woocommerce-multi-vendor')}
						htmlFor="usage_limit_per_user"
					>
						<TextInput
							type="number"
							name="usage_limit_per_user"
							value={formData.usage_limit_per_user}
							onChange={(value) =>
								setFormData({
									...formData,
									usage_limit_per_user: value,
								})
							}
						/>
					</FormGroupComponent>
				</FormGroupWrapperComponent>
			),
		},
		{
			id: 'restriction',
			label: __('Usage Restriction', 'dc-woocommerce-multi-vendor'),
			content: (
				<FormGroupWrapperComponent>
					<FormGroupComponent
						label={__('Minimum spend', 'dc-woocommerce-multi-vendor')}
						htmlFor="minimum_amount"
					>
						<TextInput
							type="number"
							name="minimum_amount"
							value={formData.minimum_amount}
							onChange={(value) =>
								setFormData({
									...formData,
									minimum_amount: value,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Maximum spend', 'dc-woocommerce-multi-vendor')}
						htmlFor="maximum_amount"
					>
						<TextInput
							type="number"
							name="maximum_amount"
							value={formData.maximum_amount}
							onChange={(value) =>
								setFormData({
									...formData,
									maximum_amount: value,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Individual use only', 'dc-woocommerce-multi-vendor')}
						htmlFor="individual_use"
					>
						<ToggleInput
							options={[
								{
									key: 'yes',
									value: 'yes',
									label: __('Yes', 'dc-woocommerce-multi-vendor'),
								},
								{
									key: 'no',
									value: 'no',
									label: __('No', 'dc-woocommerce-multi-vendor'),
								},
							]}
							value={formData.individual_use}
							onChange={(val: string) =>
								setFormData({
									...formData,
									individual_use: val,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Exclude sale items', 'dc-woocommerce-multi-vendor')}
						htmlFor="exclude_sale_items"
					>
						<ToggleInput
							options={[
								{
									key: 'yes',
									value: 'yes',
									label: __('Yes', 'dc-woocommerce-multi-vendor'),
								},
								{
									key: 'no',
									value: 'no',
									label: __('No', 'dc-woocommerce-multi-vendor'),
								},
							]}
							value={formData.exclude_sale_items}
							onChange={(val: string) =>
								setFormData({
									...formData,
									exclude_sale_items: val,
								})
							}
						/>
					</FormGroupComponent>

					<FormGroupComponent
						label={__('Allowed emails', 'dc-woocommerce-multi-vendor')}
						htmlFor="customer_email"
					>
						<EmailInput
							value={
								formData.customer_email
									? [formData.customer_email]
									: []
							}
							placeholder={__(
								'Enter email...',
								'dc-woocommerce-multi-vendor'
							)}
							onChange={(emails) =>
								setFormData({
									...formData,
									customer_email: emails?.[0] || '',
								})
							}
						/>
					</FormGroupComponent>

					{applyFilters(
						'multivendorx_coupon_usage_restriction_fields',
						null,
						formData,
						setFormData
					)}
					
				</FormGroupWrapperComponent>
			),
		},
	];

	const fetchCouponStatusCounts = () => {
		const requests = Object.keys(COUPON_STATUS_MAP).map((status) => {
			const params = {
				meta_key: 'multivendorx_store_id',
				value: multivendorxAppLocalizer.store_id,
				status: status === 'all' ? 'any' : status,
			};

			return axios
				.get(`${multivendorxAppLocalizer.apiUrl}/wc/v3/coupons`, {
					headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
					params,
				})
				.then((res) => {
					const total = parseInt(res.headers['x-wp-total'] || '0');

					return {
						value: status,
						label: COUPON_STATUS_MAP[status],
						count: total,
					};
				});
		});

		Promise.allSettled(requests)
			.then((results) => {
				const counts = results
					.filter(
						(
							result
						): result is PromiseFulfilledResult<CategoryCount> =>
							result.status === 'fulfilled'
					)
					.map((result) => result.value);

				setCategoryCounts(counts);
			})
			.catch((error) => {
				console.error('Error fetching coupon status counts:', error);
			});
	};

	const handleBulkAction = (action: string, selectedIds: []) => {
		if (!selectedIds.length) {
			return;
		}

		if (!action) {
			return;
		}

		if (action === 'delete') {
			axios
				.post(
					`${multivendorxAppLocalizer.apiUrl}/wc/v3/coupons/batch`,
					{
						delete: selectedIds,
					},
					{
						headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
					}
				)
				.then(() => {
					// Refresh the data after action
					fetchCouponStatusCounts();
					doRefreshTableData({});
				})
				.catch((err: unknown) => {
					console.error('Error performing bulk coupon action:', err);
				});
		}
	};

	useEffect(() => {
		fetchCouponStatusCounts();
	}, []);

	const bulkActions = [{ label: 'Delete', value: 'delete' }];

	const headers = {
		code: {
			label: __('Code', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			descriptionKey: 'info_descriptions',
			badgesKey: 'info_badges',
			width: '45%'
		},
		amount_display: {
			label: __('Amount', 'dc-woocommerce-multi-vendor'),
			labelKey: 'amount_label',
			type: 'labeled',
			valueType: 'text',
		},
		created_expiry: {
			label: __('Created / Expiry', 'dc-woocommerce-multi-vendor'),
			type: 'labeled',
			valueType: 'text',
		},
		action: {
			type: 'action',
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			actions: [
				{
					label: __('Edit', 'dc-woocommerce-multi-vendor'),
					icon: 'edit',
					onClick: (row) => handleEditCoupon(row.id),
				},
				{
					label: __('Delete', 'dc-woocommerce-multi-vendor'),
					icon: 'delete',
					onClick: (row) => {
						setSelectedCoupon({ id: row.id });
						setConfirmOpen(true);
					},
					className: 'danger',
				},
			],
		},
	};

	const discountTypeLabels: Record<string, string> = {
		percent: __('Percentage Discount', 'dc-woocommerce-multi-vendor'),
		fixed_cart: __('Fixed Cart Discount', 'dc-woocommerce-multi-vendor'),
		fixed_product: __('Fixed Product Discount', 'dc-woocommerce-multi-vendor'),
	};

	const discountTypeColors: Record<string, string> = {
		percent: 'purple',
		fixed_cart: 'blue',
		fixed_product: 'yellow',
	};

	const infoRows = rows.map((row: any) => ({
		...row,
		info_icon: 'coupon',
		info_descriptions: [
			{
				label: __('By', 'dc-woocommerce-multi-vendor'),
				icon: 'storefront',
				value: row.store_name || '—',
			},
			...(row.description
				? [
						{
							label: __('Description', 'dc-woocommerce-multi-vendor'),
							icon: 'text',
							value: truncateText(row.description, 20),
						},
					]
				: []),
		],
		info_badges: [
			{
				text: formatStatusLabel(row.status),
				color: `badge-${row.status}`,
			},
			{
				text:
					discountTypeLabels[row.discount_type] ||
					formatStatusLabel(row.discount_type || ''),
				color: discountTypeColors[row.discount_type] || 'teal',
			},
		],
		amount_label:
			row.discount_type === 'percent'
				? __('Percentage', 'dc-woocommerce-multi-vendor')
				: __('Amount', 'dc-woocommerce-multi-vendor'),
		amount_display:
			row.discount_type === 'percent'
				? `${row.amount}%`
				: formatCurrency(row.amount),
		created_expiry: `${formatDate(row.date_created)} / ${
			row.date_expires ? formatDate(row.date_expires) : '—'
		}`,
	}));

	const doRefreshTableData = (query: QueryProps) => {
		setIsLoading(true);
		axios
			.get(`${multivendorxAppLocalizer.apiUrl}/wc/v3/coupons`, {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: {
					page: query.paged || 1,
					per_page: query.per_page || 10,
					status: query.categoryFilter || '',
					search: query.searchValue || '',
					after: query.filter?.created_at?.startDate
						? toWcIsoDate(
							query.filter.created_at.startDate,
							'start'
						)
						: undefined,

					before: query.filter?.created_at?.endDate
						? toWcIsoDate(query.filter.created_at.endDate, 'end')
						: undefined,
					discount_type: query.filter?.couponType,
					meta_key: 'multivendorx_store_id',
					value: multivendorxAppLocalizer.store_id,
				},
			})
			.then((response) => {
				const items = response.data || [];
				const ids = items
					.filter((item) => item?.id != null)
					.map((item) => item.id);

				setRowIds(ids);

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

	const filters = [
		{
			key: 'couponType',
			label: __('Select Coupon Type', 'dc-woocommerce-multi-vendor'),
			type: 'select',
			size: 18,
			options: [
				{
					label: __('Percentage Discount', 'dc-woocommerce-multi-vendor'),
					value: 'percent',
				},
				{
					label: __('Fixed Cart Discount', 'dc-woocommerce-multi-vendor'),
					value: 'fixed_cart',
				},
				{
					label: __('Fixed Product Discount', 'dc-woocommerce-multi-vendor'),
					value: 'fixed_product',
				},
			],
		},
		{
			key: 'created_at',
			label: __('Created Date', 'dc-woocommerce-multi-vendor'),
			type: 'date',
		},
	];
	return (
		<>
			<NavigatorHeaderComponent
				headerTitle={__('Coupons', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Create, view, and manage all your store coupons from one place.',
					'dc-woocommerce-multi-vendor'
				)}
				buttons={[
					{
						label: __('Add New', 'dc-woocommerce-multi-vendor'),
						icon: 'plus',
						onClick: () => {
							setFormData({ ...defaultFormData });
							setAddCoupon(true);
						},
					},
				]}
			/>

			{AddCoupon && (
				<PopupComponent
					open={AddCoupon}
					onClose={() => setAddCoupon(false)}
					width={31.25}
					height="70%"
					className="popup-drawer"
					header={{
						icon: 'coupon',
						title: __('Add Coupon', 'dc-woocommerce-multi-vendor'),
						description: __(
							'Set code, discount, and usage limits, then activate.',
							'dc-woocommerce-multi-vendor'
						),
					}}
					footer={
						<ButtonInput
							buttons={[
								{
									icon: 'contact-form',
									text: __('Draft', 'dc-woocommerce-multi-vendor'),
									color: 'border-red',
									onClick: () => handleSave('draft'),
								},
								{
									icon: 'save',
									text: __('Publish', 'dc-woocommerce-multi-vendor'),
									onClick: () => handleSave('publish'),
								},
							]}
						/>
					}
				>
					<>
						<FormGroupWrapperComponent>
							<FormGroupComponent
								label={__('Coupon code', 'dc-woocommerce-multi-vendor')}
								htmlFor="title"
								className="copy-btn"
								notice={validationErrors.title}
							>
								<TextInput
									type="text"
									name="title"
									value={formData.title}
									generate={true}
									onChange={(value) =>
										setFormData({
											...formData,
											title: value,
										})
									}
								/>
								<RandomkeyInput
									value={formData.title}
									length={10}
									onChange={(value) => {
										setFormData({
											...formData,
											title: value,
										});
									}}
								/>
							</FormGroupComponent>

							<FormGroupComponent
								label={__(
									'Description (optional)',
									'dc-woocommerce-multi-vendor'
								)}
								htmlFor="title"
							>
								<TextAreaInput
									name="content"
									rowNumber={6}
									value={formData.content}
									onChange={(value) =>
										setFormData({
											...formData,
											content: value,
										})
									}
								/>
							</FormGroupComponent>
						</FormGroupWrapperComponent>
						<TabsComponent
							tabs={tabs.map((tab) => ({
								label: __(tab.label, 'dc-woocommerce-multi-vendor'),
								content: tab.content,
							}))}
						/>
					</>
				</PopupComponent>
			)}
			<PopupComponent
				position="lightbox"
				open={confirmOpen}
				onClose={() => setConfirmOpen(false)}
				width={31.25}
				height="auto"
			>
				<Popup
					confirmMode
					title={__('Delete Coupon', 'dc-woocommerce-multi-vendor')}
					confirmMessage={__('Are you sure?', 'dc-woocommerce-multi-vendor')}
					confirmYesText={__('Delete', 'dc-woocommerce-multi-vendor')}
					confirmNoText={__('Cancel', 'dc-woocommerce-multi-vendor')}
					onConfirm={handleConfirmDelete}
					onCancel={() => {
						setConfirmOpen(false);
						setSelectedCoupon(null);
					}}
				/>
			</PopupComponent>
			{validationErrors.errorMsg && (
				<NoticeComponent
					type="error"
					validity={2000}
					displayPosition="notice"
					message={validationErrors.errorMsg}
				/>
			)}
			<TableCard
				headers={headers}
				variant="transparent"
				rows={infoRows}
				totalRows={totalRows}
				isLoading={isLoading}
				onQueryUpdate={doRefreshTableData}
				ids={rowIds}
				categoryCounts={categoryCounts}
				search={{}}
				filters={filters}
				bulkActions={bulkActions}
				onBulkActionApply={(action: string, selectedIds: []) => {
					handleBulkAction(action, selectedIds);
				}}
				format={multivendorxAppLocalizer.date_format}
				currency={{
					currencySymbol: multivendorxAppLocalizer.currency_symbol,
					priceDecimals: multivendorxAppLocalizer.price_decimals,
					decimalSeparator: multivendorxAppLocalizer.decimal_separator,
					thousandSeparator: multivendorxAppLocalizer.thousand_separator,
					currencyPosition: multivendorxAppLocalizer.currency_position,
				}}
			/>
		</>
	);
};

export default AllCoupon;
