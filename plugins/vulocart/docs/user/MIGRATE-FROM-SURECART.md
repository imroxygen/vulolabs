# Move from SureCart

## What it does

If SureCart is active on the same site and connected to your account, VuloCart can copy your store in one click: collections, products with their prices, variants, images and files, bundles, discount codes, customers and past orders. SureCart itself is only read, never changed.

SureCart keeps your store on its own servers. The migration therefore also **downloads your images and product files to your site**, so they no longer depend on your SureCart account.

## Before you start

- **Running subscriptions stay with SureCart**, which goes on charging them. The migration card tells you how many there are. Keep SureCart active until they have ended, so your customers can manage them.
- **License keys stay with SureCart** too. Keep your account for as long as your software checks its keys there.
- **Disk space**: your site needs room for all your product files.
- **Currency** and **Prices include tax** must match SureCart's settings. The card warns you when they differ.

## How to use it

1. Keep SureCart active and connected, and install and activate VuloCart.
2. Check that these modules are on under **Settings → Modules**: Orders, Customers, Coupons and **Downloads**; also **Product Variants** if your physical products have options. Without Downloads, your product files are not copied and past buyers get no links.
3. If you sell bundles, subscriptions or products with several files and you have VuloCart Pro, also turn on **Bundles**, **Recurring Billing** and **Digital Files** first.
4. Go to **VuloCart → Dashboard**. The **Bring your SureCart store into VuloCart** card lists what it found. The numbers are refreshed every 10 minutes.
5. Click **Migrate now** and keep the page open. Big product files take the longest.
6. If something could not be migrated, click **Migrate now** again. It goes on where it stopped.
7. Read **Things to check**, and open a few products and orders.
8. Put VuloCart's shop, cart and checkout blocks on your pages ([CHECKOUT](CHECKOUT.md)).
9. When you are ready, click **Deactivate SureCart** on the card. Your SureCart account stays as it is.

**An order waits for its files.** If a product file could not be downloaded, orders with that product are not migrated yet, so that no buyer ends up without a link. They follow as soon as the file is there.

## What carries over

| From SureCart | In VuloCart |
|---|---|
| **Collections** | Categories |
| **Products** | Physical products when they need shipping, else digital downloads: name, slug, description, SKU, images, stock, weight, collections, and whether the product is taxed. Archived products and drafts become drafts |
| **Prices** | Prices with their names. A price with a struck-through one becomes a regular price with a sale price. Archived prices are left out |
| **Variants** | Of physical products: options and variants with price, stock and SKU. Of digital products: one price for each variant, with its own files |
| **Files** | Stored in VuloCart's private folder on your site; only buyers can download them |
| **Bundles** | Bundles. Selling them needs VuloCart Pro's **Bundles** module; until it is on they are drafts |
| **Recurring prices** | Subscriptions, or payment plans when the number of payments is limited, with the free trial. Selling them needs VuloCart Pro's **Recurring Billing** module; until it is on the product is a draft |
| **Discount codes** | Coupons: code, percentage or fixed amount, minimum amount, usage limit, how often it was used, end date and products |
| **Customers** | Customers, linked to the same WordPress user, with their addresses |
| **Orders** | Orders with their date, lines, fees, discount, shipping, tax, total, refunds, payment method and transaction id. The order screen shows the SureCart order number. Paid orders give their buyers download links, except for products whose access was revoked and for refunded orders |

Test-mode orders and customers, and carts that were never ordered, are not copied.

## What does not carry over

- **Running subscriptions and license keys** (see *Before you start*).
- **Pay what you want**: the product gets the suggested price. Without one it becomes a draft, so nobody gets it for free.
- **Setup fees**, and package dimensions.
- **A discount code for one customer** is copied turned off, because VuloCart coupons work for everyone. A maximum spend, a limit per customer and a number of months are left out.
- **Pictures of single variants**.
- **Files of physical products**: only digital products deliver files.
- **Types of files your site does not allow**: put them in a ZIP file and add them in VuloCart.
- **Formatting and images in descriptions**: descriptions come over as plain text.
- **Tax, shipping and payment settings, affiliates, upsells and reviews**: set them up in VuloCart.

## Related

- [GETTING-STARTED](GETTING-STARTED.md): set up the rest of your store.
- [PRODUCTS](PRODUCTS.md), [ORDERS](ORDERS.md), [CUSTOMERS](CUSTOMERS.md), [COUPONS](COUPONS.md).
- [MIGRATE-FROM-EASY-DIGITAL-DOWNLOADS](MIGRATE-FROM-EASY-DIGITAL-DOWNLOADS.md), [MIGRATE-FROM-WOOCOMMERCE](MIGRATE-FROM-WOOCOMMERCE.md): the same for other stores.
