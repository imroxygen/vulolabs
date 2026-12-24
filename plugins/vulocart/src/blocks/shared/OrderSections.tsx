import { __ } from '@wordpress/i18n';

/** One entry of a section: a link when it has a `url` (a download), a fact when it has a `value` (a code). */
export interface OrderSectionItem {
	label: string;
	value?: string;
	url?: string;
}

/**
 * What a buyer receives with an order beyond its items - download links, gift card codes, booking details - from
 * the `vulocart_order_sections` filter (classes/Notifications/OrderSections.php).
 */
export interface OrderSection {
	id: string;
	title: string;
	items: OrderSectionItem[];
}

/** Renders an order's sections (downloads, codes, bookings) as headed lists; nothing when there are none. */
export function OrderSections( { sections }: { sections?: OrderSection[] | null } ) {
	if ( ! sections || 0 === sections.length ) {
		return null;
	}

	return (
		<div className="vulocart-order-sections">
			{ sections.map( ( section, index ) => (
				<section key={ section.id || index } className={ `vulocart-order-section vulocart-order-section-${ section.id || 'extra' }` }>
					{ section.title && <h4>{ section.title }</h4> }
					<ul>
						{ section.items.map( ( item, itemIndex ) => (
							<li key={ itemIndex }>
								{ item.url ? (
									<a href={ item.url } rel="nofollow noopener">
										{ item.label }
									</a>
								) : (
									<span className="vulocart-order-section-label">{ item.label }</span>
								) }
								{ item.value && <span className="vulocart-order-section-value">{ item.value }</span> }
							</li>
						) ) }
					</ul>
				</section>
			) ) }
		</div>
	);
}

/** The link to the order in the customer account, when the store has an account page. */
export function AccountLink( { url }: { url?: string | null } ) {
	if ( ! url ) {
		return null;
	}

	return (
		<a className="vulocart-order-account-link" href={ url }>
			{ __( 'View this order in your account', 'vulocart' ) }
		</a>
	);
}
