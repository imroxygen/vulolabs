import type { ReactNode } from 'react';
import type { CartResponse } from '../shared/cart';

/**
 * The shared, mutable data bag every checkout step reads from and writes
 * to via `update()` - deliberately untyped/open (`Record<string, unknown>`)
 * at the engine level rather than one big interface CheckoutEngine.tsx
 * would have to know every field of: a step this plugin has never heard
 * of (a future vulocart-pro one) can add its own keys without this file
 * changing. Each step component casts the slice it actually cares about.
 */
export type CheckoutRunData = Record< string, unknown >;

/** `POST /review/summary` - the authoritative price breakdown (shipping, tax and any discount included). */
export interface CheckoutSummary {
	currency: string | null;
	items: { title: string; quantity: number; subtotal: number; currency: string | null }[];
	shipping_method: string | null;
	shipping_cost: number;
	payment_method: string | null;
	subtotal: number;
	tax_amount: number;
	/** Each tax on its own line ("VAT 20%"), so a stacked tax (CGST + SGST) reads as two. */
	tax_lines?: { name: string; rate: number; amount: number }[];
	/** With tax-inclusive prices: the part of the total that is tax. */
	tax_included?: number;
	prices_include_tax?: boolean;
	/** Charged besides products, shipping and tax, e.g. a refundable deposit. */
	charges?: { id: string; label: string; amount: number }[];
	total: number;
	/** The amounts with or without tax when Settings → Tax → Display shows them other than entered (OrderReviewService::display()). */
	display?: {
		inclusive: boolean;
		/** Each line's amount, by cart item id. */
		items: Record< string, number >;
		subtotal: number;
		shipping_cost: number;
		tax_amount: number;
		tax_lines: { name: string; rate: number; amount: number }[];
		tax_included: number;
	} | null;
}

export interface CheckoutStepContext {
	cartToken: string;
	cart: CartResponse | null;
	data: CheckoutRunData;
	/** The live price breakdown the engine keeps current (null until the first response); the order summary shows it. */
	summary?: CheckoutSummary | null;
	update: ( patch: CheckoutRunData ) => void;
	/** Lets a step decide whether to render its own Back/Continue controls - single-page mode shows every step at once with no per-step navigation, only Review's own "Place Order". */
	mode: 'single_page' | 'multi_step';
	/**
	 * Multi-step mode only - advances to the next registered step. A
	 * step's own `render()` calls this itself (from its own "Continue"
	 * button) rather than the engine deciding when a step is "done", since
	 * only the step knows what "done" means for its own fields. No-op
	 * effect in single-page mode (there is no "next"), but still safe to
	 * call - Review's own "Place Order" flow doesn't call it at all, it
	 * calls `onPlaceOrder` instead.
	 */
	goNext: () => void;
	/** Multi-step mode only - returns to the previous step. No-op in single-page mode. */
	goBack: () => void;
	/** Only meaningful for the Review step's own render() - triggers order placement. */
	onPlaceOrder: () => void;
	/** Whether the order is being placed right now. */
	isPlacingOrder?: boolean;
	isFirstStep: boolean;
	isLastStep: boolean;
}

/** One line of what a finished step holds ("Contact", "jo@example.com"). */
export interface CheckoutStepSummaryLine {
	label: string;
	value: string;
}

export interface CheckoutStepDefinition {
	id: string;
	render: ( context: CheckoutStepContext ) => ReactNode;
	/** In multi-step mode, what the shopper filled in here, listed above the later steps with a "Change" link. A step without it (or with no lines) is not listed. */
	summarize?: ( context: CheckoutStepContext ) => CheckoutStepSummaryLine[];
}

/**
 * A Pro (or any third-party) module extending an EXISTING step's own
 * render rather than registering a whole new one - e.g. vulocart-pro's
 * Order Notes adds a textarea inside Review's own summary, it doesn't
 * need its own navigable step. Same "compose, don't replace" reasoning
 * `vulocart_product_edit_sections` already establishes on the admin
 * side, just as a plain function list here instead of a
 * `@wordpress/hooks` filter chain.
 */
export type CheckoutStepExtension = ( context: CheckoutStepContext ) => ReactNode;

/**
 * Fired once, right after `POST /orders` succeeds and before
 * CheckoutEngine.tsx switches to rendering the Confirmation step alone -
 * the extension point Order Notes/Coupons/Gift Cards' redemption-recording
 * all need ("the order now has a real id, do something with it") that a
 * plain step can't provide on its own, since a step (and any step
 * extension) stops being rendered the instant confirmation appears.
 * Handlers are awaited (in parallel, not sequence) but never block
 * showing the confirmation screen - a slow or failing handler degrades
 * gracefully, it doesn't strand the shopper on a spinner after they've
 * already been charged.
 */
export type OrderPlacedHandler = (
	order: Record< string, unknown >,
	data: CheckoutRunData,
	cartToken: string
) => void | Promise< void >;

/**
 * A gateway's own storefront widget (`vulocart-pro`'s Stripe/PayPal/
 * Razorpay modules) - registered per payment-method id, resolved by
 * `PaymentStep.tsx` once the shopper has picked that method. Renders
 * whatever that gateway's own JS SDK needs (a card element, a PayPal
 * button) in place of the generic radio-only flow the three offline
 * gateways still use, and is responsible for calling `POST /payment/
 * intent` itself, then `update({ paymentIntentId })` once the gateway
 * has confirmed client-side - `ReviewStep`'s own "Place Order" button
 * stays disabled until that field is set for any method with a
 * registered renderer (isPaymentMethodReady()).
 */
export type PaymentMethodRenderer = ( context: CheckoutStepContext ) => ReactNode;

/** Everything registered with the Checkout Engine. */
interface CheckoutEngineStores {
	steps: Map< string, CheckoutStepDefinition >;
	extensions: Map< string, CheckoutStepExtension[] >;
	orderPlacedHandlers: OrderPlacedHandler[];
	paymentMethodRenderers: Map< string, PaymentMethodRenderer >;
}

/**
 * This file is bundled twice: into `storefront.js` and into the checkout block's `view.js`. A checkout page loads both,
 * and vulocart-pro registers its fields between the two, so the copy that runs second uses the first one's stores.
 */
const existingStores = window.vulocartCheckoutEngine?.stores;
const stores: CheckoutEngineStores = existingStores || {
	steps: new Map(),
	extensions: new Map(),
	orderPlacedHandlers: [],
	paymentMethodRenderers: new Map(),
};
const { steps: registry, extensions, orderPlacedHandlers, paymentMethodRenderers } = stores;

/** Registers the storefront widget for an online payment method id. */
export function registerPaymentMethodRenderer( methodId: string, renderer: PaymentMethodRenderer ): void {
	// The second copy only repeats Free's own widgets: keep what is there, which may be a replacement.
	if ( existingStores && paymentMethodRenderers.has( methodId ) ) {
		return;
	}

	paymentMethodRenderers.set( methodId, renderer );
}

/** Returns the registered widget for a payment method id, if any. */
export function getPaymentMethodRenderer( methodId: string ): PaymentMethodRenderer | undefined {
	return paymentMethodRenderers.get( methodId );
}

/**
 * Whether checkout can proceed past payment for the currently-selected
 * method - true for every offline method (no renderer registered, no
 * intent to wait on) and for an online gateway only once its own
 * renderer has confirmed a `paymentIntentId`.
 */
export function isPaymentMethodReady( methodId: string, data: CheckoutRunData ): boolean {
	const renderer = getPaymentMethodRenderer( methodId );

	return ! renderer || Boolean( data.paymentIntentId );
}

/** Registers the component that renders a checkout step id. */
export function registerCheckoutStep( definition: CheckoutStepDefinition ): void {
	// The second copy only repeats Free's own steps: keep what is there, which may be a replacement.
	if ( existingStores && registry.has( definition.id ) ) {
		return;
	}

	registry.set( definition.id, definition );
}

/** Returns the definition registered for a step id, if any. */
export function getCheckoutStep( id: string ): CheckoutStepDefinition | undefined {
	return registry.get( id );
}

/**
 * Adds extra content (for example an order note field) to an existing checkout step. The step id `checkout` stands for
 * the whole checkout: that content shows above the steps, whichever one is open.
 */
export function registerCheckoutStepExtension( stepId: string, extension: CheckoutStepExtension ): void {
	extensions.set( stepId, [ ...( extensions.get( stepId ) || [] ), extension ] );
}

/** Returns the extensions registered for a checkout step. */
export function getCheckoutStepExtensions( stepId: string ): CheckoutStepExtension[] {
	return extensions.get( stepId ) || [];
}

/** Registers a callback that runs after an order is placed successfully. */
export function registerOrderPlacedHandler( handler: OrderPlacedHandler ): void {
	orderPlacedHandlers.push( handler );
}

/** Returns every registered order-placed callback. */
export function getOrderPlacedHandlers(): OrderPlacedHandler[] {
	return orderPlacedHandlers;
}

/**
 * The client-side half of the Checkout Engine's pluggability -
 * server-side discovery (`GET /checkout/steps`,
 * RestAPI\Controllers\Checkout.php) tells the engine WHICH step ids exist
 * and in what order; this registry is what actually resolves a step id to
 * a renderable React component. `registerCheckoutStep()` is a plain
 * module-level call (not a `@wordpress/hooks` filter) since step
 * registration only ever needs to run once, before CheckoutEngine.tsx
 * mounts, with no need for multiple registrants to compose/override a
 * single STEP id the way `vulocart_product_edit_sections` does - step
 * EXTENSIONS (content injected into an existing step) are the compose-many
 * case instead, via `registerCheckoutStepExtension()`.
 *
 * Free's own checkout block bundle (steps/*.tsx, imported once from
 * Checkout.tsx) registers directly, as plain module-level calls - this
 * plugin's storefront has one webpack entry, unlike its wp-admin bundle
 * which vulocart-pro's own separately-loaded bundle can inject filters
 * into. A vulocart-pro storefront delivery mode or checkout-step
 * extension (Order Notes/Coupons/Gift Cards) can't import this module
 * directly (separate webpack build, no shared module resolution - same
 * "no cross-plugin `use`" posture the PHP side already has), so this
 * whole registry is also exposed as `window.vulocartCheckoutEngine` -
 * Free's own checkout block bundle attaches it there, and
 * vulocart-pro's own storefront script (enqueued via Free's
 * `vulocart_frontend_config_printed` action, Block.php's own docblock)
 * calls it from that global the same way `vulocartLocalizer`/
 * `vulocartFrontendData` already bridge config across the same plugin
 * boundary.
 */
declare global {
	interface Window {
		vulocartCheckoutEngine?: {
			/** Shared by both copies of this file. Use the register functions instead of changing it. */
			stores: CheckoutEngineStores;
			registerCheckoutStep: typeof registerCheckoutStep;
			registerCheckoutStepExtension: typeof registerCheckoutStepExtension;
			registerOrderPlacedHandler: typeof registerOrderPlacedHandler;
			registerPaymentMethodRenderer: typeof registerPaymentMethodRenderer;
			/** Set by mount.tsx, not this file - registry.ts alone doesn't import CheckoutEngine.tsx (that'd be a circular import: mount.tsx -> CheckoutEngine.tsx -> registry.ts). Undefined until whatever entry pulls mount.tsx in has run (Checkout.tsx's own import does, always). */
			mount?: ( container: HTMLElement, options: Record< string, unknown > ) => void;
			unmount?: ( container: HTMLElement ) => void;
		};
	}
}

// The first copy's functions stay in place: they still let a later caller replace a step or a payment widget.
window.vulocartCheckoutEngine = window.vulocartCheckoutEngine || {
	stores,
	registerCheckoutStep,
	registerCheckoutStepExtension,
	registerOrderPlacedHandler,
	registerPaymentMethodRenderer,
};
