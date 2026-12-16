/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';
import {
	FormGroupWrapperComponent,
	FormGroupComponent,
	PopupComponent,
} from '@zyra/components';
import { ButtonInput, ToggleInput, TextAreaInput } from '@zyra/inputs';
import { TableCard, TableRow, QueryProps, CategoryCount } from '@zyra/table';
import Popup from '../../../src/components/Popup/Popup';
import {
	formatDate,
	formatLocalDate,
	formatStatusLabel,
	truncateText,
} from '../../../src/services/commonFunction';
import ListGate from '../../../src/components/Popup/ListGate';
import useNoRecordsYet from '../../../src/components/Popup/useNoRecordsYet';
import {
	SAMPLE_REVIEWS,
	sampleCategoryCounts,
} from '../../../src/components/Popup/sampleRows';

type Review = {
	id: number;
	store_id: number;
	customer_id: number;
	customer_name: string;
	order_id: number;
	overall_rating: number;
	review_title: string;
	review_content: string;
	status: string;
	reported: number;
	reply: string;
	reply_date: string;
	date_created: string;
	date_modified: string;
	review_images: string[];
	time_ago: string;
	store_name?: string;
};
type StoreOption = {
	label: string;
	value: number;
};
const StoreReviews: React.FC = () => {
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [isLoading, setIsLoading] = useState(false);
	const [totalRows, setTotalRows] = useState<number>(0);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [store, setStore] = useState<StoreOption[] | null>(null);
	const [categoryCounts, setCategoryCounts] = useState<
		CategoryCount[] | null
	>(null);

	const [selectedReview, setSelectedReview] = useState<Review | null>(null);
	const [replyText, setReplyText] = useState<string>('');

	const [selectedRv, setSelectedRv] = useState<{
		id: number;
	} | null>(null);
	const [confirmOpen, setConfirmOpen] = useState(false);

	const handleConfirmDelete = () => {
		if (!selectedRv) {
			return;
		}

		axios({
			method: 'DELETE',
			url: getApiLink(multivendorxAppLocalizer, `reviews/${selectedRv.id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
		})
			.then(() => {
				// refresh table after deletion
				doRefreshTableData({});
			})
			.finally(() => {
				setConfirmOpen(false);
				setSelectedRv(null);
			});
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

	// 🔹 Handle reply saving
	const handleSaveReply = () => {
		if (!selectedReview) {
			return;
		}

		axios({
			method: 'POST',
			url: getApiLink(multivendorxAppLocalizer, `reviews/${selectedReview.id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: {
				reply: replyText,
				status: selectedReview.status,
			},
		})
			.then(() => {
				// Refresh table data after saving
				doRefreshTableData({});
				setSelectedReview(null);
				setReplyText('');
			})
			.catch(() => {
				alert(__('Failed to save reply', 'dc-woocommerce-multi-vendor'));
			});
	};

	const fetchReviewById = (id: number) => {
		axios
			.get(getApiLink(multivendorxAppLocalizer, `reviews/${id}`), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			})
			.then((response) => {
				const item = response.data;
				if (item) {
					setSelectedReview(item);
					setReplyText(item.reply || '');
				}
			})
			.catch(() => {
				alert(__('Failed to fetch review data', 'dc-woocommerce-multi-vendor'));
			});
	};

	const headers = {
		customer_name: {
			label: __('Customer', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			descriptionKey: 'info_descriptions',
			badgesKey: 'info_badges',
		},
		action: {
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			type: 'action',
			actions: [
				{
					label: __('Reply / Edit', 'dc-woocommerce-multi-vendor'),
					icon: 'edit',
					onClick: (row) => fetchReviewById(row.id),
				},
				{
					label: __('Delete', 'dc-woocommerce-multi-vendor'),
					icon: 'delete',
					onClick: (row) => {
						setSelectedRv({ id: row.id });
						setConfirmOpen(true);
					},
				},
			],
		},
	};

	/** A record as a table row; the sample rows go through it too, so they look like real ones. */
	const toInfoRow = (row: any) => {
		const rating = Math.round(row.overall_rating || 0);
		return {
			...row,
			info_icon: 'person',
			info_descriptions: [
				{
					label: __('Store', 'dc-woocommerce-multi-vendor'),
					icon: 'storefront',
					value: row.store_name || '—',
				},
				{
					label: __('Rating', 'dc-woocommerce-multi-vendor'),
					value: (
						<span className="review">
							{[...Array(rating)].map((_, i) => (
								<i
									key={`filled-${i}`}
									className="star-icon adminfont-star"
								/>
							))}
							{[...Array(5 - rating)].map((_, i) => (
								<i
									key={`empty-${i}`}
									className="star-icon adminfont-star-o"
								/>
							))}
						</span>
					),
				},
				{
					label: __('Review', 'dc-woocommerce-multi-vendor'),
					icon: 'store-review',
					value: row.review_title || '—',
				},
				{
					label: __('Details', 'dc-woocommerce-multi-vendor'),
					icon: 'text',
					value: truncateText(row.review_content, 20) || '—',
				},
			],
			info_badges: [
				{
					text: formatStatusLabel(row.status),
					color: `badge-${row.status}`,
				},
				{ text: formatDate(row.date_created), color: 'blue' },
			],
		};
	};
	const infoRows = rows.map(toInfoRow);

	const filters = [
		{
			key: 'storeId',
			label: __('Select Stores', 'dc-woocommerce-multi-vendor'),
			type: 'select',
			options: store,
		},
		{
			key: 'rating',
			label: __('Select Rating', 'dc-woocommerce-multi-vendor'),
			type: 'select',
			options: [
				{ label: __('All', 'dc-woocommerce-multi-vendor'), value: '' },
				{ label: __('5 Stars & Up', 'dc-woocommerce-multi-vendor'), value: '5' },
				{ label: __('4 Stars & Up', 'dc-woocommerce-multi-vendor'), value: '4' },
				{ label: __('3 Stars & Up', 'dc-woocommerce-multi-vendor'), value: '3' },
				{ label: __('2 Stars & Up', 'dc-woocommerce-multi-vendor'), value: '2' },
				{ label: __('1 Stars & Up', 'dc-woocommerce-multi-vendor'), value: '1' },
			],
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
			.get(getApiLink(multivendorxAppLocalizer, 'reviews'), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				params: {
					page: query.paged || 1,
					row: query.per_page || 10,
					status:
						query.categoryFilter === 'all'
							? ''
							: query.categoryFilter,
					search_value: query.searchValue || '',
					store_id: query?.filter?.storeId,
					start_date: query.filter?.created_at?.startDate
						? formatLocalDate(query.filter.created_at.startDate)
						: '',
					end_date: query.filter?.created_at?.endDate
						? formatLocalDate(query.filter.created_at.endDate)
						: '',
					overall_rating: query?.filter?.rating,
					order_by: query.orderby,
					order: query.order,
				},
			})
			.then((response) => {
				const items = response.data || [];
				const ids = items
					.filter((item) => item?.id != null)
					.map((item) => item.id);

				setRowIds(ids);
				setRows(items);
				window.multivendorxCustomerStore?.setCount(
					'store-review',
					Number(response.headers['x-wp-status-pending']) || 0
				);
				setCategoryCounts([
					{
						value: 'all',
						label: 'All',
						count: Number(response.headers['x-wp-total']) || 0,
					},
					{
						value: 'approved',
						label: 'Approved',
						count:
							Number(response.headers['x-wp-status-approved']) ||
							0,
					},
					{
						value: 'pending',
						label: 'Pending',
						count:
							Number(response.headers['x-wp-status-pending']) ||
							0,
					},
					{
						value: 'rejected',
						label: 'Rejected',
						count:
							Number(response.headers['x-wp-status-rejected']) ||
							0,
					},
				]);

				setTotalRows(Number(response.headers['x-wp-total']) || 0);
				setIsLoading(false);
			})
			.catch(() => {
				setRows([]);
				setTotalRows(0);
				setIsLoading(false);
			});
	};

	const sampleRowsData = SAMPLE_REVIEWS;
	const { props: gatedProps, hasNoRecords } = useNoRecordsYet({
		rows: infoRows,
		isLoading,
		onQueryUpdate: doRefreshTableData,
	});

	return (
		<>
			<PopupComponent
				position="lightbox"
				open={confirmOpen}
				onClose={() => setConfirmOpen(false)}
				width={31.25}
			>
				<Popup
					confirmMode
					title={__('Delete Review', 'dc-woocommerce-multi-vendor')}
					confirmMessage={
						selectedRv
							? __(
									'Are you sure you want to delete review?',
									'dc-woocommerce-multi-vendor'
								)
							: ''
					}
					confirmYesText={__('Delete', 'dc-woocommerce-multi-vendor')}
					confirmNoText={__('Cancel', 'dc-woocommerce-multi-vendor')}
					onConfirm={handleConfirmDelete}
					onCancel={() => {
						setConfirmOpen(false);
						setSelectedRv(null);
					}}
				/>
			</PopupComponent>
			<ListGate
				feature={{
					title: __('Store reviews', 'dc-woocommerce-multi-vendor'),
					description: '',
					icon: 'store-review',
				}}
				sample={
					<TableCard
						headers={headers}
						variant="transparent"
						search={{}}
						filters={filters}
						format={multivendorxAppLocalizer.date_format}
						rows={sampleRowsData.map(toInfoRow)}
						totalRows={sampleRowsData.length}
						categoryCounts={sampleCategoryCounts(
							sampleRowsData,
							{
								approved: __('Approved', 'dc-woocommerce-multi-vendor'),
								pending: __('Pending', 'dc-woocommerce-multi-vendor'),
							},
							__('All', 'dc-woocommerce-multi-vendor')
						)}
					/>
				}
				isEmpty={hasNoRecords}
				empty={{
					heading: __('No store reviews yet', 'dc-woocommerce-multi-vendor'),
					description: __(
						'Customers rate a store after they buy from it. Reviews show here, and you can approve or reject each one.',
						'dc-woocommerce-multi-vendor'
					),
					actions: (
						<>
							<a
								className="mvx-locked-button"
								href={'#&tab=settings&subtab=store-reviews'}
							>
								{__('Review settings', 'dc-woocommerce-multi-vendor')}
							</a>
						</>
					),
					note: __(
						'A preview with sample reviews. Real ones show here.',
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
					categoryCounts={categoryCounts}
					search={{}}
					filters={filters}
					format={multivendorxAppLocalizer.date_format}
				/>
			</ListGate>

			{selectedReview && (
				<PopupComponent
					open={!!selectedReview}
					onClose={() => setSelectedReview(null)}
					width={31.25}
					height="80%"
					header={{
						icon: 'store-review',
						title: `${__('Reply to Review', 'dc-woocommerce-multi-vendor')} – ${selectedReview?.store_name}`,
						description: __(
							'Review customer feedback submitted for this store and approve, reject, or keep it under moderation.',
							'dc-woocommerce-multi-vendor'
						),
					}}
					footer={
						<ButtonInput
							buttons={[
								{
									icon: 'close',
									text: __('Cancel', 'dc-woocommerce-multi-vendor'),
									color: 'red',
									onClick: () => setSelectedReview(null),
								},
								{
									icon: 'save',
									text: __('Save', 'dc-woocommerce-multi-vendor'),
									onClick: handleSaveReply,
								},
							]}
						/>
					}
				>
					<>
						<div className="review-popup-wrapper">
							<div className="customer-wrapper">
								<div className="avatar">
									<span className="purple-bg">
										{selectedReview.customer_name
											.charAt(0)
											.toUpperCase()}
									</span>
								</div>
								<div className="name-wrapper">
									<div
										className="name"
										dangerouslySetInnerHTML={{
											__html: selectedReview.review_title,
										}}
									></div>

									<div className="rating-wrapper">
										{[
											...Array(
												Math.round(
													selectedReview.overall_rating ||
														0
												)
											),
										].map((_, i) => (
											<i
												key={`filled-${i}`}
												className="star-icon adminfont-star"
											></i>
										))}

										{[
											...Array(
												5 -
													Math.round(
														selectedReview.overall_rating ||
															0
													)
											),
										].map((_, i) => (
											<i
												key={`empty-${i}`}
												className="star-icon adminfont-star-o"
											></i>
										))}

										<div className="date">
											{new Date(
												selectedReview.date_created
											).toLocaleDateString('en-GB', {
												day: '2-digit',
												month: 'short',
												year: 'numeric',
											})}
										</div>
									</div>
								</div>
							</div>

							<div className="review">
								{selectedReview.review_content}
							</div>
						</div>

						<FormGroupWrapperComponent>
							<FormGroupComponent
								label={__(
									'Respond to customer',
									'dc-woocommerce-multi-vendor'
								)}
								htmlFor="reply"
							>
								<TextAreaInput
									name="reply"
									value={replyText}
									onChange={(value: string) =>
										setReplyText(value)
									}
									usePlainText={true}
								/>
							</FormGroupComponent>

							<FormGroupComponent
								label={__(
									'Control if this review appears publicly, stays under moderation, or is excluded from the store page.',
									'dc-woocommerce-multi-vendor'
								)}
								htmlFor="control"
							>
								<ToggleInput
									options={[
										{
											key: 'pending',
											value: 'Pending',
											label: __(
												'Pending',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											key: 'approved',
											value: 'Approved',
											label: __(
												'Approved',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											key: 'rejected',
											value: 'Rejected',
											label: __(
												'Rejected',
												'dc-woocommerce-multi-vendor'
											),
										},
									]}
									value={selectedReview.status}
									onChange={(val) => {
										setSelectedReview((prev) =>
											prev
												? { ...prev, status: val }
												: prev
										);
									}}
								/>
							</FormGroupComponent>
						</FormGroupWrapperComponent>
					</>
				</PopupComponent>
			)}
		</>
	);
};

export default StoreReviews;
