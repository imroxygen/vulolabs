# Tests

VuloCart's PHP tests cover the code that decides what a buyer pays and receives. They run in a real WordPress (wp-phpunit's `WP_UnitTestCase`), with the plugin and its modules loaded as on a live site, and each test's database changes rolled back afterwards.

## What is covered

| File | Covers |
|---|---|
| `test-checkout-totals.php` | Shipping, tax and a coupon together: the summary and the placed order agree to the cent; the order keeps its prices after the product changes; an empty cart cannot be ordered; an offline payment stays pending |
| `test-coupons.php` | Percent and fixed discounts, minimum spend, limits and expiry; the discount never reaches shipping; tax after the discount (exclusive and inclusive prices) spread over lines to the cent; a 100% coupon makes a free order with nothing to pay; the guessing limit (429) |
| `test-tax.php` | Flat rates, rates by country and state, stacked rates, prices that include tax, untaxed products and taxed shipping; what the order keeps of its tax and refunds; a line taxed as several products |
| `test-shipping-zones.php` | Zones by country and region, priority, weight bands, the free-shipping threshold, carts with nothing to ship, validation and admin access |
| `test-product-variants.php` | Variant prices, weights and stock; a variant is required; sold-out and too-many are refused; stock is taken once |
| `test-product-stock.php` | Sold-out, too-many and unpublished products are refused in the cart and at checkout; stock is taken once, when paid; the update of the orders table; an order needs a shipping method offered for its address |
| `test-payments.php` | Stripe and PayPal checkouts, both answered by the test: 3-D Secure, payments that are too small, already used, from another cart or made up, webhooks out of order; a refused order gives the payment back (refund, release, one that clears later, one the gateway keeps); refused refunds, captures and releases change nothing; payments left without an order are returned by the hourly job |
| `test-order-payments.php` | Paying an existing order online: who can, which orders, one payment per order, unusable payments, webhooks, the link in the payment request |
| `test-order-charges.php` | An amount a module adds to an order, such as a rental deposit: on top of the total, neither taxed nor discounted |
| `test-sales-reports.php` | Gross, discounts, shipping, tax, refunds and net for a period, buckets, breakdowns, the previous period (also per product and per bucket), returning customers, dates without sales, deposits left out (also on the dashboard), admin access |
| `test-setup.php` | The setup wizard: opens for a new store only (not on a bulk activation or a store that already runs), creates each page once with valid blocks, admin access, finishing is remembered |
| `test-block-editor.php` | What the block editor gets for its previews: the store's currency, checkout choices, steps, payment methods and account tabs |
| `test-dashboard.php` | Dashboard revenue after part refunds, full refunds and unpaid orders |
| `test-digital-delivery.php` | Billing-only checkout when nothing ships; Online access pages locked to buyers with a working link |
| `test-account.php` | A customer's own address book (and that another customer cannot touch it); a signed-in shopper's checkout address saved to it once, not a guest's; privacy export and erase; the page URL cache |
| `test-coupon-rules.php` | Several codes on one order, adding up and stopping at the price; codes that cannot be combined; codes limited to products or to categories (subcategories included); the five-code limit, removing one code, orders from before several codes were possible, and what an order keeps for the later payments of a subscription |
| `test-currency.php` | Zero- and three-decimal currencies: a yen cart's totals, tax and coupon stay in whole yen; Stripe gets yen as they are (not 100 times) and three-decimal amounts in thousandths; PayPal gets whole yen |
| `test-shopper-currency.php` | Selling in another currency than the store's, with rates given by the test: products, a cart that changes currency and back, orders, coupons and shipping, reports and customer totals in the store currency, orders written by hand, PayPal's currencies |
| `test-uninstall.php` | Deleting the plugin keeps the store by default; "Delete everything" drops every table VuloCart Free creates, its options, tasks and private files, but not VuloCart Pro's; usage diagnostics are sent only after consent and never touch the AI connection |
| `test-vulomail.php` | Emails through the VuloMail plugin (`vulomail-double.php` stands in for it): the merchant's words, tags, buttons and pictures of its editor, parts that customers need, switching off, plain text, emails to the store |
| `test-woocommerce-migration.php` | Moving a WooCommerce store: categories with parents, products with prices, stock, slugs and text, downloads, a variable product with an *Any* variation, a coupon with its limits, a customer's address, a completed order with a refund; external products left out with a warning; running it again creates nothing twice; the REST routes. **Needs WooCommerce** (below), skipped otherwise |
| `test-edd-migration.php` | Moving an Easy Digital Downloads store: products with files and price options, a bundle and a subscription as drafts, discount codes, a customer, orders with fees, refunds and another currency, a bundle order that delivers its files, revoked and refunded orders without links; running it again creates nothing twice; the reasons to keep EDD. **Needs EDD** (below), skipped otherwise |
| `test-surecart-migration.php` | Moving a SureCart store: a bundle listed before its contents, files, an image, variants of physical and digital products, drafts for what cannot be sold, discount codes, orders with revoked and refunded purchases, a file that arrives in part and is fetched again, servers that do not answer. SureCart's servers are **simulated** from the plugin's own type definitions; it was never run against a real account. **Needs SureCart** (below), skipped otherwise |

`tests/php/src/TestCase.php` is the base class. It resets the settings each test changes (USD, no tax, free flat shipping) and has helpers: `product()`, `cart()`, `address()`, `summary()`, `place_order()`, `coupon()`, `as_admin()` and `rest()`, which dispatches a REST request and returns `[ status, data ]`.

## Running them

The test installer **drops every table** in the database it is pointed at. `tests/php/phpunit-wp-config.php` refuses a database named `wordpress` (wp-env's development site) for that reason.

With wp-env, from `plugins/vulocart`:

```
pnpm test:php
```

This runs PHPUnit in wp-env's `tests-cli` container against its own test database (`tests-wordpress` on `tests-mysql`). Run `composer install` first so `vendor/` has PHPUnit and wp-phpunit.

Anywhere else (another Docker setup, a local PHP), point the tests at an empty database of their own and run PHPUnit directly:

```
VULOCART_TESTS_DB_NAME=vulocart_tests VULOCART_TESTS_DB_HOST=127.0.0.1 \
VULOCART_TESTS_ABSPATH=/path/to/wordpress pnpm test:php:direct
```

| Variable | Default |
|---|---|
| `VULOCART_TESTS_DB_NAME` | `tests-wordpress` |
| `VULOCART_TESTS_DB_HOST` | `WORDPRESS_DB_HOST`, else `tests-mysql` |
| `VULOCART_TESTS_DB_USER` / `_PASSWORD` | `WORDPRESS_DB_USER` / `_PASSWORD`, else `root` / `password` |
| `VULOCART_TESTS_ABSPATH` | `/var/www/html` |

Add `--filter test_name` or a file path to run part of the suite.

### The migration tests

`test-woocommerce-migration.php` needs WooCommerce, which VuloCart does not depend on. Point `VULOCART_TESTS_WOOCOMMERCE` at a WooCommerce copy's main file anywhere on the machine that runs PHPUnit (it does not have to be in the site's plugins folder); the bootstrap loads it and runs `WC_Install::install()` in the test database. Without the variable these tests are skipped.

`test-edd-migration.php` works the same way with Easy Digital Downloads 3 and `VULOCART_TESTS_EDD`. `test-surecart-migration.php` does too, with SureCart 5 and `VULOCART_TESTS_SURECART`; it needs no account and sends nothing to SureCart. Run the three in separate runs, each with only its own variable set.

Tests share `wp-content/uploads` with the site they run in. A test that stores files gives itself its own uploads folder through the `upload_dir` filter, as this one does; never call `PrivateFiles::delete_all()` in a test.

```
# Once, in the container that runs the tests:
mkdir -p /tmp/vc-woo && cd /tmp/vc-woo && curl -sSLO https://downloads.wordpress.org/plugin/woocommerce.latest-stable.zip && unzip -q woocommerce.latest-stable.zip

VULOCART_TESTS_WOOCOMMERCE=/tmp/vc-woo/woocommerce/woocommerce.php pnpm test:php:direct
```

The tests were written against WooCommerce 11.4.1.

## Writing a test

Add a `test-*.php` file to `tests/php/src` with a class extending `VuloCart\Tests\TestCase`. Build the store state with the helpers, then check money exactly: `assertSame( 4.95, $total )` on the rounded amount, or `assertEqualsWithDelta()` for a sum of lines, so a cent off fails the test. `tests/php/bootstrap.php` switches on the modules the tests need; add a module id there when a test needs another one.

Tests are not shipped: the release zip is built from an allow-list that leaves out `tests/`, and runs `composer install --no-dev`.
