import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import axios from 'axios';
import { client } from '../account/client';
import { OrderDetail, type AccountOrder } from '../account/Orders';
import { AccountBox } from '../account/parts';
import { TrackingForm } from './TrackingForm';

/**
 * The order tracking page (`vulocart/order-tracking` block): `GET /orders/track` for an order number with its access
 * token (a number alone can be guessed). The form and the order are the account page's, in its stylesheet, so an
 * unpaid order can be paid here as well.
 */
export function OrderTracking() {
	const [ orderNumber, setOrderNumber ] = useState( '' );
	const [ accessToken, setAccessToken ] = useState( '' );
	const [ order, setOrder ] = useState< AccountOrder | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ isLoading, setIsLoading ] = useState( false );
	const content = useRef< HTMLDivElement >( null );
	const isFirst = useRef( true );
	const isFound = !! order;

	const trackOrder = () => {
		setIsLoading( true );
		setError( null );
		client
			.get< AccountOrder >( '/orders/track', { params: { order_number: orderNumber.trim(), access_token: accessToken.trim() } } )
			.then( ( response ) => setOrder( response.data ) )
			.catch( ( failure ) =>
				setError(
					axios.isAxiosError( failure ) && 404 === failure.response?.status
						? __( 'No order found with that order number and access token.', 'vulocart' )
						: __( 'Your order could not be loaded. Please try again.', 'vulocart' )
				)
			)
			.finally( () => setIsLoading( false ) );
	};

	// The order takes the form's place, and the other way round: reading goes on there, also with a screen reader.
	useEffect( () => {
		if ( isFirst.current ) {
			isFirst.current = false;
			return;
		}

		content.current?.focus();
	}, [ isFound ] );

	const lookUpAnother = () => {
		setOrder( null );
		setError( null );
		setOrderNumber( '' );
		setAccessToken( '' );
	};

	return (
		<AccountBox>
			<div ref={ content } className="vulocart-account-content" tabIndex={ -1 }>
				{ order ? (
					<OrderDetail
						order={ order }
						back={ { href: window.location.href, label: __( 'Find another order', 'vulocart' ), onClick: lookUpAnother } }
						onPaid={ trackOrder }
					/>
				) : (
					<TrackingForm
						orderNumber={ orderNumber }
						accessToken={ accessToken }
						isLoading={ isLoading }
						error={ error }
						onOrderNumber={ setOrderNumber }
						onAccessToken={ setAccessToken }
						onSubmit={ trackOrder }
					/>
				) }
			</div>
		</AccountBox>
	);
}
