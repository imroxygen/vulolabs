# VuloCart Architecture

How the free plugin is put together: how it boots, how its code is layered, how modules load, and how the admin app and the storefront reach the data. For the details of one area, follow the links to the other documents in this folder.

## What VuloCart is

A commerce engine for WordPress that keeps its own tables (it does not use WooCommerce's data model) and exposes everything through a REST API. The free plugin contains the catalog, carts, orders, customers, payments (Stripe, PayPal and three offline methods), shipping zones and rates, taxes, coupons, product variants, digital downloads, the checkout engine, the storefront blocks and the admin app. [vulocart-pro](../../../../../plugins/vulocart-pro/docs/developer/README.md) adds more modules on top.

## Folder map

```
vulocart/
├── vulocart.php            Plugin header and the global VuloCart() accessor
├── config.php              Constants (version, VuloCloud URL, shop URL)
├── classes/                Core code, PSR-4 namespace VuloCart\
│   ├── VuloCart.php        Bootstrap singleton
│   ├── Modules.php         Module loader
│   ├── ServiceContainer.php  bind/make container for repositories
│   ├── Install.php         Every table, core and modules alike
│   ├── Utill.php           Table names, option keys, setting defaults
│   ├── Block.php           Registers the React blocks and prints frontend config
│   ├── Admin.php           Admin menus and the pages the admin app mounts on
│   ├── FrontendScripts.php Registers the admin bundle (vulocartLocalizer) and the storefront blocks' scripts
│   ├── EventDispatcher.php Domain events, sent on as WordPress actions
│   ├── Product/            Products, prices, stock
│   ├── Catalog/            Categories, brands, collections, attributes, product reviews
│   ├── Checkout/           Checkout sessions and the Address, Review and Confirmation steps
│   ├── Cart/, Order/, Customer/, Payment/, Downloads/   The rest of the store core, one folder each
│   ├── Database/           Shared table helpers (Rows, Table, Schema, Lock)
│   ├── RestAPI/            Rest dispatcher, Cors, Controllers/
│   ├── Storefront/         Server-rendered product blocks, permalinks, product view
│   ├── Notifications/      OrderEmails, OrderSections, Mailer (every email to a customer), Html
│   ├── Integrations/       VuloMail: the merchant's words and the delivery of emails
│   └── AI/                 VuloCloud connection and AI client
├── modules/                Modules the merchant switches on and off (Shipping, Taxes, Coupons, ...); a module's admin pages in its src/index.tsx
├── src/                    React admin app and the storefront blocks (src/blocks/; the server-rendered ones hold only a block.json)
├── public/                 Plain storefront JS and SCSS (cart, view, editor, launch, storefront), minified into assets/
├── assets/                 Build output
└── docs/                   This documentation
```

## Bootstrap

`vulocart.php` calls the global function `VuloCart()` once. It returns `VuloCart\VuloCart`, a singleton that holds a plain array container with magic `__get` / `__set`, so `VuloCart()->product_service` reads `$container['product_service']`.

1. The constructor loads `config.php`, stores the plugin URL, path, version and REST namespace (`vulocart/v1`) and hooks `plugins_loaded` and `init`.
2. On `plugins_loaded`, `init_plugin()` schedules `init_classes()` on `init` (priority 0) and runs the installer once if the activation flag is set.
3. `init_classes()` builds the services, the module loader, the admin, REST and storefront classes, then fires **`vulocart_loaded`**. vulocart-pro waits for that action before it boots.

Activation only sets a flag (`vulocart_run_installer`) and flushes rewrite rules. Tables are created later, in `init_plugin()`, because `dbDelta()` is not guaranteed to be loaded when the activation hook runs.

### What is on the container

| Key | Set by | What it is |
|---|---|---|
| `util` | core | `Utill` instance (Pro check, setting defaults) |
| `logger`, `log_cleanup` | core | `VuloLabs\Logging\Logger` and `LogCleanup`, see [Logging](#logging) |
| `service_container` | core | `ServiceContainer`, binds repository interfaces to implementations |
| `event_dispatcher` | core | `EventDispatcher` |
| `product_service`, `term_service`, `attribute_service`, `checkout_service` | core | Application services |
| `modules` | core | `Modules` loader |
| `product_stock` | core | `Product\ProductStock`: what can still be sold, and taking units of a paid order |
| `admin`, `setup`, `rest`, `cors`, `block`, `storefront`, `permalinks`, `discovery`, `order_emails`, `privacy`, `engagement`, `vulomail` | core | Hook-registering classes |
| `cart_service` | core (`classes/Cart`) | Carts |
| `order_service` | core (`classes/Order`) | Orders |
| `customer_service` | core (`classes/Customer`) | Customers, addresses, notes |
| `address_service` | core (`classes/Address`) | Address sanitizing and validation |
| `shipping_service` | Shipping module | Shipping methods and cost |
| `tax_service` | Taxes module | Tax calculation |
| `payment_service` | core (`classes/Payment`) | Gateways and the transaction ledger |
| `order_payments` | core (`classes/Payment`) | Paying an order that already exists |
| `download_service` | core (`classes/Downloads`) | Buyers' links to digital products |
| `order_review_service` | core (`classes/Review`) | Final totals for the Review step |
| `review_service` | Product Reviews module | Product reviews |
| `ai_client` | AI module | VuloCloud AI requests |

A key that a module sets only exists while that module is active. Code outside the module must not assume it is there (the order service, for example, resolves the shipping, tax and payment services only when they exist).

## Layers

```
React / REST client
      ↓
REST controller          classes/RestAPI/Controllers/*, modules/*/Rest.php   (validation, permissions, response shape)
      ↓
Application service      classes/{Feature}/*Service.php, modules/*/Application/*   (business rules, events)
      ↓
Domain                   classes/{Feature}/{Entity}.php, *RepositoryInterface.php (plain entities, repository interfaces)
      ↓
Infrastructure           classes/{Feature}/WPDB*Repository.php                (the $wpdb repositories)
      ↓
Tables
```

Each feature folder in `classes/` holds all of its layers side by side, named by role: `CartService`, `Cart`, `CartRepositoryInterface`, `WPDBCartRepository`, `Rest`, and the `CartManager` that wires them up. Tables are the one exception: they all live in `classes/Install.php`.

Rules the code follows:

- A controller calls a service, never a repository.
- A domain class has no WordPress calls.
- Application services decide what happened and then call the event dispatcher. WordPress hooks are only the transport.
- Repositories are bound to their interfaces in one place, `VuloCart::init_classes()`, a core part's `*Manager` class (`Cart\CartManager`) or the module's `Module.php`. Switching storage means changing that binding.

### Events

`EventDispatcher::dispatch( 'product_created', $payload )` fires the action `vulocart_product_created` with the payload array. A listener should react (send a webhook, clear a cache); it must not contain the rule that decided the event. The events are listed in [EXTENSION-POINTS](EXTENSION-POINTS.md#events).

## Shared code

Look here before you write a query, a route or a request: most of it exists. Pro uses these classes and files too, so a change to one changes both plugins, and both are tested and released together.

| For | Use |
|---|---|
| The name of a table | `Utill::TABLES`, the only list of table names. A class that owns one says `const TABLE = Utill::TABLES['...'];` |
| Rows of one table | The traits `Database\Table` and `CustomerRows`; repositories use `Rows` |
| Creating or upgrading tables | `Database\Schema` |
| REST routes | The traits `RestAPI\Routes` and `AdminOnly`, and the classes `Paged` (lists) and `CartToken` (the shopper's cart) |
| A repeating task | The trait `Scheduled` |
| Settings | `Utill::settings()`: saved settings over their defaults |
| A percentage of a price | `Currency::percent_of()` |
| What a cart costs | `Order\CheckoutTotal` |
| Whether an order was refunded in full | `Order::is_fully_refunded()` |
| A payment provider's JSON API | `Payment\Gateways\JsonRequest` |

In JavaScript:

| For | Use |
|---|---|
| Admin requests | `client` in `src/services/client.ts` |
| Storefront requests | `client` in `src/blocks/shared/cart.ts`; `shopperClient.ts` and `cartToken.ts` beside it are what Pro builds its own from |
| List pages | `components/ResourceList` (`ResourceList`, and `ListKit` for the header button, search and confirm popup) and `components/TableCard` |
| Saved views | `src/services/savedViews.ts` |
| Buttons of a checkout step | `StepActions` and `ContinueButton` in `checkout-engine/steps/StepActions.tsx` |

## Modules

A module is a feature the merchant switches on and off: a folder under `modules/` that contains a `Module.php` (class `VuloCart\{Folder}\Module`). Everything else is optional: `Rest.php`, `Application/`, `Domain/`, `Infrastructure/`, `src/`. What every store needs (cart, orders, customers, addresses, payments, the Review and Confirmation steps, downloads) is not a module: it lives in `classes/` and `VuloCart::init_classes()` boots it before the modules.

- **Id.** The module id is the kebab-case folder name: `ProductReviews` becomes `product-reviews`.
- **Discovery.** `Modules::get_all_modules()` scans every source returned by the `vulocart_module_sources` filter. vulocart-pro adds its own `modules/` folder this way. If two sources have a module with the same id, the second is keyed `{namespace}_{id}`.
- **Active list.** The ids are stored in the option `vulocart_all_active_module_list`. `Modules::load_active_modules()` runs once per request: it adds companions, requires each `Module.php`, constructs the class and fires `vulocart_activated_module_{id}`. An id that does not resolve to an available module is dropped from the stored list.
- **Availability.** A module can define a static `is_compatible()`. When it returns false the module is not available. 
- **Former core modules.** `Modules::CORE_MODULE_IDS` (`cart`, `order`, `customer`, `address`, `payment`, `confirmation`, `review`, `downloads`) name the store core that used to be modules. `is_active()` answers true for them, and they are not kept in the stored list.
- **Seeding.** A new install activates Shipping, Taxes, Marketing, Product Variants and Product Reviews once; the one-time flag option `vulocart_modules_seeded` keeps the loader from switching them back on after the merchant turned them off.
- **Companions.** One card on the Modules screen can switch several modules. `Modules::get_companion_map()` (filter `vulocart_module_companions`) maps a card to the modules that follow it. Free's map is empty, and so is VuloCart Pro's: a Pro module that extends a free one has the same folder name (and so the same id), and the loader boots both. A companion that is not available is simply dropped.
- **Tables.** A module does not install its own tables: `classes/Install.php` creates every table the plugin owns, on activation and on a plugin version change, so switching a module on never touches the schema. Add one there, with its own entry in `Install::TABLE_VERSIONS` so an upgrade only runs the `dbDelta()` calls that have something to do. Never write `CREATE TABLE IF NOT EXISTS` for `dbDelta()`: it would read `IF` as the table name.

The modules shipped in this plugin are described in [MODULES](MODULES.md).

## REST API

All routes are in the namespace `vulocart/v1` (read it from `VuloCart()->rest_namespace`, never hard-code it).

- Core controllers (`classes/RestAPI/Controllers/*`) are created by `RestAPI\Rest::register_routes()` on `rest_api_init`. The `vulocart_rest_controllers` filter adds more.
- Module controllers (`modules/*/Rest.php`) hook `rest_api_init` themselves.
- Every route has a `permission_callback`. Admin routes check `manage_options`. Public routes are the ones a shopper needs: reading products, carts, checkout, order placement and tracking. A cart is protected by its token (`X-Cart-Token`), an order by its access token.
- `RestAPI\Cors` adds `Access-Control-Allow-Origin: *` to `vulocart/v1` responses so `@vulocart/sdk` can run on other domains.

The complete list is in [REST-API](REST-API.md).

## Admin app (React)

- One webpack entry, `src/index.tsx`. `Admin` prints a root element on each admin screen and `src/index.tsx` renders the matching tree (see its file comment). The main menu mounts into `#admin-main-wrapper`; Orders, Products, Customers, Inventory, Shipping, AI, Workflows and Marketing use their own root ids.
- The tabs of the main menu are read from `location.hash` (`#&tab=dashboard`), registered in `src/routes.ts`.
- `vulocartLocalizer` (printed by `FrontendScripts::localize_scripts()`) carries the REST URL, nonce, active modules, formats and the Pro flag `data_populated`.
- Settings screens are described declaratively in `src/components/Settings/*.ts` and drawn by zyra's `InputRenderer`. See [SETTINGS-SYSTEM](SETTINGS-SYSTEM.md).
- Pro adds its screens through `@wordpress/hooks` filters (`vulocart_product_edit_sections`, `vulocart_ai_view`, ...). Free reads them with `applyFilters()`. The full list is in [EXTENSION-POINTS](EXTENSION-POINTS.md#javascript-filters).
- `window.vulocartAdminKit` (`src/components/adminKit.ts`) hands Pro the components that must be the same copy as Free's: `ResourceList`, `RowOpenContext`, `TableCard` and `CollapsibleCard`.
- `src/index.tsx` renders on `DOMContentLoaded` so Pro's bundle has already registered its filters.

## Storefront

Two systems exist side by side:

1. **Server-rendered blocks** in `blocks/` (product collection, product page, cart, ...), registered by `Storefront\Storefront`. They need no JavaScript to show products and are themed from the active theme's design tokens. See [STOREFRONT-BLOCKS](STOREFRONT-BLOCKS.md).
2. **React blocks** in `src/blocks/` (`vulocart/checkout`, `vulocart/account`, `vulocart/order-tracking`), discovered by `Block.php` from the built folder. The checkout is the [checkout engine](CHECKOUT-ENGINE.md).

`Block::enqueue_frontend_config()` adds `vulocartFrontendData` to every frontend page, as an inline script on the `vulocart-frontend-data` handle in the head (checkout settings, current user, page URLs).

## Pro detection

`Utill::vulocart_is_data_populated()` returns the value of the `vulocart_has_populated_data` filter, which only vulocart-pro answers (true while it is installed, active and licensed). Free code never checks for the Pro plugin directly.

## Logging

`VuloCart()->logger` is the shared package `vulolabs/logging` (in `vendor/`, namespace `VuloLabs\Logging`). `log( $message, $type, $context )` always writes and accepts an exception or a `WP_Error`; `log_advanced()` writes only while Settings → Advanced → Logs → *What to record* is **Advanced** (`enable_debug_logging`). Entries go to one file per severity per day under `uploads/vulolabs-logs/vulocart/`; `LogCleanup` deletes days older than 30. The settings screen reads them through the package's `LogsController` (`/logs`).

## Related

- [MODULES](MODULES.md) - the modules in this plugin
- [CATALOG](CATALOG.md) - products, prices and taxonomies
- [CHECKOUT-ENGINE](CHECKOUT-ENGINE.md), [PAYMENT-FRAMEWORK](PAYMENT-FRAMEWORK.md)
- [EXTENSION-POINTS](EXTENSION-POINTS.md) - hooks, filters and how to extend
- [DATABASE](DATABASE.md), [REST-API](REST-API.md), [CLASS-REFERENCE](CLASS-REFERENCE.md)
