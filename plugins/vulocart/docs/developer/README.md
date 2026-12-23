# VuloCart Developer Docs

Code-level documentation for developers who extend or maintain VuloCart, the free AI-native, API-first commerce engine for WordPress. The Pro plugin has its own set in [vulocart-pro/docs/developer](../../../../../plugins/vulocart-pro/docs/developer/README.md).

Looking for how to *use* the plugin instead of extend it? See the [user guides](../user/README.md).

## Contents

| Area | Document | Covers |
|---|---|---|
| Architecture | [ARCHITECTURE](ARCHITECTURE.md) | **Start here.** Bootstrap, container, layers, modules, REST, React, storefront. |
| Modules | [MODULES](MODULES.md) | The 12 modules of the free plugin and how to add one |
| Extension points | [EXTENSION-POINTS](EXTENSION-POINTS.md) | Every hook, filter and JavaScript slot, with recipes |
| Catalog | [CATALOG](CATALOG.md) | Products, product types, prices, categories, brands, collections, tags, attributes |
| Checkout | [CHECKOUT-ENGINE](CHECKOUT-ENGINE.md) | Step discovery and rendering, sessions, placing an order, delivery styles |
| Payments | [PAYMENT-FRAMEWORK](PAYMENT-FRAMEWORK.md) | Gateway interface, charge paths, statuses, webhooks, writing a gateway |
| Anywhere | [SDK](SDK.md) | The JavaScript SDK: checkout on any website, widgets, limits |
| Storefront | [STOREFRONT-BLOCKS](STOREFRONT-BLOCKS.md) | Server-rendered blocks, React blocks, patterns, permalinks |
| Settings | [SETTINGS-SYSTEM](SETTINGS-SYSTEM.md) | Storage, keys, how screens are described and saved |
| AI | [AI-ARCHITECTURE](AI-ARCHITECTURE.md) | VuloCloud connection, `AiClient`, usage log |
| Tests | [TESTING](TESTING.md) | What the PHP tests cover, how to run them safely, writing one |
| Reference | [REST-API](REST-API.md), [DATABASE](DATABASE.md), [CLASS-REFERENCE](CLASS-REFERENCE.md) | Generated from the code |

## Conventions

- Namespace `VuloCart\`, PSR-4 from `classes/`. Global accessor `VuloCart()`.
- Text domain `vulocart`. Hooks are prefixed `vulocart_`. REST namespace `vulocart/v1`.
- PHP classes are PascalCase, methods snake_case, tabs for indentation, `defined( 'ABSPATH' ) || exit;` at the top of every file.
- Every function and class has a docblock whose first line says **what it is for**. Keep it that way: the generated reference pages read it.
- REST controllers extend `\WP_REST_Controller`, take the namespace from `VuloCart()->rest_namespace` and always define a `permission_callback`.
- TypeScript uses tabs, single quotes and trailing commas. Comments explain *why*, not history.

## Notes

[REST-API](REST-API.md), [DATABASE](DATABASE.md) and [CLASS-REFERENCE](CLASS-REFERENCE.md) are generated from the source: the controllers' `register_rest_route()` calls and method docblocks, the `CREATE TABLE` statements, and the class docblocks. If a description looks stale, fix the docblock and regenerate.

## Developer guide

For environment setup, build commands and installing a built plugin on WordPress, see the repository's [DEVELOPER-DOC.md](../../../../DEVELOPER-DOC.md).
