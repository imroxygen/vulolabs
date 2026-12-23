import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { client } from '../shared/cart';
import { formatMoney } from '../shared/money';

interface CouponFieldProps {
	cartToken: string;
	/** The discount the order summary currently shows, so an applied code reads "−$5.00". */
	discount: number;
	currency: string | null;
}

/**
 * "Have a coupon?" in the checkout's order summary (the Coupons module). `POST /coupons/apply` checks the code against
 * the cart and keeps it on the checkout session; the summary then re-prices (`vulocart:checkout-refresh`), and the
 * order is placed with the same discount. A code applied earlier (another tab, a reload) is read back from the session.
 */
export function CouponField( { cartToken, discount, currency }: CouponFieldProps ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ code, setCode ] = useState( '' );
	const [ applied, setApplied ] = useState< string | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ isBusy, setIsBusy ] = useState( false );

	useEffect( () => {
		client
			.get< { meta?: { coupon_code?: string | null } } >( `/checkout/sessions/${ cartToken }` )
			.then( ( response ) => setApplied( response.data?.meta?.coupon_code || null ) )
			.catch( () => undefined );
	}, [ cartToken ] );

	const refresh = () => window.dispatchEvent( new Event( 'vulocart:checkout-refresh' ) );

	const apply = () => {
		if ( ! code.trim() || isBusy ) {
			return;
		}

		setIsBusy( true );
		setError( null );

		client
			.post< { code: string } >( '/coupons/apply', { code: code.trim() }, { headers: { 'X-Cart-Token': cartToken } } )
			.then( ( response ) => {
				setApplied( response.data.code );
				setCode( '' );
				setIsOpen( false );
				refresh();
			} )
			.catch( ( err ) => setError( err?.response?.data?.message || __( 'This coupon code is not valid.', 'vulocart' ) ) )
			.finally( () => setIsBusy( false ) );
	};

	const remove = () => {
		setIsBusy( true );

		client
			.post( '/coupons/remove', {}, { headers: { 'X-Cart-Token': cartToken } } )
			.then( () => {
				setApplied( null );
				refresh();
			} )
			.catch( () => undefined )
			.finally( () => setIsBusy( false ) );
	};

	if ( applied ) {
		return (
			<div className="vulocart-checkout-coupon is-applied">
				<span>
					{ sprintf( /* translators: %s: coupon code. */ __( 'Coupon %s', 'vulocart' ), applied ) }
					{ discount > 0 && <strong>{ ` −${ formatMoney( discount, currency ) }` }</strong> }
				</span>
				<button type="button" className="vulocart-checkout-coupon-remove" disabled={ isBusy } onClick={ remove }>
					{ __( 'Remove', 'vulocart' ) }
				</button>
			</div>
		);
	}

	if ( ! isOpen ) {
		return (
			<div className="vulocart-checkout-coupon">
				<button type="button" className="vulocart-checkout-coupon-toggle" onClick={ () => setIsOpen( true ) }>
					{ __( 'Have a coupon code?', 'vulocart' ) }
				</button>
			</div>
		);
	}

	return (
		<div className="vulocart-checkout-coupon is-open">
			<div className="vulocart-checkout-coupon-form">
				<label className="screen-reader-text" htmlFor="vulocart-coupon-code">
					{ __( 'Coupon code', 'vulocart' ) }
				</label>
				<input
					id="vulocart-coupon-code"
					type="text"
					autoComplete="off"
					placeholder={ __( 'Coupon code', 'vulocart' ) }
					value={ code }
					aria-invalid={ Boolean( error ) }
					aria-describedby={ error ? 'vulocart-coupon-error' : undefined }
					onChange={ ( event ) => setCode( event.target.value ) }
					onKeyDown={ ( event ) => {
						// Not a <form>: the summary can sit inside the checkout's own form.
						if ( 'Enter' === event.key ) {
							event.preventDefault();
							apply();
						}
					} }
				/>
				<button type="button" disabled={ isBusy || ! code.trim() } onClick={ apply }>
					{ isBusy ? __( 'Applying…', 'vulocart' ) : __( 'Apply', 'vulocart' ) }
				</button>
			</div>
			{ error && (
				<p id="vulocart-coupon-error" className="vulocart-checkout-coupon-error" role="alert">
					{ error }
				</p>
			) }
		</div>
	);
}
