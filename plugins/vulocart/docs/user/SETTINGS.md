# Settings

## What it does

**VuloCart → Settings** holds every option of the store. Settings **save as you change them**: there is no Save button. A small message confirms each save.

You can also find any setting from the **search box** in the header: it searches tabs, settings and modules.

## The tabs

| Tab | What it covers | Guide |
|---|---|---|
| **General** | Store currency and how prices are written, where you sell and ship, store location, "Start with What are you selling?", inventory, product listing layout | below |
| **Checkout** | How checkout opens, steps and fields, phone number, guest checkout, terms, carts | [CHECKOUT](CHECKOUT.md) |
| **Payments** | Stripe, PayPal, manual payment, bank transfer, cash on delivery, when the card is charged | [PAYMENTS](PAYMENTS.md) |
| **Shipping & Tax** | Shipping rates (flat rate and zone rates), zones, tax rates, tax classes, tax settings (Pro adds Packages) | [SHIPPING-AND-TAX](SHIPPING-AND-TAX.md) |
| **Integrations** | Order emails, emails to you, VuloMail, MCP, VuloCloud AI | below |
| **Advanced** | Logs, and what happens to your data when VuloCart is deleted | below |
| **Modules** | Switch features on and off | [MODULES](MODULES.md) |
| **Licensing** | Activate VuloCart Pro (only when Pro is installed) | Pro guide |

## General

### Store

| Setting | What it does |
|---|---|
| **Store currency** | New products are priced in it. A product can still use its own currency. Letting shoppers choose a currency is part of VuloCart Pro (**Multi-currency**) |
| **Currency position** | Where the symbol goes: *As the site language writes it* (the default), *Left* ($99.99), *Right* (99.99$), *Left with space* ($ 99.99) or *Right with space* (99.99 $) |
| **Thousand separator** | What goes between groups of thousands, e.g. "," in 1,000. Leave empty to follow the site language |
| **Decimal separator** | What goes before the cents, e.g. "." in 9.99. Leave empty to follow the site language |

These apply to prices in the shop, cart, checkout, order emails and the admin.

### Where you sell

| Setting | What it does |
|---|---|
| **Sell to** | *All countries* (the default), *Only these countries* or *All countries except…*. It follows the billing address |
| **Countries you sell to** / **Countries you do not sell to** | The list for the choice above. An empty "only these" list means every country |
| **Ship to** | *The countries you sell to* (the default), *All countries* or *Only these countries*. It follows the shipping address |
| **Countries you ship to** | The list when you ship only to some countries |

Checkout offers only these countries, and an order from any other country is refused, even when it comes from outside the checkout page. The shipping limit applies only to orders with something to ship.

### Store location

Your **Address**, **City**, **Postcode / ZIP**, **Country** and **State / region**: where you sell from. Tax uses it when it is based on the store address, and when an order has no address yet. For the state or region, enter the code your tax rates use, for example CA or NY.

### Adding products

| Setting | What it does |
|---|---|
| **Start with "What are you selling?"** | When you add a product, start on the "What are you selling?" screen. Turn off to pick the type on the product page |

### Inventory

| Setting | What it does |
|---|---|
| **Low stock threshold** | Quantity at or below which a stock-tracked product counts as low stock (default 5). The Dashboard and Inventory warn about it, and so does the low stock email (see **Integrations → Email**) |
| **Hide sold-out products from the shop** | Sold-out products leave the shop and related-product lists. Their own page still opens, so links keep working |

### Product listing

| Setting | What it does |
|---|---|
| **Listing template** | How your catalog looks in the shop: *Grid* (image cards, a good default), *Compact* (small tiles, best for large catalogs), *List* (one row per product with a short description) or *Showcase* (large image-first cards). A single page can override it in the block settings |
| **Columns on wide screens** | 2 to 5 products side by side. Smaller screens show fewer automatically; the List layout ignores this |

## Integrations

### Email

| Setting | What it does |
|---|---|
| **Order confirmation email** | Emails the buyer right after they place an order |
| **Order status update email** | Emails the buyer whenever you change their order's status |
| **From address** | The address order emails come from. Leave blank to use your site's default mail sender; on a site without a real domain (such as `localhost`), where that sender is no valid address, your site's admin email is used. With VuloCart Pro you give all emails your own look under **VuloCart → Emails** |
| **Emails to you** | Emails for you rather than the buyer. **New order**: each order once it is paid, or placed with an offline method such as bank transfer. **Low stock**: when a product drops to the low stock threshold. **Out of stock**: when it sells out. All three are on by default |
| **Send them to** | One or more addresses, separated by commas. Leave blank to use the site's admin email |

### VuloMail

VuloMail is our free email plugin. With it you change the words of each email to your customers, switch emails off, and see in a log whether they were sent. The button here installs or activates it. Once it is active, the button opens the list of your emails.

- `{text}` in an email stands for VuloCart's own text with the details. Write what you like before and after it.
- An email you did not change keeps VuloCart's words, in the language of your site.
- Without VuloMail your store sends the same emails in VuloCart's own words.

### MCP

| Setting | What it does |
|---|---|
| **MCP API key** | The secret an MCP client (an AI assistant that works with your store) sends to log in. The field is locked until the **MCP** module is switched on. The MCP server itself comes with VuloCart Pro |

### VuloCloud AI

Connect your site to VuloCloud to use AI features. See [AI](AI.md).

## Advanced

**Logs**

Recent errors recorded by VuloCart. Read this first when something goes wrong.

| Setting | What it does |
|---|---|
| **What to record** | **Basic** records the usual messages and errors. **Advanced** adds detailed output from every module, so the log grows quickly: use it only while you look into a problem |

Logs are kept for 30 days in `wp-content/uploads/vulolabs-logs/vulocart/`, in a folder protected from the web.

**Uninstall**

| Setting | What it does |
|---|---|
| **When VuloCart is deleted** | **Keep data** (the default) leaves everything in place, so reinstalling picks up where you left off. **Delete everything** removes products, orders, customers, coupons, settings and private download files for good. The pages VuloCart created, and VuloCart Pro's own data, stay either way |

## Related

- [MODULES](MODULES.md), [GETTING-STARTED](GETTING-STARTED.md)
