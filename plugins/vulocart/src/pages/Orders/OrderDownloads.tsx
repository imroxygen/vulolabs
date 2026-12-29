/* global vulocartLocalizer */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { CardComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';
import { errorMessageOf, showErrorToast, showToast } from '../../services/rest-errors';

/** One buyer's link to a digital product of this order (classes/Downloads, `GET /orders/{id}/downloads`). */
interface Grant {
	id: number;
	title: string;
	kind: string;
	file_name: string;
	download_count: number;
	download_limit: number | null;
	status_text: string;
	available: boolean;
}

/**
 * The order's downloads: what each buyer link has left, a reset for one that ran out or expired, and a way to email
 * the links again. Shows nothing for an order without digital products.
 */
export function OrderDownloads( { orderId }: { orderId: number } ) {
	const [ grants, setGrants ] = useState< Grant[] >( [] );
	const [ busy, setBusy ] = useState< string | null >( null );
	const headers = { 'X-WP-Nonce': vulocartLocalizer.nonce };

	useEffect( () => {
		axios
			.get< Grant[] >( getApiLink( vulocartLocalizer, `orders/${ orderId }/downloads` ), { headers } )
			.then( ( response ) => setGrants( response.data ) )
			.catch( () => setGrants( [] ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- reloads only for another order.
	}, [ orderId ] );

	if ( 0 === grants.length ) {
		return null;
	}

	const reset = ( grant: Grant ) => {
		setBusy( `reset-${ grant.id }` );
		axios
			.post< Grant >( getApiLink( vulocartLocalizer, `downloads/grants/${ grant.id }/reset` ), {}, { headers } )
			.then( ( response ) => {
				setGrants( grants.map( ( item ) => ( item.id === grant.id ? response.data : item ) ) );
				showToast( 'success', __( 'Download link reset.', 'vulocart' ) );
			} )
			.catch( ( error ) => showErrorToast( errorMessageOf( error ) ) )
			.finally( () => setBusy( null ) );
	};

	const resend = () => {
		setBusy( 'resend' );
		axios
			.post( getApiLink( vulocartLocalizer, `orders/${ orderId }/downloads/resend` ), {}, { headers } )
			.then( () => showToast( 'success', __( 'Download links emailed to the customer.', 'vulocart' ) ) )
			.catch( ( error ) => showErrorToast( errorMessageOf( error ) ) )
			.finally( () => setBusy( null ) );
	};

	return (
		<CardComponent titleIcon="download" title={ __( 'Downloads', 'vulocart' ) } desc={ __( 'The buyer\'s own links to the digital products in this order.', 'vulocart' ) }>
			<ul className="vc-order-downloads">
				{ grants.map( ( grant ) => (
					<li key={ grant.id }>
						<div>
							<strong>{ grant.title }</strong>
							<small>
								{ [
									grant.file_name,
									null === grant.download_limit
										? sprintf( /* translators: %d: times downloaded. */ __( 'Downloaded %d times', 'vulocart' ), grant.download_count )
										: sprintf( /* translators: 1: times downloaded, 2: download limit. */ __( 'Downloaded %1$d of %2$d', 'vulocart' ), grant.download_count, grant.download_limit ),
									grant.status_text,
								]
									.filter( Boolean )
									.join( ' · ' ) }
							</small>
						</div>
						<ButtonInput wrapperClass="is-inline" buttons={ { text: busy === `reset-${ grant.id }` ? __( 'Resetting…', 'vulocart' ) : __( 'Reset', 'vulocart' ), color: 'purple', onClick: () => reset( grant ), disabled: null !== busy } } />
					</li>
				) ) }
			</ul>
			<ButtonInput wrapperClass="is-inline" buttons={ { text: 'resend' === busy ? __( 'Sending…', 'vulocart' ) : __( 'Email links to customer', 'vulocart' ), color: 'purple', onClick: resend, disabled: null !== busy } } />
		</CardComponent>
	);
}
