/* global vulocartLocalizer */
import { __, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { InformationItemComponent } from '@zyra/components';
import { ResourceList } from '../../components/ResourceList/ResourceList';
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
};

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
				{ key: 'min_subtotal', label: __( 'Minimum order (optional)', 'vulocart' ), type: 'number', hint: __( 'The code only works when the products in the cart add up to at least this much.', 'vulocart' ) },
				{ key: 'usage_limit', label: __( 'Usage limit (optional)', 'vulocart' ), type: 'number', hint: __( 'How many orders in total can use it.', 'vulocart' ) },
				{ key: 'expires_at', label: __( 'Expires (optional)', 'vulocart' ), type: 'datetime' },
				{ key: 'is_active', label: __( 'Active', 'vulocart' ), type: 'toggle' },
			] }
			emptyForm={ { code: '', amount_type: 'percentage', amount: '', min_subtotal: '', usage_limit: '', expires_at: '', is_active: true } }
			toForm={ ( row ) => ( {
				code: row.code,
				amount_type: row.amount_type,
				amount: String( row.amount ),
				min_subtotal: null !== row.min_subtotal ? String( row.min_subtotal ) : '',
				usage_limit: null !== row.usage_limit ? String( row.usage_limit ) : '',
				expires_at: row.expires_at || '',
				is_active: row.is_active,
			} ) }
			toPayload={ ( form ) => ( {
				code: form.code,
				amount_type: form.amount_type,
				amount: form.amount ? Number( form.amount ) : 0,
				min_subtotal: form.min_subtotal ? Number( form.min_subtotal ) : null,
				usage_limit: form.usage_limit ? Number( form.usage_limit ) : null,
				expires_at: form.expires_at || null,
				is_active: form.is_active,
			} ) }
		/>
	);
}
