import { __ } from '@wordpress/i18n';

interface TrackingFormProps {
	orderNumber: string;
	accessToken: string;
	isLoading: boolean;
	onOrderNumber: ( value: string ) => void;
	onAccessToken: ( value: string ) => void;
	onSubmit: () => void;
}

/** The form that asks for an order's number and access token. The page and the block editor's preview both show it. */
export function TrackingForm( { orderNumber, accessToken, isLoading, onOrderNumber, onAccessToken, onSubmit }: TrackingFormProps ) {
	return (
		<>
			<h3>{ __( 'Track Your Order', 'vulocart' ) }</h3>

			<div style={ { display: 'flex', flexDirection: 'column', gap: '8px', marginBottom: '12px' } }>
				<input
					type="text"
					placeholder={ __( 'Order number (e.g. VC-000042)', 'vulocart' ) }
					value={ orderNumber }
					onChange={ ( event ) => onOrderNumber( event.target.value ) }
				/>
				<input type="text" placeholder={ __( 'Access token', 'vulocart' ) } value={ accessToken } onChange={ ( event ) => onAccessToken( event.target.value ) } />
			</div>

			<button type="button" disabled={ ! orderNumber || ! accessToken || isLoading } onClick={ onSubmit }>
				{ isLoading ? __( 'Checking…', 'vulocart' ) : __( 'Track Order', 'vulocart' ) }
			</button>
		</>
	);
}
