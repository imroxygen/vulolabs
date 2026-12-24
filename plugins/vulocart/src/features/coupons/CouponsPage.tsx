/* global vulocartLocalizer */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { InformationItemComponent } from '@zyra/components';
import { ResourceList } from '../../components/ResourceList/ResourceList';
import { fetchAll } from '../../components/ResourceList/ListKit';
import { formatWpLocalDateTime } from '../../services/formatWpDate';

type Coupon = {
	id: number;
	code: string;
	amount_type: 'percentage' | 'fixed';
	amount: number;
	min_subtotal: number | null;
	usage_limit: number | null;
	times_used: number;
	expires_at: string | null;
	is_active: boolean;
	product_ids: number[];
	categories: string[];
	individual_use: boolean;
	/** How many payments of a subscription it lowers, the first included; 0 is every one. */
	payments: number;
};

/** Only the Subscriptions module of VuloCart Pro charges again after the first payment. */
const HAS_SUBSCRIPTIONS = vulocartLocalizer.active_modules.includes( 'recurring-billing' );

const client = axios.create( {
	baseURL: `${ vulocartLocalizer.apiUrl }/${ vulocartLocalizer.restUrl }`,
	headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
} );

/** Whether a coupon can be used today, as the list shows it. */
const isExpired = ( row: Coupon ) => !! row.expires_at && new Date( row.expires_at.replace( ' ', 'T' ) ) < new Date();
const isUsedUp = ( row: Coupon ) => null !== row.usage_limit && row.times_used >= row.usage_limit;

function statusOf( row: Coupon ): string {
	if ( ! row.is_active ) {
		return 'inactive';
	}

	return isExpired( row ) || isUsedUp( row ) ? 'ended' : 'active';
}

/** Marketing → Coupons: discount codes a shopper enters at checkout (the Coupons module). */
export function CouponsPage() {
	const [ products, setProducts ] = useState< { id: number; title: string }[] >( [] );
	const [ categories, setCategories ] = useState< { slug: string; name: string }[] >( [] );

	// Every page, for the "Only these products" picker.
	useEffect( () => {
		fetchAll< { id: number; title: string } >( client, '/products', { orderby: 'title' } )
			.then( setProducts )
			.catch( () => setProducts( [] ) );
		fetchAll< { slug: string; name: string } >( client, '/categories' )
			.then( setCategories )
			.catch( () => setCategories( [] ) );
	}, [] );
	const productOptions = products.map( ( product ) => ( { label: product.title, value: String( product.id ) } ) );
	const categoryOptions = categories.map( ( category ) => ( { label: category.name, value: category.slug } ) );
	const limitText = ( row: Coupon ) => {
		const names = [
			...row.product_ids.map( ( id ) => products.find( ( product ) => product.id === id )?.title || `#${ id }` ),
			...row.categories.map( ( slug ) => categories.find( ( category ) => category.slug === slug )?.name || slug ),
		];

		return names.length ? names.join( ', ' ) : __( 'Every product', 'vulocart' );
	};

	return (
		<ResourceList< Coupon >
			client={ client }
			path="/coupons"
			singular={ __( 'Coupon', 'vulocart' ) }
			plural={ __( 'Coupons', 'vulocart' ) }
			icon="coupon"
			emptyDesc={ __( 'A welcome code for first orders is a good place to start.', 'vulocart' ) }
			deleteMessage={ __( 'Delete this coupon? Orders that used it keep their discount.', 'vulocart' ) }
			searchText={ ( row ) => row.code }
			statusOf={ statusOf }
			statusLabels={ { active: __( 'Active', 'vulocart' ), ended: __( 'Expired or used up', 'vulocart' ), inactive: __( 'Inactive', 'vulocart' ) } }
			exportable
			columns={ {
				code: {
					label: __( 'Coupon', 'vulocart' ),
					render: ( row, _reload, edit ) => {
						const status = statusOf( row );
						const badge = {
							active: { text: __( 'Active', 'vulocart' ), className: 'badge-active' },
							ended: { text: isExpired( row ) ? __( 'Expired', 'vulocart' ) : __( 'Used up', 'vulocart' ), className: 'badge-inactive' },
							inactive: { text: __( 'Inactive', 'vulocart' ), className: 'badge-inactive' },
						}[ status ];

						return (
							<InformationItemComponent
								title={ row.code }
								onClick={ edit }
								badges={ badge ? [ badge ] : [] }
								descriptions={ row.expires_at ? [ { icon: 'calendar', label: __( 'Expires', 'vulocart' ), value: formatWpLocalDateTime( row.expires_at ) } ] : [] }
							/>
						);
					},
				},
				discount: {
					label: __( 'Discount', 'vulocart' ),
					render: ( row ) => ( 'percentage' === row.amount_type ? `${ row.amount }%` : String( row.amount ) ),
				},
				applies: {
					label: __( 'Applies to', 'vulocart' ),
					render: ( row ) => limitText( row ),
				},
				minimum: {
					label: __( 'Minimum order', 'vulocart' ),
					render: ( row ) => ( null !== row.min_subtotal ? String( row.min_subtotal ) : '—' ),
				},
				used: {
					label: __( 'Used', 'vulocart' ),
					render: ( row ) => ( null !== row.usage_limit ? sprintf( /* translators: 1: times used, 2: usage limit. */ __( '%1$d of %2$d', 'vulocart' ), row.times_used, row.usage_limit ) : String( row.times_used ) ),
				},
			} }
			fields={ [
				{ key: 'code', label: __( 'Code', 'vulocart' ), type: 'text', upper: true, required: true, placeholder: __( 'e.g. WELCOME10', 'vulocart' ) },
				{
					key: 'amount_type',
					label: __( 'Discount type', 'vulocart' ),
					type: 'select',
					options: [
						{ label: __( 'Percentage off', 'vulocart' ), value: 'percentage' },
						{ label: __( 'Fixed amount off', 'vulocart' ), value: 'fixed' },
					],
				},
				{ key: 'amount', label: __( 'Amount', 'vulocart' ), type: 'number', required: true, hint: __( 'A percentage (up to 100) or an amount in your store currency. It comes off the products, not shipping or tax.', 'vulocart' ) },
				{
					key: 'product_ids',
					label: __( 'Only these products (optional)', 'vulocart' ),
					type: 'multiselect',
					options: productOptions,
					placeholder: __( 'Every product', 'vulocart' ),
					hint: __( 'The discount comes off these products only. A variable product includes all its variants.', 'vulocart' ),
				},
				{
					key: 'categories',
					label: __( 'Only these categories (optional)', 'vulocart' ),
					type: 'multiselect',
					options: categoryOptions,
					placeholder: __( 'Every category', 'vulocart' ),
					hint: __( 'Also covers their subcategories. With products and categories both set, either one qualifies.', 'vulocart' ),
				},
				{ key: 'min_subtotal', label: __( 'Minimum order (optional)', 'vulocart' ), type: 'number', hint: __( 'The code only works when the products in the cart add up to at least this much.', 'vulocart' ) },
				{ key: 'usage_limit', label: __( 'Usage limit (optional)', 'vulocart' ), type: 'number', hint: __( 'How many orders in total can use it.', 'vulocart' ) },
				{ key: 'expires_at', label: __( 'Expires (optional)', 'vulocart' ), type: 'datetime' },
				{ key: 'individual_use', label: __( 'Cannot be combined with other codes', 'vulocart' ), type: 'toggle', hint: __( 'An order can use up to 5 codes. Turn this on for a code that must be used alone.', 'vulocart' ) },
				...( HAS_SUBSCRIPTIONS
					? [ { key: 'payments', label: __( 'Subscription payments it lowers', 'vulocart' ), type: 'number' as const, hint: __( '1 lowers only the first payment, 3 the first three, 0 every payment. Changing it does not change subscriptions that already started.', 'vulocart' ) } ]
					: [] ),
				{ key: 'is_active', label: __( 'Active', 'vulocart' ), type: 'toggle' },
			] }
			emptyForm={ { code: '', amount_type: 'percentage', amount: '', product_ids: [], categories: [], min_subtotal: '', usage_limit: '', expires_at: '', individual_use: false, payments: '1', is_active: true } }
			toForm={ ( row ) => ( {
				code: row.code,
				amount_type: row.amount_type,
				amount: String( row.amount ),
				min_subtotal: null !== row.min_subtotal ? String( row.min_subtotal ) : '',
				usage_limit: null !== row.usage_limit ? String( row.usage_limit ) : '',
				expires_at: row.expires_at || '',
				product_ids: row.product_ids.map( String ),
				categories: row.categories,
				individual_use: row.individual_use,
				payments: String( row.payments ),
				is_active: row.is_active,
			} ) }
			toPayload={ ( form ) => ( {
				code: form.code,
				amount_type: form.amount_type,
				amount: form.amount ? Number( form.amount ) : 0,
				min_subtotal: form.min_subtotal ? Number( form.min_subtotal ) : null,
				usage_limit: form.usage_limit ? Number( form.usage_limit ) : null,
				expires_at: form.expires_at || null,
				product_ids: ( form.product_ids as string[] ).map( Number ),
				categories: form.categories as string[],
				individual_use: form.individual_use,
				payments: '' === form.payments ? 1 : Number( form.payments ),
				is_active: form.is_active,
			} ) }
		/>
	);
}
