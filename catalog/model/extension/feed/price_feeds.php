<?php
// Фіди для агрегаторів і маркетплейсів: Prom.ua (YML), Price.ua (рідний XML), E-Katalog (YML), Hotline.ua (XML Hotline).
// Адреса: index.php?route=extension/feed/price_feeds&for=<prom|priceua|ekatalog|hotline>; керування — адмінка: Розширення → Канали.
//
// Збірка потокова: товари читаються пачками по CHUNK (keyset за product_id), фото/атрибути/категорії — одним запитом на пачку,
// кожна пропозиція одразу дописується у тимчасовий файл майданчика. Наприкінці файл збирається як шапка + категорії
// (лише ті, що потрібні товарам фіду, з усіма батьками) + пропозиції і атомарно (rename) підміняє кеш DIR_CACHE/price_feeds-<for>.xml.
// Поруч пишеться price_feeds-<for>.json — статистика збірки й «чому відсіяно» (її читає адмінка).
// Усі майданчики будуються за один прохід по каталогу (кілька файлів пишуться паралельно).
//
// Перелік майданчиків і дефолти налаштувань продубльовано в shk_panel/controller/extension/feed/price_feeds.php — міняти разом.
class ModelExtensionFeedPriceFeeds extends Model {
	const CHUNK = 500;
	const TTL = 21600; // 6 год
	const MAX_IMAGES = 10; // Prom приймає до 10 фото
	const MAX_PARAMS = 100; // Prom: до 100 характеристик на позицію

	// категорії-вітрини (напр. «Розпродаж»): категорію товару беремо з інших його категорій, якщо вони є. У шокерів таких нема
	const SHOWCASE_IDS = array();

	// причини відсіювання — у порядку перевірки
	const REASONS = array('excluded', 'out_of_stock', 'no_price', 'no_description', 'no_image', 'no_category', 'no_vendor');

	// format: формат файлу; out_of_stock: дефолт «товари без залишку теж»; vendor_required: без виробника майданчик позицію не прийме;
	// text_limit: межа довжини опису без HTML (0 — опис з HTML у CDATA)
	private static $platforms = array(
		'prom'     => array('title' => 'Prom.ua',    'format' => 'yml',     'out_of_stock' => 1, 'vendor_required' => false, 'text_limit' => 0),
		'priceua'  => array('title' => 'Price.ua',   'format' => 'priceua', 'out_of_stock' => 0, 'vendor_required' => false, 'text_limit' => 3000),
		'ekatalog' => array('title' => 'E-Katalog',  'format' => 'yml',     'out_of_stock' => 0, 'vendor_required' => true,  'text_limit' => 3000),
		'hotline'  => array('title' => 'Hotline.ua', 'format' => 'hotline', 'out_of_stock' => 0, 'vendor_required' => true,  'text_limit' => 3000)
	);

	private $base = null;

	public function getPlatforms() {
		return self::$platforms;
	}

	public function isPlatform($code) {
		return is_string($code) && isset(self::$platforms[$code]);
	}

	// ключ для крона й адмінки: ?refresh=<ключ> — примусова перебудова, ?key=<ключ> — перегляд вимкненого майданчика
	public function key() {
		return substr(hash_hmac('sha256', 'price-feeds-refresh', DB_PASSWORD), 0, 24);
	}

	public function cacheFile($code, $ext = 'xml') {
		return DIR_CACHE . 'price_feeds-' . $code . '.' . $ext;
	}

	public function isFresh($code) {
		$file = $this->cacheFile($code);

		return is_file($file) && filemtime($file) > time() - self::TTL;
	}

	public function getStats($code) {
		$file = $this->cacheFile($code, 'json');

		if (!is_file($file)) {
			return null;
		}

		$stats = json_decode((string)file_get_contents($file), true);

		return is_array($stats) ? $stats : null;
	}

	// ---- Налаштування ----

	private function ints($value) {
		if (!is_array($value)) {
			$value = preg_split('/[^0-9]+/', (string)$value);
		}

		return array_values(array_unique(array_filter(array_map('intval', $value))));
	}

	private function value($array, $key, $default) {
		return (is_array($array) && array_key_exists($key, $array) && $array[$key] !== null) ? $array[$key] : $default;
	}

	// Налаштування з дефолтами (ключ, якого ще нема в oc_setting, = дефолт; порожній рядок, збережений користувачем, лишається порожнім)
	public function getSettings() {
		$config = $this->config;
		$shop_name = (string)$config->get('config_name');

		$min_price = $config->get('feed_price_feeds_min_price');
		$max_images = (int)$config->get('feed_price_feeds_max_images');

		$settings = array(
			'status'                => (int)$config->get('feed_price_feeds_status'),
			'only_in_stock'         => (int)$config->get('feed_price_feeds_only_in_stock'),
			'min_price'             => ($min_price !== null && $min_price !== '' && is_numeric($min_price)) ? max(0, (float)$min_price) : 5.0,
			'max_images'            => $max_images > 0 ? min(self::MAX_IMAGES, $max_images) : self::MAX_IMAGES,
			'exclude_categories'    => $this->ints($config->get('feed_price_feeds_exclude_categories') ?: array()),
			'exclude_manufacturers' => $this->ints($config->get('feed_price_feeds_exclude_manufacturers') ?: array()),
			'exclude_products'      => $this->ints((string)$config->get('feed_price_feeds_exclude_products')),
			'platforms'             => array()
		);

		$saved = $config->get('feed_price_feeds_platforms');

		foreach (self::$platforms as $code => $info) {
			$row = (is_array($saved) && isset($saved[$code]) && is_array($saved[$code])) ? $saved[$code] : array();
			$images = (int)$this->value($row, 'max_images', 0);
			$shipping = $this->value($row, 'shipping_days', '1');

			$settings['platforms'][$code] = array(
				'status'             => (int)$this->value($row, 'status', 0),
				'out_of_stock'       => (int)$this->value($row, 'out_of_stock', $info['out_of_stock']),
				'utm_source'         => trim((string)$this->value($row, 'utm_source', $code)),
				'utm_medium'         => trim((string)$this->value($row, 'utm_medium', 'cpc')),
				'utm_campaign'       => trim((string)$this->value($row, 'utm_campaign', 'price_feed')),
				'exclude_categories' => $this->ints($this->value($row, 'exclude_categories', array())),
				'shop_name'          => trim((string)$this->value($row, 'shop_name', $shop_name)),
				'company'            => trim((string)$this->value($row, 'company', $shop_name)),
				'firm_id'            => trim((string)$this->value($row, 'firm_id', '')),
				'shipping_days'      => ($shipping === '' || !is_numeric($shipping)) ? '' : (string)max(0, (int)$shipping),
				'max_images'         => $images > 0 ? min(self::MAX_IMAGES, $images) : $settings['max_images']
			);
		}

		return $settings;
	}

	// ---- Дані каталогу ----

	// Дерево активних категорій магазину: category_id => [parent_id, name]
	private function getCategoryTree() {
		$query = $this->db->query("SELECT c.category_id, c.parent_id, cd.name FROM `" . DB_PREFIX . "category` c LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = c.category_id AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "') INNER JOIN `" . DB_PREFIX . "category_to_store` c2s ON (c2s.category_id = c.category_id AND c2s.store_id = '" . (int)$this->config->get('config_store_id') . "') WHERE c.status = '1'");

		$tree = array();

		foreach ($query->rows as $row) {
			$tree[(int)$row['category_id']] = array('parent_id' => (int)$row['parent_id'], 'name' => (string)$row['name']);
		}

		return $tree;
	}

	// вибрані категорії + усі їхні нащадки: category_id => true
	private function withDescendants($ids) {
		$ids = $this->ints($ids);

		if (!$ids) {
			return array();
		}

		$result = array_fill_keys($ids, true);
		$query = $this->db->query("SELECT DISTINCT category_id FROM `" . DB_PREFIX . "category_path` WHERE path_id IN (" . implode(',', $ids) . ")");

		foreach ($query->rows as $row) {
			$result[(int)$row['category_id']] = true;
		}

		return $result;
	}

	// Пачка активних товарів магазину після $last_id (ті самі умови й ціна, що в model_catalog_product->getProduct: знижка на 1 шт. замінює ціну)
	private function getProductChunk($last_id, $limit) {
		$customer_group_id = (int)$this->config->get('config_customer_group_id');

		$query = $this->db->query("SELECT p.product_id, p.model, p.sku, p.upc, p.ean, p.jan, p.isbn, p.mpn, p.quantity, p.image, p.manufacturer_id, p.tax_class_id, p.price, pd.name, pd.description, m.name AS manufacturer, (SELECT pd2.price FROM `" . DB_PREFIX . "product_discount` pd2 WHERE pd2.product_id = p.product_id AND pd2.customer_group_id = '" . $customer_group_id . "' AND pd2.quantity = '1' AND ((pd2.date_start = '0000-00-00' OR pd2.date_start < NOW()) AND (pd2.date_end = '0000-00-00' OR pd2.date_end > NOW())) ORDER BY pd2.priority ASC, pd2.price ASC LIMIT 1) AS discount, (SELECT ps.price FROM `" . DB_PREFIX . "product_special` ps WHERE ps.product_id = p.product_id AND ps.customer_group_id = '" . $customer_group_id . "' AND ((ps.date_start = '0000-00-00' OR ps.date_start < NOW()) AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW())) ORDER BY ps.priority ASC, ps.price ASC LIMIT 1) AS special FROM `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "') INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.manufacturer_id = p.manufacturer_id) WHERE p.product_id > '" . (int)$last_id . "' AND p.status = '1' AND p.date_available <= NOW() ORDER BY p.product_id ASC LIMIT " . (int)$limit);

		return $query->rows;
	}

	// додаткові фото пачки: product_id => [image, ...] у порядку sort_order
	private function getImages($ids) {
		$query = $this->db->query("SELECT product_id, image FROM `" . DB_PREFIX . "product_image` WHERE product_id IN (" . implode(',', $ids) . ") ORDER BY product_id ASC, sort_order ASC, product_image_id ASC");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']][] = (string)$row['image'];
		}

		return $result;
	}

	// атрибути пачки поточною мовою: product_id => [[name, text], ...]
	private function getAttributes($ids) {
		$language_id = (int)$this->config->get('config_language_id');

		$query = $this->db->query("SELECT pa.product_id, ad.name, pa.text FROM `" . DB_PREFIX . "product_attribute` pa INNER JOIN `" . DB_PREFIX . "attribute` a ON (a.attribute_id = pa.attribute_id) INNER JOIN `" . DB_PREFIX . "attribute_description` ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = '" . $language_id . "') LEFT JOIN `" . DB_PREFIX . "attribute_group` ag ON (ag.attribute_group_id = a.attribute_group_id) WHERE pa.product_id IN (" . implode(',', $ids) . ") AND pa.language_id = '" . $language_id . "' ORDER BY pa.product_id ASC, ag.sort_order ASC, a.sort_order ASC, ad.name ASC");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']][] = array((string)$row['name'], (string)$row['text']);
		}

		return $result;
	}

	// привʼязки пачки до категорій: product_id => [category_id, ...]
	private function getProductCategories($ids) {
		$query = $this->db->query("SELECT product_id, category_id FROM `" . DB_PREFIX . "product_to_category` WHERE product_id IN (" . implode(',', $ids) . ")");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']][] = (int)$row['category_id'];
		}

		return $result;
	}

	// ---- Текст і XML ----

	// без недрукованих символів (XML їх не допускає, крім \t \n \r)
	private function strip($value) {
		return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string)$value);
	}

	// екранування для XML: < > & ' " → сутності (так вимагають Hotline, Price.ua, Prom, E-Katalog)
	private function x($value) {
		return htmlspecialchars($this->strip($value), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	private function cdata($value) {
		return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $this->strip($value)) . ']]>';
	}

	private function el($name, $value) {
		return '<' . $name . '>' . $this->x($value) . '</' . $name . '>';
	}

	// значення з БД OpenCart (у ньому HTML-сутності) → звичайний рядок
	private function decode($value) {
		return $this->strip(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	private function line($value, $limit = 0) {
		$value = trim(preg_replace('/\s+/u', ' ', strip_tags($this->decode($value))));

		if ($limit && utf8_strlen($value) > $limit) {
			$value = rtrim(utf8_substr($value, 0, $limit - 1)) . '…';
		}

		return $value;
	}

	// опис без HTML: межі блоків → пробіл/крапка, теги геть, пробіли зведено, довжина обмежена
	private function plain($html, $limit) {
		$html = $this->decode($html);
		$html = preg_replace('~<(script|style|iframe|object|embed|noscript)\b[^>]*>.*?</\1>~is', ' ', $html);
		$html = preg_replace('~<br\s*/?>|</(p|div|li|h[1-6]|tr|td|th|dd|dt)>~i', ' ', $html);

		return $this->line($html, $limit);
	}

	// опис з HTML для Prom (у CDATA): лише безпечні теги, без скриптів, стилів і обробників подій
	private function richText($html) {
		$html = $this->decode($html);
		$html = preg_replace('~<(script|style|iframe|object|embed|noscript|form)\b[^>]*>.*?</\1>~is', '', $html);
		$html = strip_tags($html, '<p><br><ul><ol><li><b><strong><i><em><u><h2><h3><h4><h5><table><thead><tbody><tr><td><th><span><div>');
		$html = preg_replace('/\s(?:on\w+|style|class|id)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);

		return trim($html);
	}

	private function https($url) {
		return preg_replace('~^http://~i', 'https://', (string)$url);
	}

	private function base() {
		if ($this->base === null) {
			$this->base = $this->https(rtrim((string)($this->config->get('config_ssl') ?: $this->config->get('config_url')), '/') . '/');
		}

		return $this->base;
	}

	// повний https-URL оригіналу image/... (кожен сегмент шляху закодовано — кирилиця й пробіли в іменах файлів)
	private function imageUrl($path) {
		return $this->base() . 'image/' . implode('/', array_map('rawurlencode', explode('/', $path)));
	}

	private function price($value) {
		return number_format((float)$value, 2, '.', '');
	}

	// ---- Збірка ----

	// Збірка з блокуванням (одна збірка за раз на весь модуль).
	// $mode: 'force' — завжди перебудувати; 'stale' — дочекатись чужої збірки і будувати лише протухлі;
	// 'try' — якщо вже хтось будує, нічого не робити (фонове оновлення після віддачі старого файлу)
	public function buildLocked($codes, $mode = 'force') {
		$lock = @fopen(DIR_CACHE . 'price_feeds.lock', 'c');

		if (!$lock) {
			return $this->build($codes);
		}

		if (!flock($lock, $mode === 'try' ? LOCK_EX | LOCK_NB : LOCK_EX)) {
			fclose($lock);

			return null;
		}

		try {
			if ($mode !== 'force') {
				$codes = array_values(array_filter($codes, function ($code) {
					return !$this->isFresh($code);
				}));
			}

			return $codes ? $this->build($codes) : array();
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	// Збирає фіди переданих майданчиків за один прохід по каталогу. Повертає статистику: code => [...]
	public function build($codes) {
		@set_time_limit(0);
		@ignore_user_abort(true);
		@ini_set('memory_limit', '1024M');

		$started = microtime(true);
		$settings = $this->getSettings();
		$tree = $this->getCategoryTree();
		$excluded_categories = $this->withDescendants($settings['exclude_categories']);
		$excluded_manufacturers = array_fill_keys($settings['exclude_manufacturers'], true);
		$excluded_products = array_fill_keys($settings['exclude_products'], true);

		$jobs = array();

		foreach (array_unique($codes) as $code) {
			if (!$this->isPlatform($code)) {
				continue;
			}

			$tmp = DIR_CACHE . 'price_feeds-' . $code . '.offers.' . getmypid() . '.tmp';
			$handle = @fopen($tmp, 'w+b');

			if (!$handle) {
				continue;
			}

			$platform = $settings['platforms'][$code];
			$utm = array_filter(array('utm_source' => $this->line($platform['utm_source'], 100), 'utm_medium' => $this->line($platform['utm_medium'], 100), 'utm_campaign' => $this->line($platform['utm_campaign'], 100)), 'strlen');

			$jobs[$code] = array(
				'code'       => $code,
				'info'       => self::$platforms[$code],
				'settings'   => $platform,
				'excluded'   => $this->withDescendants($platform['exclude_categories']),
				'utm'        => $utm ? http_build_query($utm) : '',
				'handle'     => $handle,
				'tmp'        => $tmp,
				'buffer'     => '',
				'categories' => array(),
				'count'      => 0,
				'skipped'    => array_fill_keys(self::REASONS, 0)
			);
		}

		if (!$jobs) {
			return array();
		}

		// ланцюг від кореня до категорії: [id, ...]; порожній, якщо категорія неактивна
		$chain = function ($category_id) use ($tree) {
			$ids = array();

			while ($category_id && isset($tree[$category_id]) && !in_array($category_id, $ids, true)) {
				array_unshift($ids, $category_id);
				$category_id = $tree[$category_id]['parent_id'];
			}

			return $ids;
		};

		$checked = 0;
		$last_id = 0;

		while ($rows = $this->getProductChunk($last_id, self::CHUNK)) {
			$ids = array();

			foreach ($rows as $row) {
				$ids[] = (int)$row['product_id'];
			}

			$last_id = end($ids);
			$images_extra = $this->getImages($ids);
			$attributes = $this->getAttributes($ids);
			$product_categories = $this->getProductCategories($ids);

			foreach ($rows as $row) {
				$checked++;
				$product_id = (int)$row['product_id'];
				$categories = isset($product_categories[$product_id]) ? $product_categories[$product_id] : array();

				// загальні виключення (фільтри модуля)
				$excluded = isset($excluded_products[$product_id]) || isset($excluded_manufacturers[(int)$row['manufacturer_id']]);

				if (!$excluded && $excluded_categories) {
					foreach ($categories as $category_id) {
						if (isset($excluded_categories[$category_id])) {
							$excluded = true;
							break;
						}
					}
				}

				$in_stock = (int)$row['quantity'] > 0;

				// ціна з податком; чинна акція, менша за звичайну, стає ціною, а звичайна — старою
				$regular = $this->tax->calculate((float)($row['discount'] ? $row['discount'] : $row['price']), $row['tax_class_id'], $this->config->get('config_tax'));
				$special = (float)$row['special'] > 0 ? $this->tax->calculate((float)$row['special'], $row['tax_class_id'], $this->config->get('config_tax')) : 0;
				$final = ($special > 0 && $special < $regular) ? $special : $regular;
				$old = ($special > 0 && $special < $regular) ? $regular : 0;

				$has_description = trim($this->line($row['description'])) !== '' && trim($this->line($row['name'])) !== '';
				$vendor = $this->line($row['manufacturer'], 255);

				$item = null; // спільні дані товару рахуються лише якщо він пройде хоч в один фід

				foreach ($jobs as $code => &$job) {
					$reason = '';

					if ($excluded) {
						$reason = 'excluded';
					} elseif ($job['excluded']) {
						foreach ($categories as $category_id) {
							if (isset($job['excluded'][$category_id])) {
								$reason = 'excluded';
								break;
							}
						}
					}

					if ($reason === '' && !$in_stock && ($settings['only_in_stock'] || !$job['settings']['out_of_stock'])) {
						$reason = 'out_of_stock';
					}

					if ($reason === '' && ($final <= 0 || $final < $settings['min_price'])) {
						$reason = 'no_price';
					}

					if ($reason === '' && !$has_description) {
						$reason = 'no_description';
					}

					if ($reason === '' && $item === null) {
						$item = $this->prepare($row, $images_extra, $attributes, $categories, $chain, $settings['max_images']);
					}

					if ($reason === '' && !$item['images']) {
						$reason = 'no_image';
					}

					if ($reason === '' && !$item['category_id']) {
						$reason = 'no_category';
					}

					if ($reason === '' && $job['info']['vendor_required'] && $vendor === '') {
						$reason = 'no_vendor';
					}

					if ($reason !== '') {
						$job['skipped'][$reason]++;

						continue;
					}

					$item['in_stock'] = $in_stock;
					$item['quantity'] = max(0, (int)$row['quantity']);
					$item['price'] = $final;
					$item['old_price'] = $old;
					$item['vendor'] = $vendor;

					foreach ($item['chain'] as $category_id) {
						$job['categories'][$category_id] = true;
					}

					$job['buffer'] .= $this->offer($job, $item, $row);
					$job['count']++;
				}

				unset($job);
			}

			foreach ($jobs as &$job) {
				if ($job['buffer'] !== '') {
					fwrite($job['handle'], $job['buffer']);
					$job['buffer'] = '';
				}
			}

			unset($job);
		}

		$result = array();

		foreach ($jobs as $code => $job) {
			$result[$code] = $this->finish($code, $job, $tree, $checked, $started);
		}

		return $result;
	}

	// Спільні для всіх майданчиків дані товару
	private function prepare($row, $images_extra, $attributes, $categories, $chain, $max_images) {
		$product_id = (int)$row['product_id'];

		// фото: головне + додаткові, без повторів шляху, лише файли, що реально лежать на диску; оригінали без resize
		$images = array();
		$paths = array_merge(array((string)$row['image']), isset($images_extra[$product_id]) ? $images_extra[$product_id] : array());

		foreach ($paths as $path) {
			$path = ltrim(trim($this->decode($path)), '/');

			if ($path === '' || isset($images[$path]) || preg_match('~(^|/)(no_image|placeholder)\.~i', $path) || !is_file(DIR_IMAGE . $path)) {
				continue;
			}

			$images[$path] = $this->imageUrl($path);

			if (count($images) >= self::MAX_IMAGES) {
				break;
			}
		}

		// категорія: найглибша активна; «Розпродаж» — лише якщо інших нема
		$candidates = array();

		foreach ($categories as $category_id) {
			$ids = $chain($category_id);

			if ($ids) {
				$candidates[$category_id] = $ids;
			}
		}

		if (count($candidates) > 1) {
			$candidates = array_diff_key($candidates, array_flip(self::SHOWCASE_IDS)) ?: $candidates;
		}

		$best_id = 0;
		$best_depth = 0;

		foreach ($candidates as $category_id => $ids) {
			if (count($ids) > $best_depth || (count($ids) == $best_depth && $category_id < $best_id)) {
				$best_id = $category_id;
				$best_depth = count($ids);
			}
		}

		// штрихкод — перший валідний EAN/UPC/JAN/ISBN (8–14 цифр)
		$barcode = '';

		foreach (array('ean', 'upc', 'jan', 'isbn') as $field) {
			$value = preg_replace('/\s+/', '', (string)$row[$field]);

			if ($value !== '' && preg_match('/^\d{8,14}$/', $value)) {
				$barcode = $value;
				break;
			}
		}

		$params = array();

		foreach (isset($attributes[$product_id]) ? $attributes[$product_id] : array() as $attribute) {
			$name = $this->line($attribute[0], 255);
			$text = $this->line($attribute[1], 1000);

			if ($name !== '' && $text !== '' && count($params) < self::MAX_PARAMS) {
				$params[] = array($name, $text);
			}
		}

		$url = $this->https($this->decode($this->url->link('product/product', 'product_id=' . $product_id)));

		return array(
			'id'          => $product_id,
			'name'        => $this->line($row['name'], 255),
			'url'         => $url,
			'images'      => array_values($images),
			'category_id' => $best_id,
			'chain'       => $best_id ? $candidates[$best_id] : array(),
			'code'        => $this->line((string)$row['sku'] !== '' ? $row['sku'] : $row['model'], 64),
			'barcode'     => $barcode,
			'params'      => $params,
			'description' => (string)$row['description'],
			'texts'       => array() // кеш опису під межу довжини: limit => текст
		);
	}

	private function text(&$item, $limit) {
		if (!isset($item['texts'][$limit])) {
			$item['texts'][$limit] = $limit ? $this->plain($item['description'], $limit) : $this->richText($item['description']);
		}

		return $item['texts'][$limit];
	}

	// Одна пропозиція у форматі майданчика
	private function offer(&$job, &$item, $row) {
		$platform = $job['settings'];
		$url = $item['url'] . ($job['utm'] !== '' ? (strpos($item['url'], '?') === false ? '?' : '&') . $job['utm'] : '');
		$images = array_slice($item['images'], 0, max(1, (int)$platform['max_images']));
		$params = '';

		foreach ($item['params'] as $param) {
			$params .= '<param name="' . $this->x($param[0]) . '">' . $this->x($param[1]) . '</param>';
		}

		$pictures = '';
		$out = '';

		switch ($job['code']) {
			// Prom.ua YML: https://support.prom.ua/hc/uk/articles/360004963538
			case 'prom':
				$description = $this->text($item, 0);

				foreach ($images as $image) {
					$pictures .= $this->el('picture', $image);
				}

				// vendorCode на Prom — до 25 символів: цифри, кирилиця, латиниця, - _ . / і пробіл; інакше тег не виводимо
				$code = preg_match('~^[0-9A-Za-zА-Яа-яЁёІіЇїЄєҐґ\-_./ ]{1,25}$~u', $item['code']) ? $item['code'] : '';

				$out .= '<offer id="' . $item['id'] . '" available="' . ($item['in_stock'] ? 'true' : 'false') . '" selling_type="r">';
				$out .= $this->el('url', $url);
				$out .= $this->el('price', $this->price($item['price']));
				$out .= $item['old_price'] ? $this->el('oldprice', $this->price($item['old_price'])) : '';
				$out .= '<currencyId>UAH</currencyId>';
				$out .= $this->el('categoryId', $item['category_id']);
				$out .= $pictures;
				$out .= $item['vendor'] !== '' ? $this->el('vendor', $item['vendor']) : '';
				$out .= $code !== '' ? $this->el('vendorCode', $code) : '';
				// на Prom <barcode> — синонім артикула, тому штрихкод іде в <gtin>
				$out .= $item['barcode'] !== '' ? $this->el('gtin', $item['barcode']) : '';
				// мова магазину — українська: однакові тексти в основні поля й у *_ua (Prom оновлює переклад лише коли є і name_ua, і description_ua)
				$out .= $this->el('name', $item['name']);
				$out .= $this->el('name_ua', $item['name']);
				$out .= '<description>' . $this->cdata($description) . '</description>';
				$out .= '<description_ua>' . $this->cdata($description) . '</description_ua>';
				$out .= $params;
				$out .= $this->el('quantity_in_stock', $item['quantity']);
				$out .= '</offer>' . "\n";
				break;

			// E-Katalog: приймає формат Яндекс.Маркет (YML); обовʼязкові vendor, name, price, url, categoryId; опис — лише текст
			case 'ekatalog':
				foreach ($images as $image) {
					$pictures .= $this->el('picture', $image);
				}

				$out .= '<offer id="' . $item['id'] . '" available="' . ($item['in_stock'] ? 'true' : 'false') . '">';
				$out .= $this->el('url', $url);
				$out .= $this->el('price', $this->price($item['price']));
				$out .= $item['old_price'] ? $this->el('oldprice', $this->price($item['old_price'])) : '';
				$out .= '<currencyId>UAH</currencyId>';
				$out .= $this->el('categoryId', $item['category_id']);
				$out .= $pictures;
				$out .= $this->el('vendor', $item['vendor']);
				$out .= $item['code'] !== '' ? $this->el('vendorCode', $item['code']) : '';
				$out .= $item['barcode'] !== '' ? $this->el('barcode', $item['barcode']) : '';
				$out .= $this->el('name', $item['name']);
				$out .= $this->el('description', $this->text($item, $job['info']['text_limit']));
				$out .= $params;
				$out .= '</offer>' . "\n";
				break;

			// Price.ua, рідний XML: https://price.ua/ua/business/stores/price_download.html (без HTML; vendor можна порожнім)
			case 'priceua':
				foreach ($images as $image) {
					$pictures .= $this->el('image', $image);
				}

				$out .= '<item id="' . $item['id'] . '">';
				$out .= $this->el('categoryId', $item['category_id']);
				$out .= $this->el('vendor', $item['vendor']);
				$out .= $item['code'] !== '' ? $this->el('code', $item['code']) : '';
				$out .= $this->el('name', $item['name']);
				$out .= $this->el('description', $this->text($item, $job['info']['text_limit']));
				$out .= $this->el('price', $this->price($item['price']));
				$out .= $item['old_price'] ? $this->el('oldprice', $this->price($item['old_price'])) : '';
				$out .= $this->el('url', $url);
				$out .= $pictures;
				$out .= $params;
				$out .= '</item>' . "\n";
				break;

			// Hotline: https://hotline.ua/ua/about/pricelists_specs/ (HTML заборонено скрізь; поля старої ціни специфікація не має)
			case 'hotline':
				foreach ($images as $image) {
					$pictures .= $this->el('image', $image);
				}

				$out .= '<item>';
				$out .= $this->el('id', $item['id']);
				$out .= $this->el('categoryId', $item['category_id']);
				$out .= $item['code'] !== '' ? $this->el('code', $item['code']) : '';
				$out .= $item['barcode'] !== '' ? $this->el('barcode', $item['barcode']) : '';
				$out .= $this->el('vendor', $item['vendor']);
				$out .= $this->el('name', $item['name']);
				$out .= $this->el('description', $this->text($item, $job['info']['text_limit']));
				$out .= $this->el('url', $url);
				$out .= $pictures;
				$out .= $this->el('priceRUAH', $this->price($item['price']));
				$out .= $this->el('stock', $item['in_stock'] ? 'В наявності' : 'Під замовлення');

				// «Під замовлення» вимагає <shipping> (днів до відправки); для решти — якщо задано
				if ($platform['shipping_days'] !== '') {
					$out .= $this->el('shipping', $platform['shipping_days']);
				} elseif (!$item['in_stock']) {
					$out .= '<shipping>3</shipping>';
				}

				$out .= $params;
				$out .= '</item>' . "\n";
				break;
		}

		return $out;
	}

	// Шапка + категорії + пропозиції → готовий файл; статистика поруч
	private function finish($code, $job, $tree, $checked, $started) {
		$info = $job['info'];
		$platform = $job['settings'];

		// категорії: батьки раніше за дітей
		$ids = array_keys($job['categories']);
		$depth = array();

		foreach ($ids as $id) {
			$level = 0;
			$cursor = $id;

			while (isset($tree[$cursor]) && $tree[$cursor]['parent_id'] && $level < 20) {
				$cursor = $tree[$cursor]['parent_id'];
				$level++;
			}

			$depth[$id] = $level;
		}

		usort($ids, function ($a, $b) use ($depth) {
			return $depth[$a] == $depth[$b] ? $a - $b : $depth[$a] - $depth[$b];
		});

		$parent = function ($id) use ($tree, $job) {
			$parent_id = isset($tree[$id]) ? (int)$tree[$id]['parent_id'] : 0;

			return ($parent_id && isset($job['categories'][$parent_id])) ? $parent_id : 0;
		};

		$name = function ($id) use ($tree) {
			$value = $this->line($tree[$id]['name'], 255);

			return $value !== '' ? $value : ('#' . $id);
		};

		$shop_name = $this->line($platform['shop_name'], 255) ?: $this->line($this->config->get('config_name'), 255);
		$header = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$footer = '';

		switch ($info['format']) {
			case 'yml':
				$header .= '<yml_catalog date="' . date('Y-m-d H:i') . '">' . "\n" . '<shop>';
				$header .= $this->el('name', $shop_name);
				$header .= $this->el('company', $this->line($platform['company'], 255) ?: $shop_name);
				$header .= $this->el('url', $this->base());
				$header .= '<currencies><currency id="UAH" rate="1"/></currencies>' . "\n";
				$header .= '<categories>' . "\n";

				foreach ($ids as $id) {
					$header .= '<category id="' . $id . '"' . ($parent($id) ? ' parentId="' . $parent($id) . '"' : '') . '>' . $this->x($name($id)) . '</category>' . "\n";
				}

				$header .= '</categories>' . "\n" . '<offers>' . "\n";
				$footer = '</offers>' . "\n" . '</shop>' . "\n" . '</yml_catalog>' . "\n";
				break;

			case 'priceua':
				$header .= '<price date="' . date('Y-m-d H:i:s') . '">' . "\n";
				$header .= $this->el('name', $shop_name) . "\n";
				$header .= '<catalog>' . "\n";

				foreach ($ids as $id) {
					$header .= '<category id="' . $id . '"' . ($parent($id) ? ' parentID="' . $parent($id) . '"' : '') . '>' . $this->x($name($id)) . '</category>' . "\n";
				}

				$header .= '</catalog>' . "\n" . '<items>' . "\n";
				$footer = '</items>' . "\n" . '</price>' . "\n";
				break;

			case 'hotline':
				$header .= '<price>' . "\n";
				$header .= $this->el('date', date('Y-m-d H:i')) . "\n";
				$header .= $this->el('firmName', $shop_name) . "\n";
				$header .= $platform['firm_id'] !== '' ? $this->el('firmId', $this->line($platform['firm_id'], 32)) . "\n" : '';
				$header .= '<categories>' . "\n";

				foreach ($ids as $id) {
					$header .= '<category>' . $this->el('id', $id) . ($parent($id) ? $this->el('parentId', $parent($id)) : '') . $this->el('name', $name($id)) . '</category>' . "\n";
				}

				$header .= '</categories>' . "\n" . '<items>' . "\n";
				$footer = '</items>' . "\n" . '</price>' . "\n";
				break;
		}

		$final = $this->cacheFile($code);
		$tmp = $final . '.' . getmypid() . '.tmp';
		$out = @fopen($tmp, 'wb');
		$ok = false;

		if ($out) {
			fwrite($out, $header);
			rewind($job['handle']);
			stream_copy_to_stream($job['handle'], $out);
			fwrite($out, $footer);
			fclose($out);
			$ok = @rename($tmp, $final);
		}

		fclose($job['handle']);
		@unlink($job['tmp']);

		if (!$ok) {
			@unlink($tmp);
		}

		clearstatcache(true, $final);

		$stats = array(
			'code'       => $code,
			'ok'         => $ok,
			'count'      => $job['count'],
			'checked'    => $checked,
			'categories' => count($ids),
			'skipped'    => $job['skipped'],
			'built_at'   => date('Y-m-d H:i:s'),
			'timestamp'  => time(),
			'seconds'    => round(microtime(true) - $started, 1),
			'size'       => $ok && is_file($final) ? filesize($final) : 0
		);

		@file_put_contents($this->cacheFile($code, 'json'), json_encode($stats, JSON_UNESCAPED_UNICODE), LOCK_EX);

		return $stats;
	}
}
