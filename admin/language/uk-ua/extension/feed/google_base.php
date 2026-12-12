<?php
// Heading
$_['heading_title'] = 'Google Base';

// Text
$_['text_extension'] = 'Розширення';
$_['text_success'] = 'Налаштування модуля оновлено!';
$_['text_edit'] = 'Редагувати';
$_['text_import'] = 'Скачайте список категорій <a href="https://support.google.com/merchants/answer/160081?hl=ru" target="_blank" class="alert-link">натисніть тут</a> та виберіть номер ID файлу (.txt) . Імпортуйте з допомогою зеленої кнопки імпорту.';

// Column
$_['column_google_category'] = 'Google Категорія';
$_['column_category'] = 'Категорія';
$_['column_action'] = 'Дія';

// Entry
$_['entry_google_category'] = 'Google Категорія';
$_['entry_category'] = 'Категорії';
$_['entry_data_feed'] = 'URL каналу';
$_['entry_status'] = 'Статус';

// Error
$_['error_permission'] = 'У Вас немає прав для управління цим модулем!';
$_['error_upload'] = 'Файл не може бути завантажений!';
$_['error_filetype'] = 'Невірний тип файла!';

// Профілі фіду
$_['tab_settings'] = 'Налаштування';
$_['tab_profiles'] = 'Профілі фіду';
$_['text_profiles_intro'] = 'Профіль — окремий фід зі своїми правилами добору товарів. Подайте в Merchant Center невеликий тестовий фід, а повний лишіть як є.';
$_['text_profile_add'] = 'Додати профіль';
$_['text_profile_edit'] = 'Редагувати профіль';
$_['text_profile_none'] = 'Профілів ще нема.';
$_['text_profile_saved'] = 'Профіль збережено.';
$_['text_profile_deleted'] = 'Профіль видалено.';
$_['text_profile_confirm_delete'] = 'Видалити профіль?';
$_['text_profile_copied'] = 'Адресу скопійовано';
$_['text_profile_products'] = 'товарів';
$_['column_profile_name'] = 'Назва';
$_['column_profile_status'] = 'Статус';
$_['column_profile_count'] = 'Товарів';
$_['column_profile_url'] = 'Адреса фіду';
$_['column_profile_modified'] = 'Змінено';
$_['entry_profile_name'] = 'Назва';
$_['entry_profile_slug'] = 'Код у посиланні';
$_['entry_profile_status'] = 'Профіль увімкнено';
$_['entry_profile_categories'] = 'Категорії';
$_['entry_profile_subcategories'] = 'З підкатегоріями';
$_['entry_profile_manufacturers'] = 'Виробники';
$_['entry_profile_products'] = 'Окремі товари';
$_['entry_profile_import'] = 'Імпорт списку';
$_['entry_profile_exclude'] = 'Виключити';
$_['entry_profile_exclude_products'] = 'Товари';
$_['entry_profile_exclude_categories'] = 'Категорії (з підкатегоріями)';
$_['entry_profile_filters'] = 'Фільтри';
$_['entry_only_in_stock'] = 'Лише в наявності';
$_['entry_only_with_image'] = 'Лише з фото';
$_['entry_price_from'] = 'Ціна від';
$_['entry_price_to'] = 'Ціна до';
$_['placeholder_profile_name'] = 'Напр., Merchant — відлякувачі';
$_['placeholder_filter'] = 'Пошук…';
$_['placeholder_product_search'] = 'Почніть вводити назву або модель';
$_['placeholder_import_list'] = 'ID, модель або SKU — по одному в рядку або через кому / крапку з комою';
$_['hint_profile_empty'] = 'Якщо не вибрано ні категорій, ні виробників, ні товарів — у фід піде весь каталог (з урахуванням виключень і фільтрів).';
$_['hint_profile_slug'] = 'Лише a–z, 0–9 і дефіс. Це кінець адреси фіду.';
$_['hint_profile_count'] = 'Рахується без правил Merchant (опис, фото, ціна від 5 грн) — реальний фід може бути трохи меншим.';
$_['text_select_all'] = 'Усі';
$_['text_select_none'] = 'Жодної';
$_['text_selected'] = 'Вибрано';
$_['text_import_add'] = 'Додати до списку';
$_['text_import_replace'] = 'Замінити список';
$_['text_import_file'] = 'Файл .txt / .csv';
$_['text_import_run'] = 'Імпортувати';
$_['text_import_result'] = 'Знайдено %s, не знайдено %s';
$_['text_import_unmatched'] = 'Не знайдено:';
$_['text_preview_total'] = 'У фід потрапить: %s товарів';
$_['text_preview_first'] = 'Перші 20';
$_['text_preview_empty'] = 'Нічого не підпадає під правила.';
$_['text_feed_all_cron'] = 'Крон для перебудови всіх фідів';
$_['button_profile_save'] = 'Зберегти профіль';
$_['button_profile_cancel'] = 'Скасувати';
$_['button_copy'] = 'Копіювати';
$_['error_profile_name'] = 'Вкажіть назву профілю!';
$_['error_profile_slug'] = 'Код: лише a–z, 0–9 і дефіс (до 60 символів)!';
$_['error_profile_slug_used'] = 'Профіль з таким кодом уже є!';
$_['error_profile_not_found'] = 'Профіль не знайдено!';
$_['error_import_empty'] = 'Список порожній!';

// Шокер-сайти: повний фід вимкнено (Dangerous products у Merchant), слова-виключення профілю
$_['text_profiles_intro'] = 'Профіль — окремий фід зі своїми правилами добору товарів. У Merchant Center подавайте лише профіль «Merchant — дозволені»: електрошокери, балончики, кийки й ножі Google забороняє (Dangerous products).';
$_['entry_full_feed'] = 'Повний фід';
$_['help_full_feed'] = 'Вимкнено — адреса без &profile= (і &exclude=) віддає 404. Не вмикайте без потреби: повний каталог порушує правила Merchant щодо зброї самооборони.';
$_['help_data_feed'] = 'Адреса повного фіду. Працює лише коли «Повний фід» увімкнено; для Merchant беріть адресу профілю на вкладці «Профілі фіду».';
$_['entry_profile_exclude_words'] = 'Слова в назві';
$_['placeholder_exclude_words'] = 'шокер, балончик, кийок…';
$_['hint_profile_exclude_words'] = 'Через кому. Товар, у назві якого (будь-якою мовою) є хоч одне з цих слів чи їх частин, у профіль не потрапить.';
