# Storefront Blocks

What a shopper sees. There are two sets of blocks.

| Set | Folder | Rendered | Blocks |
|---|---|---|---|
| Server-rendered | `src/blocks/` (a `block.json` only), scripts and styles in `public/` | PHP, by `Storefront\Storefront` and `Storefront\Discovery` | 29 product, cart and cart-link blocks |
| React | `src/blocks/` | JavaScript, discovered by `Block.php` | `vulocart/checkout`, `vulocart/account`, `vulocart/order-tracking` |

## Server-rendered blocks

`Storefront\Storefront` registers every folder listed in `Storefront::BLOCKS` (and `Discovery` those in `Discovery::BLOCKS`) with `register_block_type()` and a render callback. Each is a `src/blocks/{name}/` folder holding only a `block.json`, which the build copies to `assets/js/block/{name}/`; `Block.php` leaves these out. Their block.json files name the handles `FrontendScripts::register_storefront_scripts()` registers: `public/js/{launch,view,cart,editor}.js` and `public/styles/storefront.scss`, minified into `assets/js/public/` and `assets/styles/public/`, so a change to them needs a build.

- They work in any block theme and are styled from the active theme's design tokens (`public/styles/storefront.scss`). Through the Shop pattern and the page content they also work in classic themes. See [Theme integration](#theme-integration).
- The shopper's choices live in the URL: `vc_q` (search), `vc_cat` (category), `vc_sort`, `vc_page`. Every state is linkable and needs no JavaScript. `public/js/view.js` only auto-submits the filters and powers the add-to-cart button.
- A product's page is the same shop page with `?product=<id>` (or a pretty URL, see below). While it shows a product, the page's own heading is hidden (`hide_title_on_product`) because the product prints its title.
- `Storefront\ProductView::make()` turns a `Product` into the flat array every block prints, so price, sale state, stock and the call-to-action label are decided in one place. `make_detail()` adds the gallery, description, specifications, FAQs and all the prices the shopper can choose. Money is formatted by `ProductView::money()`, following Settings → General's currency position and separators (`price_format()`); the browser's `formatMoney()` (`src/blocks/shared/money.ts`) reads the same format. Prices pass through `ProductView::shown_price()`, which adds or takes out tax as Settings → Tax → Display → **Prices in the shop** asks, and `suffix` carries the price suffix.
- Sort choices (`Storefront::sort_options()`): Newest, Price low to high, Price high to low, Name A to Z.

### Collection blocks

| Block | Purpose |
|---|---|
| `vulocart/product-collection` | Queries the catalog and lays products out as a grid or list. Attributes: `perPage`, `columns`, `layout`, `orderBy`, `category` |
| `vulocart/product-filters` | Result count, search, category and sort. Attributes: `showSearch`, `showCategories`, `showSort` |
| `vulocart/product-template` | Repeats the blocks inside it once per product |
| `vulocart/product-image` | The photo, linking to the product, with sale and sold-out badges |
| `vulocart/product-title` | The name, optionally as a link |
| `vulocart/product-price` | The price, with the original struck through on sale |
| `vulocart/product-summary` | The short description |
| `vulocart/product-add-to-cart` | Adds to the cart in one tap, or opens the product when a choice is needed (types in `ProductView::QUICK_ADD_TYPES`) |
| `vulocart/product-pagination` | Page links |
| `vulocart/product-no-results` | Shown when nothing matches |

### Product page blocks

| Block | Purpose |
|---|---|
| `vulocart/product-details` | The single-product page; arrange the blocks inside it |
| `vulocart/product-breadcrumbs` | Home › Shop › Product |
| `vulocart/product-gallery` | Large image with thumbnails |
| `vulocart/product-purchase` | Price options, quantity, buy button and stock |
| `vulocart/product-stock` | Savings and availability |
| `vulocart/product-trust` | Shipping, returns and secure-checkout notes |
| `vulocart/product-facts` | SKU, brand, collection and type |
| `vulocart/product-content` | The long description |
| `vulocart/product-specs` | Details, specifications or shipping and returns as a card |
| `vulocart/product-faqs` | Questions and answers |
| `vulocart/product-rating` | Average stars and review count (card or product page); empty until a review is approved |
| `vulocart/product-reviews` | Rating breakdown, latest approved reviews and the review form. Needs the Product Reviews module; the form, shown only to a signed-in shopper (a log-in link otherwise), posts to `POST /reviews` as multipart with the REST nonce (photos and videos as `media[]`, `Catalog\ReviewMedia`; honeypot field `website`, five reviews an hour per address) and a new review stays `pending` until approved |
| `vulocart/product-related` | Other products: the ones picked on the product screen, then the same category, then (option) the newest. Attributes `heading`, `count`, `columns`, `fallback` |
| `vulocart/product-recently-viewed` | The products this browser looked at last (kept in `localStorage`), filled in by `public/js/view.js` through `GET /storefront/cards`. Hidden until there is something to show |
| `vulocart/product-share` | X, Facebook, WhatsApp and email links, copy-link and the device share sheet; no third-party script |
| `vulocart/product-compare` | Table of the products ticked with "Compare" (up to four, in `localStorage`), from `GET /storefront/compare`. The tick and the floating Compare link appear only once a page holds this block |
| `vulocart/product-extras` | Sections added by extensions, such as the Digital Product Passport. Filled through the `vulocart_storefront_product_sections` filter |

**The reading sections become tabs.** Every `<section class="vulocart-section">` on a product page - Description, Specifications, Questions & answers, Customer reviews, and anything the `vulocart_storefront_product_sections` filter adds - is collected by `public/js/view.js` into one tab strip (`.vulocart-tabs`), in the order the page renders them. Related products and recently viewed are left where they are: a product grid is not something to read.

This is enhancement, not markup: the server renders the sections stacked down the page, and that is what a visitor without JavaScript, a feed reader, or a search engine gets. The script moves whole `<section>` elements, so an overridden `section.php` carries across unchanged, and the section keeps its id - a link to `#vulocart-reviews` (the rating block writes one) opens the tab holding it and scrolls to it. A page with fewer than two such sections is left alone. The tabs are a real `tablist`: arrow keys, Home and End move between them.

### Cart blocks

| Block | Purpose |
|---|---|
| `vulocart/cart` | The cart: items, quantities, summary and checkout button |
| `vulocart/cart-link` | A bag icon with the item count, for a header or navigation |

### Patterns and templates

`Storefront` registers a pattern category "VuloCart" and three patterns: **Shop page**, **Cart page**, **Checkout page**. When WordPress supports `register_block_template()` it also registers the templates `vulocart//page-shop`, `vulocart//page-cart`, `vulocart//page-checkout` and `vulocart//page-my-account` (theme header and footer around the block layouts). `Storefront::shop_markup()`, `cart_markup()` and `checkout_markup()` produce the block markup shared by the patterns and the templates.

## Theme integration

The storefront's design is the active theme's; switching themes restyles it with no setting. Done for the shop, category (the shop with `vc_cat`), product, cart, checkout and account pages.

**Design tokens.** `public/styles/storefront.scss` opens with `--vc-*` custom properties on `.vulocart-collection` and `.vulocart-product-details`. Each resolves from the theme (`--wp--preset--*`, `--wp--style--global--*`, `--wp--custom--*`) with a neutral fallback: text sizes, weights, line heights, accent / ink / surface colours, content and wide width, and the status colours. The rest of the stylesheet uses only these tokens, so it carries layout: grid, gaps, container queries.

- Body text and controls use the theme's size at that spot (`--vc-text-base: 1em`); smaller and larger steps are its font-size presets. `--vc-text-lg` is the exception: it labels parts of the interface (an order-summary total, a panel heading), and a theme's `large` preset is sometimes a heading size - Astra's is more than twice Twenty Twenty-Five's - so it is `clamp()`ed into a range an interface can use. The two steps above it are only ever used for real headings and take the preset whole.
- The product title (`h1`) and section headings take the theme's heading styles. The card title keeps a card-sized scale, because a theme's `h3` is too large for a grid.
- Status colours (`--vc-sale`, `--vc-success`, `--vc-error`, `--vc-warning`) use a palette colour the theme names `sale`, `success`, `error` or `warning`, and otherwise a neutral that keeps AA contrast against light text. Core's default `vivid-*` colours are deliberately skipped: every theme inherits them, and `vivid-green-cyan` is too light for white text.
- `--vc-price-sale` is separate from `--vc-sale` and used by the product page's sale price and savings pill. A price is type, not a status light: it sits in the summary column among the theme's own headings, so it takes `--vc-accent` (the theme's brand colour through a compat file or its probe, otherwise its `contrast`/`foreground` preset) and changes with the theme. `--vc-sale`'s red stays for the badge over the photo, where no theme colour is guaranteed to read as "sale". A theme that names a `sale` slug means it for both.

**Buttons and inputs.** Their look sits in `:where(…)` rules of zero specificity, so any rule a theme writes wins, and their layout (width, height, flex) sits in ordinary rules. A theme that declares its own `styles.elements.button` (most block themes; Twenty Twenty-Five does, Astra does not, even though it ships a theme.json) gets its whole button design from WordPress's global styles (`.wp-element-button`), so the defaults step aside entirely there - `Storefront::theme_styles_buttons()` adds `vulocart-theme-buttons` to the body, checking the theme's own JSON (`get_theme_data( [], [ 'with_supports' => false ] )`), unmerged with core's, so a theme that merely ships a theme.json without a button style still gets the defaults. Inputs have no theme.json element, so the neutral field (theme font, theme colours) applies wherever the theme does not style inputs itself.

The cart, checkout-empty state and checkout-engine's step buttons are built in JS, not PHP, so they cannot go through the Astra compat file's class swap (below). These cover them instead:

- `applyThemeTokens()` (`src/blocks/checkout-engine/themeTokens.ts`, ported into `public/js/cart.js` for the cart and into `public/js/view.js` for the shop and product pages) reads the real computed style of a bare, classless `<button>` - not one carrying `.wp-element-button` - and writes its background/text colour onto `--vc-accent` / `--vc-on-accent`. A classless probe reflects what the theme actually renders for an unstyled button (Astra's own blue, for instance); probing a `.wp-element-button`-classed element instead would read core's own `:root :where(.wp-element-button)` default on a theme like Astra, because that core rule and a plugin fallback rule matching the same class are both zero-specificity, and the tie is broken by source order - not by which theme the class "belongs to" - so core can win it regardless.
- Every page runs the probe, so one store has one primary button. It used to run on the cart, checkout and account pages only, which on Neve gave those three the theme's blue while the shop and the product page beside them kept the stylesheet's neutral.
- A probed fill is only taken when it reads as a button: at least 3:1 against its own label, and 1.5:1 against the background the block sits on. Storefront, Botiga, Sinatra and OceanWP paint a bare button the same near-white as the page, which as a call to action is no button at all - those keep the stylesheet's accent, the same one their shop page uses. The probe is skipped altogether under `vulocart-theme-buttons`: the theme paints its button through `.wp-element-button`, so a bare button carries no theme rule and reads as the browser's own grey - which is what turned Twenty Twenty-Five's checkout step badge into a pale circle on a black-and-white page. The corner radius is still read there, from a `.wp-element-button`-classed probe (core declares no radius, so nothing of core's can win it), because a bare button's square corner squared every control on Twenty Twenty-Four, whose buttons are rounded.
- `--vc-accent` / `--vc-on-accent` fall back through `contrast`/`base` (Twenty Twenty-Four's slugs), then `foreground`/`background` (Twenty Twenty-One's), then core's own `.wp-element-button` colours (`#32373c` on `#fff`), so a button the storefront paints and one core paints match on a theme that names neither. The accent never falls back to `currentColor`: these two always appear together as `background` and `color`, and in `background` `currentColor` resolves to the `color` set beside it - a white button on white (Hello Elementor hit exactly that).
- For the same reason, the CSS fallback that paints these buttons never targets `.wp-element-button` itself: it targets a dedicated plugin class instead (`.vulocart-cart__button`, `.vulocart-checkout-empty__button`, `.is-primary` scoped under `.vulocart-checkout-step-actions`, `.vulocart-account-primary`), gated by `body:not(.vulocart-theme-buttons)` and given real (non-`:where()`) specificity, so it reliably beats core's zero-specificity default without risking an override of a theme's own real button rule (which only applies when the theme-detection gate says the theme has none).

**Controls the plugin draws itself.** A tab, a quantity stepper, a "Remove" link, a coupon toggle, an outlined account action: these are `<button>` elements the storefront paints as plain text or a thin outline, so a theme's rules for the bare element reach them. At rest the plugin's rules win on source order - but **a state the theme has a rule for and the plugin does not is still the theme's**, however the resting state came out. Astra fills every `button:hover` with its accent and turns the label white; Kadence, Neve and Storefront do much the same. That is how a product tab became a blue block with an unreadable label under the pointer, how "Remove" in the cart did, and how the quantity stepper's `+` went white on a white tint. Every such control therefore writes out `:hover`, `:focus` and `:active` explicitly, `color` and `background` together (the tints are mixed from `color`, so losing one loses both), and resets `box-shadow`, which Astra puts on every button. This does not apply to the controls meant to carry the theme's button design - those keep their `:where()` rules so the theme wins outright, in every state.

**What the theme still decides.** Two things the storefront deliberately does not correct, because correcting them would mean overriding the theme's own palette: a theme whose body text is itself a mid grey (Storefront's is `#6d6d6d`, 4.0:1 on white) cannot have secondary text above that, since `--vc-muted` is mixed *from* the theme's text colour; and a theme whose own button colour is light (Blocksy's blue carries its white label at 4.31:1) paints its buttons that way everywhere, not only here.

**Spacing.** A theme's content styles (`.entry-content p`, `.entry-content ul`) outrank a single class, so the margins and padding of the storefront's lists and stacks are pinned at two-class strength near the top of the stylesheet.

**Classic themes.** The blocks render inside the theme's own page template through the page content; there is no `template_include` takeover.

- Without a block layout to inherit, the shop and product page get `.vulocart-classic` (`Storefront::classic_class()`), which caps them at the theme's wide width.
- On a product page the theme's page title is blanked (`hide_classic_title_on_product`, main loop only), and `body.vulocart-product-view` hides the empty heading that leaves.

**Template overrides.** The markup lives in `templates/`, rendered by `Storefront\Template::render( $name, $vars )`, which looks in the child theme, then the parent theme, then the plugin. To change one, copy it to `{theme}/vulocart/{name}`. Each file's header lists its variables, and which `data-*` attributes and field names the scripts need.

| Page | Templates |
|---|---|
| Shop and category | `shop/filters.php`, `shop/product-card.php`, `shop/pagination.php`, `shop/no-results.php` |
| Product | `product/breadcrumbs.php`, `product/gallery.php`, `product/purchase.php`, `product/stock.php`, `product/trust.php`, `product/facts.php`, `product/section.php`, `product/spec-table.php`, `product/faqs.php`, `product/reviews.php`, `product/image.php`, `product/title.php`, `product/price.php`, `product/summary.php`, `product/add-to-cart.php`, `product/rating.php`, `product/related.php`, `product/not-found.php` |

`product/image.php`, `product/title.php`, `product/price.php`, `product/summary.php`, `product/add-to-cart.php` and `product/rating.php` are each a single card field, so overriding one changes every card that field appears on - the product page, the shop grid, related products, recently viewed and compare, since all of them render the same `vulocart/product-*` blocks (`Discovery::cards_html()` builds a card from the same five blocks).

`Storefront::stars( $rating )` is public so an overridden template can draw the rating stars.

**Theme compatibility files.** `Storefront\ThemeCompat` loads `templates/compat/{theme}.php` (hooks) and `templates/compat/{theme}.css` only while that theme, or a child of it, is active. A child theme's own file wins over its parent's. The CSS goes inline after each storefront stylesheet that is registered (`ThemeCompat::STYLE_HANDLES`: `vulocart-storefront`, `vulocart-checkout-engine`, `vulocart-account`), not just the first - the checkout and the account page load their own stylesheet and never the storefront's, so a fix attached only to that handle left those two pages on the neutral fallback while the shop beside them used the theme's colours. Each compat file's selector list therefore names the checkout and account roots too (`.vulocart-checkout-block`, `.vulocart-checkout-engine`, `.vulocart-account`) wherever it sets tokens rather than patching one page's markup.

- `astra.css` points the accent, ink and surface tokens at Astra's `--ast-global-color-*`, on the shop, product, cart, checkout and account roots alike.
- `astra.php` turns off Astra's page title on product pages. It also swaps `wp-element-button` for Astra's `ast-button` on server-rendered VuloCart blocks, because core's `:root :where(.wp-element-button)` default would otherwise beat Astra's `button` rule and the buttons would not take Astra's Customizer colours.
- `sinatra.css` repaints the button labels. Sinatra colours links inside the content at `(0, 3, 1)` with a `:not()` list naming only its own button classes, so an Add to cart came out blue-on-dark; the fix is the same declaration at four classes.
- `neve.css` repaints Add to cart and Buy now from `--vc-accent` at a specificity core's default cannot tie with. Neve ships no theme.json, so the storefront paints its own buttons - at zero specificity, where core's `:root :where(.wp-element-button)` default ties and wins on source order. Add to cart came out core's grey while the price, savings pill, thumbnail ring, cart and checkout had all taken Neve's blue from the button probe.
- `hello-elementor.css` gives the `<button>` form of Add to cart the fill, radius and padding the link form already has. Hello styles the bare `button` element (a thin pink outline) and nothing else, so the two came out looking like different controls.

A compat file is for one theme's own quirk. A problem that any theme could hit belongs in `storefront.scss` instead - the `<ins>`/`<del>` reset and the button-anchor underline reset are there for that reason. The underline reset is one rule in four stylesheets rather than one shared rule, because `storefront.scss` is only on a page that places a storefront block: the checkout and account blocks carry their own copy (`checkout.scss`, `checkout-engine.scss`, `account.scss`), where the account's also covers its navigation rows.

## Product permalinks

`Storefront\Permalinks` decides where a product's page lives, chosen under Settings → Permalinks (the option `vulocart_permalinks`):

| Structure | Example |
|---|---|
| `shop` (default) | `/shop/blue-bottle/` on the shop page |
| `base` | `/product/blue-bottle/` with a base of your choice |
| `plain` | `?product=12` |

The plain form keeps working whichever is chosen and redirects to the pretty address (`redirect_plain_links`). Changing the structure schedules a rewrite rules flush.

## React blocks

`Block.php` globs `assets/js/block/*/block.json`, so a new `src/blocks/{name}/` folder is picked up after a build with no PHP change.

- **`vulocart/checkout`** (`customize`, `layout`, `steps`, `fields`): the checkout. The block can override the site's layout, steps and optional fields for its page. See [CHECKOUT-ENGINE](CHECKOUT-ENGINE.md).
- **`vulocart/account`**: the customer account, or one order for a guest following the link in an email. A guest also gets **Create an account** while `canSignUp` is on (`POST /customer/register`, `classes/Customer/Registration.php`): the shopper is emailed a link to set a password and is never signed in by the form. An unpaid order shows a payment form (see [PAYMENT-FRAMEWORK](PAYMENT-FRAMEWORK.md#paying-an-existing-order)). Modules add tabs with `vulocart_account_tabs`. What is open is in the address (`?tab=…`, `?vc_order=…`), so Back and bookmarks work. `parts.tsx` holds what the page looks like, without axios or `vulocartFrontendData`, so the editor previews use the same pieces. In a block theme, a page with the slug `my-account` gets the `page-my-account` template: the page's own content at the theme's wide width. Below 50rem of width the menu becomes a row that scrolls sideways.
- **`vulocart/order-tracking`**: a guest enters the order number and access token (`GET /orders/track`) and sees the order. It is built from the account block's pieces (`GuestCards` in `account/parts.tsx`, `OrderDetail` in `account/Orders.tsx`) and its stylesheet `vulocart-account`, so change how an order looks there; it can be paid here too.

**Mounting.** Each of these blocks mounts through `onReady()` (`src/services/onReady.ts`), not a bare `DOMContentLoaded` listener. Their `viewScript` is deferred and bundled, so its body can run *after* that event has already fired - the listener is then registered too late, never runs, and the block renders nothing at all: a blank checkout or account page, on any theme, depending only on how fast the chunk arrived. It was reproducible here, and it is silent (no console error). `onReady()` mounts immediately when `document.readyState` is past `loading`, which is the guard `public/js/cart.js` already used.

`Block::enqueue_frontend_config()` adds `vulocartFrontendData` to every frontend page, as an inline script on the `vulocart-frontend-data` handle in the head: the REST root and namespace (`apiUrl`, `restUrl`), the checkout settings (`checkoutMode`, `checkoutDelivery`, `checkoutSteps`, `checkoutFields`, `checkoutExtras`, guest checkout, phone and terms requirements), the signed-in user, the listing template and columns, and the page URLs `checkoutPageUrl`, `cartPageUrl`, `productsPageUrl` and `shopPageUrl` (found by looking for the first published page that contains the block; cached in a transient that is cleared on every `save_post`). The action `vulocart_frontend_config_printed` fires on `wp_head` so Pro can enqueue its own storefront script.

### Previews in the block editor

The React blocks and `vulocart/cart` draw a preview with sample products inside `<Disabled>`, in the page's own markup and styles. `Preview.tsx` in the block's folder draws it; order tracking uses the page's own form (`TrackingPreview` in `TrackingForm.tsx`), and the cart is in `public/js/editor.js`.

- `Block::enqueue_editor_config()` adds `window.vulocartEditorData` (type `EditorData` in `src/blocks/shared/editorData.ts`): the currency, the checkout settings, and the checkout steps, payment methods and account tabs, asked from our own REST routes with `rest_do_request()`. `vulocartFrontendData` does not exist in the editor.
- `block.json` names the page's stylesheet as `editorStyle` (`vulocart-checkout-engine`, `vulocart-account`). `Block::register_block_styles()` registers those handles on `init`.
- **A preview must not import `axios`** or anything that reads `vulocartFrontendData` while loading: the editor script does not get `vendors.js`, so the block would not register and WordPress would call it unsupported.

All view scripts depend on the shared `vendors.js` chunk (`enqueue_shared_vendors_chunk()`), otherwise a block that imports `axios` silently fails to mount.

## Related

- [CATALOG](CATALOG.md) - the data these blocks show
- [CHECKOUT-ENGINE](CHECKOUT-ENGINE.md)
- [User guide: storefront](../user/CHECKOUT.md)

Product pages saved before the reviews and related blocks existed still get both at the end of the details. Place the block yourself to move it, or return `false` from `vulocart_auto_product_reviews` / `vulocart_auto_related_products` to drop the automatic one.

The share links go under the buy button, and recently viewed after the related products, on product pages that do not place those blocks; the filters `vulocart_auto_product_share` and `vulocart_auto_recently_viewed` turn each off. `vulocart_product_page_sections` lets another plugin add sections under the details (vulocart-pro's Marketing and Stock Alerts modules use it). The class is `Storefront\Discovery`; its public `views_for()` and `cards_html()` give an extension the shop's own cards.
