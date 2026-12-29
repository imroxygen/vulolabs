=== VuloCart ===
Contributors: vulolabs
Tags: ecommerce, commerce, headless commerce, rest api, cart
Donate link: https://vulolabs.com/donate/?utm_source=wporg&utm_medium=plugindescription&utm_campaign=vulocartwporg
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI-native, API-first commerce engine - products, cart, checkout, orders and payments, as a headless-ready REST core for WordPress.

== Description ==

VuloCart is a commerce engine built around its own REST API (`vulocart/v1`): products, cart, checkout, orders, shipping, taxes, payments and customers, usable from WordPress admin, a storefront theme, blocks, or any other client. It needs no other VuloLabs product to install, activate, or use.

= What's included =

* **Physical products and digital downloads**: stock, weights and dimensions; downloads delivered by secure links after payment.
* **Variable products**: up to 3 options (size, colour) and 250 variants, each with its own price, sale price, stock, SKU, weight and image, with an option picker on the product page.
* **Checkout** as blocks or on any website: customer, address, shipping, payment and review steps, guest checkout.
* **Payments**: Stripe and PayPal card payments, bank transfer, cash on delivery and manual payment.
* **Coupons**: percentage or fixed codes with a minimum order, usage limit and expiry date, limited to some products or categories if you like; up to five codes per order.
* **Move from WooCommerce**: copy categories, products with their variations, coupons, customers and past orders from WooCommerce on the same site in one click.
* **Move from Easy Digital Downloads**: copy products with their files and price options, discount codes, customers and past orders. Past buyers get their download links in VuloCart.
* **Move from SureCart**: copy products with their images and files, discount codes, customers and past orders from SureCart's servers to your own site.
* **Shipping zones**: rates by country and region, by weight, with free shipping above an order total, and a flat rate everywhere else.
* **Taxes**: rates by country, state and postcode, tax classes, stacked taxes, tax-inclusive prices and ready-made sets.
* **Orders and customers**: payment and fulfillment status, refunds, manual orders, customer records and notes.
* **Reports**: how your sales changed for any dates, why, and what to act on, such as products about to sell out, with returning customers, coupons, payment methods and CSV export.
* **Product reviews** with moderation, and a REST API for everything.
* **Privacy**: customer data is included in WordPress's personal data export and erase tools, with suggested privacy policy text.

== Installation ==

1. Install and activate VuloCart.
2. Follow the setup wizard: it sets your currency, payments, shipping and tax, and creates your Shop, Cart, Checkout and My account pages.
3. Add your products.

== Frequently Asked Questions ==

= Does VuloCart require WooCommerce? =

No. VuloCart is its own commerce engine with its own database tables and REST API.

= Can I move my WooCommerce store to VuloCart? =

Yes. With WooCommerce still active, the VuloCart Dashboard offers to copy your categories, tags, brands, products (with variations), coupons, customers with their addresses, and orders. WooCommerce's data is only read, never changed, and running it again skips what was already copied. Anything that does not carry over exactly, such as grouped products or coupon rules VuloCart does not have, is listed for you to check. Once you are happy, the same card can deactivate WooCommerce.

= Can I move my Easy Digital Downloads store to VuloCart? =

Yes, from Easy Digital Downloads 3.0. The same card copies your categories, tags, products with their files and price options, discount codes, customers and orders, and gives past buyers download links in VuloCart. Running subscriptions and license keys belong to that plugin's paid extensions and cannot be moved; the card tells you if you have any, so you can keep the plugin active for them.

= Can I use VuloCart headless? =

Yes. Every feature is available over the `vulocart/v1` REST API, so it can drive a separate frontend or app.

= Does VuloCart take a fee from my sales? =

No. VuloCart adds no fee of its own. Stripe and PayPal charge their usual fees on your own account.

= Is everything listed above free? =

Yes. VuloCart Pro is a separate plugin for stores that need more: other product types (subscriptions, bookings, memberships, bundles and more), gift cards, pricing rules, abandoned checkout recovery, upsells, live carrier rates and labels, and deeper analytics. You don't need it to run a store.

= Can a customer check out without an account? =

Yes. Guest checkout is on by default. A customer who signs in sees their orders and downloads on the account page.

= What happens to customer data when someone asks to be erased? =

Tools → Erase Personal Data removes their customer record, saved addresses, notes, unfinished checkouts, and their name and email on reviews. Orders are kept for your sales records; a developer can turn on anonymising finished orders with the `vulocart_privacy_erase_order_data` filter.

= What happens to my data if I delete VuloCart? =

It is kept, so reinstalling picks up where you left off. To remove it, choose "Delete everything" under Settings → Advanced → Uninstall before you delete the plugin. That removes products, orders, customers, coupons, settings and private download files. The pages VuloCart created stay in your Pages list, and VuloCart Pro keeps its own data.

== External services ==

= Usage diagnostics (optional) =

With your opt-in, we share basic diagnostics (site name and URL, admin name/email, active/inactive plugins, theme, PHP/WP/DB version, server and hosting type, WordPress folder path) with VuloCloud (VuloLabs) to improve VuloCart. No customer, order or payment data is collected. Nothing is sent without consent. Deleting the plugin removes this connection and its stored tokens, whatever you chose under Settings → Advanced for your store's own data.

* Service: VuloCloud (operated by VuloLabs) - [Terms](https://vulolabs.com/terms/) | [Privacy Policy](https://vulolabs.com/privacy/)

= AI features (optional) =

VuloCart's AI features (AI Engine, and AI-assisted fields elsewhere in the admin) connect to **VuloCloud**, an AI gateway operated by VuloLabs (this plugin's author) at store.vulolabs.com. This connection is only made if you explicitly connect your site under Settings → Integrations; until then, these features send nothing.

Connecting sends your site's domain to VuloCloud and receives back a site id and secret, stored encrypted on your site; no AI provider or API key is stored locally. After connecting, each AI feature you use sends that feature's prompt text (which can include product, order or customer data you are asking it to act on) to VuloCloud, which forwards it to an AI provider and returns the result; VuloCloud also tracks the AI credits your connected account has used. Disconnecting (Settings → Integrations) revokes the credential on VuloCloud and deletes it from your site.

This service is provided by VuloLabs: [Terms](https://vulolabs.com/terms/), [Privacy Policy](https://vulolabs.com/privacy/).

= Stripe and PayPal (optional) =

**Stripe** (card payments) is used only if you turn on Stripe and enter your own Stripe API keys under Settings → Payments. On the checkout page, the card form loads Stripe.js from js.stripe.com, and the card details go from the shopper's browser straight to Stripe; they never reach your site. When an order is paid, your site sends Stripe the amount, currency, order id, a description and the buyer's email (for the receipt), and receives the payment's status. Refunds and captures you make in the admin are sent to Stripe as well, and Stripe sends payment events back to your site's webhook URL. This service is provided by Stripe, Inc.: [Services Agreement](https://stripe.com/legal/ssa), [Privacy Policy](https://stripe.com/privacy).

**PayPal** is used only if you turn on PayPal and enter your own PayPal REST app credentials under Settings → Payments. On the checkout page, the PayPal buttons are loaded from www.paypal.com, and the shopper signs in and approves the payment with PayPal directly. Your site sends PayPal the order amount, currency and order id, and receives the payment's status. Refunds, captures and voids you make in the admin are sent to PayPal as well, and PayPal sends payment events back to your site's webhook URL, which your site asks PayPal to verify. This service is provided by PayPal: [User Agreement](https://www.paypal.com/us/legalhub/useragreement-full), [Privacy Statement](https://www.paypal.com/us/legalhub/privacy-full).

== Source Code ==

The admin app, storefront blocks and SDK under `assets/js/` (`index.js`, `vendors.js`, `storefront.js`, `vulocart-sdk.js`) are compiled with webpack and esbuild. Their human-readable source - everything under `src/` and `packages/sdk/src/`, plus the build files `webpack.config.js` and `packages/sdk/build.mjs` - is public:

[Source](https://github.com/vulolabs/vulolabs/tree/main/plugins/vulocart) | [Developer docs](https://github.com/vulolabs/vulolabs/tree/main/plugins/vulocart/docs/developer) | [User docs](https://github.com/vulolabs/vulolabs/tree/main/plugins/vulocart/docs/user)

== Screenshots ==

1. The VuloCart dashboard: today's takings, what needs doing and the latest orders
2. Products, with type, stock, category and price in one list
3. Orders, filtered by status and payment
4. The shop page, taking its colours, fonts and page width from the active theme
5. A product page, with gallery, price, stock and add to cart
6. The cart, with quantity steppers and an order summary
7. Checkout: customer, address, shipping and payment in four steps

== Changelog ==

= 1.0.0 - 2026-12-28 =
* Added - First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
