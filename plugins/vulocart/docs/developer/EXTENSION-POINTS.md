# Extension Points

Every hook, filter and JavaScript slot that vulocart-pro and third parties use to extend the free plugin. The names are stable; new hooks use the `vulocart_` prefix.

## Boot and modules

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `vulocart_loaded` | action | none | Fired at the end of `VuloCart::init_classes()`. Anything that depends on the free plugin boots here |
| `vulocart_module_sources` | filter | `array( array( 'path' => …, 'namespace' => … ) )` | Add a folder of modules. The path must end with a slash; the namespace is the root of the module classes |
| `vulocart_module_companions` | filter | `array<card, string[]>` | Modules that switch on and off with a Modules-screen card |
| `vulocart_renamed_module_ids` | filter | `array<old id, new id>` | Module ids whose folder was renamed; the stored active list is moved to the new id once |
| `vulocart_activated_module_{id}` | action | the module instance | Fired for each active module on every request. Create tables here (guard with a schema version) |
| `vulocart_deactivated_module_{id}` | action | the module instance | Fired when an admin switches a module off |
| `vulocart_after_installed` | action | none | Fired once the core tables are created |
| `vulocart_settings_updated` | action | the full stored settings | Fired after a settings save |
| `vulocart_update_pro_data` | filter | `array` | Pro reports its version and account link here |
| `vulocart_has_populated_data` | filter | `false` | Pro answers `true` while installed, active and licensed. Read it through `Utill::vulocart_is_data_populated()` |
| `vulocart_rest_controllers` | filter | `array<string, WP_REST_Controller>` | Add a controller to the central dispatcher. Anything that is not a `WP_REST_Controller` is ignored |
| `vulocart_migrator_classes` | filter | `string[]` class names | Add a store migrator to the Dashboard's migration card: a class implementing `VuloCart\Migration\MigratorInterface` (extend `AbstractMigrator` for the mapping and batching). `reasons_to_keep()` may return sentences the card shows when the old plugin should stay active. An order line's `meta.delivers` (product ids) gives the buyer the files of those products too, as for a migrated bundle |

## Events

`EventDispatcher::dispatch( 'name', $payload )` fires the action `vulocart_{name}` with one array argument. Listeners react; they do not decide.

| Action | Payload keys | Fired when |
|---|---|---|
| `vulocart_product_created`, `_updated`, `_deleted` | `product` | A product changes |
| `vulocart_term_created`, `_updated`, `_deleted` | `term` | A category, brand, collection or tag changes |
| `vulocart_attribute_created`, `_updated`, `_deleted` | `attribute` | An attribute changes |
| `vulocart_review_submitted`, `vulocart_review_moderated` | `review` | A product review is submitted or moderated |
| `vulocart_cart_updated` | `cart_token` | Items are added, changed or removed |
| `vulocart_checkout_session_completed` | `session` | A checkout session ends in an order |
| `vulocart_order_created` | `order` | An order is placed |
| `vulocart_order_payment_status_changed` | `order` | The payment status changes |
| `vulocart_order_fulfillment_status_changed` | `order` | The fulfillment status changes |
| `vulocart_order_refunded` | `order` | An order is refunded |
| `vulocart_order_deleted` | `order` | An order is deleted (the order as it was) |
| `vulocart_customer_created`, `vulocart_customer_deleted` | `customer` | A customer record is created or removed |

vulocart-pro also fires `vulocart_pro_inventory_low` (`product_id`, `quantity`, `threshold`), `vulocart_pro_shipment_delivered` (`shipment`) and `vulocart_pro_ai_event` (`event`, `order_id`, `data`); the Workflow Builder listens to them.

Two plain actions (not dispatched events) report stock going down: `vulocart_product_stock_changed( $product, $quantity_taken, $left )` after `ProductService::change_stock()`, and `vulocart_variant_stock_changed( $variant_row_before, $before, $after )` after the Product Variants module takes units. Free's `Notifications\StoreEmails` sends the low and out-of-stock emails from them.

## Checkout, payment, shipping and tax

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `vulocart_checkout_steps` | filter | `array<{id, label, order, rest_base}>` | Add a checkout step descriptor |
| `vulocart_checkout_mode` | filter | `'single_page'\|'multi_step'` | Change the checkout layout |
| `vulocart_checkout_delivery` | filter | `'page'\|'popup'\|'drawer'\|'hosted'\|'one_click'` | Change where "Proceed to checkout" leads |
| `vulocart_currency_decimals` | filter | `$decimals`, `$currency` | Decimals a currency's amounts have (`Currency::decimals()`): 0 for JPY and the other zero-decimal currencies, 3 for BHD, KWD and others, else 2. Totals are rounded to it |
| `vulocart_payment_gateways` | filter | `array<id, PaymentGatewayInterface>` | Register a payment gateway |
| `vulocart_checkout_payment_methods` | filter | `[{id, label, supports_recurring}]`, `$cart` or null | Leave out a payment method this shopper cannot use (an empty wallet, a cart that is paid later). The gateway must still refuse it |
| `vulocart_offline_payment_methods` | filter | `string[]` | Ids of the payment methods that take no money online, so an existing order cannot be paid with them |
| `vulocart_order_payment_offer` | filter | `$offer`, `$order` | Change how an unpaid order can be paid online, or add a `note` for the customer (Pro: the card is kept for renewals) |
| `vulocart_address_country_rules` | filter | `{state, no_postcode, postcode}` | Which countries need a state or region in an address, which have no postcodes, and each country's postcode format (`postcode`: country code => a regular expression without delimiters, which PHP and the checkout's JavaScript both run) |
| `vulocart_shipping_methods` | filter | `$methods`, `$context` | Add or change shipping methods. `$context` may hold `shipping_address` (`country`, and `state`, `city`, `postcode` once entered), `cart_weight`, `cart_subtotal`. The chosen method's `label` is kept on the order as `shipping_label` |
| `vulocart_return_product_stock` | filter | `false`, `$product_id`, `$quantity`, `$order`, `$item` | Return true when you put returned units back into your own stock records, so Free leaves the product's count alone |
| `vulocart_return_variant_stock` | filter | `false`, `$variant_id`, `$quantity` | Puts returned units back into a variant's stock. The Product Variants module answers it |
| `vulocart_tax_calculation` | filter | `null`, `$context` | A tax provider returns the whole result array (with `amount`), or null to use the built-in rates |
| `vulocart_settings_defaults` | filter | `[]` | What `GET /settings` answers for a module's own settings until they are saved |
| `vulocart_tax_exempt` | filter | `false`, `$context` | Return true to make an order tax-free |
| `vulocart_tax_items` | filter | `$items`, `$extra` | The lines tax is worked out on (`product_id`, `amount` = price × quantity, `taxable`, `tax_class`, `tax_code`), before any provider sees them. The Marketing module lowers each `amount` by its share of the discount. `$extra` has `cart_token` and `customer_email` |
| `vulocart_tax_item_split` | filter | `[]`, `$item` | The products a line stands for, when each is taxed its own way: `{product_id, share, label, ships}[]`. The line's amount, discounts taken off, is divided by `share` and each part is taxed as its product. The result keeps one entry per line, with the parts in `split` |
| `vulocart_coupon_line_eligible` | filter | `true`, `$line` | Return false to keep coupons off a cart line (donations with Pro) |
| `vulocart_order_total` | filter | `$total`, `$context` | Change an order's total (the Marketing module; gift cards with Pro). Used by order creation, the Review summary and the payment intent alike, so all three agree. A total of 0 or less places the order as paid with payment method `free` and no gateway call; `POST /payment/intent` refuses it (`vulocart_nothing_to_pay`) |
| `vulocart_privacy_erase_order_data` | filter | `false` | Whether Tools → Erase Personal Data also anonymises the person's finished orders (completed, cancelled, refunded or failed): name, email, phone, account link, addresses, and the email on their download links. Off by default, so orders stay for the store's records |
| `vulocart_order_timeline` | filter | `$events`, `$order_id` | Add entries to an order's timeline |
| `vulocart_generate_sku` | filter | `$generate`, `$product` | Return false to leave a product saved without a SKU without one |
| `vulocart_generated_sku` | filter | `$sku`, `$product` | Change the SKU made for a product (keep it unique) |
| `vulocart_product_effective_price` | filter | `$price`, `$product` | Change the price a product is added to the cart at |
| `vulocart_add_to_cart_validation` | filter | `null`, `$product`, `$price`, `$quantity`, `$item_data`, `$cart_token` | Return a `WP_Error` to refuse a line; its message is shown to the shopper (409). `$item_data` is the request's `item_data` (a booking's chosen slot) |
| `vulocart_cart_item_meta` | filter | `[]`, `$product`, `$price`, `$quantity`, `$item_data`, `$cart_token` | Extra meta for a new line. `item_key` keeps it apart from other lines of the same product and price; `details` (`{label, value}[]`) is shown under the line in the cart, checkout and order; `price_label` replaces the price's own name (empty hides it) |
| `vulocart_cart_item_unit_price` | filter | `$unit_price`, `$product`, `$price`, `$meta` | Final unit price of a new line, after `vulocart_product_effective_price`, with the line's meta in view |
| `vulocart_order_charges` | filter | `$charges`, `$cart` | Add amounts on top of an order (`id`, `label`, `amount`), such as a refundable deposit. Neither taxed nor discounted. The Review step and the order both ask; the order keeps them in `meta.charges` (read with `OrderCharges::of_order()`) Reports count them as deposits, not as sales; note what the store keeps in the order's meta `charges_kept` |
| `vulocart_cart_item_quantity_validation` | filter | `null`, `$cart_item`, `$quantity`, `$cart_token` | Return a `WP_Error` to refuse a quantity change |
| `vulocart_cart_item_stock_lines` | filter | `$lines`, `$cart_item`, `$quantity` | Which products a cart line uses (`{product_id, quantity, variant_id}[]`, by default its own). Stock checks count every line this way (a bundle, with Pro). Answer `vulocart_order_item_stock_lines` the same |
| `vulocart_product_units_left` | filter | `$left`, `$product` | How many units of a product can still be sold; null for no limit. By default its stock count. Pro's Pre-orders answers with what is left of the pre-order limit |
| `vulocart_variant_stock_problem` | filter | `null`, `$variants` | Return a `WP_Error` when variants (id => units) cannot be sold; the Product Variants module answers |
| `vulocart_variant_for_sale` | filter | `$row` | A variant's row before its units are checked. Change only `stock_quantity` and `stock_status`, to sell more or fewer than are in stock (Pro's Pre-orders) |
| `vulocart_variant_choice` | filter | `$choice`, `$row`, `$product` | What the option picker knows of a variant. Add `note`, a sentence shown when it is chosen, or `cta`, another text for the button |
| `vulocart_take_variant_stock` | filter | `false`, `$variant_id`, `$quantity` | Apply it to take units off a variant later than payment; the Product Variants module answers true once they are taken |
| `vulocart:variant` | JS event | `detail`: the variant, or null | Fires on the purchase block when a shopper chooses another variant. The last one is also in the element's `vulocartVariant` |
| `vulocart_validate_cart_for_order` | filter | `null`, `$cart`, `{stage, customer_email, customer_user_id}` | Last check before payment (`stage` `payment`) and before the order is written (`order`); return a `WP_Error` to refuse checkout (409) |
| `vulocart_payment_context_extra` | filter | `$extra`, `$amount`, `$currency` | Adjust what a gateway is told before it charges (e.g. `save_payment_method` for a subscription). `$extra` has `cart_token` or `order_id` |
| `vulocart_price_types` | filter | `array<id, {label}>` | Declare more price types |
| `vulocart_purchasable_price_types` | filter | `string[]` | Say which price types the cart will sell |
| `vulocart_customer_high_value_threshold` | filter | `500` | Amount above which a customer counts as high value |
| `item_data` / `data-vulocart-item-field` | markup | inputs inside `.vulocart-purchase` | `public/js/view.js` sends every `[data-vulocart-item-field]` input in the purchase block as `item_data[name]`, leaving out checkboxes and radios that are not ticked; one with `data-vulocart-item-required="message"` must be filled first. A 409 refusal is shown under the button and fires `vulocart:add-refused` |
| `window.vulocartRequest( path, options )` | JS function | REST path, `fetch()` options | Sends a store request as the signed-in shopper (REST nonce, and again as a guest if it has expired). Use it for cart requests, or member prices and products are lost. Script handle `vulocart-storefront-launch` |
| `vulocart_product_view` | filter | `$view`, `$product` | Adjust a product card's data (`current` and the same as a number in `amount`, both as Settings → Tax → Display shows them, `suffix`, `from`, `quick_add`, `sold_out`, `cta`). `link_label` is the text of a card's link to a product that cannot be added from there ("Bid now"). `availability` is said instead of "In stock" ("Pre-order"); `stock_qty` replaces the count behind "Only 3 left" |
| `vulocart_product_localized` | filter | `$product`, `$currency` | A product copy with its amounts in a shopper's currency; change prices the store set itself |
| `vulocart_variant_price` | filter | `$price`, `$row`, `$product` | What a variant costs in the product's currency |
| `vulocart_product_price_row` | filter | `$row`, `$price`, `$product` | One of the prices a shopper chooses from on the product page: `amount`, `regular` (crossed out, or empty), `label`, `billing`, and `value` (`amount` as a number) |
| `vulocart_storefront_product_sections` | filter | `string[]`, `$product` | Extra HTML sections on the product page (the "Product Extras" block) |
| `vulocart_frontend_config_printed` | action | none | Fires on `wp_head`, after `vulocartFrontendData` is enqueued; enqueue your own storefront script and its data here (with `wp_add_inline_script()`, not a printed tag) |
| `vulocart_cart_item_needs_shipping` | filter | `$needs`, `$product`, `$meta` | Whether a cart or order line is shipped. Free says yes for physical, rental and bundle products, subscription boxes and physical gift cards. When no line ships, the checkout drops the Shipping step and the shipping address, and the order is priced without shipping |
| `vulocart_manual_order_unit_price` | filter | `$price`, `$product` | What a product costs on an order made by hand when no price is given |
| `vulocart_order_item_stock_lines` | filter | `[{product_id, quantity, variant_id}]`, `$order_item`, `$order` | Which products' stock an order line uses (a bundle answers with its contents). Read it through `VuloCart()->order_service->stock_lines()` wherever stock is taken |
| `vulocart_take_product_stock` | filter | `false`, `$product_id`, `$quantity`, `$order` | Return true when your module took the units of a paid order from its own stock (vulocart-pro's warehouses); Free then leaves the product's count alone. Runs once per product and order. To take units later than payment, call `ProductStock::take_units()`, which asks this filter too |

### Other currencies

Prices are kept once, in the product's own currency. While a shopper's request runs in another one, `ProductService` hands out copies of the products with converted amounts, so code that reads a price from the product needs nothing special. `$product->original` is then the stored product.

- `VuloCart\Currency::for_product( $amount, $product, $is_price )` converts an amount kept elsewhere (a table, an option) for this product object. It changes nothing when the product was not converted.
- A cart is in one currency and is priced again when the shopper changes it, never while paying. An order keeps `exchange_rate`: how much of its currency one unit of the store currency was. `$order->in_store_currency( $amount )` divides by it; so must every query that adds up orders.
- Without a rate, nothing is converted. vulocart-pro's Multi-currency module supplies the rates.

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `vulocart_shopper_currency` | filter | `$currency` | The currency the present visitor buys in; the store's by default. Used only when it has a rate |
| `vulocart_currency_rate` | filter | `0.0`, `$code` | How much of a currency one unit of the store currency is worth |
| `vulocart_converted_price` | filter | `$price`, `$currency` | Round a converted price, to end in .99 for example. Prices only, not fees or coupons |
| `vulocart_product_in_currency` | filter | `$meta`, `$product`, `$from`, `$to` | Convert more amounts a module keeps in a product's meta |
| `vulocart_cart_line_in_currency` | filter | `$meta`, `$product`, `$price`, `$from`, `$to` | A cart line changes currency: convert the amounts in its meta, and the texts that show them with `CartItem::with_detail()`. The line is priced again afterwards |
| `vulocart_paypal_currencies` | filter | `string[]` | The currencies PayPal is offered for |
| `vulocart_paypal_config` | filter | `array $config` | What the checkout's PayPal button is loaded with: `client_id`, `currency`, `intent`, and optionally `user_id_token` |

## Emails to customers

Send an email to a customer with `VuloCart\Notifications\Mailer::send( $id, $to, $subject, $text, $args )`, not with `wp_mail()`. It then uses the store's sender address, the words the merchant wrote in the VuloMail plugin, and the look from vulocart-pro's Email Design. `$text` is plain text with an empty line between paragraphs. Optional `$args`: `html` (the same as HTML, without a frame), `order`, `name` (the recipient, when not the order's customer), `product` (a name), `link` (the next step, when it is not the last link in the text), `attachments`. `Mailer::button( $label, $url )` makes a button for `html`. For an email to the store itself, use `Mailer::to_store( $subject, $text, $to )`; the optional `$to` is one team member instead of the store's address.

Add your email to `vulocart_email_templates` under the same `$id`, and the merchant can change and switch it in VuloMail. In a template, `{text}` is the text you send. An email nobody changed is sent as you wrote it, so it stays translated.

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `vulocart_email_templates` | filter | `$emails` | The emails a merchant can change in VuloMail, by id: `title`, `when`, `group`, `about` (`name`, `order`, `product`, `link`: which tags work), `keep` (`text` or `link`: added again when the merchant deleted it), `required` (cannot be switched off), `setting` (the VuloCart setting that switches it) |
| `vulocart_email` | filter | `$email`, `$id`, `$args` | Change an email before it is sent (`to`, `subject`, `text`, `html`, `from_name`, `from_email`, `attachments`), or return null to not send it. Runs after the merchant's words are filled in. An `html` that is not a whole page gets a simple frame |

## What the buyer receives with an order

Every place a buyer sees an order (the order emails, the checkout's confirmation step, `GET /confirmation/{number}`, order tracking and the customer account) reads the same list of sections from `Notifications\OrderSections`. A section is `{ id, title, items: [ { label, value?, url? } ] }`: an item with a `url` is a link (a download), one with a `value` is a fact (a code, a date).

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `vulocart_order_sections` | filter | `$sections`, `$order`, `$context` | Add what a buyer receives: download links, gift card codes, booking details, license keys. `$context` is `confirmation` (thank-you page and order email), `tracking`, `account`, `payment_status`, `fulfillment_status` (status emails) or `downloads` (the resend email) |
| `vulocart_order_email_item_lines` | filter | `string[]`, `$order_item`, `$order`, `$context` | Plain-text lines printed under one line item in the order emails. Starts with the line's own `details` |
| `vulocart_download_served` | action | `$grant`, `$target` | A buyer's download is starting (Free's Downloads module) |
| `vulocart_digital_files` | filter | `$files`, `$product`, `$kind`, `$item` | The files a digital product delivers, each `{ key, name, ref }` with its own link for the buyer. The product's own file has the key `''`; other keys (40 characters at most) must never change. `$item` is the order line, or null for every file. Pro's Digital Files adds the others |
| `vulocart_resolve_download_file` | filter | `null`, `$ref` | Where a file reference that is neither a private file nor a URL leads: `{ type: 'url', url }` or `{ type: 'file', path, name }` (Pro's file storage) |
| `vulocart_delivered_digital_kinds` | filter | `string[]` | Which kinds of digital products Downloads delivers. Pro's Software Licensing adds `software` |
| `vulocart_download_file_ref` | filter | `$ref`, `$grant` | The file or URL a download link gives; the one from the time of purchase by default. An empty string stops it |

## Customer account

The `vulocart/account` block. Routes are in `classes/Customer/AccountRest.php`.

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `vulocart_account_tabs` | filter | `[{id, label, icon?}]`, `$user` | Add a tab to the account (Subscriptions, Bookings, Licenses...). Free has `orders`, `downloads` and `addresses`. `icon` is a name from `src/blocks/account/Icon.tsx` (`calendar`, `gift`, `key`, `repeat`...); a tab without one gets a folder |
| `vulocart_account_tab_{id}` | filter | `$sections`, `$user` | A tab's content, as sections (same shape as an order's), served by `GET /customer/me/account/{id}` |
| `window.vulocartAccountTabs[id]` | browser | `( { tab, client, customer } ) => ReactNode` | A richer screen for a tab instead of its sections. The page already shows the tab's label as a heading. To match the page use its classes: `vulocart-account-card`, `-list`, `-status is-good\|is-waiting\|is-bad\|is-off`, `-action`, `-primary wp-element-button`, `-empty`, `-error`. `client` is axios with the shopper's REST nonce. Set it before or after the account script loads: `( window.vulocartAccountTabs = window.vulocartAccountTabs \|\| {} ).subscriptions = render` |

## Storefront theming

How the shop and product pages take the active theme's design. See [STOREFRONT-BLOCKS](STOREFRONT-BLOCKS.md#theme-integration).

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `vulocart_template_path` | filter | `'vulocart'` | The folder, under the theme, that holds template overrides |
| `vulocart_locate_template` | filter | `$file`, `$name` | The file a storefront template resolves to (`''` when none exists) |
| `vulocart_classic_shop_wrapper` | filter | `'vulocart-classic'` or `''` | The class the shop and product page get under a classic theme. Return `''` to manage the width yourself |
| `vulocart_theme_styles_buttons` | filter | `bool` (the theme declares its own `styles.elements.button`) | Whether the theme's button design replaces the storefront's default buttons |
| `vulocart_theme_compat_slugs` | filter | `string[]`, most specific first | The theme names a `templates/compat/` file is looked up under |

## vulocart-pro hooks

| Hook | Type | Purpose |
|---|---|---|
| `vulocart_shipping_carriers` | filter | Register carriers for live rates and labels |
| `vulocart_pro_workflow_action_sources` | filter | Add workflow action classes |
| `vulocart_pro_mcp_tool_sources`, `vulocart_pro_mcp_resource_sources` | filter | Add MCP tool and resource classes |
| `vulocart_pro_address_autocomplete_provider` | filter | Supply an address lookup provider (default: none) |
| `vulocart_pro_document_store` | filter | Seller details printed on invoices and packing slips |
| `vulocart_pro_force_storefront_script` | filter | Load the Pro storefront script on a request that has no checkout block |
| `vulocart_sdk_config` | filter | The `GET /sdk/config` answer: a plugin turns its `features` on and sets `proActive` and `proSdkUrl` |
| `vulocart_pro_license_grace_period_days` | filter | Days a licence stays valid after a failed server check |
| `vulocart_stripe_tax_failed` | action | Stripe Tax could not be used and the built-in rates were applied |

## JavaScript filters

All are `@wordpress/hooks` filters (`addFilter( name, namespace, callback )`). Free reads them with `applyFilters()`. A filter only has an effect for the screens that apply it.

### Engine screens

Menus built on `EngineScreen` resolve their pages through `vulocart_{engine}_view`. The callback receives `( previousValue, { view, … } )` and returns the page for that `view`, or the previous value when it is not its view. When nothing answers, the screen shows a "module required" panel that explains which module or licence is missing.

| Filter | Screen |
|---|---|
| `vulocart_ai_view` | AI. With `layout: 'card'` each module returns its card |
| `vulocart_fulfillment_view` | Shipment |
| `vulocart_inventory_view` | Inventory tabs |
| `vulocart_marketing_view` | Marketing |
| `vulocart_orders_view` | Extra order views (for example Subscriptions) |
| `vulocart_workflows_view` | Workflows |
| `vulocart_analytics_view` | Insights section of the Dashboard |
| `vulocart_products_extra_view`, `vulocart_customers_extra_view` | Views only a third party module knows (`&view=…`) |
| `vulocart_inventory_overview` | Extra panels on the Inventory overview |

### Product screens

| Filter | Purpose |
|---|---|
| `vulocart_product_edit_sections` | Cards appended to the center column of the product editor. Receives `{ id, type, subtype, shippable }` |
| `vulocart_product_save_problems` | Cards that keep their own data return `{message, target?}[]`; the first one stops the product save |
| `vulocart_product_after_save` | Cards return promises (resolving to an error message or null) that save their data once the product has an id `{ id, isNew }` |
| `vulocart_product_preview` | Parts of the editor's live preview a module supplies: `{ media?, badge?, body? }`. Receives `{ id, type, subtype, currency, images }` |
| `vulocart_product_checklist` | Setup progress items (`{key, label, desc, done}`); a module may adjust them. Receives `{ id, type, subtype }` |
| `vulocart_product_type_details` | A module's own card in place of the type's details card, or null for the standard fields. Receives `{ id, type, subtype, details, isNew, onChange }`; `onChange` merges a patch into the saved `type_details`. Pro's Bookings answers it for the Booking type; without it, VuloCart shows a sample of that card |
| `vulocart_product_type_details_after` | Cards placed directly under the type's own details card (Booking Details), for settings that belong with it. Receives `{ id, type, subtype, onDirty }`; `id` is null on a new product. A card that keeps its own data calls `onDirty()` on an edit and saves on `vulocart_product_after_save` |
| `vulocart_product_type_detail_field` | A module's own input for one field of the type's details card, or null for the plain one. Receives `{ field, type, subtype, value, prices, onChange }` (Pro's product list of a bundle, and its files of a digital product) |
| `vulocart_product_pending_sections` | Descriptors of "coming" sections shown as notices |
| `vulocart_product_variants_section` | The Variants card's body (single winner). The Product Variants module's editor (`modules/ProductVariants/src/`) answers it while the module is on |
| `vulocart_product_pricing_section`, `vulocart_product_inventory_section` | Content inside the pricing and inventory cards |
| `vulocart_product_organization_fields` | Extra fields in the Organization card |
| `vulocart_product_price_types` | Price types the editor offers |
| `vulocart_product_ai_button` | An AI button beside a field |
| `vulocart_product_add_prefill` | Quick-start options above a new product (AI draft, saved templates) |
| `vulocart_product_more_actions` | Items in the editor's "…" menu |
| `vulocart_product_list_buttons`, `vulocart_product_list_overlay`, `vulocart_product_row_action_items` | Buttons, overlays and row actions on the product list |

### Orders, customers and settings

| Filter | Purpose |
|---|---|
| `vulocart_order_edit_main_sections`, `vulocart_order_edit_sections` | Cards in the main and side columns of the order screen. Receives `{ id }` |
| `vulocart_order_bulk_actions` | Bulk actions of the orders list: `{ label, value, onApply( ids, reload ) }` |
| `vulocart_customer_detail_sections` | Cards on the customer page. Receives `{ id, customer }` |
| `vulocart_settings_context` | Add settings tabs (a `require.context`) |
| `vulocart_reports_views` | Add a view to VuloCart → Reports (`{ id, label, description, render }`), next to the sales report |
| `vulocart_settings_after` | A module's own card at the end of a settings tab. Receives `{ settingId }` (Pro's file storage) |
| `vulocart_download_file_sources` | More places the file of a digital product can come from, beside Upload file. Receives `{ value, onChange }` |
| `vulocart_settings_fields` | Add fields to a settings panel. Receives `{ settingId }`. What a field shows before it is saved comes from the PHP filter `vulocart_settings_defaults` |
| `vulocart_settings_panel_licensing`, `vulocart_settings_panel_shipping-zones`, `vulocart_settings_panel_shipping-packaging` | Replace the content of those tabs with a component |
| `vulocart_shipping_rates` | The zone rates under the flat rate on the Shipping rates tab. The Shipping module's `RatesPage` answers it while the module is on |
| `vulocart_checkout_states` | Add states or regions for a country in the checkout address form |

## The checkout registry

`window.vulocartCheckoutEngine` exposes `registerCheckoutStep`, `registerCheckoutStepExtension`, `registerOrderPlacedHandler`, `registerPaymentMethodRenderer`, `mount` and `unmount`. See [CHECKOUT-ENGINE](CHECKOUT-ENGINE.md).

## Recipes

**Add a module from your own plugin**

```php
add_filter( 'vulocart_module_sources', function ( $sources ) {
	$sources[] = array(
		'path'      => plugin_dir_path( __FILE__ ) . 'modules/',
		'namespace' => 'MyPlugin',
	);
	return $sources;
} );
```

Put `modules/Wishlist/Module.php` (class `MyPlugin\Wishlist\Module`) there and add a card with the id `wishlist` to the Modules screen.

**Change the order total**

```php
add_filter( 'vulocart_order_total', function ( $total, $context ) {
	return max( 0, $total - my_discount_for( $context['cart_token'] ) );
}, 10, 2 );
```

**Show a custom page for `?page=products&view=suppliers`**

```js
addFilter( 'vulocart_products_extra_view', 'my-plugin/suppliers', ( previous, { view } ) =>
	'suppliers' === view ? <SuppliersPage /> : previous
);
```
