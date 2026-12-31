
/* global moowoodleAppLocalizer */
import React from 'react';
import { __ } from '@wordpress/i18n';

import {
	ColumnComponent,
	ContainerComponent,
	InformationItemComponent,
	NavigatorHeaderComponent,
} from '@zyra/components';
import { TableCard } from '@zyra/table';
import LockedPreview from '../Popup/LockedPreview';
import useNoRecordsYet from '../Popup/useNoRecordsYet';
import { applyFilters } from '@wordpress/hooks';
import { dummyCompanies } from './CompanyUtil';

export interface CompanyRow {
	id?: number;
	company_name?: string;
	shortname?: string;
	product_name?: string;
	product_url?: string;
	enrolled_user?: number;
	view_users_url?: string;
	product_image?: string;
	status?: string;
	date?: string;
	products?: Record<string, unknown>;
}

/** No-op handler for the sample rows' actions: LockedPreview makes the sample inert. */
const noop = () => undefined;

/** The sample rows drawn behind the unlock card: a few, as the preview fades out below them. */
const SAMPLE_ROWS = dummyCompanies.slice(0, 4);

const Company: React.FC = () => {
	// Define table headers
	const headers = {
		company_name: {
			label: __('Companies', 'moowoodle'),
			render: (row: CompanyRow) => (
				<InformationItemComponent
					title={row.company_name}
					titleLink={row.product_url}
					width="75%"
					avatar={{ iconClass: 'company' }}
					badges={[
						{
							className: 'blue',
							text: row.shortname || '-',
						},
					]}
					descriptions={[
						{
							icon: 'single-product',
							label: __('Product', 'moowoodle'),
							value: row.product_name || '-',
						},
						{
							icon: 'calendar',
							label: __('Last sync', 'moowoodle'),
							value: row.date || '-',
						},
					]}
				/>
			),
		},

		action: {
			type: 'action',
			label: __('Action', 'moowoodle'),

			actions: [
				{
					label: __('Sync Company Data', 'moowoodle'),
					icon: 'refresh',
					onClick: noop,
				},

				{
					label: (row: CompanyRow) => {
						return row?.products && Object.keys(row.products).length
							? __(
									'Sync Company Data & Update Product',
									'moowoodle'
								)
							: __('Create Product', 'moowoodle');
					},

					icon: (row: CompanyRow) => {
						return row?.products && Object.keys(row.products).length
							? 'update-product'
							: 'add-product';
					},
					onClick: noop,
				},
			],
		},
	};

	const defaultTableProps = {
		headers,
		hideHeader: true,
		rows: moowoodleAppLocalizer.is_data_populated ? [] : dummyCompanies,
		totalRows: moowoodleAppLocalizer.is_data_populated
			? 0
			: dummyCompanies.length,
		search: {
			placeholder: __('Search...', 'moowoodle'),
		},
	};

	const { props: tableProps, hasNoRecords } = useNoRecordsYet(
		applyFilters(
			'moowoodle_company_table_props',
			defaultTableProps
		) as typeof defaultTableProps
	);

	/** The sample rows behind a card: for the Pro card (Pro off) and the "none yet" card (Pro on, nothing yet). */
	const sampleTable = (
		// The plugin's own sample rows, not the filtered props: MooWoodle Pro may be installed without a license, and
		// its filter would swap the samples for real (empty) data.
		<TableCard
			{...defaultTableProps}
			rows={SAMPLE_ROWS}
			totalRows={SAMPLE_ROWS.length}
		/>
	);

	return (
		<>
			<NavigatorHeaderComponent
				headerIcon="company"
				headerDescription={__(
					'Company information is presented with associated products and user enrollments to support administrative actions.',
					'moowoodle'
				)}
				headerTitle={__('Companies', 'moowoodle')}
			/>
			<ContainerComponent general>
				<ColumnComponent>
					{moowoodleAppLocalizer.is_data_populated ? (
						hasNoRecords ? (
							<LockedPreview
								feature={{
									title: __('Companies', 'moowoodle'),
									description: __(
										'Companies come from your IOMAD-enabled Moodle site. Sync them to list every company here, link companies to products, and enroll company users with a single purchase.',
										'moowoodle'
									),
									icon: 'company',
								}}
								heading={__(
									'No companies synced yet',
									'moowoodle'
								)}
								actions={
									<>
										<a
											className="mw-locked-button"
											href="#&tab=synchronization&subtab=synchronize-company"
										>
											{__('Sync companies', 'moowoodle')}
										</a>
										<a
											className="mw-locked-link"
											href="#&tab=settings&subtab=connection-access"
										>
											{__('Check IOMAD setup', 'moowoodle')}
										</a>
									</>
								}
								note={__(
									'A preview with sample companies. Yours show here after the first sync.',
									'moowoodle'
								)}
							>
								{sampleTable}
							</LockedPreview>
						) : (
							<TableCard {...tableProps} />
						)
					) : (
						<LockedPreview
							feature={{
								title: __('Companies', 'moowoodle'),
								description: __(
									'Sync IOMAD™ companies and company licences, link companies to products and enroll company users in one purchase.',
									'moowoodle'
								),
								icon: 'company',
							}}
						>
							{sampleTable}
						</LockedPreview>
					)}
				</ColumnComponent>
			</ContainerComponent>
		</>
	);
};

export default Company;
