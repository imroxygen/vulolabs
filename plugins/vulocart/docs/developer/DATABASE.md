# Database

The tables the free plugin creates. `classes/Install.php` creates them all - core and modules alike - on activation and on a plugin version change, each group guarded by its own schema version option (`Install::TABLE_VERSIONS`). A module does not install its own tables. The exceptions are the ProductVariants module's tables (`modules/ProductVariants/Util.php`) and `vulocart_migration_map` (`classes/Migration/AbstractMigrator.php`, created when an import first writes to it).

Data that is not in a table: settings (`vulocart_settings`), the list of active modules, product permalink structure, switched-off product types and **tax classes** (a small option, see `Taxes\Application\RateRepository`). See [SETTINGS-SYSTEM](SETTINGS-SYSTEM.md#storage).

The names are kept in one list, `Utill::TABLES`; code never writes a table name itself. All table names below are shown without the WordPress table prefix (`$wpdb->prefix`, usually `wp_`).

| Table | Area | Created by | Purpose |
|---|---|---|---|
| `vulocart_products` | Catalog | Core | One row per product of every type. `type` tells the product types apart; `meta` and `passport` hold type-specific data as JSON. |
| `vulocart_terms` | Catalog | Core | Categories, brands, collections and tags in one table, told apart by `taxonomy`. |
| `vulocart_attributes` | Catalog | Core | Product attributes (for example Color, Size). |
| `vulocart_attribute_values` | Catalog | Core | The values of an attribute (Red, Blue, ...). |
| `vulocart_reviews` | Catalog | Core | Customer product reviews and their moderation status. Kept when the Product Reviews module is switched off. |
| `vulocart_checkout_sessions` | Checkout | Core | One row per started checkout, identified by the cart token. Used to find abandoned checkouts. |
| `vulocart_orders` | Orders | Core (`classes/Order`) | One row per order, with its payment and fulfillment status, addresses and totals. |
| `vulocart_order_items` | Orders | Core (`classes/Order`) | The line items of an order. A fixed record once the order is placed. |
| `vulocart_payment_transactions` | Payments | Core (`classes/Payment`) | Ledger of every payment attempt, capture, void and refund for an order. |
| `vulocart_ai_usage_log` | AI | AI module | Log of every AI request: feature, tokens and whether it succeeded. |
| `vulocart_tax_rates` | Tax | Taxes module | Tax rates by country, state and postcode, per tax class and priority. |
| `vulocart_carts` | Cart | Core (`classes/Cart`) | One row per cart, identified by an opaque token. |
| `vulocart_cart_items` | Cart | Core (`classes/Cart`) | The items in a cart, with the price at the time they were added. |
| `vulocart_download_grants` | Orders | Core (`classes/Downloads`) | A buyer's own link to a file or access page of a paid order, with its limit, count and expiry. |
| `vulocart_customers` | Customers | Core (`classes/Customer`) | Customer records with running order totals. |
| `vulocart_customer_addresses` | Customers | Core (`classes/Customer`) | A customer's address book. |
| `vulocart_customer_notes` | Customers | Core (`classes/Customer`) | Private notes the store team keeps on a customer. |
| `vulocart_shipping_zones` | Shipping | Shipping module | Shipping zones: `countries` and `regions` (`US:NY`) as JSON arrays, and a `priority`. |
| `vulocart_shipping_rates` | Shipping | Shipping module | A zone's rates: `base_cost`, weight band (`min_weight`, `max_weight` null for no limit), `cost_per_weight_unit`, `free_shipping_threshold` (null for never). |
| `vulocart_coupons` | Marketing | Marketing module | Coupon codes (unique, upper case): `amount_type` percentage or fixed, `amount`, `min_subtotal`, `usage_limit`, `times_used`, `expires_at`, `is_active`, `individual_use` (never combined with another code), and the limits `product_ids` (JSON array of product ids) and `categories` (JSON array of category slugs); NULL means no limit. `payments`: how many payments of a subscription it lowers. Schema 1.2.0. |
| `vulocart_product_variants` | Catalog | Product Variants module | One row per option combination of a Variable product: `variant_key`, `attribute_values` (JSON), price, sale price, stock, SKU, weight, barcode, image, `enabled`. |
| `vulocart_product_variant_options` | Catalog | Product Variants module | A product's options and values in the merchant's order (JSON), keyed by `product_id`. |
| `vulocart_product_variant_stock_log` | Catalog | Product Variants module | Orders whose variant stock was already taken off, so a payment event repeated never takes it twice. |
| `vulocart_migration_map` | Migration | `Migration\AbstractMigrator`, on first use | Which source record became which VuloCart record: `source` (e.g. `woocommerce`), `entity` (the step, e.g. `products`), `source_id`, `target_id` (0 for a record left out on purpose), unique on source, entity and source id. Only a store that migrates gets it. Version in `vulocart_migration_map_version`. |

Coupons, zones, rates and variants were vulocart-pro tables (`vulocart_pro_*`) until 2026-12-23. Each module copies its old rows over once, ids included, when its new table is empty; the old tables are left in place.

## `vulocart_products`

One row per product of every type. `type` tells the product types apart; `meta` and `passport` hold type-specific data as JSON.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `type` | `varchar(50) NOT NULL` |
| `sku` | `varchar(100) DEFAULT NULL` |
| `title` | `varchar(255) NOT NULL` |
| `slug` | `varchar(200) NOT NULL` |
| `status` | `varchar(20) NOT NULL DEFAULT 'draft'` |
| `price` | `decimal(19,4) DEFAULT NULL` |
| `currency` | `varchar(10) DEFAULT NULL` |
| `meta` | `longtext DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `published_at` | `datetime DEFAULT NULL` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_type` (`type`)`; `KEY `idx_status` (`status`)`; `KEY `idx_sku` (`sku`)`; `KEY `idx_slug` (`slug`)`

## `vulocart_terms`

Categories, brands, collections and tags in one table, told apart by `taxonomy`.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `taxonomy` | `varchar(20) NOT NULL` |
| `name` | `varchar(200) NOT NULL` |
| `slug` | `varchar(200) NOT NULL` |
| `parent_id` | `bigint(20) unsigned DEFAULT NULL` |
| `description` | `text DEFAULT NULL` |
| `meta` | `longtext DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `UNIQUE KEY `idx_taxonomy_slug` (`taxonomy`, `slug`)`; `KEY `idx_parent_id` (`parent_id`)`

## `vulocart_attributes`

Product attributes (for example Color, Size).

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `name` | `varchar(200) NOT NULL` |
| `slug` | `varchar(200) NOT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `UNIQUE KEY `idx_slug` (`slug`)`

## `vulocart_attribute_values`

The values of an attribute (Red, Blue, ...).

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `attribute_id` | `bigint(20) unsigned NOT NULL` |
| `value` | `varchar(200) NOT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_attribute_id` (`attribute_id`)`

## `vulocart_reviews`

Customer product reviews and their moderation status. Kept when the Product Reviews module is switched off.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `product_id` | `bigint(20) unsigned NOT NULL` |
| `customer_name` | `varchar(200) DEFAULT NULL` |
| `customer_email` | `varchar(200) DEFAULT NULL` |
| `rating` | `tinyint(1) unsigned NOT NULL DEFAULT 5` |
| `title` | `varchar(200) DEFAULT NULL` |
| `content` | `text DEFAULT NULL` |
| `status` | `varchar(20) NOT NULL DEFAULT 'pending'` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_product_id` (`product_id`)`; `KEY `idx_status` (`status`)`

## `vulocart_checkout_sessions`

One row per started checkout, identified by the cart token. Used to find abandoned checkouts.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `cart_token` | `varchar(191) NOT NULL` |
| `status` | `varchar(20) NOT NULL DEFAULT 'active'` |
| `mode` | `varchar(20) NOT NULL DEFAULT 'multi_step'` |
| `current_step` | `varchar(50) DEFAULT NULL` |
| `customer_email` | `varchar(200) DEFAULT NULL` |
| `meta` | `longtext DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `UNIQUE KEY `idx_cart_token` (`cart_token`)`; `KEY `idx_status_updated` (`status`, `updated_at`)`

## `vulocart_orders`

One row per order, with its payment and fulfillment status, addresses and totals.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `order_number` | `varchar(32) NOT NULL` |
| `access_token` | `varchar(64) NOT NULL` |
| `cart_token` | `varchar(64) DEFAULT NULL` |
| `customer_email` | `varchar(200) DEFAULT NULL` |
| `customer_name` | `varchar(200) DEFAULT NULL` |
| `customer_phone` | `varchar(30) DEFAULT NULL` |
| `customer_user_id` | `bigint(20) unsigned DEFAULT NULL` |
| `status` | `varchar(20) NOT NULL DEFAULT 'pending'` |
| `payment_status` | `varchar(20) NOT NULL DEFAULT 'pending'` |
| `fulfillment_status` | `varchar(20) NOT NULL DEFAULT 'pending'` |
| `refunded_amount` | `decimal(19,4) DEFAULT NULL` |
| `currency` | `varchar(10) DEFAULT NULL` |
| `exchange_rate` | `decimal(20,10) NOT NULL DEFAULT 1.0000000000` (how much of the order's currency one unit of the store currency was) |
| `subtotal` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `shipping_method` | `varchar(50) DEFAULT NULL` |
| `shipping_cost` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `tax_amount` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `payment_method` | `varchar(50) DEFAULT NULL` |
| `gateway_transaction_id` | `varchar(191) DEFAULT NULL` |
| `authorized_amount` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `captured_amount` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `total` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `billing_address` | `longtext DEFAULT NULL` |
| `shipping_address` | `longtext DEFAULT NULL` |
| `meta` | `longtext DEFAULT NULL` |
| `stock_taken` | `tinyint(1) NOT NULL DEFAULT 0` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `UNIQUE KEY `idx_order_number` (`order_number`)`; `KEY `idx_status` (`status`)`; `KEY `idx_payment_status` (`payment_status`)`; `KEY `idx_fulfillment_status` (`fulfillment_status`)`; `KEY `idx_customer_email` (`customer_email`)`; `KEY `idx_customer_user_id` (`customer_user_id`)`; `KEY `idx_gateway_transaction_id` (`gateway_transaction_id`)`

## `vulocart_order_items`

The line items of an order. A fixed record once the order is placed.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `order_id` | `bigint(20) unsigned NOT NULL` |
| `product_id` | `bigint(20) unsigned NOT NULL` |
| `title` | `varchar(255) NOT NULL` |
| `quantity` | `int(10) unsigned NOT NULL DEFAULT 1` |
| `unit_price` | `decimal(19,4) DEFAULT NULL` |
| `currency` | `varchar(10) DEFAULT NULL` |
| `meta` | `longtext DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_order_id` (`order_id`)`; `KEY `idx_product_id` (`product_id`)`

## `vulocart_payment_transactions`

Ledger of every payment attempt, capture, void and refund for an order.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `order_id` | `bigint(20) unsigned DEFAULT NULL` |
| `cart_token` | `varchar(64) DEFAULT NULL` |
| `gateway` | `varchar(50) NOT NULL` |
| `type` | `varchar(20) NOT NULL` |
| `gateway_transaction_id` | `varchar(191) DEFAULT NULL` |
| `status` | `varchar(20) NOT NULL` |
| `amount` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `currency` | `varchar(10) DEFAULT NULL` |
| `raw_response` | `longtext DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_order_id` (`order_id`)`; `KEY `idx_gateway_transaction_id` (`gateway_transaction_id`)`; `KEY `idx_cart_token` (`cart_token`)`

## `vulocart_ai_usage_log`

Log of every AI request: feature, tokens and whether it succeeded.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `provider` | `varchar(50) NOT NULL` |
| `model` | `varchar(100) NOT NULL DEFAULT ''` |
| `feature` | `varchar(100) NOT NULL` |
| `prompt_tokens` | `int(11) NOT NULL DEFAULT 0` |
| `completion_tokens` | `int(11) NOT NULL DEFAULT 0` |
| `success` | `tinyint(1) NOT NULL DEFAULT 1` |
| `error_message` | `text DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_feature` (`feature`)`

## `vulocart_tax_rates`

Tax rates by country, state and postcode, per tax class and priority.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `tax_class` | `varchar(64) NOT NULL DEFAULT 'standard'` |
| `country` | `varchar(2) NOT NULL DEFAULT ''` |
| `state` | `varchar(64) NOT NULL DEFAULT ''` |
| `postcode` | `varchar(255) NOT NULL DEFAULT ''` |
| `rate` | `decimal(8,4) NOT NULL DEFAULT 0.0000` |
| `name` | `varchar(100) NOT NULL DEFAULT ''` |
| `priority` | `int(11) NOT NULL DEFAULT 1` |
| `shipping` | `tinyint(1) NOT NULL DEFAULT 1` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_tax_class` (`tax_class`)`; `KEY `idx_country` (`country`)`

## `vulocart_carts`

One row per cart, identified by an opaque token.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `token` | `varchar(64) NOT NULL` |
| `currency` | `varchar(10) DEFAULT NULL` |
| `meta` | `longtext DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `UNIQUE KEY `idx_token` (`token`)`

## `vulocart_cart_items`

The items in a cart, with the price at the time they were added.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `cart_id` | `bigint(20) unsigned NOT NULL` |
| `product_id` | `bigint(20) unsigned NOT NULL` |
| `quantity` | `int(10) unsigned NOT NULL DEFAULT 1` |
| `unit_price` | `decimal(19,4) DEFAULT NULL` |
| `currency` | `varchar(10) DEFAULT NULL` |
| `meta` | `longtext DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_cart_id` (`cart_id`)`; `KEY `idx_product_id` (`product_id`)`

## `vulocart_customers`

Customer records with running order totals.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `email` | `varchar(200) NOT NULL` |
| `wp_user_id` | `bigint(20) unsigned DEFAULT NULL` |
| `name` | `varchar(200) DEFAULT NULL` |
| `phone` | `varchar(30) DEFAULT NULL` |
| `total_orders` | `int(10) unsigned NOT NULL DEFAULT 0` |
| `total_spent` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `last_order_at` | `datetime DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `UNIQUE KEY `idx_email` (`email`)`; `KEY `idx_wp_user_id` (`wp_user_id`)`

## `vulocart_customer_addresses`

A customer's address book.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `customer_id` | `bigint(20) unsigned NOT NULL` |
| `label` | `varchar(100) DEFAULT NULL` |
| `is_default_billing` | `tinyint(1) NOT NULL DEFAULT 0` |
| `is_default_shipping` | `tinyint(1) NOT NULL DEFAULT 0` |
| `full_name` | `varchar(200) DEFAULT NULL` |
| `phone` | `varchar(30) DEFAULT NULL` |
| `address_1` | `varchar(255) DEFAULT NULL` |
| `address_2` | `varchar(255) DEFAULT NULL` |
| `city` | `varchar(100) DEFAULT NULL` |
| `state` | `varchar(100) DEFAULT NULL` |
| `postcode` | `varchar(30) DEFAULT NULL` |
| `country` | `varchar(100) DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_customer_id` (`customer_id`)`

## `vulocart_customer_notes`

Private notes the store team keeps on a customer.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `customer_id` | `bigint(20) unsigned NOT NULL` |
| `author_user_id` | `bigint(20) unsigned DEFAULT NULL` |
| `note` | `longtext NOT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (`id`)`; `KEY `idx_customer_id` (`customer_id`)`

## `vulocart_download_grants`

A buyer's own link to a file or access page of a paid order. `file_key` tells several files of one product apart; `file_ref` is the file at the time of purchase.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `order_id` | `bigint(20) unsigned NOT NULL` |
| `order_item_id` | `bigint(20) unsigned NOT NULL` |
| `product_id` | `bigint(20) unsigned NOT NULL` |
| `customer_email` | `varchar(190) DEFAULT NULL` |
| `customer_user_id` | `bigint(20) unsigned DEFAULT NULL` |
| `token` | `char(40) NOT NULL` |
| `kind` | `varchar(20) NOT NULL DEFAULT 'download'` |
| `title` | `varchar(255) NOT NULL DEFAULT ''` |
| `file_key` | `varchar(40) NOT NULL DEFAULT ''` |
| `file_ref` | `text NOT NULL` |
| `download_limit` | `int(11) unsigned DEFAULT NULL` |
| `download_count` | `int(11) unsigned NOT NULL DEFAULT 0` |
| `expires_at` | `datetime DEFAULT NULL` |
| `revoked` | `tinyint(1) NOT NULL DEFAULT 0` |
| `last_download_at` | `datetime DEFAULT NULL` |
| `created_at` | `datetime NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (id)`; `UNIQUE KEY token (token)`; `UNIQUE KEY item_file (order_item_id,product_id,file_key)`; `KEY order_id (order_id)`; `KEY customer_email (customer_email)`; `KEY customer_user_id (customer_user_id)`

## `vulocart_coupons`

Coupon codes. `product_ids` and `categories` are JSON arrays; NULL means no limit.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `code` | `varchar(50) NOT NULL` |
| `amount_type` | `varchar(20) NOT NULL DEFAULT 'percentage'` |
| `amount` | `decimal(10,2) NOT NULL DEFAULT 0.00` |
| `min_subtotal` | `decimal(10,2) DEFAULT NULL` |
| `usage_limit` | `int(11) DEFAULT NULL` |
| `times_used` | `int(11) NOT NULL DEFAULT 0` |
| `expires_at` | `datetime DEFAULT NULL` |
| `is_active` | `tinyint(1) NOT NULL DEFAULT 1` |
| `product_ids` | `text DEFAULT NULL` |
| `categories` | `text DEFAULT NULL` |
| `individual_use` | `tinyint(1) NOT NULL DEFAULT 0` |
| `payments` | `int(11) unsigned NOT NULL DEFAULT 1`: payments of a subscription it lowers; 0 for all |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (id)`; `UNIQUE KEY idx_code (code)`

## `vulocart_product_variants`

One row per option combination of a Variable product. `variant_key` is the option value ids joined with `|`.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `product_id` | `bigint(20) unsigned NOT NULL` |
| `attribute_values` | `longtext DEFAULT NULL` |
| `sku` | `varchar(191) DEFAULT NULL` |
| `price` | `decimal(10,2) DEFAULT NULL` |
| `stock_quantity` | `int(11) DEFAULT NULL` |
| `stock_status` | `varchar(20) DEFAULT NULL` |
| `variant_key` | `varchar(191) DEFAULT NULL` |
| `enabled` | `tinyint(1) NOT NULL DEFAULT 1` |
| `sale_price` | `decimal(10,2) DEFAULT NULL` |
| `image_id` | `bigint(20) unsigned DEFAULT NULL` |
| `weight` | `decimal(10,3) DEFAULT NULL` |
| `barcode` | `varchar(191) DEFAULT NULL` |
| `note` | `text DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (id)`; `KEY product_id (product_id)`; `KEY variant_key (product_id,variant_key)`

## `vulocart_product_variant_options`

A product's options and values in the merchant's order.

| Column | Definition |
|---|---|
| `product_id` | `bigint(20) unsigned NOT NULL` |
| `options` | `longtext NOT NULL` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (product_id)`

## `vulocart_product_variant_stock_log`

Orders whose variant stock was already taken.

| Column | Definition |
|---|---|
| `order_id` | `bigint(20) unsigned NOT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (order_id)`

## `vulocart_shipping_zones`

Places that share shipping rates.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `name` | `varchar(191) NOT NULL` |
| `countries` | `longtext NOT NULL` |
| `regions` | `longtext DEFAULT NULL` |
| `priority` | `int(11) NOT NULL DEFAULT 0` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (id)`

## `vulocart_shipping_rates`

The rates of a zone.

| Column | Definition |
|---|---|
| `id` | `bigint(20) unsigned NOT NULL AUTO_INCREMENT` |
| `zone_id` | `bigint(20) unsigned NOT NULL` |
| `label` | `varchar(191) NOT NULL` |
| `base_cost` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `min_weight` | `decimal(10,3) NOT NULL DEFAULT 0.000` |
| `max_weight` | `decimal(10,3) DEFAULT NULL` |
| `cost_per_weight_unit` | `decimal(19,4) NOT NULL DEFAULT 0.0000` |
| `free_shipping_threshold` | `decimal(19,4) DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Keys: `PRIMARY KEY (id)`; `KEY idx_zone_id (zone_id)`
