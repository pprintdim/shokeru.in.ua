<?php
// Heading
$_['heading_title']          = 'Google Base';

// Text
$_['text_extension']         = 'Extensions';
$_['text_success']           = 'Success: You have modified Google Base feed!';
$_['text_edit']              = 'Edit Google Base';
$_['text_import']            = 'To download the latest Google category list by <a href="https://support.google.com/merchants/answer/160081?hl=en" target="_blank" class="alert-link">clicking here</a> and choose taxonomy with numeric IDs in Plain Text (.txt) file. Upload via the green import button.';

// Column
$_['column_google_category'] = 'Google Category';
$_['column_category']        = 'Category';
$_['column_action']          = 'Action';

// Entry
$_['entry_google_category']  = 'Google Category';
$_['entry_category']         = 'Category';
$_['entry_data_feed']        = 'Data Feed Url';
$_['entry_status']           = 'Status';

// Error
$_['error_permission']       = 'Warning: You do not have permission to modify Google Base feed!';
$_['error_upload']           = 'File could not be uploaded!';
$_['error_filetype']         = 'Invalid file type!';

// Профілі фіду
$_['tab_settings'] = 'Settings';
$_['tab_profiles'] = 'Feed profiles';
$_['text_profiles_intro'] = 'A profile is a separate feed with its own product selection rules. Submit a small test feed to Merchant Center and keep the full one as is.';
$_['text_profile_add'] = 'Add profile';
$_['text_profile_edit'] = 'Edit profile';
$_['text_profile_none'] = 'No profiles yet.';
$_['text_profile_saved'] = 'Profile saved.';
$_['text_profile_deleted'] = 'Profile deleted.';
$_['text_profile_confirm_delete'] = 'Delete this profile?';
$_['text_profile_copied'] = 'URL copied';
$_['text_profile_products'] = 'products';
$_['column_profile_name'] = 'Name';
$_['column_profile_status'] = 'Status';
$_['column_profile_count'] = 'Products';
$_['column_profile_url'] = 'Feed URL';
$_['column_profile_modified'] = 'Modified';
$_['entry_profile_name'] = 'Name';
$_['entry_profile_slug'] = 'URL code';
$_['entry_profile_status'] = 'Profile enabled';
$_['entry_profile_categories'] = 'Categories';
$_['entry_profile_subcategories'] = 'Include subcategories';
$_['entry_profile_manufacturers'] = 'Manufacturers';
$_['entry_profile_products'] = 'Individual products';
$_['entry_profile_import'] = 'List import';
$_['entry_profile_exclude'] = 'Exclude';
$_['entry_profile_exclude_products'] = 'Products';
$_['entry_profile_exclude_categories'] = 'Categories (with subcategories)';
$_['entry_profile_filters'] = 'Filters';
$_['entry_only_in_stock'] = 'In stock only';
$_['entry_only_with_image'] = 'With image only';
$_['entry_price_from'] = 'Price from';
$_['entry_price_to'] = 'Price to';
$_['placeholder_profile_name'] = 'e.g. Merchant — repellers';
$_['placeholder_filter'] = 'Search…';
$_['placeholder_product_search'] = 'Start typing a name or model';
$_['placeholder_import_list'] = 'ID, model or SKU - one per line or separated by comma / semicolon';
$_['hint_profile_empty'] = 'If no categories, manufacturers or products are selected, the whole catalog goes into the feed (exclusions and filters still apply).';
$_['hint_profile_slug'] = 'Only a-z, 0-9 and hyphen. This is the end of the feed URL.';
$_['hint_profile_count'] = 'Counted without Merchant rules (description, image, price from 5 UAH) - the real feed may be slightly smaller.';
$_['text_select_all'] = 'All';
$_['text_select_none'] = 'None';
$_['text_selected'] = 'Selected';
$_['text_import_add'] = 'Add to list';
$_['text_import_replace'] = 'Replace list';
$_['text_import_file'] = '.txt / .csv file';
$_['text_import_run'] = 'Import';
$_['text_import_result'] = 'Found %s, not found %s';
$_['text_import_unmatched'] = 'Not found:';
$_['text_preview_total'] = 'Products in feed: %s';
$_['text_preview_first'] = 'First 20';
$_['text_preview_empty'] = 'Nothing matches the rules.';
$_['text_feed_all_cron'] = 'Cron URL to rebuild all feeds';
$_['button_profile_save'] = 'Save profile';
$_['button_profile_cancel'] = 'Cancel';
$_['button_copy'] = 'Copy';
$_['error_profile_name'] = 'Enter a profile name!';
$_['error_profile_slug'] = 'Code: only a-z, 0-9 and hyphen (up to 60 chars)!';
$_['error_profile_slug_used'] = 'A profile with this code already exists!';
$_['error_profile_not_found'] = 'Profile not found!';
$_['error_import_empty'] = 'The list is empty!';

// Stun-gun stores: full feed disabled (Dangerous products in Merchant), profile exclude words
$_['text_profiles_intro'] = 'A profile is a separate feed with its own product selection rules. Submit only the «Merchant — дозволені» profile to Merchant Center: stun guns, pepper sprays, batons and knives are prohibited by Google (Dangerous products).';
$_['entry_full_feed'] = 'Full feed';
$_['help_full_feed'] = 'Disabled — the URL without &profile= (and &exclude=) returns 404. Do not enable unless needed: the full catalog violates Merchant policy on self-defense weapons.';
$_['help_data_feed'] = 'Full feed URL. Works only while «Full feed» is enabled; for Merchant use a profile URL from the «Feed profiles» tab.';
$_['entry_profile_exclude_words'] = 'Words in name';
$_['placeholder_exclude_words'] = 'stun, spray, baton…';
$_['hint_profile_exclude_words'] = 'Comma separated. A product whose name (in any language) contains any of these words or their parts is left out of the profile.';
