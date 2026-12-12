<?php
// Heading
$_['heading_title'] = 'Price aggregators & marketplaces';

// Text
$_['text_extension'] = 'Extensions';
$_['text_success'] = 'Settings saved. Feeds will be rebuilt on the next request from a platform or by cron — or press “Rebuild now”.';
$_['text_edit'] = 'Feeds for Prom.ua, Price.ua, E-Katalog and Hotline.ua';
$_['text_feeds_intro'] = 'One address, four feeds: the platform is selected by the for parameter. In a browser the feed opens as a table, platforms get XML. The ready file is cached for 6 hours; a stale file is served at once and refreshed in the background.';
$_['text_yes'] = 'Yes';
$_['text_platform_settings'] = 'Platform settings';
$_['text_copied'] = 'Copied';
$_['text_rebuilding'] = 'Building…';
$_['text_rebuilt'] = 'Done: %s products in %s s, file %s.';
$_['text_unsaved'] = 'Note: there are unsaved changes — the feed was built with the saved settings.';
$_['text_selected'] = 'Selected: %s';
$_['text_implied'] = 'excluded too';
$_['text_no_manufacturers'] = 'No manufacturers.';
$_['text_no_stats'] = 'The feed has not been built yet. Press “Rebuild now”.';
$_['text_stale'] = 'Cache is older than 6 hours or settings changed — the feed will be refreshed on the next request.';
$_['text_write_failed'] = 'Could not write the feed file to the cache (check permissions of storage/cache).';
$_['text_seconds'] = '%s s';
$_['text_stats_count'] = 'Products in feed';
$_['text_stats_built'] = 'Built';
$_['text_stats_time'] = 'Build time';
$_['text_stats_size'] = 'File size';
$_['text_stats_skipped'] = 'Checked %s, skipped:';
$_['text_stats_none_skipped'] = 'nothing';
$_['text_cron'] = 'Cron: rebuild all enabled feeds';
$_['help_cron'] = 'Add to the server scheduler every 6 hours (all enabled platforms are built in a single pass over the catalogue):';
$_['text_cron_note'] = 'The key in this link is secret — do not publish it. Give platforms the addresses from the cards, without the key.';

// Reasons
$_['reason_excluded'] = 'excluded by filter';
$_['reason_out_of_stock'] = 'out of stock';
$_['reason_no_price'] = 'no price / below minimum';
$_['reason_no_description'] = 'no description';
$_['reason_no_image'] = 'no image';
$_['reason_no_category'] = 'no active category';
$_['reason_no_vendor'] = 'no manufacturer';

// Platform hints
$_['hint_platform_prom'] = 'YML per the Prom.ua help: name and description go both to name/description and name_ua/description_ua (HTML description in CDATA), up to 10 images, SKU in vendorCode, barcode in gtin, stock in quantity_in_stock. The manufacturer is imported only if it exists in the Prom database.';
$_['hint_platform_priceua'] = 'Native Price.ua XML (recommended by the platform over YML): description without HTML, old price in oldprice. The format has no availability field, so out-of-stock products are skipped by default.';
$_['hint_platform_ekatalog'] = 'YML (E-Katalog accepts the Yandex.Market format): vendor, name, price, url, categoryId are required — products without a manufacturer are skipped; plain-text description, https images only.';
$_['hint_platform_hotline'] = 'Hotline XML: HTML is forbidden in all fields, price in priceRUAH, the specification has no old-price field. Products without a manufacturer are skipped. Availability: “В наявності” / “Під замовлення” (with days to dispatch).';

// Tabs
$_['tab_platforms'] = 'Platforms';
$_['tab_filters'] = 'Filters';

// Entry
$_['entry_status'] = 'Module status';
$_['help_status'] = 'Disabled — no feed is served even if a platform is enabled.';
$_['entry_platform_status'] = 'Enabled';
$_['entry_feed_url'] = 'Feed address for the platform';
$_['entry_utm_source'] = 'utm_source';
$_['entry_utm_medium'] = 'utm_medium';
$_['entry_utm_campaign'] = 'utm_campaign';
$_['help_utm'] = 'Tags are appended to product links. An empty field adds no tag.';
$_['entry_shop_name'] = 'Shop name (name)';
$_['entry_firm_name'] = 'Shop name (firmName)';
$_['entry_company'] = 'Company (company)';
$_['entry_firm_id'] = 'Hotline shop ID (firmId)';
$_['help_firm_id'] = 'The code from the Hotline account or Hotline emails. Empty — the tag is omitted.';
$_['entry_shipping_days'] = 'Days to dispatch (shipping)';
$_['help_shipping_days'] = '0 — today, 1–2, 3–6… Empty — the tag is added only for “Під замовлення” (3 days), where Hotline requires it.';
$_['entry_platform_max_images'] = 'Images per product';
$_['help_platform_max_images'] = 'Empty — the general value from the “Filters” tab.';
$_['entry_out_of_stock'] = 'Include out-of-stock products';
$_['help_out_of_stock'] = 'Prom and E-Katalog get them with available="false", Hotline as “Під замовлення”, Price.ua without a mark. Better keep it off on pay-per-click platforms. “In stock only” in Filters overrides this.';
$_['entry_platform_exclude'] = 'Also exclude categories (this platform only)';
$_['entry_only_in_stock'] = 'In stock only';
$_['help_only_in_stock'] = 'Quantity > 0. Applies to all platforms; when off, each platform card decides.';
$_['entry_min_price'] = 'Minimum price, UAH';
$_['help_min_price'] = 'Cheaper products (special price included) are not added to feeds.';
$_['entry_max_images'] = 'Max images per product';
$_['help_max_images'] = '1 to 10 (Prom accepts up to 10). Original image/… files are used without resizing; repeats of the same file are dropped.';
$_['entry_exclude_categories'] = 'Excluded categories';
$_['help_exclude_categories'] = 'Exclusion also applies to all subcategories. A product in at least one excluded category is not added to feeds.';
$_['entry_exclude_manufacturers'] = 'Excluded manufacturers';
$_['entry_exclude_products'] = 'Excluded products (product_id)';
$_['help_exclude_products'] = 'IDs separated by comma, space or new line.';
$_['placeholder_filter'] = 'Search…';
$_['text_select_none'] = 'Clear all';

// Button
$_['button_copy'] = 'Copy';
$_['button_view'] = 'View';
$_['button_xml'] = 'XML';
$_['button_rebuild'] = 'Rebuild now';

// Error
$_['error_permission'] = 'Warning: You do not have permission to modify this module!';
$_['error_warning'] = 'Warning: Please check the form carefully for errors!';
$_['error_min_price'] = 'Minimum price must be a number from 0!';
$_['error_max_images'] = 'Images must be a whole number from 1 to 10!';
$_['error_shipping_days'] = 'Days to dispatch must be a whole number from 0 to 60!';
$_['error_rebuild'] = 'Could not rebuild the feed: %s';
