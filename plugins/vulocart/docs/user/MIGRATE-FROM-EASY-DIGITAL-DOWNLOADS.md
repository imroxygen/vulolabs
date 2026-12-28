# Move from Easy Digital Downloads

## What it does

If Easy Digital Downloads (EDD) 3.0 or later is active on the same site, VuloCart can copy your store in one click: categories, tags, products with their files and price options, bundles, discount codes, customers and past orders. EDD itself is only read, never changed, so your store keeps running on EDD until you decide to switch.

## Why it matters

Past buyers get download links in VuloCart for what they bought, so they do not lose their files when you switch. Your sales history and customer list come with you too.

## Before you start

- **Running subscriptions and license keys stay with EDD.** They belong to EDD's paid extensions (Recurring Payments, Software Licensing) and cannot be moved. The migration card tells you how many there are. Keep EDD active until the subscriptions have ended, and for as long as your software checks its license keys through EDD.
- **Currency**: under **VuloCart → Settings**, set the same currency as in EDD. Products are copied with EDD's prices as they are.
- **Prices include tax**: under **Settings → Shipping & Tax**, match EDD's setting.

The card warns you when the currency or the tax setting differs.

## How to use it

1. Keep EDD active and install and activate VuloCart.
2. Check that these modules are on under **Settings → Modules**: Orders, Customers, Coupons and **Downloads**. Without Downloads, past buyers get no links.
3. If you sell bundles, subscriptions or products with several files and you have VuloCart Pro, also turn on **Bundles**, **Recurring Billing** and **Digital Files** first.
4. Go to **VuloCart → Dashboard**. The **Bring your Easy Digital Downloads store into VuloCart** card lists what it found.
5. Click **Migrate now** and keep the page open until it finishes.
6. Read **Things to check**. It names every product, code or order that did not carry over exactly.
7. Open a few products and orders, and try a download link.
8. Put VuloCart's shop, cart and checkout blocks on your pages ([CHECKOUT](CHECKOUT.md)).
9. When you are ready, click **Deactivate Easy Digital Downloads** on the card. EDD's data and files stay where they are.

**Running it again is safe.** What was migrated before is skipped, so you can click **Migrate now** again after taking more orders in EDD, or **Continue** if a run stopped.

## What carries over

| From EDD | In VuloCart |
|---|---|
| **Categories** and **tags** | Categories, with their parents, and tags |
| **Products** | Digital downloads: title, slug, description, excerpt, SKU, price, image, categories, tags, featured flag, download limit, and whether the product is taxed. Published products stay published; the rest become drafts |
| **Price options** | Prices of the product, with their names and the default one |
| **Files** | The file stays in EDD's protected folder, and VuloCart sends it to buyers without showing its address. Do not delete the `uploads/edd` folder |
| **Bundles** | Bundles. Selling them needs VuloCart Pro's **Bundles** module; until it is on they are drafts |
| **Recurring prices** | Subscriptions, or payment plans when the number of payments is limited, with the free trial. Selling them needs VuloCart Pro's **Recurring Billing** module; until it is on the product is a draft |
| **Discount codes** | Coupons: code, percentage or fixed amount, minimum amount, usage limit, how often it was used, end date, products and categories |
| **Customers** | Customers, linked to the same WordPress user, with their complete addresses |
| **Orders** | Orders with their date, lines, fees, discounts, tax, total, refunds, payment method and transaction id. The order screen shows the EDD order number. Paid orders give their buyers download links; who bought a bundle gets the files of everything in it, also without VuloCart Pro |

| EDD status | VuloCart payment | VuloCart fulfillment | Download links |
|---|---|---|---|
| Pending, Processing | Pending | Pending | No |
| Completed, Renewal | Paid | Completed | Yes |
| Partially refunded | Paid, with the amount refunded | Completed | Yes, except for the refunded products |
| Refunded | Refunded | Completed | No |
| Revoked | Paid | Cancelled | No |
| On hold (a disputed payment) | Paid | Processing | No |
| Failed | Failed | Cancelled | No |

Orders made in EDD's test mode, abandoned orders and orders in the trash are not copied.

## What does not carry over

- **Running subscriptions and license keys** (see *Before you start*).
- **Old addresses**: EDD's product pages are at `/downloads/product-name`, VuloCart's have their own address. Add redirects if other sites link to yours. Download links in old EDD emails work only while EDD is active.
- **How often a file was downloaded**: every buyer starts again at zero, so a download limit counts anew.
- **Several files**: all are copied, but buyers get only the first unless VuloCart Pro's **Digital Files** module is on.
- **Files in cloud storage** added through an EDD extension (Amazon S3, Dropbox) must be added again in VuloCart, unless the file has a normal web address.
- **Formatting, images and embeds in descriptions**: descriptions come over as plain text.
- **Receipt notes** and **sign-up fees**.
- **Bundles with different products for each price option**: new buyers get all of them. Past buyers get what they paid for.
- **Discount rules** VuloCart does not have: excluded products or categories, once per customer, and a start date. A code that starts later is copied turned off.
- **Tax rates, payment settings and emails**: set them up in VuloCart ([SHIPPING-AND-TAX](SHIPPING-AND-TAX.md), [PAYMENTS](PAYMENTS.md)).

## Related

- [GETTING-STARTED](GETTING-STARTED.md): set up the rest of your store.
- [PRODUCTS](PRODUCTS.md), [ORDERS](ORDERS.md), [CUSTOMERS](CUSTOMERS.md), [COUPONS](COUPONS.md).
- [MIGRATE-FROM-WOOCOMMERCE](MIGRATE-FROM-WOOCOMMERCE.md): the same for a WooCommerce store.
