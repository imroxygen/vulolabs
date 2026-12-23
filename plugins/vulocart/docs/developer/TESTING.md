# Tests

VuloCart's PHP tests cover the code that decides what a buyer pays and receives. They run in a real WordPress (wp-phpunit's `WP_UnitTestCase`), with the plugin and its modules loaded as on a live site, and each test's database changes rolled back afterwards.

## What is covered

| File | Covers |
|---|---|
| `test-checkout-totals.php` | Shipping, tax and a coupon together: the summary and the placed order agree to the cent; the order keeps its prices after the product changes; an empty cart cannot be ordered; an offline payment stays pending |
| `test-coupons.php` | Percent and fixed discounts, minimum spend, limits and expiry; the discount never reaches shipping; tax after the discount (exclusive and inclusive prices) spread over lines to the cent; a 100% coupon makes a free order with nothing to pay; the guessing limit (429) |
| `test-tax.php` | Flat rates, rates by country and state, stacked rates, prices that include tax, untaxed products and taxed shipping |
| `test-shipping-zones.php` | Zones by country and region, priority, weight bands, the free-shipping threshold, carts with nothing to ship, validation and admin access |
| `test-product-variants.php` | Variant prices, weights and stock; a variant is required; sold-out and too-many are refused; stock is taken once |
| `test-sales-reports.php` | Gross, discounts, shipping, tax, refunds and net for a period, buckets, breakdowns, the previous period, admin access |
| `test-digital-delivery.php` | Billing-only checkout when nothing ships; Online access pages locked to buyers with a working link |
| `test-account.php` | A customer's own address book (and that another customer cannot touch it); privacy export and erase; the page URL cache |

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

## Writing a test

Add a `test-*.php` file to `tests/php/src` with a class extending `VuloCart\Tests\TestCase`. Build the store state with the helpers, then check money exactly: `assertSame( 4.95, $total )` on the rounded amount, or `assertEqualsWithDelta()` for a sum of lines, so a cent off fails the test. `tests/php/bootstrap.php` switches on the modules the tests need; add a module id there when a test needs another one.

Tests are not shipped: the release zip is built from an allow-list that leaves out `tests/`, and runs `composer install --no-dev`.
