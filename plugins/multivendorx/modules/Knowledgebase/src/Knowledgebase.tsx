/* global multivendorxAppLocalizer */
import React, { useState } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';

import {
	TextAreaInput,
	ToggleInput,
	TextInput,
	ButtonInput,
} from '@zyra/inputs';
import {
	ContainerComponent,
	ColumnComponent,
	FormGroupWrapperComponent,
	FormGroupComponent,
	PopupComponent,
	NavigatorHeaderComponent,
} from '@zyra/components';
import { TableCard, TableRow, QueryProps, CategoryCount } from '@zyra/table';
import Popup from '../../../src/components/Popup/Popup';
import {
	formatDate,
	formatLocalDate,
	truncateChars,
} from '../../../src/services/commonFunction';
import ListGate from '../../../src/components/Popup/ListGate';
import useNoRecordsYet from '../../../src/components/Popup/useNoRecordsYet';
import {
	SAMPLE_ARTICLES,
	sampleCategoryCounts,
} from '../../../src/components/Popup/sampleRows';

type KBForm = {
	title: string;
	content: string;
	status?: 'publish' | 'pending' | 'draft';
};

export const KnowledgeBase: React.FC = () => {
	const [rows, setRows] = useState<TableRow[][]>([]);
	const [isLoading, setIsLoading] = useState(false);
	const [totalRows, setTotalRows] = useState<number>(0);
	const [rowIds, setRowIds] = useState<number[]>([]);
	const [categoryCounts, setCategoryCounts] = useState<
		CategoryCount[] | null
	>(null);

	const [submitting, setSubmitting] = useState(false);
	const [addEntry, setAddEntry] = useState(false);

	const [editId, setEditId] = useState<number | null>(null);
	const [formData, setFormData] = useState<KBForm>({
		title: '',
		content: '',
		status: 'publish',
	});
	const [validationErrors, setValidationErrors] = useState<{
		[key: string]: string;
	}>({});
	const [selectedKb, setSelectedKb] = useState<{
		id: number;
	} | null>(null);
	const [confirmOpen, setConfirmOpen] = useState(false);

	const handleConfirmDelete = () => {
		if (!selectedKb) {
			return;
		}

		const closeConfirm = () => {
			setConfirmOpen(false);
			setSelectedKb(null);
		};

		axios({
			method: 'DELETE',
			url: getApiLink(multivendorxAppLocalizer, `knowledgebase/${selectedKb.id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
		})
			.then(() => {
				doRefreshTableData({});
				closeConfirm();
			})
			.catch(() => {
				closeConfirm();
			});
	};

	const validateForm = () => {
		const errors: { [key: string]: string } = {};

		if (!formData.title.trim()) {
			errors.title = __('Title is required', 'dc-woocommerce-multi-vendor');
		}

		if (!formData.content.trim()) {
			errors.content = __('Content is required', 'dc-woocommerce-multi-vendor');
		}

		setValidationErrors(errors);
		return Object.keys(errors).length === 0;
	};

	const handleCloseForm = () => {
		setAddEntry(false);
		setFormData({ title: '', content: '', status: 'pending' }); // reset form
		setEditId(null); // reset edit mode
		setValidationErrors({});
	};
	// Handle input changes
	const handleChange = (name: string, value: string) => {
		setFormData((prev) => ({ ...prev, [name]: value }));
		// Clear field error when user types
		if (validationErrors[name]) {
			setValidationErrors((prev) => {
				const updated = { ...prev };
				delete updated[name];
				return updated;
			});
		}
	};

	const handleBulkAction = (action: string, selectedIds: number[] = []) => {
		if (!selectedIds.length) {
			return;
		}

		if (!action) {
			return;
		}

		axios({
			method: 'POST',
			url: getApiLink(multivendorxAppLocalizer, 'knowledgebase'),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: { bulk: true, action, ids: selectedIds },
		})
			.then(() => {
				doRefreshTableData({});
			})
			.catch(() => {
				console.error(
					__('Failed to perform bulk action', 'dc-woocommerce-multi-vendor')
				);
			});
	};

	const handleEdit = (id: number) => {
		axios
			.get(getApiLink(multivendorxAppLocalizer, `knowledgebase/${id}`), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			})
			.then((response) => {
				setFormData({
					title: response.data.title || '',
					content: response.data.content || '',
					status: response.data.status || 'draft',
				});
				setEditId(id);
				setAddEntry(true);
			})
			.catch(() => {
				console.error(__('Failed to load entry', 'dc-woocommerce-multi-vendor'));
			});
	};

	// Submit form
	const handleSubmit = (status: 'publish' | 'pending' | 'draft') => {
		if (submitting) {
			return;
		}
		if (!validateForm()) {
			return;
		}

		setSubmitting(true);

		const endpoint = editId
			? getApiLink(multivendorxAppLocalizer, `knowledgebase/${editId}`)
			: getApiLink(multivendorxAppLocalizer, 'knowledgebase');

		const payload = { ...formData, status };

		axios({
			method: 'POST',
			url: endpoint,
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: payload,
		})
			.then((response) => {
				if (response.data?.success) {
					handleCloseForm();
					doRefreshTableData({});
				}
				setSubmitting(false);
			})
			.catch(() => {
				console.error(__('Failed to save entry', 'dc-woocommerce-multi-vendor'));
				setSubmitting(false);
			});
	};

	const headers = {
		title: {
			label: __('Name your article', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			descriptionKey: 'info_descriptions',
			badgesKey: 'info_badges',
		},
		action: {
			type: 'action',
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			actions: [
				{
					label: __('Edit', 'dc-woocommerce-multi-vendor'),
					icon: 'edit',
					onClick: (row) => handleEdit(row.id),
				},
				{
					label: __('Delete', 'dc-woocommerce-multi-vendor'),
					icon: 'delete',
					onClick: (row) => {
						setSelectedKb({ id: row.id });
						setConfirmOpen(true);
					},
					className: 'danger',
				},
			],
		},
	};


	/** A record as a table row; the sample rows go through it too, so they look like real ones. */
	const toInfoRow = (row: any) => ({
		...row,
		title: truncateChars(row.title, 15),
		info_icon: 'knowledgebase',
		info_descriptions: [
			{
				icon: 'text',
				value: truncateChars(row.content, 30) || '—',
			},
		],
		info_badges: [
			{ text: row.status_label, color: `badge-${row.status}` },
			{ text: formatDate(row.date_created), color: 'blue' },
		],
	});
	const infoRows = rows.map(toInfoRow);

	const doRefreshTableData = (query: QueryProps) => {
		setIsLoading(true);

		axios
			.get(getApiLink(multivendorxAppLocalizer, 'knowledgebase'), {
				headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
				withCredentials: true,
				params: {
					page: query.paged || 1,
					row: query.per_page || 10,
					status: query.categoryFilter || '',
					search_value: query.searchValue || '',
					start_date: query.filter?.created_at?.startDate
						? formatLocalDate(query.filter.created_at.startDate)
						: '',
					end_date: query.filter?.created_at?.endDate
						? formatLocalDate(query.filter.created_at.endDate)
						: '',
				},
			})
			.then((response) => {
				const items = response.data || [];

				const ids = items
					.filter((kb) => kb?.id != null)
					.map((kb) => kb.id);

				setRowIds(ids);
				setRows(items);

				setCategoryCounts([
					{
						value: 'all',
						label: __('All', 'dc-woocommerce-multi-vendor'),
						count: Number(response.headers['x-wp-total']) || 0,
					},
					{
						value: 'publish',
						label: __('Published', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-publish']) ||
							0,
					},
					{
						value: 'pending',
						label: __('Pending', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-pending']) ||
							0,
					},
					{
						value: 'draft',
						label: __('Draft', 'dc-woocommerce-multi-vendor'),
						count:
							Number(response.headers['x-wp-status-draft']) || 0,
					},
				]);

				setTotalRows(Number(response.headers['x-wp-total']) || 0);
			})
			.catch(() => {
				setRows([]);
				setTotalRows(0);
			})
			.then(() => {
				setIsLoading(false);
			});
	};

	const filters = [
		{
			key: 'created_at',
			label: __('Created Date', 'dc-woocommerce-multi-vendor'),
			type: 'date',
		},
	];

	const bulkActions = [
		{ label: __('Published', 'dc-woocommerce-multi-vendor'), value: 'publish' },
		{ label: __('Pending', 'dc-woocommerce-multi-vendor'), value: 'pending' },
		{ label: __('Delete', 'dc-woocommerce-multi-vendor'), value: 'delete' },
	];
	const sampleRowsData = SAMPLE_ARTICLES;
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
				height="auto"
			>
				<Popup
					confirmMode
					title={__('Delete Knowledge Base', 'dc-woocommerce-multi-vendor')}
					confirmMessage={
						selectedKb
							? __(
									'Are you sure you want to delete this knowledge base?',
									'dc-woocommerce-multi-vendor'
								)
							: ''
					}
					confirmYesText={__('Delete', 'dc-woocommerce-multi-vendor')}
					confirmNoText={__('Cancel', 'dc-woocommerce-multi-vendor')}
					onConfirm={handleConfirmDelete}
					onCancel={() => {
						setConfirmOpen(false);
						setSelectedKb(null);
					}}
				/>
			</PopupComponent>

			<NavigatorHeaderComponent
				headerIcon="knowledgebase"
				headerTitle={__('Knowledge Base', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Build your knowledge base: add new guides or manage existing ones in one place.',
					'dc-woocommerce-multi-vendor'
				)}
				buttons={[
					{
						label: __('Add New', 'dc-woocommerce-multi-vendor'),
						icon: 'plus',
						onClick: () => {
							setValidationErrors({});
							setAddEntry(true);
						},
					},
				]}
			/>

			{addEntry && (
				<PopupComponent
					open={addEntry}
					onClose={handleCloseForm}
					width={31.25}
					height="70%"
					position="slide-right-to-left"
					showBackdrop={true}
					header={{
						icon: 'knowledgebase',
						title: editId
							? __('Edit Knowledgebase', 'dc-woocommerce-multi-vendor')
							: __('Add Knowledgebase', 'dc-woocommerce-multi-vendor'),
						description: __(
							'Write and publish a new knowledge base article to help stores navigate their dashboard.',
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
									onClick: handleCloseForm,
								},
								{
									icon: 'save',
									text: __('Save', 'dc-woocommerce-multi-vendor'),
									onClick: () =>
										handleSubmit(
											formData.status || 'draft'
										),
								},
							]}
						/>
					}
				>
					<>
						<FormGroupWrapperComponent>
							<FormGroupComponent
								label={__('Title', 'dc-woocommerce-multi-vendor')}
								htmlFor="Title"
							>
								<TextInput
									name="title"
									value={formData.title}
									onChange={(val) =>
										handleChange('title', val as string)
									}
									msg={{
										type: 'error',
										massage: validationErrors.title,
									}}
								/>
							</FormGroupComponent>
							<FormGroupComponent
								label={__('Content', 'dc-woocommerce-multi-vendor')}
								htmlFor="Content"
							>
								<TextAreaInput
									name="content"
									value={formData.content}
									onChange={(val) =>
										handleChange('content', val as string)
									}
									usePlainText={false}
									tinymceApiKey={
										multivendorxAppLocalizer.admin_settings['overview'][
											'tinymce_api_section'
										] ?? ''
									}
									msg={{
										type: 'error',
										massage: validationErrors.content,
									}}
								/>
							</FormGroupComponent>
							<FormGroupComponent
								label={__('Status', 'dc-woocommerce-multi-vendor')}
								htmlFor="status"
							>
								<ToggleInput
									options={[
										{
											key: 'publish',
											value: 'publish',
											label: __(
												'Published',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											key: 'pending',
											value: 'pending',
											label: __(
												'Pending',
												'dc-woocommerce-multi-vendor'
											),
										},
										{
											key: 'draft',
											value: 'draft',
											label: __('Draft', 'dc-woocommerce-multi-vendor'),
										},
									]}
									value={formData.status}
									onChange={(val: string) =>
										handleChange('status', val)
									}
								/>
							</FormGroupComponent>
						</FormGroupWrapperComponent>
					</>
				</PopupComponent>
			)}
			<ContainerComponent general>
				<ColumnComponent>
					<ListGate
						feature={{
							title: __('Knowledgebase', 'dc-woocommerce-multi-vendor'),
							description: '',
							icon: 'knowledgebase',
						}}
						sample={
							<TableCard
								headers={headers}
								variant="transparent"
								search={{}}
								filters={filters}
								onBulkActionApply={(
									action: string,
									selectedIds: []
								) => {
									handleBulkAction(action, selectedIds);
								}}
								format={multivendorxAppLocalizer.date_format}
								rows={sampleRowsData.map(toInfoRow)}
								totalRows={sampleRowsData.length}
								categoryCounts={sampleCategoryCounts(
									sampleRowsData,
									{
										publish: __(
											'Published',
											'dc-woocommerce-multi-vendor'
										),
										pending: __('Pending', 'dc-woocommerce-multi-vendor'),
										draft: __('Draft', 'dc-woocommerce-multi-vendor'),
									},
									__('All', 'dc-woocommerce-multi-vendor')
								)}
							/>
						}
						isEmpty={hasNoRecords}
						empty={{
							heading: __('No articles yet', 'dc-woocommerce-multi-vendor'),
							description: __(
								'Write guides and how-tos for your stores. They read them from their store dashboard.',
								'dc-woocommerce-multi-vendor'
							),
							actions: (
								<>
									<button
										type="button"
										className="mvx-locked-button"
										onClick={() => {
											setValidationErrors({});
											setAddEntry(true);
										}}
									>
										{__('Add an article', 'dc-woocommerce-multi-vendor')}
									</button>
								</>
							),
							note: __(
								'A preview with sample articles. Yours show here.',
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
							bulkActions={bulkActions}
							onBulkActionApply={(
								action: string,
								selectedIds: []
							) => {
								handleBulkAction(action, selectedIds);
							}}
							format={multivendorxAppLocalizer.date_format}
						/>
					</ListGate>
				</ColumnComponent>
			</ContainerComponent>
		</>
	);
};

export default KnowledgeBase;
