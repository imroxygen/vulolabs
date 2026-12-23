import { __ } from '@wordpress/i18n';
import { cartNeedsShipping } from '../../shared/cart';
import type { CheckoutStepContext } from '../registry';

/**
 * The body of the first `POST /payment/intent` for an online gateway: what the server needs to price the cart the
 * same way the order will be priced (the address for tax, the shipping choice), so the amount charged matches the
 * order. Leaves shipping out when nothing in the cart ships, as the order itself does.
 */
export function intentBody( gateway: string, { cart, data }: CheckoutStepContext, extra: Record< string, unknown > = {} ) {
	const billing = ( data.billingAddress as Record< string, unknown > ) || {};
	const shipping = false !== data.shippingSameAsBilling ? billing : ( data.shippingAddress as Record< string, unknown > ) || billing;
	const ships = cartNeedsShipping( cart );

	return {
		gateway,
		billing_address: billing,
		shipping_address: ships ? shipping : undefined,
		shipping_method: ships ? data.selectedShippingMethod : undefined,
		customer_email: data.customerEmail,
		...extra,
	};
}

/** The server's own message from a failed request, or the given fallback. */
export function failureMessage( failure: unknown, fallback: string = __( 'The payment could not be completed.', 'vulocart' ) ): string {
	const error = failure as { response?: { data?: { message?: string } }; message?: string } | null;

	return error?.response?.data?.message || ( error && ! ( error as { response?: unknown } ).response && error.message ) || fallback;
}
