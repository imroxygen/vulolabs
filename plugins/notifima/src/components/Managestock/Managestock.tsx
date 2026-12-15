/* global notifimaAppLocalizer */
import { MultiCheckboxInput } from '@zyra/inputs';
import {
    ColumnComponent,
    ContainerComponent,
    InformationItemComponent,
    NavigatorHeaderComponent,
} from '@zyra/components';
import PreviewTable from '../Popup/PreviewTable';
import { __ } from '@wordpress/i18n';
import { defaultCategoryCounts, dummyProducts } from './ManagestockUtil';


/** No-op handler for the sample rows' controls: LockedPreview makes the sample inert. */
const noop = () => undefined;

/** The sample rows drawn behind a preview card: a few, as the preview fades out below them. */
const SAMPLE_ROWS = dummyProducts.slice(0, 4);

const Managestock = () => {
    const headers = {
        product: {
            label: __('Product', 'woocommerce-product-stock-alert'),
            width: '35%',
            render: (row) => (
                <InformationItemComponent
                    title={row.name}
                    avatar={{
                        iconClass: 'single-product',
                    }}
                    descriptions={[
                        {
                            label: __('SKU', 'woocommerce-product-stock-alert'),
                            value: row.sku || '—',
                        },
                    ]}
                    badges={[
                        {
                            text: row.type,
                            className: `badge-${row.type?.toLowerCase()}`,
                        },
                        {
                            className: 'blue',
                            text: `${row.subscriber_no || 0} ${row.subscriber_no === 1 ? 'Subscriber' : 'Subscribers'
                                }`,
                        },
                    ]}
                />
            ),
        },

        // Same four columns as Notifima Pro's table (Headers.tsx), so the preview matches what Pro unlocks.
        price: {
            label: __('Price', 'woocommerce-product-stock-alert'),
            render: (row) =>
                row.sale_price ? (
                    <>
                        <del>{row.regular_price}</del> <span>{row.sale_price}</span>
                    </>
                ) : (
                    <span>{row.regular_price || '—'}</span>
                ),
        },
        stock: {
            label: __('Stock', 'woocommerce-product-stock-alert'),
            render: (row) => (
                <div className="nf-cell-stack">
                    <div className="nf-cell-line">
                        <span className="nf-cell-label">
                            {__('Track', 'woocommerce-product-stock-alert')}
                        </span>
                        <MultiCheckboxInput
                            look="toggle"
                            modules={[]}
                            options={[
                                {
                                    key: `enabled-${row.id}`,
                                    value: 'enabled',
                                },
                            ]}
                            value={row.manage_stock ? ['enabled'] : []}
                            onChange={noop}
                        />
                    </div>
                    {row.manage_stock && (
                        <>
                            <div className="nf-cell-line">
                                <span className="nf-cell-label">
                                    {__('Qty', 'woocommerce-product-stock-alert')}
                                </span>
                                <span>{row.stock_quantity ?? 0}</span>
                            </div>
                            <div className="nf-cell-line">
                                <span className="nf-cell-label">
                                    {__('Backorders', 'woocommerce-product-stock-alert')}
                                </span>
                                <span>{row.backorders}</span>
                            </div>
                        </>
                    )}
                </div>
            ),
        },
        status: {
            label: __('Availability', 'woocommerce-product-stock-alert'),
            type: 'status',
            statusClass: (row) => `${row.status_class}`
        },
    };

    const buttonActions = [
        {
            label: __('Download CSV', 'woocommerce-product-stock-alert'),
            icon: 'download',
            onClickWithQuery: noop,
        },
    ];

    const filters = [
        {
            key: 'product_type',
            label: __('Select Product Type', 'woocommerce-product-stock-alert'),
            type: 'select',
            options: [
                {
                    label: __('Simple', 'woocommerce-product-stock-alert'),
                    value: 'simple',
                },
                {
                    label: __('Variable', 'woocommerce-product-stock-alert'),
                    value: 'variable',
                },
            ],
        },
    ];

    const defaultTableProps = {
        headers,
        buttonActions,
        categoryCounts: defaultCategoryCounts,
        filters,
        expandable: true,
        expandText: __('View variations', 'woocommerce-product-stock-alert'),
        expandedText: __('Viewing', 'woocommerce-product-stock-alert'),
        search: {
            placeholder: __('Search...', 'woocommerce-product-stock-alert'),
            size: 8,
            options: [
                {
                    label: __('Select', 'woocommerce-product-stock-alert'),
                    value: '',
                },
                {
                    label: __('Product Name', 'woocommerce-product-stock-alert'),
                    value: 'name',
                },
                {
                    label: __('SKU', 'woocommerce-product-stock-alert'),
                    value: 'sku',
                },
            ],
        },
        rows: dummyProducts,
        totalRows: dummyProducts.length,
    };

    const previewTable = (
        <PreviewTable
            defaultTableProps={defaultTableProps}
            filterHook="notifima_manage_stock_table_props"
            sampleRows={SAMPLE_ROWS}
            proFeature={{
                title: __('Manage Stock', 'woocommerce-product-stock-alert'),
                description: __(
                    'Edit stock, prices and backorders for every product and variation in one table, and import or export it as a CSV.',
                    'woocommerce-product-stock-alert'
                ),
                icon: 'store-analytics',
            }}
            empty={{
                feature: {
                    title: __('Manage Stock', 'woocommerce-product-stock-alert'),
                    description: __(
                        'Every WooCommerce product and variation shows here, with its stock, prices and how many shoppers are waiting for it.',
                        'woocommerce-product-stock-alert'
                    ),
                    icon: 'store-analytics',
                },
                heading: __('No products yet', 'woocommerce-product-stock-alert'),
                actions: (
                    <a
                        className="nf-locked-button"
                        href={`${notifimaAppLocalizer.admin_url}post-new.php?post_type=product`}
                    >
                        {__('Add a product', 'woocommerce-product-stock-alert')}
                    </a>
                ),
                note: __(
                    'A preview with sample products. Yours show here once you add them.',
                    'woocommerce-product-stock-alert'
                ),
            }}
        />
    );

    return (
        <>
            <NavigatorHeaderComponent
                headerIcon="store-analytics"
                headerDescription={__(
                    'Manage product inventory, monitor stock availability, and update stock settings for simple and variable products.',
                    'woocommerce-product-stock-alert'
                )}
                headerTitle={__('Manage Stock', 'woocommerce-product-stock-alert')}
            />
            <ContainerComponent general>
                <ColumnComponent>
                    {previewTable}
                </ColumnComponent>
            </ContainerComponent>
        </>
    );
};

export default Managestock;