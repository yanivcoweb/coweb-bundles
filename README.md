# CoWeb Bundles

WooCommerce plugin: a product that is a bundle of other products. A bundle can include specific variations.

The screens and texts are in Hebrew (RTL).

## What it does

- **Product type "חבילה"** (`coweb_bundle`) in the product data box. It is sold like a simple product: its own price, stock and shipping, and one line in the cart.
- **"חבילה" tab** (shown only for that type). Each row has:
  - a product, picked with WooCommerce's own product search. Bundles are left out of the search.
  - for a variable product, a second list for choosing one of its variations;
  - a quantity.

  Under the rows you see the parts' value, the bundle price and the saving. A row of a variable product with no variation chosen is not saved, and a notice says so. Another notice warns when the bundle costs more than its parts bought separately.
- **Product page:** a "מה בחבילה" table with each item's price, the parts' total and the saving. It sits under the price, at `woocommerce_single_product_summary` priority 25.
- **Shop and category pages:** a saving tag on bundles, and a `cdb-bundle-card` post class.
- **Cart, checkout and order:** the contents as a list under the line item. The order keeps a snapshot of the contents at the time of purchase.
- **WP-CLI:** `wp coweb-bundles savings [--product=<id>] [--format=table|json|csv] [--strict]` lists each bundle's parts value, price and saving. Without `--strict` it warns when a bundle costs more than its parts; with `--strict` it exits with an error.

The plugin does not change prices or stock. The customer buys the bundle as one ordinary WooCommerce product.

**Upgrading from 1.0.x:** before 1.1.0, a bundle was a simple product with contents. On the first load of 1.1.0, those products switch to the "חבילה" type once. Their ids are kept in the option `coweb_bundles_migrated_1_1_0`. If a product's type changes away from "חבילה", its contents are cleared on save.

## Data

| Meta key | Holds |
|---|---|
| `_coweb_bundle_contents` (on the bundle) | `[{ "product_id": int, "qty": int }]`. Each id is a simple product or a variation, never a variable parent. |
| `_coweb_bundle_snapshot` (on the order item) | The contents with names and prices at the time of purchase. |

A product is a bundle when it has at least one row. Since 1.1.0 only products of type `coweb_bundle` (`Contents::TYPE`) have rows.

## For developers

- `Coweb\Bundles\Contents` reads and writes the contents: `get`, `set`, `is_bundle`, `rows`, `lines`, `components_total`, `savings`, `price_above_parts`, `bundle_ids`.
- The action `coweb_bundles_saved( int $product_id, array $rows )` fires after the contents are saved.
- To override the template, copy `templates/bundle-contents.php` to `your-theme/coweb-bundles/bundle-contents.php`.
- CSS classes use the `cdb-bundle` prefix. Colours are CSS variables on `.cdb-bundle`, such as `--cdb-primary`.

## Requirements

WordPress 6.5+, WooCommerce and PHP 7.4+.
