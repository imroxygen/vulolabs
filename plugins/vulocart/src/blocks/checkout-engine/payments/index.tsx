/**
 * Free's online payment forms, registered for their gateway ids the same way any gateway's form is
 * (`registerPaymentMethodRenderer()`). Imported by `steps/index.ts`, so every bundle that runs the checkout has them.
 * A gateway registered later under the same id (through `window.vulocartCheckoutEngine`) replaces its form.
 */
import { registerPaymentMethodRenderer } from '../registry';
import { PaypalWidget } from './PaypalWidget';
import { StripeWidget } from './StripeWidget';

registerPaymentMethodRenderer( 'stripe', ( context ) => <StripeWidget { ...context } /> );
registerPaymentMethodRenderer( 'paypal', ( context ) => <PaypalWidget { ...context } /> );
