import type { CSSProperties } from 'react';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { client, cartNeedsShipping, CART_TOKEN_STORAGE_KEY } from '../shared/cart';
import type { CartResponse } from '../shared/cart';
import { getCheckoutStep, getCheckoutStepExtensions, getOrderPlacedHandlers, CheckoutRunData } from './registry';
import type { CheckoutSummary } from './registry';
import { OrderSummary } from './OrderSummary';
import { SecureNote } from './SecureNote';
import { applyThemeTokens } from './themeTokens';
import { applyStepOptions, setCheckoutOptions, visibleSteps, type CheckoutOptions } from './options';
import { failureMessage } from './payments/intent';
import './checkout-engine.scss';

interface ShippingMethod {
	id: string;
	label: string;
	cost: number;
}

interface StepDescriptor {
	id: string;
	label: string;
	order: number;
	rest_base: string;
}

interface CheckoutEngineProps {
	cartToken: string;
	cart: CartResponse | null;
	/** `single_page`|`multi_step` - CheckoutMode::free()'s own two values; Pro delivery modes wrap this same component rather than reimplementing it. */
	mode: 'single_page' | 'multi_step';
	onBackToCart: () => void;
	/** What this checkout shows instead of the site's Settings → Checkout choice (a checkout block's own steps/fields). */
	options?: Partial< CheckoutOptions >;
}

/**
 * The Checkout Engine's renderer. It asks the server which steps exist (`GET /checkout/steps`,
 * RestAPI\Controllers\Checkout.php) and resolves each step to a component through the client-side registry in
 * registry.ts, so a step it has never heard of (for example one from vulocart-pro) renders as long as something
 * registered it before this component mounted.
 *
 * `single_page` stacks every step's fields on one page with a single "Place Order" action at the end; `multi_step`
 * shows one step at a time with a stepper. The same steps back both modes; only the layout differs.
 *
 * Nothing here depends on a WordPress page. The Gutenberg checkout block (Checkout.tsx) is one caller; the Popup,
 * Embedded and Hosted checkout modes of vulocart-pro mount this same component.
 */
export function CheckoutEngine( { cartToken, cart: initialCart, mode, onBackToCart, options }: CheckoutEngineProps ) {
	// Before any step renders: the steps and address fields read these.
	setCheckoutOptions( options );

	const [ cart, setCart ] = useState( initialCart );
	const [ steps, setSteps ] = useState< StepDescriptor[] >( [] );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ activeIndex, setActiveIndex ] = useState( 0 );
	const [ data, setData ] = useState< CheckoutRunData >( {} );
	const [ error, setError ] = useState< string | null >( null );
	const [ isPlacingOrder, setIsPlacingOrder ] = useState( false );
	const [ summary, setSummary ] = useState< CheckoutSummary | null >( null );
	const [ refreshTick, setRefreshTick ] = useState( 0 );
	// While the cart itself is changing, the last total is no longer what would be charged: the steps get no summary, so
	// their pay and "Place order" buttons wait for the new one.
	const [ isRepricing, setIsRepricing ] = useState( false );
	const isCartChanging = useRef( false );

	useEffect( () => {
		Promise.all( [
			client.get< StepDescriptor[] >( '/checkout/steps' ),
			client
				.post( '/checkout/sessions', { cart_token: cartToken, mode } )
				.catch( () => null ), // session tracking is best-effort - a failure here shouldn't block checkout itself.
		] )
			.then( ( [ stepsResponse ] ) => setSteps( applyStepOptions( stepsResponse.data ) ) )
			.finally( () => setIsLoading( false ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- cartToken/mode are fixed for this component's lifetime.
	}, [] );

	useEffect( () => setCart( initialCart ), [ initialCart ] );

	// Something that changes the price without touching the fields below (the coupon field, vulocart-pro's gift card box)
	// asks for a fresh breakdown with `window.dispatchEvent( new Event( 'vulocart:checkout-refresh' ) )`. Something that
	// changes the cart (vulocart-pro's order bumps) sends a CustomEvent instead: `detail: { pending: true }` before its
	// request, then `detail: { cart }` with the new cart, or no detail when the request failed.
	useEffect( () => {
		const refresh = ( event: Event ) => {
			const detail = ( event as CustomEvent< { pending?: boolean; cart?: CartResponse } | null > ).detail;

			isCartChanging.current = Boolean( detail?.pending );

			if ( detail?.pending || detail?.cart ) {
				setIsRepricing( true );
			}

			if ( detail?.cart ) {
				setCart( detail.cart );
			}

			if ( ! detail?.pending ) {
				setRefreshTick( ( tick ) => tick + 1 );
			}
		};

		window.addEventListener( 'vulocart:checkout-refresh', refresh );

		return () => window.removeEventListener( 'vulocart:checkout-refresh', refresh );
	}, [] );

	const shipTo = ( ( false !== data.shippingSameAsBilling ? data.billingAddress : data.shippingAddress || data.billingAddress ) || {} ) as Record< string, string | undefined >;
	const shipCountry = shipTo.country || '';
	const shipState = shipTo.state || '';
	// The zone rates need only the country and state, a carrier's live rates also the city and postcode.
	const shipCity = shipTo.city || '';
	const shipPostcode = shipTo.postcode || '';
	// Until the shopper says where it goes, the summary shows shipping as still to come and leaves it out of the total.
	const destinationKnown = Boolean( shipCountry ) || ! steps.some( ( step ) => 'address' === step.id );

	// Keeps the order summary's numbers authoritative: shipping, tax and any discount come from the same endpoint
	// the order is priced with. Debounced, because address fields change on every keystroke.
	const priceInputs = JSON.stringify( [ data.billingAddress, data.shippingAddress, data.shippingSameAsBilling, data.selectedShippingMethod, data.selectedPaymentMethod, destinationKnown, refreshTick ] );

	useEffect( () => {
		if ( ! cart || 0 === cart.items.length || data.confirmation ) {
			return undefined;
		}

		const billing = ( data.billingAddress as Record< string, unknown > ) || {};
		const shipping = false !== data.shippingSameAsBilling ? billing : ( data.shippingAddress as Record< string, unknown > ) || billing;
		const ships = cartNeedsShipping( cart );
		let stale = false;
		// An answer for an earlier cart or address must not replace a newer one.
		const show = ( next: CheckoutSummary | null ) => {
			if ( ! stale ) {
				setSummary( next );
				setIsRepricing( isCartChanging.current );
			}
		};
		const timer = window.setTimeout( () => {
			client
				.post< CheckoutSummary >(
					'/review/summary',
					{
						billing_address: billing,
						shipping_address: ships ? shipping : undefined,
						shipping_method: ships && destinationKnown ? data.selectedShippingMethod : undefined,
						payment_method: data.selectedPaymentMethod,
					},
					{ headers: { 'X-Cart-Token': cartToken } }
				)
				.then( ( response ) => show( response.data ) )
				.catch( () => show( null ) ); // Before the address is complete the server may refuse; the cart's own subtotal shows meanwhile.
		}, 350 );

		return () => {
			stale = true;
			window.clearTimeout( timer );
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `priceInputs` is the serialised list of everything the request reads.
	}, [ priceInputs ] );

	// The shipping methods for this cart and where it goes. The country and state decide the zone, so they are fetched
	// again when either changes; a choice that is no longer offered moves to the first one that is. This runs here, not
	// in the Shipping step, so a checkout that hides that step still sends a method the server accepts.
	const shippable = Boolean( cart && cart.items.length > 0 && cartNeedsShipping( cart ) );

	useEffect( () => {
		if ( ! shippable || data.confirmation ) {
			return undefined;
		}

		let stale = false;

		setData( ( prev ) => ( { ...prev, shippingMethods: undefined } ) );

		const timer = window.setTimeout( () => {
			client
				.get< ShippingMethod[] >( '/shipping/methods', {
					params: { cart_token: cartToken, country: shipCountry || undefined, state: shipState || undefined, city: shipCity || undefined, postcode: shipPostcode || undefined },
				} )
				.then( ( response ) => response.data )
				.catch( (): ShippingMethod[] => [] ) // The Shipping module is off: orders are priced without shipping.
				.then( ( methods ) => {
					if ( stale ) {
						return;
					}

					setData( ( prev ) => ( {
						...prev,
						shippingMethods: methods,
						selectedShippingMethod: methods.some( ( method ) => method.id === prev.selectedShippingMethod )
							? prev.selectedShippingMethod
							: methods[ 0 ]?.id,
					} ) );
				} );
		}, 500 );

		return () => {
			stale = true;
			window.clearTimeout( timer );
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- only what changes the methods on offer.
	}, [ shippable, shipCountry, shipState, shipCity, shipPostcode, cart?.totals.subtotal, Boolean( data.confirmation ) ] );

	const update = ( patch: CheckoutRunData ) => setData( ( prev ) => ( { ...prev, ...patch } ) );

	const reportProgress = ( stepId: string ) => {
		client.patch( `/checkout/sessions/${ cartToken }`, {
			current_step: stepId,
			customer_email: data.customerEmail || undefined,
		} );
	};

	// Nothing to ship: no Shipping step, and the Address step asks only for billing.
	const ships = cartNeedsShipping( cart );
	const interactiveSteps = visibleSteps( steps, ships );
	const confirmationStep = steps.find( ( step ) => 'confirmation' === step.id );

	const goNext = () => {
		if ( activeIndex < interactiveSteps.length - 1 ) {
			const nextIndex = activeIndex + 1;
			setActiveIndex( nextIndex );
			reportProgress( interactiveSteps[ nextIndex ].id );
		}
	};

	const goBack = () => {
		if ( 0 === activeIndex ) {
			onBackToCart();
			return;
		}

		setActiveIndex( activeIndex - 1 );
	};

	const placeOrder = () => {
		if ( isPlacingOrder || ! cart || 0 === cart.items.length ) {
			return;
		}

		setIsPlacingOrder( true );
		setError( null );

		const billing = ( data.billingAddress as Record< string, unknown > ) || {};
		const shippingSame = false !== data.shippingSameAsBilling;
		const shipping = shippingSame ? billing : ( data.shippingAddress as Record< string, unknown > ) || billing;
		const ships = cartNeedsShipping( cart );

		client
			.post(
				'/orders',
				{
					customer_email: data.customerEmail,
					customer_name: data.customerName || undefined,
					customer_phone: data.customerPhone || undefined,
					billing_address: billing,
					shipping_address: ships ? shipping : undefined,
					shipping_method: ships ? data.selectedShippingMethod : undefined,
					payment_method: data.selectedPaymentMethod,
					payment_intent_id: data.paymentIntentId || undefined,
				},
				{ headers: { 'X-Cart-Token': cartToken } }
			)
			.then( ( response ) => {
				// Fire-and-forget, in parallel - registerOrderPlacedHandler()'s
				// own docblock explains why a slow/failing handler
				// (vulocart-pro's Order Notes/Coupons/Gift Cards
				// redemption-recording) must never block the shopper from
				// seeing their confirmation screen.
				getOrderPlacedHandlers().forEach( ( handler ) => {
					try {
						void handler( response.data, data, cartToken );
					} catch {
						// A misbehaving handler is still not this shopper's problem.
					}
				} );

				update( { confirmation: response.data } );
				window.localStorage.removeItem( CART_TOKEN_STORAGE_KEY );
				// The cart link and any open cart page now show an empty cart.
				window.dispatchEvent( new CustomEvent( 'vulocart:cart-updated', { detail: { item_count: 0, items: [] } } ) );
			} )
			.catch( ( failure ) => {
				setError( failureMessage( failure, __( 'Could not place order. Your cart may be empty.', 'vulocart' ) ) );

				// The cart may have changed in another tab. Show it and its new total first, then the payment form
				// again if the payment was returned or never went through: nobody pays a total they have not seen.
				return client
					.get< CartResponse >( '/cart', { headers: { 'X-Cart-Token': cartToken } } )
					.then( ( response ) => {
						setCart( response.data );
						setSummary( null );
						setRefreshTick( ( tick ) => tick + 1 );
					} )
					.catch( () => undefined )
					.then( () => {
						if ( failure?.response?.data?.data?.pay_again ) {
							update( { paymentIntentId: undefined } );
						}
					} );
			} )
			.finally( () => setIsPlacingOrder( false ) );
	};

	// Paying online is the last thing the shopper does: the order follows by itself, so nobody pays and leaves without
	// one. If it cannot be placed, the message and the "Place order" button stay for another try. Not when a step an
	// extension added after Payment still has to be filled in.
	const paymentIsLast = 'payment' === interactiveSteps[ interactiveSteps.length - 1 ]?.id;

	useEffect( () => {
		if ( data.paymentIntentId && paymentIsLast ) {
			placeOrder();
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- once per payment.
	}, [ data.paymentIntentId ] );

	if ( isLoading ) {
		return <p>{ __( 'Loading checkout…', 'vulocart' ) }</p>;
	}

	if ( 0 === interactiveSteps.length ) {
		return (
			<p>
				{ __(
					'Checkout has no active steps - activate Customer, Address, Shipping, and Payment from the Modules admin page.',
					'vulocart'
				) }
			</p>
		);
	}

	// Terminal state - an order was placed. Rendered via the SAME registry
	// mechanism as every other step (Confirmation/Module.php's own
	// docblock explains why it's a real registered step, not a special
	// case at the PHP layer) rather than bespoke JSX here, so a future
	// custom confirmation step (vulocart-pro Checkout Templates) overrides
	// this exactly the way it would any other step.
	if ( data.confirmation && confirmationStep ) {
		const step = getCheckoutStep( confirmationStep.id );

		return (
			<div className="vulocart-checkout-engine" ref={ applyThemeTokens }>
				{ step
					? step.render( {
							cartToken,
							cart,
							data,
							summary,
							update,
							mode,
							goNext: () => undefined,
							goBack: () => undefined,
							onPlaceOrder: () => undefined,
							isFirstStep: true,
							isLastStep: true,
					  } )
					: null }
			</div>
		);
	}

	const renderStep = ( descriptor: StepDescriptor, index: number ) => {
		const step = getCheckoutStep( descriptor.id );

		if ( ! step ) {
			return (
				<p key={ descriptor.id } className="vulocart-checkout-engine-missing-step">
					{ __( 'No renderer registered for step:', 'vulocart' ) } { descriptor.label }
				</p>
			);
		}

		return (
			<div key={ descriptor.id } className="vulocart-checkout-engine-step">
				<h3>
					{ 'single_page' === mode && <span className="vulocart-checkout-engine-step-number">{ index + 1 }</span> }
					{ descriptor.label }
				</h3>
				{ step.render( {
					cartToken,
					cart,
					data,
					summary: isRepricing ? null : summary,
					update,
					mode,
					goNext,
					goBack,
					onPlaceOrder: placeOrder,
					isPlacingOrder,
					isFirstStep: 0 === index,
					isLastStep: index === interactiveSteps.length - 1,
				} ) }
			</div>
		);
	};

	// Multi-step: what was filled in on the steps already passed stays in view, each line with a way back to its step.
	const renderDoneSteps = () => {
		const rows = interactiveSteps.slice( 0, activeIndex ).flatMap( ( descriptor, index ) =>
			( getCheckoutStep( descriptor.id )?.summarize?.( {
				cartToken,
				cart,
				data,
				summary,
				update,
				mode,
				goNext,
				goBack,
				onPlaceOrder: placeOrder,
				isFirstStep: 0 === index,
				isLastStep: false,
			} ) || [] )
				.filter( ( line ) => line.value )
				.map( ( line, n ) => ( { ...line, key: `${ descriptor.id }-${ n }`, index } ) )
		);

		return rows.length > 0 ? (
			<dl className="vulocart-checkout-done">
				{ rows.map( ( row ) => (
					<div key={ row.key } className="vulocart-checkout-done-row">
						<dt>{ row.label }</dt>
						<dd>{ row.value }</dd>
						<button
							type="button"
							className="vulocart-checkout-done-change"
							/* translators: %s: what the line shows, e.g. "Ship to". */
							aria-label={ sprintf( __( 'Change %s', 'vulocart' ), row.label.toLowerCase() ) }
							onClick={ () => setActiveIndex( row.index ) }
						>
							{ __( 'Change', 'vulocart' ) }
						</button>
					</div>
				) ) }
			</dl>
		) : null;
	};

	return (
		<div className="vulocart-checkout-engine" ref={ applyThemeTokens }>
			<div className="vulocart-checkout-layout">
				<div className="vulocart-checkout-main">
				<SecureNote />
				{ 'multi_step' === mode && (
					<ol className="vulocart-checkout-engine-stepper" style={ { '--vc-steps': interactiveSteps.length, '--vc-active': activeIndex } as CSSProperties }>
						{ interactiveSteps.map( ( step, index ) => (
							<li
								key={ step.id }
								className={ `vulocart-checkout-engine-stepper-item${ index === activeIndex ? ' is-active' : '' }${ index < activeIndex ? ' is-done' : '' }` }
								aria-current={ index === activeIndex ? 'step' : undefined }
							>
								<span className="vulocart-checkout-engine-stepper-badge">{ index < activeIndex ? '✓' : index + 1 }</span>
								{ step.label }
							</li>
						) ) }
					</ol>
				) }

				{ error && (
					<p className="vulocart-checkout-engine-error" role="alert">
						{ error }
					</p>
				) }
				{ isPlacingOrder && <p className="vulocart-checkout-engine-busy">{ __( 'Placing order…', 'vulocart' ) }</p> }

				{ /* Extensions of 'checkout' belong to no step: they show above whichever step is open. */ }
				{ getCheckoutStepExtensions( 'checkout' ).map( ( extension, index ) => (
					<div key={ index } className="vulocart-checkout-step-extension">
						{ extension( {
							cartToken,
							cart,
							data,
							summary: isRepricing ? null : summary,
							update,
							mode,
							goNext,
							goBack,
							onPlaceOrder: placeOrder,
							isPlacingOrder,
							isFirstStep: true,
							isLastStep: false,
						} ) }
					</div>
				) ) }

				{ 'multi_step' === mode && activeIndex > 0 && renderDoneSteps() }

				{ 'single_page' === mode ? interactiveSteps.map( renderStep ) : renderStep( interactiveSteps[ activeIndex ], activeIndex ) }
			</div>

				<OrderSummary cart={ cart } summary={ summary } hasShipping={ ships && destinationKnown && Boolean( data.selectedShippingMethod ) } cartToken={ cartToken } />
			</div>
		</div>
	);
}
