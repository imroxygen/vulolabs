export {};

/**
 * VuloCart's own admin-page localizer - deliberately not a generic shared name
 * (a different plugin's shape, react-frontend.md documents it for
 * shared-platform plugins). See classes/FrontendScripts.php's localize_scripts()
 * call for where this comes from.
 *
 * `apiUrl` is the bare REST root and `restUrl` is the `vulocart/v1`
 * namespace - not one combined base URL - because this object is also
 * passed straight into zyra's `configureZyra()`, whose own `getApiLink()`
 * composes `${apiUrl}/${restUrl}/${endpoint}` under those exact property
 * names (see src/index.tsx). `is_data_populated`/`active_plugins`/`shop_url`/
 * `site_url` are the other zyra-config fields it reads (e.g.
 * `ModuleGridComponent`'s pro-module gating, required-plugin checks).
 */
interface VuloCartLocalizer {
	apiUrl: string;
	restUrl: string;
	nonce: string;
	adminUrl: string;
	active_modules: string[];
	is_data_populated: boolean;
	/** Product types the merchant switched off (Product Types screen). */
	disabled_product_types?: string[];
	ask_product_type?: boolean;
	version: string;
	pro_version: string | null;
	/** The store's own country code (Settings → General), the default for admin address forms. */
	store_country?: string;
	store_currency?: string;
	/** Settings → General currency position and separators (src/blocks/shared/money.ts). */
	price_format?: import( './blocks/shared/money' ).PriceFormat;
	active_plugins: string[];
	/** The VuloMail plugin: whether it is active, and where to get it or edit the emails (Integrations\VuloMail\Integration). */
	vulomail: { installed: boolean; can_activate: boolean; plugin_url: string; templates_url: string };
	shop_url: string;
	site_url: string;
	/** Display name of the signed-in user (Dashboard greeting). */
	user_display_name?: string;
	/** Settings → Inventory low-stock level (units). */
	low_stock_threshold?: number;
	/** Settings → General date format, PHP `date()` syntax (services/formatWpDate.ts). */
	date_format: string;
	/** Settings → General time format, PHP `date()` syntax. */
	time_format: string;
	/** Settings → General timezone, as minutes offset from UTC. */
	gmt_offset_minutes: number;
}

/**
 * Printed unconditionally on every frontend page load (classes/Block.php's
 * `enqueue_frontend_config()`) - a separate, much smaller global than
 * `VuloCartLocalizer` above, since frontend blocks (src/blocks/*) have no
 * wp-admin context, no nonce (Cart/Order's REST routes are deliberately
 * public - see classes/RestAPI/Controllers/Cart.php's own docblock), and
 * don't need zyra's config shape at all.
 *
 * `guestCheckoutEnabled`/`requireTermsAcceptance`/`requirePhoneNumber`/
 * `checkoutTermsUrl`/`isLoggedIn` are the Settings screen's Commerce/
 * Checkout tab (src/components/Settings/Checkout.ts) made real: src/blocks/
 * checkout/Checkout.tsx enforces both client-side (also enforced again
 * server-side by classes/Order/Rest.php's `create_item()` for
 * `guestCheckoutEnabled`/`requirePhoneNumber` - a client-only check isn't
 * real enforcement against a direct API call).
 * `checkoutPageUrl`/`shopPageUrl` are auto-discovered (`Block.php`'s
 * `find_page_url_with_block()`), not merchant-configured - null until a
 * published page/post actually contains that block.
 */
interface VuloCartFrontendData {
	apiUrl: string;
	restUrl: string;
	guestCheckoutEnabled: boolean;
	/** Whether the account page offers a guest "Create an account" (Settings → Checkout). */
	canSignUp?: boolean;
	/** Countries that need a state, countries without postcodes, and postcode formats by country (AddressService::country_rules()). */
	addressRules?: { state: string[]; no_postcode: string[]; postcode?: Record< string, string > };
	requireTermsAcceptance: boolean;
	requirePhoneNumber: boolean;
	checkoutTermsUrl: string;
	isLoggedIn: boolean;
	listingTemplate: 'grid' | 'compact' | 'list' | 'showcase';
	listingColumns: number;
	checkoutPageUrl: string | null;
	/** The page holding the `vulocart/cart` block, when one exists. */
	cartPageUrl: string | null;
	/** The shop page (the page holding the Product Collection block). */
	shopPageUrl: string | null;
	/** The customer account page (the page holding the Account block), when one exists. */
	accountPageUrl?: string | null;
	/** REST nonce for the signed-in shopper's own requests; empty for a guest. */
	restNonce?: string;
	/** `single_page`|`multi_step` - Checkout\CheckoutMode::free()'s own two values, read by Checkout.tsx to pick which mode it mounts CheckoutEngine in. */
	checkoutMode: string;
	/** `page` or a vulocart-pro style: popup, drawer, hosted, one_click. */
	checkoutDelivery: string;
	/** The checkout steps Settings → Checkout turned on, in order (Customer and Payment always). */
	checkoutSteps: string[];
	/** The optional checkout fields turned on: name, phone, address_2. */
	checkoutFields: string[];
	/** Whether the order summary offers a coupon field (the Marketing module is on). */
	couponsEnabled?: boolean;
	/** Settings → General currency position and separators (src/blocks/shared/money.ts). */
	priceFormat?: import( './blocks/shared/money' ).PriceFormat;
	/** The countries a billing and a shipping address may be in (AddressService::allowed_countries()). */
	allowedCountries?: Record< 'billing' | 'shipping', { only: string[] | null; except: string[] } >;
	homeUrl: string;
	userEmail: string;
	/** The WordPress session: a signed-in user's details with a sign-out link, or just a login link for a guest. */
	currentUser: { name?: string; email?: string; avatar?: string; logoutUrl?: string; loginUrl?: string } | null;
}

declare global {
	var vulocartLocalizer: VuloCartLocalizer;
	var vulocartFrontendData: VuloCartFrontendData;
	/** Only in the block editor, for the blocks' previews (Block::enqueue_editor_config()). */
	var vulocartEditorData: Partial< import( './blocks/shared/editorData' ).EditorData > | undefined;
}
