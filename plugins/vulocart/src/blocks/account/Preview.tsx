import { __ } from '@wordpress/i18n';
import { editorData, sampleItems } from '../shared/editorData';
import { AccountBox, AccountShell, GuestCards, OrderRow, PanelHead } from './parts';

/** An order of so many days ago, with the previews' sample products. */
const order = ( number: string, daysAgo: number, count: number, status: [ string, string ], currency: string ) => {
	const items = sampleItems()
		.slice( 0, count )
		.map( ( { title, price }, index ) => ( { id: index, title, quantity: 1, subtotal: price, currency } ) );

	return {
		order_number: number,
		created_at: new Date( Date.now() - daysAgo * 86400000 ).toISOString(),
		payment_status: status[ 0 ],
		fulfillment_status: status[ 1 ],
		currency,
		total: items.reduce( ( sum, item ) => sum + item.subtotal, 0 ),
		item_count: items.length,
		items,
	};
};

/**
 * The account page for the block editor, made of the live one's pieces (parts.tsx): this store's menu with sample
 * orders, or what somebody who is not signed in sees.
 */
export function AccountPreview( { asGuest }: { asGuest: boolean } ) {
	const { accountTabs, currency, canSignUp } = editorData();

	if ( asGuest ) {
		return (
			<AccountBox>
				<GuestCards loginUrl="#" number="" token="" signUp={ canSignUp ? {} : undefined } />
			</AccountBox>
		);
	}

	const tabs = accountTabs.length ? accountTabs : [ { id: 'orders', label: __( 'Orders', 'vulocart' ), icon: 'package' } ];
	const orders = [
		order( 'VC-000042', 2, 2, [ 'pending', 'pending' ], currency ),
		order( 'VC-000031', 24, 1, [ 'paid', 'shipped' ], currency ),
		order( 'VC-000017', 61, 2, [ 'paid', 'completed' ], currency ),
	];

	return (
		<AccountBox>
			<AccountShell customer={ { name: __( 'Sample customer', 'vulocart' ), email: 'customer@example.com' } } tabs={ tabs } active={ tabs[ 0 ].id } hrefOf={ () => '#' } signOutUrl="#">
				<div className="vulocart-account-content">
					<PanelHead title={ tabs[ 0 ].label } />
					<ul className="vulocart-account-list">
						{ orders.map( ( row ) => (
							<OrderRow key={ row.order_number } order={ row } href="#" />
						) ) }
					</ul>
				</div>
			</AccountShell>
		</AccountBox>
	);
}
