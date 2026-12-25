# wp-woo-polylang

Makes WooCommerce multilingual on Polylang: translated catalog, synced stock and prices, and a translated cart and checkout.

A companion to [wp-woo-idempotent-importer](https://github.com/JamesonRGrieve/wp-woo-idempotent-importer):
the importer mirrors stores from Shopify, BigCommerce, Squarespace, Wix, Magento, Lightspeed, Ecwid, Etsy and
Square into WooCommerce, and must enforce everything the source store enforced. Where WooCommerce can't hold
a concern natively, a companion plugin like this one holds it, one plugin per concern.

## What it does

- **Translatable shop.** Products, variations, product categories, tags and attribute terms become translatable in
  Polylang, beside pages and posts.
- **Shared goods.** A product and its translations are the same goods. Saving one, or a stock change from an
  order, a refund or the stock screen, copies its prices, sale dates, SKU, stock, tax and shipping fields to the
  others. Names, descriptions and slugs stay per language. Translations may share a SKU.
- **One stock.** A sale lowers every language at once, a checkout counts what checkouts in other languages hold, and a
  cart with the product in two languages needs enough units for both.
- **Variations.** Linking two products links their variations: by attributes once each term is translated, then
  by SKU, then in order.
- **In the visitor's language.** The shop, cart, checkout, account, terms and returns pages resolve to their
  translation. Cart lines show the product in the current language, whatever language it was added in. Each
  order records its language (`_wcpl_language`).
- **One rule for every language.** A selling plan, discount rule, price list or catalog of the companion plugins
  that names a product or category holds for its translations too. Other plugins can ask through the filters
  `wp_woo_same_products` (IDs, product ID) and `wp_woo_same_categories` (IDs).
- **Currencies** are left to WPML's free WooCommerce Multilingual & Multicurrency plugin, which has a mode without
  the paid WPML. Whether it runs well beside Polylang isn't tested yet (#2).

## PHP API

```php
use WooPolylang\Wp\Translations;

Translations::link(['en' => 41, 'fr-CA' => 57]);   // products, pages or posts; true when it wrote anything
Translations::linkTerms(['en' => 12, 'fr' => 19]); // categories, tags, attribute terms
Translations::of(57);                               // ['en' => 41, 'fr' => 57]
Translations::slug('fr-BE');                        // the site's language for a source's code: 'fr'
```

A language may be given as the site's slug, a locale (`fr_CA`) or a BCP 47 tag (`fr-CA`). An exact match wins;
otherwise the same primary language does. Linking what is already linked writes nothing. When linking
products, the first one given is the source of the shared fields.

## Status

Built: translatable products and terms, shared-field and stock sync, variation linking, pages, cart and order
language, with unit tests; `tools/site-test.sh` checks them on a real WordPress, WooCommerce and Polylang. Still to do: a
run with the multi-currency plugin (#2).

## Development

```
composer install   # also wires the pre-commit hook
bash tools/ci.sh <result dir>   # the whole gate, in podman: format, types, tests, coverage, ratchets, audit
```

## License

AGPL-3.0-or-later.
