# Quick Order

`mage-os/module-quick-order` (`MageOS_QuickOrder`) — a module for Mage-OS / Magento Open Source.

Adds a storefront page, `/quickorder`, to fill the cart from a list of SKUs.

- One product per line, `SKU,quantity` (separator: comma, semicolon or tab), typed in a text area, pasted from a spreadsheet or uploaded as a CSV file with `sku,qty` columns; the form links to a sample file. After a semicolon or a tab, a comma is a decimal separator (`SKU;2,5`).
- *Preview* shows each line before anything reaches the cart: image, name, unit price at the quantity ordered (tier prices included), stock, subtotal, and the error the cart would raise (unknown SKU, out of stock, quantity not available...); a line in error has no subtotal. SKU and quantity are fixed in place, then previewed again. A quantity that is not a number above 0 is reported on its line, and a form without any SKU says "Please enter at least one SKU.".
- The cart's stock and quantity messages shown in the table (minimum, maximum, increments, decimal quantity, quantity not available, out of stock) are translated by the module in its five languages, for stores whose language pack lacks them; a language pack or theme that translates them takes precedence.
- On small screens (under 640 px), the table shows one block per line, each value under its column label; a variant matrix scrolls sideways.
- A logged-in customer can start from one of their orders: the form lists their 20 latest orders shown in *My Orders*, and *Preview* adds the products of the order picked (ordered quantities; a configurable product comes back as its variant's SKU, a bundle as the bundle's SKU). Only the customer's own orders are accepted, checked on the server.
- The table's SKU fields suggest products while you type the start of a SKU (from 2 characters) or of a name (from 3 characters), up to 10, in a list that works with the keyboard (arrows, Enter, Escape) and screen readers (ARIA combobox), in every browser. Picking a suggestion previews the table again, so the line shows its name, price and stock at once, and puts the focus in the next empty SKU field.
- A configurable SKU opens a matrix of its variants (last attribute in columns), with one quantity per variant. Variants go to the cart as their own simple SKUs.
- A grouped SKU lists its associated products, each with its default quantity times the grouped line's quantity (as on the product page). They go to the cart as their own SKUs.
- A bundle SKU, typed, imported or from a past order, is never added to the cart: the quick order cannot pick bundle options. Its line says "This product is ordered from its product page.", with a link to that page when the bundle is visible in the catalog and salable.
- Simple, virtual and downloadable products without required options go to the cart directly.
- On *Add to Cart*, the valid lines are added; the lines the cart refuses come back in the table, each with the cart's error, to be fixed and added again. When every line is added, the customer lands on the cart.
- At most 200 SKUs per submission and 490 rows per preview (lines plus variants of configurable products and products of grouped products), CSV files up to 1 MB.
- The page can be turned off, or reserved to some customer groups (see *Configuration*).
- The preview checks each line on its own: it does not count what is already in the cart, so a quantity that only fits without the cart's content is refused at *Add to Cart*.

No menu link is added: link to `/quickorder` from a CMS block or your navigation.

## Compatibility

Mage-OS 4, PHP 8.3 to 8.5. CI runs the check-extension workflow on the currently supported Mage-OS versions (today Mage-OS 4.2.0 with PHP 8.5); developed on Mage-OS 4.0.0 and, for this version, tested on Mage-OS 4.2.0 with PHP 8.5 (unit and integration tests, PHPStan, PHPCS); unit tests and static analysis also run on PHP 8.3 and 8.4. Mage-OS 3.6 and Magento Open Source 2.4.9 share the same Magento 2.4.9 base (`magento/framework` ^103.0.9): the module still installs on them, but is no longer tested there. GraphQL is not supported.

| Target | Status | Verified |
|---|---|---|
| Luma | Supported | Run on Mage-OS 4.0.0, PHP 8.5, Luma 4.0.0: suggestions, preview, variant matrix, add to cart with the mini cart refreshed. |
| Hyvä Theme | Supported | Run on Mage-OS 4.0.0, PHP 8.5, Hyvä default theme 1.5.4: suggestions, preview, variant matrix, add to cart with the mini cart refreshed. |
| Hyvä Checkout | Not applicable | The module stops at the cart and adds nothing to the checkout. |
| Loki Checkout | Not applicable | Same. |
| Elasticsuite | Supported | Run with Elasticsuite 2.12.2 as the search engine, under both themes (1.1). Suggestions query the product collection in SQL, not the search engine, by SKU and name prefix (since 2.0, run on Hyvä with Elasticsuite installed). |

What 1.2 adds to the page (subtotal column, tier prices, refused lines shown again after *Add to Cart*, sample file link, *Enabled* and *Allowed Customer Groups* settings) was written from the source and covered by unit tests and CI integration tests, not yet run in a store under either theme. To check: preview a product with a tier price at a quantity that reaches it; add a list with one unknown SKU and see it come back in the table; restrict the page to a group and open it as a guest.

What 1.3 adds (past orders, the suggestion list that replaces the browser's `<datalist>`, grouped products in the preview, bundles sent to their product page) was written from the source, with unit tests for the order ownership check and integration tests for grouped products run by CI only. It was not run in a store, under either theme, nor in Safari. To check, under Luma and Hyvä:

- Logged in with at least one order: the order list appears above the table; pick an order and click *Preview*; its products fill the table. Logged out: no list. Post `order` with another customer's order id: "This order cannot be found.", and nothing from that order.
- Suggestions, in Safari, Chrome and Firefox: type part of a product name in a SKU field, move with the arrow keys, pick with Enter (the form must not be submitted), close with Escape, pick with the mouse; with a screen reader, the list and the highlighted product are announced. The list sits under the field, above the table.
- Preview a bundle SKU, then pick an order that contains a bundle: the line shows the bundle's SKU and "This product is ordered from its product page." with a link to it; *Add to Cart* leaves it in the table.
- Preview a grouped SKU with a quantity of 2: its products are listed with twice their default quantity; set one to 0 and preview again: it stays at 0.

What 2.0 changes was run on Mage-OS 4.1.0 with PHP 8.4. Under the Hyvä default theme 1.5.5 and Luma: the preview shown when a suggestion is picked (mouse and keyboard), a form over 200 SKUs refused without losing its lines, lines in error without a subtotal, the one-block-per-line table at 390 px wide, *Add to Cart*. Under Hyvä only: the cart messages in German, the message of an empty form, a suggestion picked on a line at quantity 0, a preview cleared of its SKUs. Not run in a browser: the translation of the sold-out message, *Add to Cart* hidden on a refused form that was never previewed (integration test only), and the French, Spanish and Italian cart messages under Luma.

On Hyvä, the template uses Tailwind classes: rebuild the theme's styles after installing the module (it registers itself for Hyvä's Tailwind compilation).

## Installation

```bash
composer config repositories.mageos-quick-order vcs https://github.com/mage-os-lab/module-quick-order
composer require mage-os/module-quick-order
bin/magento module:enable MageOS_QuickOrder
bin/magento setup:upgrade
```

## Configuration

*Stores > Configuration > Sales > Quick Order > Quick Order* (ACL resource *Stores > Settings > Configuration > Quick Order*, `MageOS_QuickOrder::config`; website and store view scopes):

| Setting | Default | Effect |
|---|---|---|
| *Enabled* | Yes | When *No*, `/quickorder`, its suggestions and its *Add to Cart* answer a 404 page. |
| *Allowed Customer Groups* | General, Wholesale, Retailer (not *NOT LOGGED IN*; until 1.3, ALL GROUPS) | Customer groups that may use the page. *NOT LOGGED IN* stands for visitors. A visitor whose group is not allowed is sent to the login page; a logged-in customer of another group gets a 404 page. With no group selected, nobody gets in. |

By default visitors are sent to the login page: select *NOT LOGGED IN* (or *ALL GROUPS*) to open the page to them. A customer group you create is not allowed until you select it.

After changing either setting, flush the full page cache: the page is cached per customer group.

The page is `/quickorder`; link to it from a CMS block or your navigation.

## Getting started

1. Open `/quickorder` on the storefront.
2. Type one product per line, `SKU,quantity`, or upload a CSV or TXT file with `sku,qty` columns.
   Logged in, you can also pick one of your orders in the list above the table.
3. Click *Preview*: check the table, fix the lines in error, fill the variant matrix of configurable products, add lines with the empty rows (they suggest products as you type). To remove a line, clear its SKU or set its quantity to 0. Preview again as often as needed.
4. Click *Add to Cart*: you land on the cart. Lines the cart refuses stay in the table with their error: fix them and click *Add to Cart* again (the other lines are already in the cart).

![Quick order preview on Hyvä](docs/images/quick-order.png)

## Troubleshooting

- **"Please upload a .csv or .txt file"**: other extensions are refused.
- **"The CSV file is too large"**: the file is over 1 MB, or over PHP's `upload_max_filesize`. A file over PHP's `post_max_size` empties the whole form and is reported as "Please enter at least one SKU".
- **"Please enter a quantity greater than 0"**: the line's quantity is not a number, or is 0 or negative. In a file that separates columns with commas, write decimals with a point (`SKU,2.5`). *Add to Cart* reports it too and adds the other lines; to remove a line, set it to 0 and click *Preview*.
- **`/quickorder` answers a 404 page**: the page is disabled, or the customer's group is not among *Allowed Customer Groups*.
- **Visitors are sent to the login page**: *NOT LOGGED IN* is not among *Allowed Customer Groups*, the default after 1.3.
- **A line is reported with an error**: unknown SKU, out of stock, or a product that needs options (product with required custom options...); add those from the product page. Configurable products are ordered through their variant matrix, grouped products through the list of their products.
- **"This order cannot be found."**: the order is not one of the logged-in customer's, or its status is not shown in *My Orders*.
- **"This product is no longer available."**: the SKU belongs to a product of this website that is disabled, whether it comes from a past order, the text area or a file.
- **A line is reported as an unknown SKU although the product exists**: the product was deleted or renamed, or is not assigned to the store's website (reported as unknown on purpose, so that a website does not reveal another one's catalog).
- **The order list does not appear**: it is shown to logged-in customers who have orders, and needs JavaScript.
- **Suggestions miss a product**: only products visible on the storefront whose SKU or name starts with what is typed are suggested (not a word in the middle of the name), 10 at most; variants are reached through their configurable product.
- **"Please preview fewer configurable products at a time"**: a preview holds at most 490 rows, variants included (two form fields per row, within PHP's default `max_input_vars` of 1000). Preview the configurable products in several batches.

## More

- [CHANGELOG](CHANGELOG.md)
- [Security policy](SECURITY.md)
- [License](LICENSE.txt): Open Software License 3.0. This module contains no code from Adobe Commerce.
