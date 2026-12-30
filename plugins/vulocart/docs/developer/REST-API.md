# REST API

Every route of the free plugin. All routes are in the namespace **`vulocart/v1`**, so the full URL is `https://your-site.com/wp-json/vulocart/v1/{route}`. Read the namespace in code from `VuloCart()->rest_namespace`.

## Access levels

| Access | Meaning |
|---|---|
| Public | No login. Used by the storefront. A cart is protected by its token (`X-Cart-Token` header or `cart_token` parameter) and an order by its access token |
| Logged in | A signed-in WordPress user (the customer's own address book) |
| Admin | The `manage_options` capability. Send the REST nonce in the `X-WP-Nonce` header from wp-admin |

`PUT / PATCH` means the route accepts both. A route that is shown with a `{name}` segment takes that value from the URL. List routes are paginated with `page` and `per_page`.

This page is edited by hand. Change it in the same commit as the route.

## Error messages

An error response is `{ code, message, data: { status } }`, and `message` is plain text, safe to show as text and never to insert as HTML. In PHP, write every message escaped where it is made (`esc_html__()`, and `esc_html()` around the message of an exception you throw), as the WordPress.org review requires. `RestAPI\Rest::plain_error_messages()` (on `rest_post_dispatch`) undoes that escaping for error responses of `vulocart/v1` routes only, so a client sees "Ada's mug", not "Ada&#039;s mug". A message that leaves PHP another way (an MCP tool result, a log row, a field other than `message`) needs `wp_specialchars_decode( $message, ENT_QUOTES )` where it is written.

## Products

Catalog products. Reading is public; changing is admin only.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/products` | Public | Lists products, paginated |
| POST | `/products` | Admin | Creates a new product. Optional `slug` (default: made from the title; a taken slug gets `-2`, `-3`...) |
| GET | `/products/{id}` | Public | Fetches one product by id. For visitors, here and in the list, `meta` leaves out the file and access links of digital products and the AI suggestions |
| PUT / PATCH | `/products/{id}` | Admin | Updates an existing product |
| DELETE | `/products/{id}` | Admin | Deletes a single product - the Products list screen's per-row delete action |
| PUT / PATCH | `/products/bulk-status` | Admin | Bulk-updates status |
| PUT / PATCH | `/products/bulk-price` | Admin | Bulk-sets price and/or sale price across several products - "Bulk Price Update" |
| PUT / PATCH | `/products/bulk-stock` | Admin | Bulk-sets stock status and/or stock quantity across several products - "Bulk Inventory Update" |
| DELETE | `/products/bulk-delete` | Admin | Bulk-deletes products |
| POST | `/products/{id}/duplicate` | Admin | Copies a product into a new draft: same type, price, currency and details, the title ending in "(Copy)", and a SKU of its own made from that title (a SKU is unique to one product) |
| GET | `/products/sku-suggestion` | Admin | `title`, optional `id`: the SKU a product with that name gets when saved without one (`{ sku }`, empty for an empty title) |

## Categories, brands, collections and tags

One controller registers the same routes for four taxonomies. Replace `{taxonomy}` with `categories`, `brands`, `collections` or `tags`.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/{taxonomy}` | Public | Lists terms of that taxonomy |
| POST | `/{taxonomy}` | Admin | Creates a term |
| GET | `/{taxonomy}/{id}` | Public | Fetches one term by id |
| PUT / PATCH | `/{taxonomy}/{id}` | Admin | Updates an existing term |
| DELETE | `/{taxonomy}/{id}` | Admin | Deletes a term |

## Attributes

Product attributes and their values.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/attributes` | Public | Lists every attribute |
| POST | `/attributes` | Admin | Creates a new attribute |
| GET | `/attributes/{id}` | Public | Fetches one attribute by id |
| PUT / PATCH | `/attributes/{id}` | Admin | Updates an existing attribute |
| DELETE | `/attributes/{id}` | Admin | Deletes an attribute |
| POST | `/attributes/{id}/values` | Admin | Adds a new value to an attribute |
| DELETE | `/attributes/values/{value_id}` | Admin | Deletes an attribute value |

## Product reviews

Only available while the Product Reviews module is active.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/reviews` | Admin | Lists reviews, paginated - admin only |
| POST | `/reviews` | Public | Submits a new review |
| PUT / PATCH | `/reviews/{id}` | Admin | Moderates a review (approve/reject) - admin only |
| DELETE | `/reviews/{id}` | Admin | Deletes a review |

## Inventory (stock list)

The simple stock list of the free plugin.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/inventory` | Admin | Lists the products of a stock-trackable type, at most 100 per page (`X-WP-Total`, `X-WP-TotalPages`) |
| PUT / PATCH | `/inventory/{id}` | Admin | Quick-updates one product's stock fields |

## Product types

Which product types the store offers.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/product-types` | Admin | Lists every ProductType with its description and a real, live count of products currently using it |
| PUT / PATCH | `/product-types/{type}` | Admin | Switches one product type on or off |

## Dashboard

Numbers for the admin dashboard.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/dashboard` | Admin | Builds the dashboard summary |

## Reports

The sales report behind VuloCart → Reports (`RestAPI\Controllers\Reports`).

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/reports/sales` | Admin | Sales for `from`–`to` (`Y-m-d`, site timezone, inclusive; default the last 30 days, at most 731 days) by `interval` (`day`, `week`, `month`; chosen from the length when left out). Returns `totals` (orders, items, gross, discounts, shipping, tax, total, refunds, net, average_order), the same for the `previous` period of equal length, `today`, `series` (each with `previous_net`, the same days in the period before), `products` (top 50, with `previous_quantity`, `previous_sales` and `stock`, null when stock is not counted), `slipping` (the 5 products that lost the most sales, same shape), `customers` (`buyers`, `returning`, `returning_share` as a percentage of product sales), `payment_methods`, `coupons` (with `sales`, the product sales of their orders) and `last_sale` (a date, only when these dates have no sales) |

A sale is an order with `payment_status` paid or refunded that is not a draft or cancelled, counted on the day it was placed. Refunds count against their order.

## Migration

Copying another store plugin's data into VuloCart (`Migration\Rest`, `classes/Migration/`). Admin only. The Dashboard's migration card drives it.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/migration/sources` | Admin | The store plugins found active, each with `id`, `label`, `steps` (`[{id, label, total, migrated}]`, in the order they must run), `count` (records not migrated yet), `migrated`, `notices` (settings to change first, such as a different currency), `keep` (why the old plugin should stay active, such as running subscriptions; empty when nothing needs it) and `plugin_file` (its basename while active) |
| POST | `/migration/run` | Admin | Migrates one batch: `source` (`woocommerce`, `edd` or `surecart`), `step` (e.g. `products`), `page` (from 1). Returns `{migrated, skipped, warnings, errors, done, next_page}`. Call it with `next_page` until `done`, step after step. A record migrated before is skipped, so any batch can be run again. Answers 502 when the list could not be read (SureCart's servers did not answer): stop and try later |
| POST | `/migration/deactivate-source` | Admin, `activate_plugins` | Deactivates the source plugin (`source`) |

Order responses carry `migrated_from` (`{source, order_number}`) for an order copied from another plugin (`source` is `woocommerce`, `edd` or `surecart`), else `null`.

`POST /products` refuses a type that needs VuloCart Pro while Pro is not active, except as a draft written by a migrator (`AbstractMigrator::is_writing()`), so a migrated bundle is there when Pro is.

## Settings

Reads and saves the plugin settings.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/settings` | Admin | Returns the stored settings, merged over the defaults |
| PUT / PATCH | `/settings` | Admin | Merges the posted field subset into the stored settings |

## Setup

The setup wizard (`RestAPI\Controllers\Setup`). It saves its settings through `/settings`.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/setup` | Admin | `done` (whether the wizard was finished) and `pages` (Shop, Cart, Checkout, My account: `id`, `title`, `description`, `url`; `url` is empty while no published page holds that block) |
| POST | `/setup/pages` | Admin | Creates and publishes the missing pages named in `pages` (`shop`, `cart`, `checkout`, `account`); one that exists is left alone. Returns the same as `GET /setup` |
| POST | `/setup/done` | Admin | Marks setup finished, so the Dashboard stops offering the wizard. Returns the same as `GET /setup` |

## Modules

Reads and changes which modules are active.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/modules` | Admin | Every currently active module's id: zyra's `initializeModules()`/ `useModules()` expect this exact flat-array shape |
| POST | `/modules` | Admin | Activates or deactivates one module - the request shape zyra's `ModuleGridComponent` actually sends |

## Checkout engine

Checkout steps and checkout sessions. Public: a shopper has no WordPress session.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/checkout/steps` | Public | Assembles every registered checkout step, sorted by its own declared `order` |
| POST | `/checkout/sessions` | Public | Starts (or returns the existing) session for a cart token |
| GET | `/checkout/sessions/{token}` | Public | Fetches a session by cart token |
| PUT / PATCH | `/checkout/sessions/{token}` | Public | Records step progress on a session |

## Logs

Reads and clears the log shown in Settings → Advanced → Logs. The controller is `VuloLabs\Logging\LogsController`, from the shared package `vulolabs/logging`.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/logs` | Admin | Returns the latest log entries |
| DELETE | `/logs` | Admin | Empties the log |
| GET | `/logs/download` | Admin | Sends the log as a file and ends the request |

## Storefront

Cards for the product blocks (`Storefront\Discovery`).

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/storefront/cards` | Public | Product cards for a list of ids (the Recently viewed block) |
| GET | `/storefront/compare` | Public | The comparison table for a list of ids (the Product Compare block) |

## Notices and usage diagnostics

From the shared package `vulolabs/engagement`, registered by `EngagementProvider`.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/engagement/notices` | Admin | The notices to show in wp-admin |
| POST | `/engagement/notices/{id}/interaction` | Admin | Records that a notice was dismissed or used |
| GET | `/engagement/preferences` | Admin | The stored choices, such as consent |
| POST | `/engagement/consent` | Admin | Accepts or declines usage diagnostics. Nothing is sent before consent |
| GET | `/tracking/verification` | Public | Lets VuloCloud check that a registration came from this site |

## SDK config

Bootstrap call of `@vulocart/sdk`.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/sdk/config` | Public | Returns the SDK's own bootstrap config: where to call, what currency to render, and which Pro delivery modes |

## Cart

Guest and customer carts. Public; the cart token (`X-Cart-Token` header) is the access control.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/cart` | Public | Returns a cart, without creating a row for a token nothing has been added to yet |
| DELETE | `/cart` | Public | Removes every line item from a cart |
| GET | `/cart/totals` | Public | Returns just a cart's totals |
| POST | `/cart/items` | Public | Adds a quantity of a product to a cart |
| PUT / PATCH | `/cart/items/{item_id}` | Public | Sets a line item's quantity |
| DELETE | `/cart/items/{item_id}` | Public | Removes one line item from a cart |

Each item carries `shown_unit_price` and `shown_subtotal`, and the totals `shown_subtotal`, `shown_total` and `tax_display`: the amounts as Settings → Tax → Display → **Prices in the cart and checkout** shows them. `tax_display` is `incl` or `excl` only when that differs from how prices are entered, else `''` (and the `shown_*` amounts equal the plain ones). What the buyer pays is still `total`.

## Order

Placing, tracking and managing orders.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/orders` | Admin | Lists orders, paginated - admin only |
| POST | `/orders` | Public | Creates an order from a cart. When nothing in the cart ships, the billing address needs only a country (for tax). 400 `vulocart_invalid_billing_address` or `vulocart_invalid_shipping_address` when an address misses a required field or its postcode does not fit the country. 400 `vulocart_country_not_sold` for a billing country outside Settings → General → **Where you sell**, and `vulocart_country_not_shipped` for a shipping country outside it when the cart ships (`AddressService::country_allowed()`). 409 when the order is refused or its payment fails: the cart is kept, a payment already made is returned, and `data.pay_again` says whether to pay again |
| POST | `/orders/manual` | Admin | Creates a draft order directly from a merchant-picked item list - admin only |
| GET | `/orders/track` | Public | The guest order-tracking lookup: order number + access token, both required. An unpaid order has `payment`: how to pay it online |
| PUT / PATCH | `/orders/bulk-fulfillment-status` | Admin | Transitions many orders to the same fulfillment status in one request: backs the admin grid's bulk-action dropdown |
| DELETE | `/orders/bulk-delete` | Admin | Permanently deletes several orders |
| PUT / PATCH | `/orders/bulk-payment-status` | Admin | Transitions many orders to the same payment status in one request: same reasoning as bulk_update_fulfillment_status() |
| GET | `/orders/{id}` | Admin | Fetches one order by id - admin only. With `access_token` and `account_url` (the link to it on the account page), which the order list leaves out; so do the order's update, manual-create, request-payment and refund responses |
| PUT / PATCH | `/orders/{id}` | Admin | Updates an order's payment and/or fulfillment status - admin only |
| DELETE | `/orders/{id}` | Admin | Permanently deletes one order |
| POST | `/orders/{id}/request-payment` | Admin | Emails the customer a request to pay - admin only |
| GET | `/orders/{id}/timeline` | Admin | Everything that has happened to an order, oldest first: it was placed, each payment-ledger event, and whatever other modules add through `vulocart_order_timeline` (shipments, for one) |
| POST | `/orders/{id}/refund` | Admin | Refunds an order through its gateway, at most what is still refundable. 409 with the reason, and no change, when nothing was refunded |

## Payment

Payment methods, payment intents, webhooks and order payment actions.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/payment/methods` | Public | Returns every currently-available payment method |
| POST | `/payment/intent` | Public | Creates a payment intent against a cart. A second request whose `payment_data` names a started payment (`payment_intent_id`, `order_id` or `razorpay_order_id`) finishes it for its original amount and needs no address or shipping method; 409 `vulocart_unknown_payment` when it was not started for this cart. 400 `vulocart_nothing_to_pay` when the total is 0: place the order without a payment. 400 `vulocart_invalid_billing_address` or `vulocart_invalid_shipping_address`, before anything is charged, when a postcode does not fit its country, and `vulocart_country_not_sold` / `vulocart_country_not_shipped` as for `POST /orders`. With an order's pay token (`payment.token`) as `X-Cart-Token` it pays that order |
| POST | `/payments/webhook/{gateway}` | Public | Dispatches an inbound gateway webhook - public, see class docblock for why |
| GET | `/payments/stripe/config` | Public | `{ publishable_key }` for Stripe.js; empty unless Stripe is configured |
| GET | `/payments/paypal/config` | Public | `{ client_id, currency, intent }` for the PayPal SDK; `intent` is `capture` or `authorize` from the capture mode |
| POST | `/orders/{id}/capture-payment` | Admin | Captures an order's authorized payment. 409 with the reason, and no change, when the gateway refuses |
| POST | `/orders/{id}/cancel-payment` | Admin | Voids an order's authorized (not yet captured) payment. 409 with the reason, and no change, when the gateway refuses |
| GET | `/orders/{id}/payment-transactions` | Admin | Returns an order's own payment transaction history - admin only |

## Shipping module

Shipping methods offered at checkout.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/shipping/methods` | Public | Returns every currently-available shipping method. With local pickup on, one has the id `local_pickup` (`ShippingService::PICKUP`) and a `details` text; an order with it is taxed for the store address |
| GET, POST | `/shipping/zones` | Admin | Lists zones, highest priority first; creates one (`name`, `countries`, optional `regions`, `priority`) |
| PATCH, DELETE | `/shipping/zones/{id}` | Admin | Updates a zone; deletes it with its rates |
| GET, POST | `/shipping/zones/{id}/rates` | Admin | Lists one zone's rates; creates a rate in it |
| GET, POST | `/shipping/rates` | Admin | Lists every rate; creates one (`zone_id`, `label`, `base_cost`, `min_weight`, `max_weight`, `cost_per_weight_unit`, `free_shipping_threshold`) |
| PATCH, DELETE | `/shipping/rates/{id}` | Admin | Updates or deletes a rate |

## Marketing module

| Method | Route | Access | What it does |
|---|---|---|---|
| GET, POST | `/coupons` | Admin | Lists coupons; creates one (`code`, `amount_type` percentage or fixed, `amount`, optional `min_subtotal`, `usage_limit`, `expires_at`, `is_active`, `individual_use`, `payments` (payments of a subscription it lowers; 1 by default, 0 for all), `product_ids` (up to 500 product ids) and `categories` (up to 200 category slugs; subcategories count)) |
| PATCH, DELETE | `/coupons/{id}` | Admin | Updates or deletes a coupon |
| GET | `/coupons/applied` | Public | The codes on the cart's checkout session: `{codes: [{code, discount, payments}], discount}` |
| POST | `/coupons/apply` | Public | Checks `code` against the cart (`X-Cart-Token` header or `cart_token`) and adds it to the checkout session's codes, up to 5. Returns the applied codes as above plus `code` and `code_discount`, or 400 with the reason (`vulocart_coupon_already_applied`, `vulocart_too_many_coupons`, `vulocart_coupon_not_combinable`, or why the code cannot be used); 429 after 10 codes that do not exist from one IP address in 15 minutes |
| POST | `/coupons/remove` | Public | Takes `code` off the checkout session, or every code when `code` is left out. Returns `removed` and the codes still applied |

An order keeps its codes in `meta.coupons` (`[{code, discount, amount_type, amount, payments, shares}]`, where `shares` is the part of the coupon each order line got; vulocart-pro reads the last four for renewals); the order response has `coupons`, and `coupon` (the first) for older clients. Orders placed before several codes were possible have `meta.coupon` instead, read the same way (`Coupons\Discounts::order_coupons()`).

## Downloads

| Method | Route | Access | What it does |
|---|---|---|---|
| POST | `/downloads/upload` | Admin | Stores a digital product's file in the private folder |
| GET | `/orders/{id}/downloads` | Admin | An order's download links, with counts and expiry |
| POST | `/orders/{id}/downloads/resend` | Admin | Emails the buyer their links again |
| POST | `/downloads/grants/{id}/reset` | Admin | Gives a link its downloads and its time back |
| GET | `/customer/me/downloads` | Logged in | The customer's own downloads, with links |

## Product Variants module

| Method | Route | Access | What it does |
|---|---|---|---|
| GET, PUT | `/products/{id}/variant-setup` | Admin | Reads or replaces a Variable product's `variants_config` (options, variants, default variant, swatch shape) |
| GET | `/products/{id}/product-variants` | Admin | The product's variant rows |
| PATCH, DELETE | `/product-variants/{id}` | Admin | Updates or deletes one variant |

## Taxes module

Tax rate lookup and tax class / rate management.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/taxes/rate` | Public | Returns the currently configured tax summary |
| GET | `/taxes/classes` | Admin | Lists tax classes |
| POST | `/taxes/classes` | Admin | Adds a tax class |
| DELETE | `/taxes/classes/{slug}` | Admin | Removes a tax class |
| GET | `/taxes/rates` | Admin | Lists rates, optionally for one class |
| POST | `/taxes/rates` | Admin | Adds a rate |
| PUT / PATCH | `/taxes/rates/{id}` | Admin | Edits a rate |
| DELETE | `/taxes/rates/{id}` | Admin | Deletes a rate |
| GET | `/taxes/presets` | Admin | The ready-made rate sets |
| POST | `/taxes/presets` | Admin | Applies a preset: replaces the standard-class rates with the preset's |

## Customer

Customer records, address book and notes.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/customer/me` | Public | Returns the checkout wizard's Customer step prefill values |
| POST | `/customer/register` | Public | The account page's "Create an account" (`email`, `name`), while Settings → Checkout allows it. Creates a subscriber with a random password and emails a link to set one (email `account_created`); never signs in, as a signed-in customer sees every order with their email. An email that has an account gets a link to set a new password (`account_exists`), with the same answer, `{ sent: true }`. Five tries an hour from one IP address, then 429 |
| GET | `/customer/me/addresses` | Logged in | Lists the logged-in requester's own saved addresses |
| POST | `/customer/me/addresses` | Logged in | Adds a saved address for the logged-in requester |
| PUT / PATCH | `/customer/me/addresses/{address_id}` | Logged in | Updates one of the logged-in requester's own saved addresses |
| DELETE | `/customer/me/addresses/{address_id}` | Logged in | Deletes one of the logged-in requester's own saved addresses |
| GET | `/customer/me/account` | Logged in | The customer's name and email, and the account's tabs with their icons (filter `vulocart_account_tabs`) |
| GET | `/customer/me/account/{tab}` | Logged in | One module tab's content, as sections (filter `vulocart_account_tab_{tab}`) |
| GET | `/customer/me/orders` | Logged in | The customer's orders, newest first, including guest orders with the account's email |
| GET | `/customer/me/orders/{order_number}` | Logged in | One of those orders with its sections and, while it is unpaid, `payment` |
| GET | `/customers` | Admin | Lists customers, searchable - admin only |
| POST | `/customers` | Admin | Adds a customer by hand. Email is required; one that already has a customer is refused |
| DELETE | `/customers/bulk-delete` | Admin | Permanently deletes several customers |
| GET | `/customers/{id}` | Admin | Fetches one customer - admin only |
| PUT / PATCH | `/customers/{id}` | Admin | Updates a customer's own profile fields - admin only |
| DELETE | `/customers/{id}` | Admin | Permanently deletes one customer (their orders are kept) |
| GET | `/customers/{id}/orders` | Admin | A customer's own order history - admin only |
| GET | `/customers/{id}/addresses` | Admin | Lists a customer's own addresses - admin only |
| POST | `/customers/{id}/addresses` | Admin | Adds an address to a customer's own address book - admin only |
| PUT / PATCH | `/customers/{id}/addresses/{address_id}` | Admin | Updates an address in a customer's own address book - admin only |
| DELETE | `/customers/{id}/addresses/{address_id}` | Admin | Deletes an address from a customer's own address book - admin only |
| GET | `/customers/{id}/notes` | Admin | Lists a customer's own internal notes - admin only |
| POST | `/customers/{id}/notes` | Admin | Adds an internal note about a customer - admin only |
| DELETE | `/customers/{id}/notes/{note_id}` | Admin | Deletes a note - admin only |

A saved address needs a name, address line, city and country, plus the region and postcode in the countries that use them (`AddressService::required_fields()`): adding one without them, or clearing one of them in an update, returns 400 `vulocart_invalid_address`, as does a postcode that does not fit the country (`AddressService::is_valid_postcode()`). An address id that is not the requester's own returns 404.

## Address

Address validation for the checkout.

| Method | Route | Access | What it does |
|---|---|---|---|
| POST | `/address/validate` | Public | Sanitizes and validates a posted address bag: `missing_fields` lists the empty required fields, `invalid_fields` a postcode that does not fit the country |

## Review (checkout step)

Order summary for the checkout Review step.

| Method | Route | Access | What it does |
|---|---|---|---|
| POST | `/review/summary` | Public | Builds and returns a full order preview for the current cart plus in-progress checkout selections. `display` is null unless the cart display (Settings → Tax → Display) differs from how prices are entered; then it holds `inclusive`, `items` (cart item id => line amount), `subtotal`, `shipping_cost`, `tax_amount` (0 when inclusive), `tax_lines` and `tax_included` to show instead |

## Confirmation

Order confirmation data for the checkout Confirmation step.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/confirmation/{order_number}` | Public | Returns the confirmation-step view of a just-placed order |

## AI module

VuloCloud connection and AI usage.

| Method | Route | Access | What it does |
|---|---|---|---|
| GET | `/vulocloud-ai-connection` | Admin | Returns whether this site is connected to VuloCloud and how many credits remain |
| GET | `/vulocloud-ai-connection/broker-authorize-url` | Admin | Returns the VuloCloud URL the admin should visit to connect this site, or an error when the build has no VuloCloud URL |
| POST | `/vulocloud-ai-connection/disconnect` | Admin | Removes the VuloCloud connection from this site |
| GET | `/ai/usage` | Admin | Returns the AI usage totals and the 50 most recent AI requests |

