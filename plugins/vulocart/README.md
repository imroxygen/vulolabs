# VuloCart

**An AI-native, API-first commerce engine for WordPress.**

VuloCart is a headless-ready REST core for commerce - products, cart, checkout, orders, shipping, taxes, payments and customers - built to be driven from WordPress admin, a storefront theme, blocks, or any other client over its own REST API. It needs no other VuloLabs product to install, activate, or use.

- Product name: **VuloCart** · slug and text domain `vulocart` · PHP namespace `VuloCart\` · accessor `VuloCart()` · REST namespace `vulocart/v1`
- Requires WordPress 6.3+, PHP 8.0+.

## Documentation

| For | Start at |
| --- | --- |
| People using the plugin | [docs/user/README.md](docs/user/README.md) |
| Developers | [docs/developer/README.md](docs/developer/README.md) |

## Development

```bash
pnpm install                 # from the repository root
composer install             # in this folder
pnpm run build                # build the admin app and blocks into assets/
pnpm run watch                 # rebuild on change
composer run-script phpcs      # coding standards
```

See the repository's `DEVELOPER-DOC.md` for full environment setup, and [docs/developer/README.md](docs/developer/README.md) for architecture, modules, and extension points.

## Source Code

The admin app, storefront blocks and SDK under `assets/js/` (`index.js`, `vendors.js`, `storefront.js`, `vulocart-sdk.js`) are compiled with webpack and esbuild. Their human-readable source - everything under `src/` and `packages/sdk/src/`, plus the build files `webpack.config.js` and `packages/sdk/build.mjs` - is public:

[Source](https://github.com/vulolabs/vulolabs/tree/main/plugins/vulocart) | [Developer docs](https://github.com/vulolabs/vulolabs/tree/main/plugins/vulocart/docs/developer) | [User docs](https://github.com/vulolabs/vulolabs/tree/main/plugins/vulocart/docs/user)
