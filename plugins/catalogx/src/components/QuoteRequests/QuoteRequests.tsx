import { useState } from 'react';
import {
    ColumnComponent,
    ContainerComponent,
    InformationItemComponent,
    NavigatorHeaderComponent,
} from '@zyra/components';
import { TableCard } from '@zyra/table';
import { type ProFeature, ProPopupDialog } from '../Popup/Popup';
import ListGate from '../Popup/ListGate';
import useNoRecordsYet from '../Popup/useNoRecordsYet';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { defaultCategoryCounts, dummyQuotes } from './QuoteRequestsUtil';
import { formatDate } from '../../services/commonFunction';
export interface QuoteRow {
    id?: number;
    order_id?: string;
    date?: string;
    status?: string;
    total?: string;
    action?: string;
    customer_name?: string;
}

/** This page, as the Pro card and the Pro popup name it. */
const FEATURE: ProFeature = {
    title: __('Quotation Requests', 'woocommerce-catalog-enquiry'),
    description: __(
        'Price every quote request, send it with an expiry date and PDF, and let the customer accept it online.',
        'woocommerce-catalog-enquiry'
    ),
    icon: 'quote',
};

const QuoteRequests = () => {
    const [openPopup, setopenPopup] = useState(false);
    let tableProps: any;
    const headers = {
        order_id: {
            label: __('Order', 'woocommerce-catalog-enquiry'),
            width: '50%',
            render: (row: QuoteRow) => (
                <InformationItemComponent
                    title={`#${row.order_id}`}
                    titleLink={row.order_url || ''}
                    avatar={{
                        iconClass: 'quote',
                    }}
                    descriptions={
                        [
                            {
                                label: __('By', 'woocommerce-catalog-enquiry'),
                                icon: 'person',
                                value: row.customer_name || '—',
                            },
                            {
                                icon: 'calendar',
                                label: __('Date', 'woocommerce-catalog-enquiry'),
                                value: formatDate(row.date),
                            },
                        ]}
                />
            ),
        },
        total: {
            label: __('Total', 'woocommerce-catalog-enquiry'),
            type: 'currency'
        },
        status: {
            label: __('Status', 'woocommerce-catalog-enquiry'),
            type: 'status',
            statusClass: (row: QuoteRow) => `${row.status}`
        },
        action: {
            label: __('Action', 'woocommerce-catalog-enquiry'),
            type: 'action',
            actions: [
                {
                    label: __('View', 'woocommerce-catalog-enquiry'),
                    icon: 'eye',
                    onClick: (_row: any) => setopenPopup(true),
                },
                {
                    label: __('Send Mail', 'woocommerce-catalog-enquiry'),
                    icon: 'mail',
                    onClick: (_row: any) => setopenPopup(true),
                },
            ],
        },
    };

    const buttonActions = [
        {
            label: __('Download CSV', 'woocommerce-catalog-enquiry'),
            icon: 'download',
            onClickWithQuery: () => setopenPopup(true),
        },
    ];
    const filters = [
        {
            key: 'created_at',
            label: 'Created Date',
            type: 'date',
        },
    ];
    const defaultTableProps = {
        headers,
        format: catalogxAppLocalizer.date_format,
        buttonActions,
        categoryCounts: defaultCategoryCounts,
        filters,
        currency: {
            currencySymbol: catalogxAppLocalizer.currency_symbol,
            priceDecimals: catalogxAppLocalizer.price_decimals,
            decimalSeparator: catalogxAppLocalizer.decimal_separator,
            thousandSeparator: catalogxAppLocalizer.thousand_separator,
            currencyPosition: catalogxAppLocalizer.currency_position,
        },
        search: {
            placeholder: __('Search...', 'woocommerce-catalog-enquiry'),
            size: 8,
            options: [
                {
                    label: __('Select', 'woocommerce-catalog-enquiry'),
                    value: '',
                },
                {
                    label: __('Order ID', 'woocommerce-catalog-enquiry'),
                    value: 'order_id',
                },
                {
                    label: __('Customer Name', 'woocommerce-catalog-enquiry'),
                    value: 'customer_name',
                },
                {
                    label: __('Customer Email', 'woocommerce-catalog-enquiry'),
                    value: 'customer_email',
                },
            ],
        },
        rows: dummyQuotes,
        totalRows: dummyQuotes.length,
    };

    const { props: filteredProps, hasNoRecords } = useNoRecordsYet(
        applyFilters(
            'catalogx_quote_requests_table_props',
            defaultTableProps
        ) as typeof defaultTableProps & Record<string, any>
    );
    tableProps = filteredProps;

    /** The sample rows drawn behind every card: the plugin's own, never the filtered (real) props. */
    const sampleTable = (
        <TableCard
            {...defaultTableProps}
            rows={dummyQuotes.slice(0, 4)}
            totalRows={4}
        />
    );

    const quoteModuleOn = catalogxAppLocalizer.active_modules.includes('quote');

    return (
        <>
            {openPopup && (
                <ProPopupDialog onClose={() => setopenPopup(false)} feature={FEATURE} moduleName="quote" />
            )}
            <NavigatorHeaderComponent
                headerIcon="quote"
                headerDescription={__(
                    'Quote requests are displayed with customer details, totals, and statuses to support sales and order management workflows.',
                    'woocommerce-catalog-enquiry'
                )}
                headerTitle={__('Quote Requests', 'woocommerce-catalog-enquiry')}
                buttons={catalogxAppLocalizer.is_data_populated ? [
                    {
                        label: __('Add Quote', 'woocommerce-catalog-enquiry'),
                        icon: 'plus',
                        onClick: () => {
                            if (quoteModuleOn) {
                                window.location.assign(
                                    'admin-ajax.php?action=add_quote_from_adminend'
                                );
                            } else {
                                setopenPopup(true);
                            }
                        },
                    },
                ] : ''}
            />
            {tableProps.addingNewRule && (
                tableProps.addNewRuleForm
            )}
            <ContainerComponent general>
                <ColumnComponent>
                    <ListGate
                        feature={FEATURE}
                        module={{ id: 'quote', name: __('Quotation', 'woocommerce-catalog-enquiry') }}
                        sample={sampleTable}
                        isEmpty={hasNoRecords}
                        empty={{
                            heading: __('No quote requests yet', 'woocommerce-catalog-enquiry'),
                            description: __(
                                'When a customer adds products to a quote and sends it, the request lands here for you to price and reply to.',
                                'woocommerce-catalog-enquiry'
                            ),
                            actions: (
                                <>
                                    <a
                                        className="cx-locked-button"
                                        href="#&tab=settings&subtab=customer-engagement"
                                    >
                                        {__('Review the quote button', 'woocommerce-catalog-enquiry')}
                                    </a>
                                    <a
                                        className="cx-locked-link"
                                        href="admin-ajax.php?action=add_quote_from_adminend"
                                    >
                                        {__('Create a quote yourself', 'woocommerce-catalog-enquiry')}
                                    </a>
                                </>
                            ),
                            note: __(
                                'A preview with sample quotes. Yours show here once customers send them.',
                                'woocommerce-catalog-enquiry'
                            ),
                        }}
                    >
                        <TableCard {...tableProps} />
                        {tableProps.openMailPopup && tableProps.sendMail}
                    </ListGate>
                </ColumnComponent>
            </ContainerComponent>
        </>
    );
};

export default QuoteRequests;
