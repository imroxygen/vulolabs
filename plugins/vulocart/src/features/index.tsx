/* global vulocartLocalizer */
import { addFilter } from '@wordpress/hooks';
import type { ReactNode } from 'react';
import { CouponsPage } from './coupons/CouponsPage';
import { ZonesPage } from './shipping/ZonesPage';
import { RatesPage } from './shipping/RatesPage';
import { registerProductVariants } from './product-variants';

/**
 * Free's own pages for the slots that vulocart-pro also fills (`vulocart_marketing_view`, ...). Each is registered
 * only while its module is on; with the module off the slot shows its "turn the module on" card, like a Pro page.
 * Imported by src/index.tsx before anything renders.
 */
const isActive = ( module: string ) => vulocartLocalizer.active_modules.includes( module );

// Marketing → Coupons (the Coupons module, the "Marketing" card).
addFilter( 'vulocart_marketing_view', 'vulocart/coupons-page', ( previous: ReactNode, context: { view: string } ) =>
	'coupons' === context.view && isActive( 'coupons' ) ? <CouponsPage /> : previous
);

// Settings → Shipping & Tax: Zones, and the zone rates under the flat rate (the Shipping module).
addFilter( 'vulocart_settings_panel_shipping-zones', 'vulocart/shipping-zones', ( previous: ReactNode ) =>
	isActive( 'shipping' ) ? <ZonesPage /> : previous
);
addFilter( 'vulocart_shipping_rates', 'vulocart/shipping-zone-rates', ( previous: ReactNode ) =>
	isActive( 'shipping' ) ? <RatesPage /> : previous
);

// Products → Variable products: the Variants card, preview and checklist (the Product Variants module).
if ( isActive( 'product-variants' ) ) {
	registerProductVariants();
}
