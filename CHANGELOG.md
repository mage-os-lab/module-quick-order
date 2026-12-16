# Changelog

All notable changes to this module are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/).

## [2.0.0] - 2026-12-16

Visitors who are not logged in no longer get the quick order by default, suggestions match the start of the SKU or name, and picking one previews the table at once.

Upgrade: visitors who are not logged in no longer get the quick order by default. If your store relies on the default *Allowed Customer Groups* and must stay open to them, select *NOT LOGGED IN* (or *ALL GROUPS*) under *Stores > Configuration > Sales > Quick Order*, then flush the full page cache. A value already saved in the configuration is kept. On Hyvä, rebuild the theme's styles.

### Changed

- *Allowed Customer Groups* now defaults to General, Wholesale and Retailer instead of ALL GROUPS: visitors are sent to the login page, and the suggestions answer them a 404 page. A customer group you create must be selected to get in.
- Suggestions match the start of the SKU (from 2 characters) or of the product name (from 3 characters), SKU matches first, instead of any part of them: each keystroke no longer reads the whole catalog. A word in the middle of a name is no longer suggested.
- Picking a suggestion previews the table at once: the line shows its image, name, price and stock, instead of the SKU alone until *Preview* was clicked. The page is reloaded, as with *Preview*, and the focus goes to the next empty SKU field.

### Fixed

- The preview showed some of the cart's messages in English (decimal quantity, maximum quantity...) on stores whose language pack does not translate them: the module now translates the cart's stock and quantity messages in its five languages. A language pack or theme that translates them still takes precedence.
- The message of a sold-out product, "Product that you are trying to add is not available.", is translated too.
- A line in error no longer shows a subtotal (an absurd quantity showed one in the millions).
- *Preview* of a form without any SKU now says "Please enter at least one SKU." instead of showing the empty table again. Removing the last line of a preview (quantity set to 0) gives the empty form back, without that message.
- A preview or an *Add to Cart* refused as a whole (over 200 SKUs, no SKU...) no longer empties the form: the page comes back with the error, the typed lines and the table rows (an uploaded file must be chosen again). *Add to Cart* is only offered there if the table had already been previewed.
- Picking a suggestion on a line whose quantity is 0 no longer previews the table, which removed that line: the focus goes to its quantity.
- Clearing every SKU of a preview gives the empty form back, like setting their quantity to 0, instead of "Please enter at least one SKU."
- On a phone, the price, stock, quantity and subtotal columns went off the screen: under 640 px the table shows one block per line, each value under its column label (Luma and Hyvä). On Hyvä, rebuild the theme's styles.
- *Add to Cart* loads each product once instead of twice.

### Compatibility

- CI runs on Mage-OS 4.2.0 instead of 3.6.0: the module still installs on Mage-OS 3.6 and Magento Open Source 2.4.9, but is no longer tested there. PHP 8.3 to 8.5, as before. Development tools: PHPUnit 12 or 13.4 depending on the PHP version, Magento Coding Standard 42, phpstan-magento 0.45, check-extension actions 9.5.0.
- Luma, Hyvä Theme: the JSON answered to the suggestion list is unchanged (`[{sku, name}]`, 10 at most); run on Hyvä and Luma (Mage-OS 4.1.0). Hyvä Checkout, Loki Checkout: not applicable. Elasticsuite: suggestions still query the product collection in SQL.
- Luma, Hyvä Theme: the table's cells carry their column label (`data-th`), which Luma's responsive tables already display; Hyvä gets the same layout from the module's Tailwind source. A theme that overrides `MageOS_QuickOrder::form.phtml` keeps the old layout. Run on Hyvä and Luma at 390 px wide (Mage-OS 4.1.0).

## [1.3.0] - 2026-11-28

Customers can fill the table from one of their orders, suggestions work in every browser, and grouped products are listed in the preview.

Upgrade: on Hyvä, rebuild the theme's styles. A theme that overrides `MageOS_QuickOrder::form.phtml` must rename the matrix fields from `rows[n][…]` to `cells[n][…]`.

### Added

- Logged-in customers can pick one of their 20 latest orders above the table: *Preview* adds its products with the ordered quantities. Only the customer's own orders, with a status shown in *My Orders*, are accepted.
- A grouped SKU lists its associated products in the preview, each with its default quantity times the grouped line's quantity; they go to the cart as their own SKUs.

### Changed

- Suggestions are shown in the module's own list instead of the browser's `<datalist>`: searching by name now works in Safari, and the list is used with the arrow keys, Enter and Escape, and announced by screen readers.
- A preview counts the products of grouped products in its 490 rows.
- The fields of the variant and grouped product matrices are posted as `cells[n][sku]` and `cells[n][qty]` instead of `rows[n][...]`: a theme that overrides `MageOS_QuickOrder::form.phtml` must rename them.
- The module now requires `magento/module-grouped-product` and `magento/module-sales`, which are part of every Mage-OS installation.

### Fixed

- A disabled product, from a past order or typed, is reported as "This product is no longer available." instead of "Unknown SKU.". A product not assigned to the store's website is still reported as an unknown SKU, so that one website does not reveal another one's catalog.
- A bundle from a past order came back with the SKU of the order line, built from its options, and was reported as "Unknown SKU.". It now comes back with the bundle's SKU.
- A bundle SKU, from a past order, typed or imported, is never added to the cart, as the quick order cannot pick its options: its line says "This product is ordered from its product page.", with a link to that page when the bundle is visible and salable. Before, it showed the cart's message about missing options.
- *Add to Cart*: a line whose quantity is 0 or invalid stays in the table with its error and is not added, instead of disappearing without a message. *Preview* still removes a line set to 0.

### Compatibility

- Luma and Hyvä Theme: these changes were written from the source and not yet run in a store nor in Safari; unit tests cover the order ownership check, how the order lines join the form and bundle lines, CI integration tests cover grouped products.
- Hyvä Checkout, Loki Checkout: not applicable. Elasticsuite: suggestions still query the product collection in SQL.

## [1.2.0] - 2026-11-24

Lines the cart refuses stay in the table to be corrected, the preview shows tier prices and line subtotals, and the page can be turned off or reserved to some customer groups.

Upgrade: admin roles that must change the new settings need the resource *Stores > Settings > Configuration > Quick Order*. On Hyvä, rebuild the theme's styles.

### Added

- Settings under *Stores > Configuration > Sales > Quick Order*: *Enabled*, and *Allowed Customer Groups* to reserve the page to some groups. Defaults keep the page open to everyone.
- Preview: the unit price follows the quantity (tier prices), and a *Subtotal* column shows the line's amount.
- A comma is read as a decimal separator on lines split by a semicolon or a tab (`SKU;2,5`), as spreadsheets paste them.
- A link to a sample CSV file under the file field.

### Changed

- *Add to Cart*: lines the cart refuses come back in the table with the cart's error, instead of a list of messages on the cart page; the customer lands on the cart only when every line was added.
- A quantity that is not a number above 0 (`SKU,abc`, `SKU,0`) is reported on its line; it was read as 1 before.
- A preview holds at most 490 rows instead of 500: with the form's other fields, 500 rows went past PHP's default `max_input_vars` and the last rows could be dropped.
- Suggestions list the SKUs that start with what is typed first, then sort by SKU.
- The module now requires `magento/module-config`, which is part of every Mage-OS installation.

### Fixed

- A file refused by PHP (over `upload_max_filesize`, partial upload) was ignored without a word; it is now reported.

### Compatibility

- Luma and Hyvä Theme: these changes were written from the source and not yet run in a store; unit tests cover the line parser, the access rules and the upload errors.
- Hyvä Checkout, Loki Checkout: not applicable. Elasticsuite: suggestions still query the product collection in SQL.

## [1.1.0] - 2026-11-23

Quick order lines can now be previewed, corrected and completed before anything reaches the cart, with product suggestions and a variant matrix for configurable products.

Upgrade: on Hyvä, rebuild the theme's styles, as the form uses new Tailwind classes.

### Added

- Preview: a table shows each line before it reaches the cart, with image, name, price, stock and the error the cart would raise; SKU and quantity are corrected in place, then previewed again.
- Suggestions: the table's SKU fields suggest products while a SKU or a product name is typed.
- Configurable products: a configurable SKU opens a matrix of its variants, with one quantity per variant; variants go to the cart as their own simple SKUs.
- A preview holds at most 500 rows, variants of configurable products included; beyond that, the customer is asked to preview fewer configurable products at a time.

### Changed

- The form's first button is now *Preview*; *Add to Cart* appears once lines are previewed. Before, the form added the lines to the cart directly. Posting `lines` or `csv` straight to `/quickorder/index/add` still works.
- The module now requires `magento/module-configurable-product`, `magento/module-quote` and `magento/module-store`, which are part of every Mage-OS installation.

### Fixed

- A request with a malformed `lines` parameter ended in an error page; it is now ignored.

### Compatibility

- Luma (4.0.0) and Hyvä Theme (1.5.4): suggestions, preview, variant matrix and add to cart were run on Mage-OS 4.0.0 with PHP 8.5.
- Elasticsuite (2.12.2): run as the search engine under both themes; suggestions do not go through the search engine.
- Hyvä Checkout and Loki Checkout: not applicable, the module stops at the cart.
- The 500-row limit of a preview was not run against a catalog large enough to reach it.

## [1.0.0] - 2026-11-17

### Added

- Storefront page `/quickorder` that fills the cart from `SKU,quantity` lines, typed or uploaded as a `.csv` / `.txt` file (at most 200 SKUs, 1 MB).
- Unknown SKUs and products that need options are reported one by one; the other lines are added.
- Storefront: Hyvä default theme and Luma; the module registers itself for Hyvä's Tailwind compilation.
- Admin and storefront texts translated into French, German, Spanish and Italian.
- Supports Mage-OS 3.6 and 4.x / Magento Open Source 2.4.9 (`magento/framework` ^103.0.9), PHP 8.3 to 8.5.
