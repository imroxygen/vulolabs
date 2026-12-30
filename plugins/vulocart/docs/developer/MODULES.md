# Store Core and Modules in the Free Plugin

`modules/` holds only the 7 modules a merchant can switch on and off from the Modules screen. The cart, orders and the checkout steps are the store itself: they live in `classes/`, beside the catalog, and `VuloCart::init_classes()` boots them before the modules. How modules are discovered and loaded is in [ARCHITECTURE](ARCHITECTURE.md#modules). For each part this page lists what it does, what it registers and which tables it owns.

**Store core** (`classes/`, always on; each part is wired up by one class: `Cart\CartManager`, `Order\OrderManager`, `Customer\CustomerManager`, `Payment\PaymentManager`, `Downloads\DownloadsManager`, and `Checkout\AddressStep`, `Checkout\ReviewStep`, `Checkout\ConfirmationStep`):

| Folder | Registers on the container | Tables |
|---|---|---|
| `Cart` | `cart_service` | `vulocart_carts`, `vulocart_cart_items` |
| `Order` | `order_service` | `vulocart_orders`, `vulocart_order_items` |
| `Customer` | `customer_service` | `vulocart_customers`, `vulocart_customer_addresses`, `vulocart_customer_notes` |
| `Checkout` (Address step) | `address_service` | none |
| `Payment` | `payment_service`, `order_payments` | `vulocart_payment_transactions` |
| `Checkout` (Review step) | `order_review_service` | none |
| `Checkout` (Confirmation step) | none | none |
| `Downloads` | `download_service` | `vulocart_download_grants` |

They used to be modules. Their old ids stay in `Modules::CORE_MODULE_IDS`, so `VuloCart()->modules->is_active( 'order' )` still answers true.

**Modules** (`modules/{Folder}/Module.php`, each with a card):

| Module id | Registers on the container | Tables |
|---|---|---|
| `shipping` | `shipping_service` | `vulocart_shipping_zones`, `vulocart_shipping_rates` |
| `taxes` | `tax_service` | `vulocart_tax_rates` |
| `product-reviews` | `review_service` | uses the core `vulocart_reviews` |
| `mcp` | none | none |
| `ai` | `ai_client` | `vulocart_ai_usage_log` |
| `marketing` | none | `vulocart_coupons` |
| `product-variants` | none | `vulocart_product_variants`, `vulocart_product_variant_options`, `vulocart_product_variant_stock_log` |

## Cart

**Purpose.** Shopping carts for guests and signed-in customers.

- A cart is identified by an opaque **token** the client stores (`localStorage` in the storefront, the `X-Cart-Token` header on REST calls). There is no WordPress session, so a headless storefront or an app can use the same routes.
- `CartService::add_item()` snapshots the product's price and currency into the line, so a later price change does not alter an item already in the cart. A line is the pair (product, price id).
- A cart is in one currency. When the shopper changes to another, `follow_shopper()` prices every line again; it does not run while paying (see [EXTENSION-POINTS](EXTENSION-POINTS.md#other-currencies)).
- `CartService::get_totals()` returns `subtotal` and `total` (equal here); shipping and tax are added when the order is created.
- `CartCleanupScheduler` registers a daily cron event `vulocart_cleanup_expired_carts` that deletes carts untouched for `cart_expiry_days` (Settings → Checkout, default 14).
- Dispatches `cart_updated`.
- Routes: `/cart`, `/cart/items`, `/cart/items/{id}`, `/cart/totals`. All public.

## Order

**Purpose.** Orders and their line items. The service is created on `vulocart_loaded`, once the cart service and the modules exist.

- `OrderService::create_from_cart()` turns a cart into an order in one call. It snapshots each line (title, price, currency), computes the shipping cost and tax on the server (never taken from the client), applies the `vulocart_order_total` filter, clears the cart, then asks the Payment module to charge. If no payment module or method is involved the payment status stays at the default from Settings → Payments.
- An order has two independent statuses. **Payment status**: `pending`, `paid`, `failed`, `refunded`. **Fulfillment status**: `draft`, `pending`, `processing`, `shipped`, `completed`, `cancelled`. `draft` is an order an admin created by hand (`create_manual_order()`).
- Each order has a human `order_number` and an `access_token`. A guest can look the order up with both (`GET /orders/track`); the number alone is not enough because it is sequential.
- Money fields: `subtotal`, `shipping_cost`, `tax_amount`, `total`, plus `authorized_amount`, `captured_amount` and `refunded_amount` for the payment lifecycle. All are in the order's `currency`; `exchange_rate` leads back to the store currency, in which reports add them up.
- Events: `order_created`, `order_payment_status_changed`, `order_fulfillment_status_changed`, `order_refunded`, `order_deleted`. The `vulocart_order_timeline` filter lets modules add entries to the order timeline.
- Refunds go through `refund_order_via_gateway()`, which asks the order's gateway first and then records the amount.
- Routes: `/orders` (public create, admin list), `/orders/track`, `/orders/manual`, `/orders/{id}` and its sub-routes, bulk routes. See [REST-API](REST-API.md#order).

## Customer

**Purpose.** A stored customer for every buyer, with an address book and private notes.

- Listens to `vulocart_order_created` and finds or creates the customer by email (`find_or_create_by_email()`), then updates `total_orders`, `total_spent` and `last_order_at`.
- Totals are refreshed when an order's payment or fulfillment status changes or the order is deleted, so a refund or a cancellation is reflected. `maybe_backfill_totals()` recomputes all totals once for stores that counted the old way.
- A signed-in buyer's name, email and remembered phone prefill the checkout (`resolve_current()`).
- A checkout order (one with a cart token) by a signed-in buyer saves its complete billing and shipping addresses to the address book of the account's email (`remember_addresses()`): a place already saved is not added again, and an address becomes the default only while there is none. Orders made in the admin, renewals and migrations save nothing. The Address step prefills the defaults from `/customer/me/addresses`, which first fills an empty address book from the account's latest orders, once per account (`import_order_addresses()`, user meta `vulocart_addresses_imported`), for orders placed before addresses were saved.
- Adds the Customer step to the checkout through `vulocart_checkout_steps`.
- Deleting a customer removes their addresses and notes; their orders are kept because they are sales records.
- Events: `customer_created`, `customer_deleted`.
- Routes: `/customers…` (admin), `/customer/me` (public, checkout prefill) and `/customer/me/addresses…` (logged-in users).

## Address

**Purpose.** Cleans and validates addresses.

- `AddressService::FIELDS` is the fixed shape of an address: `full_name`, `phone`, `address_1`, `address_2`, `city`, `state`, `postcode`, `country`. `sanitize()` always returns exactly these keys.
- `required_fields( $country )` lists the ones `validate()` insists on: name, address line, city and country everywhere, the state in `STATE_COUNTRIES`, and the postcode outside `NO_POSTCODE_COUNTRIES`. The filter `vulocart_address_country_rules` changes both lists, for the checkout too. `address_2` and `phone` are optional.
- `is_valid_postcode( $postcode, $country )` checks a postcode against its country's format in `POSTCODE_FORMATS`: a regular expression that PHP and the checkout both read, matched after `normalize_postcode()` (capitals, single spaces, full-width characters and Arabic-Indic digits written in ASCII). `validate()` refuses a postcode that does not fit. An empty postcode, or one for a country without a format, passes. The same filter changes the formats (`postcode`, by country code). The address keeps the postcode as typed.
- `POST /address/validate` lets the Address step warn early about a missing field (`missing_fields`) or a postcode that does not fit (`invalid_fields`). The saved address is checked again by `Order\Rest::create_item()`.
- Adds the Address step to the checkout.

## Shipping

**Purpose.** Shipping zones, their rates, and the shipping methods offered at checkout with their cost.

- `ShippingService::get_available_methods( $context )` returns the rates of the zone the address falls in that fit the cart's weight (`zone-rate-{id}`). Outside every zone, or when no rate of the zone covers the weight, it returns the flat rate (Settings → Shipping & Tax → Shipping rates; 0 is `free`). So there is always at least one method.
- `ZoneRepository::zone_for( $country, $state )` takes zones by priority, highest first. A zone's `regions` (`US:NY`) narrow only the countries they name.
- A rate costs `base_cost + max(0, weight − min_weight) × cost_per_weight_unit`, or 0 once the subtotal reaches `free_shipping_threshold`; it applies when `min_weight ≤ weight ≤ max_weight` (no max: no upper limit).
- `context_for_cart( $cart, $address, $subtotal )` builds the context (address, weight, subtotal) for the order, the Review summary and the payment intent alike, so all three price shipping the same way. Weight is each line's `meta.variant_weight` (Product Variants) or the product's `meta.weight`, times the quantity.
- The `vulocart_shipping_methods` filter lets another module add methods. vulocart-pro's Fulfillment module adds live carrier quotes here.
- Zones and rates were vulocart-pro's (Fulfillment) until 2026-12-23. `VuloCart\Install::adopt()` copies `vulocart_pro_ship_zones`/`_rates` once, ids included, into an empty table.
- `calculate_cost()` resolves the chosen method id to a cost when the order is created. An unknown id gives 0.0 instead of an error, so an order is never lost over a stale selection.
- Adds the Shipping step to the checkout.
- Routes: `GET /shipping/methods` (public; optional `cart_token`, `country`, `state`), and the admin zone and rate routes of `ZonesRest` ([REST-API](REST-API.md#shipping-module)).
- Admin UI: `modules/Shipping/src/` fills Settings → Shipping & Tax → Zones (`vulocart_settings_panel_shipping-zones`) and the zone rates under the flat rate (`vulocart_shipping_rates`).

## Taxes

**Purpose.** Tax classes, tax rates and tax calculation.

- `TaxService::calculate_cart()` works out tax by destination (country, state, postcode), tax class, priority (stacked taxes such as CGST + SGST), tax on shipping and tax-inclusive prices. Settings are described in [the user guide](../user/SHIPPING-AND-TAX.md).
- The result also has `country`, `state`, `items` (`net`, `tax`, `rates` per cart line) and `shipping`. The order keeps them in `meta.tax`, so later changes of the rates do not touch it. A provider that leaves `items` out still works; invoices then estimate the split.
- Every refund is noted in `meta.refunds` (`amount`, and `at` in UTC).
- `OrderService::create_manual_order()` takes the same result as `tax` in its details. A line can have a `title` of its own instead of the product's name. `charges` adds amounts such as a deposit (`OrderCharges`) to the total.
- Where the tax address comes from is `tax_based_on`: the shipping address, billing address or the store address (`store_country`, `store_state` in Settings → General).
- If no rates exist yet, one flat rate (`default_tax_rate_percent`) applies to everything, so upgrading changes nothing until rates are entered.
- `Presets` offers ready-made rate sets (EU VAT, UK VAT, India GST and more) that an admin can apply.
- Filters: `vulocart_tax_calculation` (a provider such as vulocart-pro's Stripe Tax can return the whole result) and `vulocart_tax_exempt` (a module such as Tax IDs can zero the tax for a buyer). `vulocart_tax_item_split` lets a line be taxed as several products (Pro's bundles).
- No checkout step: tax has nothing for the shopper to enter. The result shows in the Review step.
- Routes: `/taxes/rate` (public), `/taxes/classes`, `/taxes/rates`, `/taxes/presets` (admin).

## Payment

**Purpose.** The payment framework, Stripe, PayPal and the offline gateways. Described in detail in [PAYMENT-FRAMEWORK](PAYMENT-FRAMEWORK.md).

- Gateways: Stripe, PayPal, manual payment, bank transfer, cash on delivery (`Payment/Gateways/`). Others are added on the `vulocart_payment_gateways` filter, such as vulocart-pro's Razorpay.
- Adds the Payment step to the checkout.
- Owns the `vulocart_payment_transactions` ledger.

## Review (checkout step)

**Purpose.** Shows the buyer the real final total before they place the order.

- `OrderReviewService::build_summary()` recomputes what `create_from_cart()` would charge (items, shipping, tax) without saving anything.
- `POST /review/summary` is public and takes the cart token and the selections made so far.
- Not related to product reviews; see the next module.

## Confirmation (checkout step)

**Purpose.** The final "Thank you" step. `GET /confirmation/{order_number}` returns the same data as order tracking, through its own route so the two can change independently.

## Product Reviews

**Purpose.** Customer reviews of products and their moderation.

- Adds the Reviews tab to the VuloCart menu and the `/reviews` routes. A review has a status (pending, approved, rejected) and can be approved, rejected or deleted by an admin. Submitting a review is public.
- The dashboard shows the number of reviews waiting for moderation.
- Switching the module off removes the screen and routes; the stored reviews stay in `vulocart_reviews` and come back when it is switched on again. The domain classes, repository and table stay in core; the module builds `VuloCart()->review_service` only while it is active.
- Events: `review_submitted`, `review_moderated`.

## Marketing

**Purpose.** Coupons: discount codes shoppers enter at checkout. With vulocart-pro, Pro's same-named Marketing module (pricing rules, abandoned checkouts, checkout links, upsells, gift cards) starts with it. Stores that had the old `coupons` id are moved to `marketing` once (`Modules::RENAMED_MODULE_IDS`).

- `CouponRepository` owns `vulocart_coupons`. `problem( $row, $subtotal )` says why a code cannot be used (inactive, expired, used up, below the minimum); `discount()` is a percentage (at most 100) or a fixed amount, never more than the subtotal.
- `POST /coupons/apply` (public, `X-Cart-Token`) checks the code against the cart and adds it to the checkout session's codes, up to five; `POST /coupons/remove` takes one or all off.
- `Discounts` takes the discount off on `vulocart_order_total`, which the Review summary, the payment intent and order creation all apply, so every total agrees. On `vulocart_order_created` it records `meta.coupons` on the order (code, discount, and what vulocart-pro needs to lower later payments of a subscription: `amount_type`, `amount`, `payments`, `shares`), counts the uses and clears the session's codes.
- Admin routes `GET|POST /coupons`, `PATCH|DELETE /coupons/{id}` back Marketing → Coupons (`modules/Marketing/src/`). The checkout's order summary shows the coupon field (`CouponField.tsx`) while the module is on (`vulocartFrontendData.couponsEnabled`).
- The discount comes off the products, not shipping; tax is worked out on the discounted price (`vulocart_tax_items`).
- Coupons were vulocart-pro's until 2026-12-23. `VuloCart\Install` copies `vulocart_pro_coupons` once, ids included, into an empty table.

## Product Variants

**Purpose.** Variable products: a Physical product of subtype `variable` sold in options (Size, Colour), each combination a variant with its own price, stock and SKU.

- `Util` owns the tables: `vulocart_product_variants` (one row per combination, keyed by `variant_key`, the option value ids joined with `|`), `vulocart_product_variant_options` (the product's options in the merchant's order, as JSON) and `vulocart_product_variant_stock_log` (orders whose stock was already taken). At most 3 options and 250 variants.
- `Rest`: `GET|PUT /products/{id}/variant-setup` (the whole setup; rows whose key still exists keep their id), `GET /products/{id}/product-variants`, `PATCH|DELETE /product-variants/{id}`. Saving sets the product's price to its lowest variant price.
- `Checkout`: adding a Variable product needs `item_data.variant_id`; the line gets the variant's price (after `vulocart_product_effective_price`), its options as `details`, and `variant_weight` for shipping. Quantity changes and order creation re-check stock; a paid order takes stock once (`record_sale()`).
- `Storefront`: price ranges and no quick add on cards (`vulocart_product_view` gets `to` / `to_amount`, the highest price, which `Storefront::render_price()` shows as "lowest – highest"); one dropdown per option inside the purchase block (`render_block_vulocart/product-purchase`, `storefront/variant-picker.js`).
- Admin UI: `modules/ProductVariants/src/` fills `vulocart_product_variants_section`, `vulocart_product_preview` and `vulocart_product_checklist` while the module is on.
- The subtype is locked while the module is off (`ProductTypes::SUBTYPE_MODULES`): existing Variable products cannot be bought, nothing is deleted.
- Variants were vulocart-pro's until 2026-12-23. `Util::adopt_pro_tables()` copies the three `vulocart_pro_product_variant*` tables once, ids included, so carts and orders that name a variant id keep pointing at it.

## Downloads

**Purpose.** Delivers digital products of kind File download and Online access.

- Once an order is paid, `DownloadService` gives each digital line a **grant** (`vulocart_download_grants`): the buyer's own link, with the product's download limit and expiry. A refund or failed payment revokes it; deleting the order deletes it. The grant keeps the file reference from the time of purchase.
- Links reach the buyer through `vulocart_order_sections`: order emails, thank-you page, order tracking and the account's Downloads tab.
- `PrivateFiles` keeps uploads in `uploads/vulocart-downloads/`, closed to direct requests on Apache, LiteSpeed and IIS. Nginx needs a rule of its own.
- `AccessPages` locks an Online access page of this site to buyers.
- Software & keys needs vulocart-pro's Software Licensing, several files its Digital Files. The filters are in [EXTENSION-POINTS](EXTENSION-POINTS.md#what-the-buyer-receives-with-an-order).
- Routes: [REST-API](REST-API.md#downloads).

## MCP

**Purpose.** The on/off switch for the store's Model Context Protocol server.

The module has no code beyond its constructor. The server itself is vulocart-pro's Mcp module, which has the same id and starts with it. Activating the module unlocks the MCP API key field in Settings → Integrations.

## AI

**Purpose.** Connects the store to VuloCloud AI. See [AI-ARCHITECTURE](AI-ARCHITECTURE.md).

- Creates `VuloCart()->ai_client` and the `vulocart_ai_usage_log` table.
- Routes under `/vulocloud-ai-connection` (status, authorize URL, disconnect) and `/ai/usage`. All admin.
- The connect callback is the admin-post action `vulocart_connect_broker_callback`.

## Adding a module

1. Create `modules/MyModule/Module.php` (a part every store needs belongs in `classes/` instead) in namespace `VuloCart\MyModule` (or, in a plugin, a folder registered through `vulocart_module_sources`).
2. Do the wiring in the constructor. If you need another module's service, either declare `is_compatible()` and wire on `vulocart_loaded`, or resolve the service only when it exists.
3. Add any table to `classes/Install.php`: a `create_*_table()` method, an entry in `Install::TABLE_VERSIONS` and a call from `create_database_tables()`. Modules do not install their own tables.
4. Add a card to `src/components/Modules/index.ts` whose `id` equals the kebab-case folder name. A card whose id has no folder switches itself back off.
5. If the module should switch together with another card, add it to the companions map through `vulocart_module_companions`.
6. Admin pages go in `modules/MyModule/src/index.tsx`, which `addFilter()`s into the app's slots. `src/index.tsx` loads it only while the module is on.
