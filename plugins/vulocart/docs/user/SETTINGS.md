# Settings

## What it does

**VuloCart → Settings** holds every option of the store. Settings **save as you change them**: there is no Save button. A small message confirms each save.

You can also find any setting from the **search box** in the header: it searches tabs, settings and modules.

## The tabs

| Tab | What it covers | Guide |
|---|---|---|
| **General** | Store currency, "Start with What are you selling?", low stock threshold, product listing layout | below |
| **Checkout** | How checkout opens, steps and fields, phone number, guest checkout, terms, carts | [CHECKOUT](CHECKOUT.md) |
| **Payments** | Manual payment, bank transfer, cash on delivery, capture mode | [PAYMENTS](PAYMENTS.md) |
| **Shipping & Tax** | Shipping rates (flat rate and zone rates), zones, tax rates, tax classes, tax settings (Pro adds Packaging) | [SHIPPING-AND-TAX](SHIPPING-AND-TAX.md) |
| **Integrations** | Order emails, MCP, VuloCloud AI | below |
| **Advanced** | Logging switch and the Debug log | below |
| **Modules** | Switch features on and off | [MODULES](MODULES.md) |
| **Licensing** | Activate VuloCart Pro (only when Pro is installed) | Pro guide |

## General

### Defaults

| Setting | What it does |
|---|---|
| **Store currency** | The ISO 4217 code (USD, EUR, GBP, INR…) used when a new product is created without a currency |
| **Start with "What are you selling?"** | When you add a product, start on the "What are you selling?" screen. Turn off to pick the type on the product page |

### Inventory

| Setting | What it does |
|---|---|
| **Low stock threshold** | Quantity at or below which a stock-tracked product counts as low stock (default 5). The Dashboard and Inventory warn about it |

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
| **From address** | The address order emails come from. Leave blank to use your site's default mail sender |

### MCP

| Setting | What it does |
|---|---|
| **MCP API key** | The secret an MCP client (an AI assistant that works with your store) sends to log in. The field is locked until the **MCP** module is switched on. The MCP server itself comes with VuloCart Pro |

### VuloCloud AI

Connect your site to VuloCloud to use AI features. See [AI](AI.md).

## Advanced

Three sub-tabs.

**Logging**

| Setting | What it does |
|---|---|
| **Enable debug logging** | Records problems, such as a module that failed to load, in a log file. Leave it off unless you are fixing a problem |

**Debug log** shows the last entries across the full width of the page, with **Download**, **Copy** and **Clear** buttons. The file is kept in `wp-content/uploads/vulocart-logs/` and is not reachable from the web.

**Uninstall**

| Setting | What it does |
|---|---|
| **When VuloCart is deleted** | **Keep data** (the default) leaves everything in place, so reinstalling picks up where you left off. **Delete everything** removes products, orders, customers, coupons, settings and private download files for good. The pages VuloCart created, and VuloCart Pro's own data, stay either way |

## Related

- [MODULES](MODULES.md), [GETTING-STARTED](GETTING-STARTED.md)
