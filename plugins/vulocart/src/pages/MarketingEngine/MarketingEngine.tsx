import { renderEngineView } from '../../components/EngineScreen/EngineScreen';
import { storeExtraViews } from '../Products/extraViews';

interface MarketingEngineProps {
	/** One of the `storeExtraViews` ids (coupons, gift-cards, abandoned-checkouts, ...) - anything else shows Coupons. */
	view: string | null;
}

/**
 * The Marketing menu. Free registers one submenu item per page (Coupons, Pricing Rules, Gift Cards, Cart Abandoned,
 * Payment Links - Admin::add_marketing_menu()) and owns the frame; each page is filled through
 * `vulocart_marketing_view`: Coupons by this plugin's Marketing module (modules/Marketing/src), the others by vulocart-pro modules.
 * Without the module - off, or for a Pro page Pro missing or unlicensed - the page shows its sample-data preview and
 * what it takes to turn it on.
 */
export function MarketingEngine( { view }: MarketingEngineProps ) {
	return renderEngineView( 'vulocart_marketing_view', storeExtraViews, view && storeExtraViews[ view ] ? view : 'coupons' );
}

export default MarketingEngine;
