import { addFilter } from '@wordpress/hooks';
import { ZonesPage } from './ZonesPage';
import { RatesPage } from './RatesPage';

// Settings → Shipping & Tax: Zones, and the zone rates under the flat rate. src/index.tsx loads this file only while
// the Shipping module is on.
addFilter( 'vulocart_settings_panel_shipping-zones', 'vulocart/shipping-zones', () => <ZonesPage /> );
addFilter( 'vulocart_shipping_rates', 'vulocart/shipping-zone-rates', () => <RatesPage /> );
