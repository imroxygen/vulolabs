# Move from WooCommerce

## What it does

If WooCommerce is active on the same site, VuloCart can copy your store into VuloCart in one click: categories, tags, brands, products with their variations, coupons, customers with their addresses, and past orders. WooCommerce itself is only read, never changed, so your store keeps running on WooCommerce until you decide to switch.

## Why it matters

Your order history, customer list and best sellers come with you, so the Dashboard, Reports and customer pages are full from day one, and returning customers keep their saved addresses. You do not need to re-type a catalog or export and import CSV files.

## How to use it

1. Keep WooCommerce active and install and activate VuloCart.
2. Check two settings first, or prices will be wrong. The migration card warns you when either one differs from WooCommerce:
   - **Currency**: under **VuloCart → Settings**, set the same currency as WooCommerce. Products are copied with WooCommerce's prices as they are.
   - **Prices include tax**: under **Settings → Shipping & Tax**, match WooCommerce's "Prices entered with tax" setting.
3. Turn on the modules for what you want to bring over (**Settings → Modules**): Orders, Customers and Coupons are on in a new store; turn on **Product Variants** for variable products and **Downloads** for downloadable ones.
4. Go to **VuloCart → Dashboard**. The **Bring your WooCommerce store into VuloCart** card lists how many categories, tags, brands, products, coupons, customers and orders it found.
5. Click **Migrate now**. A bar shows the progress, step by step. Keep the page open until it finishes; a large store can take a few minutes.
6. Read the result. **Things to check** lists what did not carry over exactly (see below), each with the product, coupon or order it concerns. **Could not be migrated** lists anything that failed.
7. Check a few products, a variable product, a coupon and some orders in VuloCart.
8. Put VuloCart's shop, cart and checkout blocks on your pages ([CHECKOUT](CHECKOUT.md)).
9. When you are ready, click **Deactivate WooCommerce** on the card. WooCommerce's data stays in the database, and you can activate it again under **Plugins**.

**Running it again is safe.** Whatever was migrated before is skipped, so you can click **Migrate now** again after adding products or taking orders in WooCommerce, or click **Continue** if a run stopped (for example when the connection dropped). Nothing is copied twice.

## What carries over

| From WooCommerce | In VuloCart |
|---|---|
| **Categories**, with their parents and descriptions | Categories. A category VuloCart already has (same slug) is reused. WooCommerce's *Uncategorized* is not copied |
| **Tags**, **Brands** (WooCommerce 9.6 and later) | Tags, Brands |
| **Simple products** | Physical products: title, slug (so the URL stays the same where it is free), SKU, regular and sale price, stock, stock status, featured flag, catalog visibility, categories, tags, brand, image and gallery, weight and dimensions (converted to kg and inches), shipping class, tax status and tax class. Published products stay published; drafts, pending and private ones become drafts |
| **Downloadable products** | Digital downloads with the file, download limit and expiry |
| **Variable products** | Physical products with options: every attribute used for variations becomes an option, every variation a variant with its price, sale price, stock, SKU, weight and image. A variation set to *Any* value fills every combination with that value. Combinations with no variation are turned off. The default variation is kept |
| **Coupons** | Coupons: code, percentage or fixed amount, minimum spend, usage limit, how often it was used, expiry date, *Individual use only*, and the products and categories it is limited to |
| **Customers** (registered accounts) | Customers, linked to the same WordPress user, with their billing and shipping addresses in the address book. Guests become customers with their orders |
| **Orders** | Orders with their date, lines, fees, coupons, shipping, tax, total, refunds, payment method, transaction id and addresses; the customer's note is kept with the order's data. The order screen shows the WooCommerce order number next to the date. The status maps as below. Paid orders give their buyers download links again for digital products |

| WooCommerce status | VuloCart payment | VuloCart fulfillment |
|---|---|---|
| Pending payment, On hold | Pending | Pending |
| Processing | Paid | Processing |
| Completed | Paid | Completed |
| Cancelled | Pending | Cancelled |
| Refunded | Refunded | Completed |
| Failed | Failed | Cancelled |

WooCommerce checkout drafts (baskets never placed) are not copied.

## What does not carry over

Each of these is listed under **Things to check** for the record it concerns.

- **Grouped and external products**, and product types added by other plugins (subscriptions, bundles, bookings): VuloCart Free has no equivalent, so they are left out.
- **Virtual products** that are not downloadable come over as physical products, so the checkout asks for shipping; change their type in VuloCart.
- **Descriptions** come over as plain text with their paragraphs and lines. Formatting, images, tables and embeds inside a description are dropped.
- **Sales**: a sale that has not started yet is left out, and a sale with an end date keeps its price with no end date (VuloCart has no scheduled sales).
- **Downloads**: all files of a product are copied, but buyers get only the first one unless VuloCart Pro's **Digital Files** module is on.
- **Variable products** with more than 3 attributes or 250 combinations, or while the Product Variants module is off, come over without their options, at the lowest variation price. Stock counted for all variations together (on the parent product) must be set per variant.
- **Coupon rules** VuloCart does not have: excluded products or categories, maximum spend, free shipping, allowed emails, a limit per customer, a limit of items, excluding sale items. *Fixed product discount* coupons take their amount off once per order.
- **Order numbers**: VuloCart gives each order its own number (`VC-000123`). The order screen shows the WooCommerce number next to it ("WooCommerce order #1234"), but order lists and searches use VuloCart's. Order notes, and the stock already taken by old orders, are not copied; VuloCart takes the stock from WooCommerce as it is now.
- **Tax rates, shipping zones and payment settings** are not copied: set them up in VuloCart ([SHIPPING-AND-TAX](SHIPPING-AND-TAX.md), [PAYMENTS](PAYMENTS.md)).
- **Customer passwords** stay as they are: customers keep signing in with their WordPress account.

## Related

- [GETTING-STARTED](GETTING-STARTED.md): set up the rest of your store.
- [PRODUCTS](PRODUCTS.md): edit what was migrated.
- [ORDERS](ORDERS.md), [CUSTOMERS](CUSTOMERS.md), [COUPONS](COUPONS.md).
