import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { client } from '../shared/cart';
import { formatMoney } from '../shared/money';

interface CouponFieldProps {
	cartToken: string;
	/** The discount the order summary currently shows; when it changes, the codes are read again. */
	discount: number;
	currency: string | null;
}

interface AppliedCode {
	code: string;
	discount: number;
	/** How many payments of a subscription it lowers, the first included; 0 is every one. */
	payments: number;
}

/** What a code does after today, for a cart with a subscription. */
function laterPayments( payments: number ): string {
	if ( 0 === payments ) {
		return __( 'Subscriptions: off every payment', 'vulocart' );
	}

	return payments > 1 ? sprintf( /* translators: %d: number of payments. */ _n( 'Subscriptions: off the first %d payment', 'Subscriptions: off the first %d payments', payments, 'vulocart' ), payments ) : '';
}

interface AppliedResponse {
	codes: AppliedCode[];
	discount: number;
}

/** How many codes one order can use (Coupons\Discounts::MAX_CODES). */
const MAX_CODES = 5;

/**
 * "Have a coupon?" in the checkout's order summary (the Marketing module). `POST /coupons/apply` checks a code against
 * the cart and adds it to the codes kept on the checkout session; the summary then re-prices
 * (`vulocart:checkout-refresh`), and the order is placed with the same discount. Each applied code is listed with what
 * it takes off and can be removed on its own. Codes applied earlier (another tab, a reload) are read back from
 * `GET /coupons/applied`, which leaves out a code that stopped being valid.
 */
export function CouponField( { cartToken, discount, currency }: CouponFieldProps ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ code, setCode ] = useState( '' );
	const [ applied, setApplied ] = useState< AppliedCode[] >( [] );
	const [ error, setError ] = useState< string | null >( null );
	const [ isBusy, setIsBusy ] = useState( false );
	const headers = { 'X-Cart-Token': cartToken };

	useEffect( () => {
		client
			.get< AppliedResponse >( '/coupons/applied', { headers } )
			.then( ( response ) => setApplied( response.data?.codes || [] ) )
			.catch( () => undefined );
	}, [ cartToken, discount ] );

	const refresh = () => window.dispatchEvent( new Event( 'vulocart:checkout-refresh' ) );

	const apply = () => {
		if ( ! code.trim() || isBusy ) {
			return;
		}

		setIsBusy( true );
		setError( null );

		client
			.post< AppliedResponse >( '/coupons/apply', { code: code.trim() }, { headers } )
			.then( ( response ) => {
				setApplied( response.data.codes || [] );
				setCode( '' );
				setIsOpen( false );
				refresh();
			} )
			.catch( ( err ) => setError( err?.response?.data?.message || __( 'This coupon code is not valid.', 'vulocart' ) ) )
			.finally( () => setIsBusy( false ) );
	};

	const remove = ( removed: string ) => {
		setIsBusy( true );

		client
			.post< AppliedResponse >( '/coupons/remove', { code: removed }, { headers } )
			.then( ( response ) => {
				setApplied( response.data.codes || [] );
				refresh();
			} )
			.catch( () => undefined )
			.finally( () => setIsBusy( false ) );
	};

	const list = applied.length > 0 && (
		<ul className="vulocart-checkout-coupon-codes">
			{ applied.map( ( entry ) => (
				<li key={ entry.code } className="vulocart-checkout-coupon-code">
					<span>
						{ sprintf( /* translators: %s: coupon code. */ __( 'Coupon %s', 'vulocart' ), entry.code ) }
						{ entry.discount > 0 && <strong>{ ` −${ formatMoney( entry.discount, currency ) }` }</strong> }
						{ laterPayments( entry.payments ) && <small>{ ` ${ laterPayments( entry.payments ) }` }</small> }
					</span>
					<button
						type="button"
						className="vulocart-checkout-coupon-remove"
						disabled={ isBusy }
						aria-label={ sprintf( /* translators: %s: coupon code. */ __( 'Remove coupon %s', 'vulocart' ), entry.code ) }
						onClick={ () => remove( entry.code ) }
					>
						{ __( 'Remove', 'vulocart' ) }
					</button>
				</li>
			) ) }
		</ul>
	);

	if ( ! isOpen ) {
		return (
			<div className="vulocart-checkout-coupon">
				{ list }
				{ applied.length < MAX_CODES && (
					<button type="button" className="vulocart-checkout-coupon-toggle" onClick={ () => setIsOpen( true ) }>
						{ applied.length > 0 ? __( 'Add another code', 'vulocart' ) : __( 'Have a coupon code?', 'vulocart' ) }
					</button>
				) }
			</div>
		);
	}

	return (
		<div className="vulocart-checkout-coupon is-open">
			{ list }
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
