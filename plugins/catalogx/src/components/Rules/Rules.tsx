import { useState } from 'react';
import {
    ColumnComponent,
    ContainerComponent,
    NavigatorHeaderComponent,
    InformationItemComponent
} from '@zyra/components';
import { TableCard } from '@zyra/table';
import { type ProFeature, ProPopupDialog } from '../Popup/Popup';
import ListGate from '../Popup/ListGate';
import useNoRecordsYet from '../Popup/useNoRecordsYet';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { dummyRules } from './RulesUtil';
export interface RuleRow {
    id?: number;
    name?: string;
    applicable_type?: 'Product' | 'Category' | 'Brand';
    applicable_value?: string;
    user_type?: 'User' | 'Role';
    user_value?: string;
    applicable_for?: string;
    for_whom?: string;
    discount?: string;
    quantity_enabled?: boolean;
    quantity?: string | number;
    status?: string;
    product_id?: number;
    category_id?: number;
    brand_id?: number;
    user_id?: number;
    role_id?: string;
    amount?: number;
    type?: 'fixed' | 'percentage';
    active?: number;
}

/** This page, as the Pro card and the Pro popup name it. */
const FEATURE: ProFeature = {
    title: __('Dynamic Pricing Rules', 'woocommerce-catalog-enquiry'),
    description: __(
        'Set prices by role, customer, product, category or quantity, and order the rules by priority.',
        'woocommerce-catalog-enquiry'
    ),
    icon: 'rules',
};

const Rules = () => {
    const [openPopup, setopenPopup] = useState(false);
    let tableProps: any = {};
    const headers = {
        order_id: {
            label: __('Name', 'woocommerce-catalog-enquiry'),
            render: (row) => (
                <InformationItemComponent
                    title={`${row.name}`}
                    badges={[
                        {
                            text: String(row.active) === '1'
                                ? __('Active', 'woocommerce-catalog-enquiry')
                                : __('Suspended', 'woocommerce-catalog-enquiry'),
                            className: `badge-${String(row.active) === '1' ? 'active' : 'suspended'}`,
                        },
                    ]}
                />
            ),
        },
        applicable_for: {
            label: __('Applicable For', 'woocommerce-catalog-enquiry'),
            render: (row: any) => {

                const getLabel = (list: any[], id: any, fallback: string) => {
                    if (id === '-1') return `All ${fallback}`;
                    if (!id) return null;

                    const found = list?.find(
                        (item: any) => String(item.value) === String(id)
                    );

                    return found?.label || id;
                };

                const product = getLabel(catalogxAppLocalizer.products_data, row.product_id, 'Products');
                const category = getLabel(catalogxAppLocalizer.all_product_categories, row.category_id, 'Categories');
                const brand = getLabel(catalogxAppLocalizer.product_brands, row.brand_id, 'Brands');

                const lines = [
                    product && (<span><b>{__('Product:', 'woocommerce-catalog-enquiry')}</b> {product}</span>),
                    category && (<span><b>{__('Category:', 'woocommerce-catalog-enquiry')}</b> {category}</span>),
                    brand && (<span><b>{__('Brand:', 'woocommerce-catalog-enquiry')}</b> {brand}</span>),
                ].filter(Boolean);

                return (
                    <>
                        {lines.map((item: string, _index: number) => (item))}
                    </>
                );
            }
        },
        for_whom: {
            label: __('For Whom', 'woocommerce-catalog-enquiry'),
            render: (row: any) => {

                const getLabel = (list: any[], id: any, fallback: string) => {
                    if (id === '-1') return `All ${fallback}`;
                    if (!id) return null;

                    const found = list?.find(
                        (item: any) => String(item.value) === String(id)
                    );

                    return found?.label || id;
                };

                const user = getLabel(catalogxAppLocalizer.users_data, row.user_id, 'Users');
                const role = getLabel(catalogxAppLocalizer.role_array, row.role_id, 'Roles');

                const lines = [
                    user && (<span><b>{__('User:', 'woocommerce-catalog-enquiry')}</b> {user}</span>),
                    role && (<span><b>{__('Role:', 'woocommerce-catalog-enquiry')}</b> {role}</span>),
                ].filter(Boolean);

                return (
                    <> {lines.map((item: string, _index: number) => (item))} </>
                );
            }
        },
        discount: {
            label: __('Rule', 'woocommerce-catalog-enquiry'),
            render: (row: any) => {
                const amount = row.amount ?? 0;
                const quantity = Number(row.quantity);

                const price =
                    row.type === 'percentage'
                        ? `${amount} Percent`
                        : `${amount} ${catalogxAppLocalizer.currency}`;

                return `${price} for min ${quantity || ''} quantity`;
            }
        },
        action: {
            type: 'action',
            label: __('Action', 'woocommerce-catalog-enquiry'),
            actions: [
                {
                    label: (row: any) =>
                        row.active === '1'
                            ? __('Suspend', 'woocommerce-catalog-enquiry')
                            : __('Activate', 'woocommerce-catalog-enquiry'),
                    icon: 'refresh',
                },
                {
                    label: __('Edit', 'woocommerce-catalog-enquiry'),
                    icon: 'edit',
                },
                {
                    label: __('Delete', 'woocommerce-catalog-enquiry'),
                    icon: 'delete',
                },
            ],
        },
    };

    const filters = [
        {
            key: 'applicable_for',
            label: __('Applicable For', 'woocommerce-catalog-enquiry'),
            type: 'select',
            options: [
                { label: __('All', 'woocommerce-catalog-enquiry'), value: '' },
                { label: __('Product', 'woocommerce-catalog-enquiry'), value: 'product' },
                { label: __('Category', 'woocommerce-catalog-enquiry'), value: 'category' },
                { label: __('Brand', 'woocommerce-catalog-enquiry'), value: 'brand' },
            ],
        },
        {
            key: 'for_whom',
            label: __('For Whom', 'woocommerce-catalog-enquiry'),
            type: 'select',
            options: [
                { label: __('All', 'woocommerce-catalog-enquiry'), value: '' },
                { label: __('User', 'woocommerce-catalog-enquiry'), value: 'user' },
                { label: __('Role', 'woocommerce-catalog-enquiry'), value: 'role' },
            ],
        },
    ];

    const defaultTableProps = {
        headers,
        showMenu: false,
        filters,
        rows: dummyRules,
        totalRows: dummyRules.length,
        onRowReorder: () => { },
    };

    const { props: filteredProps, hasNoRecords } = useNoRecordsYet(
        applyFilters(
            'catalogx_rules_table_props',
            defaultTableProps
        ) as typeof defaultTableProps & Record<string, any>
    );
    tableProps = filteredProps;

    /** The sample rows drawn behind every card: the plugin's own, never the filtered (real) props. */
    const sampleTable = (
        <TableCard
            {...defaultTableProps}
            rows={dummyRules.slice(0, 4)}
            totalRows={Math.min(4, dummyRules.length)}
        />
    );

    return (
        <>
            {openPopup && (
                <ProPopupDialog onClose={() => setopenPopup(false)} feature={FEATURE} moduleName="rules" />
            )}
            <NavigatorHeaderComponent
                headerIcon="rules"
                headerDescription={__(
                    'Create and manage rules to control product visibility, pricing behavior, and catalog conditions.',
                    'woocommerce-catalog-enquiry'
                )}
                headerTitle={__('Rules', 'woocommerce-catalog-enquiry')}
                buttons={[
                    {
                        label: __('Add New Rule', 'woocommerce-catalog-enquiry'),
                        icon: 'plus',
                        onClick: () => {
                            if (tableProps?.setAddingNewRule) {
                                tableProps.setAddingNewRule(true);
                            } else {
                                setopenPopup(true);
                            }
                        },
                    },
                ]}
            />
            {tableProps.addingNewRule && (
                tableProps.addNewRuleForm
            )}
            <ContainerComponent general>
                <ColumnComponent>
                    <ListGate
                        feature={FEATURE}
                        module={{ id: 'rules', name: __('Rules', 'woocommerce-catalog-enquiry') }}
                        sample={sampleTable}
                        isEmpty={hasNoRecords && !tableProps.addingNewRule}
                        empty={{
                            heading: __('No pricing rules yet', 'woocommerce-catalog-enquiry'),
                            description: __(
                                'A rule changes the price for a role, a customer, a product, a category or a quantity. Add the first one to start.',
                                'woocommerce-catalog-enquiry'
                            ),
                            actions: tableProps?.setAddingNewRule ? (
                                <button
                                    type="button"
                                    className="cx-locked-button"
                                    onClick={() =>
                                        tableProps.setAddingNewRule(true)
                                    }
                                >
                                    {__('Add the first rule', 'woocommerce-catalog-enquiry')}
                                </button>
                            ) : null,
                            note: __(
                                'A preview with sample rules. Yours show here once you add them.',
                                'woocommerce-catalog-enquiry'
                            ),
                        }}
                    >
                        <TableCard {...tableProps} />
                        {tableProps.popup}
                    </ListGate>
                </ColumnComponent>
            </ContainerComponent>
        </>
    );
};

export default Rules;
