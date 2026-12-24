import type { CSSProperties } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { SelectField, TextField } from '../checkout-engine/Field';
import { applyStepOptions, hasCheckoutField, setCheckoutOptions, visibleSteps } from '../checkout-engine/options';
import { SecureNote } from '../checkout-engine/SecureNote';
import { applyThemeTokens } from '../checkout-engine/themeTokens';
import { editorData, sampleItems } from '../shared/editorData';
import { postcodeLabel, regionLabel } from '../shared/geo';
import { formatMoney } from '../shared/money';

interface PreviewProps {
	mode: 'single_page' | 'multi_step';
	steps: string[];
	fields: string[];
	/** The step to show when the checkout shows one at a time. */
	shownStep: string;
}

const SAMPLE_SHIPPING = 5;
const nothing = () => undefined;

/** An empty field, drawn by the checkout's own component. */
const Blank = ( { label }: { label: string } ) => <TextField label={ label } value="" onChange={ nothing } />;

/** The steps a checkout with these choices shows a shopper who buys something that ships. */
export function previewSteps( steps: string[], fields: string[] ) {
	setCheckoutOptions( { steps, fields } );

	return visibleSteps( applyStepOptions( editorData().steps ), true );
}

/** What one step asks for, without the parts that need a real cart. */
function StepFields( { id }: { id: string } ) {
	const { currency, paymentMethods, requirePhoneNumber, requireTermsAcceptance } = editorData();

	switch ( id ) {
		case 'customer':
			return (
				<div className="vulocart-checkout-field-group">
					<Blank label={ __( 'Email', 'vulocart' ) } />
					<div className="vulocart-checkout-field-row">
						{ hasCheckoutField( 'name' ) && <Blank label={ __( 'Name (optional)', 'vulocart' ) } /> }
						{ hasCheckoutField( 'phone' ) && <Blank label={ requirePhoneNumber ? __( 'Phone', 'vulocart' ) : __( 'Phone (optional)', 'vulocart' ) } /> }
					</div>
				</div>
			);

		case 'address':
			return (
				<>
					<h4>{ __( 'Billing address', 'vulocart' ) }</h4>
					<div className="vulocart-checkout-field-group">
						<SelectField label={ __( 'Country / region', 'vulocart' ) } value="" onChange={ nothing }>
							<option value="">{ __( 'Select a country…', 'vulocart' ) }</option>
						</SelectField>
						<Blank label={ __( 'Full name', 'vulocart' ) } />
						<Blank label={ __( 'Address', 'vulocart' ) } />
						{ hasCheckoutField( 'address_2' ) && <Blank label={ __( 'Apartment, suite, etc. (optional)', 'vulocart' ) } /> }
						<div className="vulocart-checkout-field-row is-thirds">
							<Blank label={ __( 'City', 'vulocart' ) } />
							<Blank label={ regionLabel( '' ) } />
							<Blank label={ postcodeLabel( '' ) } />
						</div>
					</div>
					<label className="vulocart-checkout-checkbox-row">
						<input type="checkbox" checked readOnly />
						{ __( 'Shipping address is the same as billing', 'vulocart' ) }
					</label>
					{ requireTermsAcceptance && (
						<label className="vulocart-checkout-checkbox-row">
							<input type="checkbox" checked={ false } readOnly />
							<span>{ __( 'I agree to the terms & conditions', 'vulocart' ) }</span>
						</label>
					) }
				</>
			);

		case 'shipping':
			return (
				<label className="vulocart-checkout-option-row">
					<span>
						<input type="radio" checked readOnly />
						{ __( 'Sample shipping method', 'vulocart' ) }
					</span>
					<span>{ formatMoney( SAMPLE_SHIPPING, currency ) }</span>
				</label>
			);

		case 'payment':
			return paymentMethods.length ? (
				<>
					{ paymentMethods.map( ( method, index ) => (
						<label key={ method.id } className="vulocart-checkout-option-row vulocart-checkout-option-row-block">
							<input type="radio" checked={ 0 === index } readOnly />
							{ method.label }
						</label>
					) ) }
				</>
			) : (
				<p>{ __( 'No payment methods are currently available.', 'vulocart' ) }</p>
			);

		case 'review':
			return null;

		default:
			// A step from another module: only its own script can draw it, and that runs on the page.
			return <p className="vulocart-checkout-hint">{ __( 'You can see this step on the page.', 'vulocart' ) }</p>;
	}
}

/**
 * The checkout as shoppers will see it, for the block editor: the same markup and styles as the live one
 * (`../checkout-engine/`), with sample products and nothing that can be used. It loads no cart and calls no API.
 */
export function CheckoutPreview( { mode, steps, fields, shownStep }: PreviewProps ) {
	const { currency, couponsEnabled } = editorData();
	const all = previewSteps( steps, fields );
	const items = sampleItems();
	const subtotal = items.reduce( ( sum, item ) => sum + item.price, 0 );

	if ( ! all.length ) {
		return <p>{ __( 'Checkout has no active steps - activate Customer, Address, Shipping, and Payment from the Modules admin page.', 'vulocart' ) }</p>;
	}

	const isMulti = 'multi_step' === mode;
	const active = Math.max( 0, all.findIndex( ( step ) => step.id === shownStep ) );
	const shippingAt = all.findIndex( ( step ) => 'shipping' === step.id );
	// As on the page: shipping is only counted once the shopper got to it.
	const hasShipping = isMulti && shippingAt >= 0 && active >= shippingAt;
	const total = formatMoney( subtotal + ( hasShipping ? SAMPLE_SHIPPING : 0 ), currency );

	const renderStep = ( step: { id: string; label: string }, index: number ) => {
		const isLast = index === all.length - 1;

		return (
			<div key={ step.id } className="vulocart-checkout-engine-step">
				<h3>
					{ ! isMulti && <span className="vulocart-checkout-engine-step-number">{ index + 1 }</span> }
					{ step.label }
				</h3>
				<div className={ `vulocart-checkout-step vulocart-checkout-step-${ step.id }` }>
					<StepFields id={ step.id } />
					{ ( isMulti || isLast ) && (
						<div className="vulocart-checkout-step-actions">
							{ isMulti && index > 0 && (
								<button type="button" className="is-secondary">
									{ __( 'Back', 'vulocart' ) }
								</button>
							) }
							<button type="button" className="is-primary wp-element-button">
								{ isLast ? `${ __( 'Place order', 'vulocart' ) } · ${ total }` : __( 'Continue', 'vulocart' ) }
							</button>
						</div>
					) }
				</div>
			</div>
		);
	};

	return (
		<div className="vulocart-checkout-engine" ref={ applyThemeTokens }>
			<div className="vulocart-checkout-layout">
				<div className="vulocart-checkout-main">
					<SecureNote />
					{ isMulti && (
						<ol className="vulocart-checkout-engine-stepper" style={ { '--vc-steps': all.length, '--vc-active': active } as CSSProperties }>
							{ all.map( ( step, index ) => (
								<li key={ step.id } className={ `vulocart-checkout-engine-stepper-item${ index === active ? ' is-active' : '' }${ index < active ? ' is-done' : '' }` }>
									<span className="vulocart-checkout-engine-stepper-badge">{ index < active ? '✓' : index + 1 }</span>
									{ step.label }
								</li>
							) ) }
						</ol>
					) }
					{ isMulti ? renderStep( all[ active ], active ) : all.map( renderStep ) }
				</div>

				<aside className="vulocart-checkout-summary">
					<div className="vulocart-checkout-summary-head">
						<button type="button" className="vulocart-checkout-summary-toggle">
							<span>{ sprintf( /* translators: %d: number of items. */ _n( 'Show order summary (%d item)', 'Show order summary (%d items)', items.length, 'vulocart' ), items.length ) }</span>
							<strong>{ total }</strong>
						</button>
						<h2>{ __( 'Order summary', 'vulocart' ) }</h2>
					</div>
					<div className="vulocart-checkout-summary-body">
						<ul className="vulocart-checkout-summary-items">
							{ items.map( ( item ) => (
								<li key={ item.title }>
									<span className="vulocart-checkout-summary-thumb">
										<em>1</em>
									</span>
									<span className="vulocart-checkout-summary-name">{ item.title }</span>
									<strong>{ formatMoney( item.price, currency ) }</strong>
								</li>
							) ) }
						</ul>
						{ couponsEnabled && (
							<div className="vulocart-checkout-coupon">
								<button type="button" className="vulocart-checkout-coupon-toggle">
									{ __( 'Have a coupon code?', 'vulocart' ) }
								</button>
							</div>
						) }
						<dl className="vulocart-checkout-summary-rows">
							<div>
								<dt>{ __( 'Subtotal', 'vulocart' ) }</dt>
								<dd>{ formatMoney( subtotal, currency ) }</dd>
							</div>
							<div>
								<dt>{ __( 'Shipping', 'vulocart' ) }</dt>
								<dd>{ hasShipping ? formatMoney( SAMPLE_SHIPPING, currency ) : __( 'Next step', 'vulocart' ) }</dd>
							</div>
							<div className="is-total">
								<dt>{ __( 'Total', 'vulocart' ) }</dt>
								<dd>{ total }</dd>
							</div>
						</dl>
					</div>
				</aside>
			</div>
		</div>
	);
}
