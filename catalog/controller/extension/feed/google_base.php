<?php
// Фід Google Merchant Center (RSS 2.0 + простір імен g:). Увімкнення — адмінка: Розширення → Канали (Feeds) → Google Base.
// Адреса: index.php?route=extension/feed/google_base
// Віддає лише активні товари (getProducts відкидає status=0 і недоступні за датою) з описом, фото і ціною від 5 грн.
// Шокер-сайти: повний фід (без &profile=) і &exclude= вимкнені, поки в адмінці не ввімкнено «Повний фід» (feed_google_base_full):
// електрошокери, балончики, кийки — «Dangerous products» у Merchant, тому подається лише профіль із дозволеними товарами.
// g:google_product_category — з привʼязок категорій (oc_google_base_category_to_category): береться найглибша категорія товару,
// що має привʼязку сама або через батьків; без жодної привʼязки поле не виводиться.
// g:product_type — повний шлях найглибшої категорії; custom_label_0 — кореневий розділ; custom_label_1 — цінова група.
class ControllerExtensionFeedGoogleBase extends Controller {
	public function index() {
		if (!$this->config->get('feed_google_base_status')) {
			return;
		}

		$this->load->model('extension/feed/google_base_profile');

		// примусова перебудова — лише з ключем (кроном); без ключа будь-хто міг би безкінечно запускати важку збірку (2026-11-24)
		$refresh = isset($this->request->get['refresh']) && hash_equals(substr(hash_hmac('sha256', 'feed-refresh', DB_PASSWORD), 0, 24), (string)$this->request->get['refresh']);

		// профіль фіду: окрема вибірка товарів і окремий файл кешу; невідомий або вимкнений — 404
		$profile = null;
		$profile_id = isset($this->request->get['profile']) ? (string)$this->request->get['profile'] : '';

		// ?exclude=<профіль> — повний каталог БЕЗ товарів цього профілю (2026-12-10: безкоштовні оголошення
		// Merchant на весь каталог, крім товарів платного джерела). Профіль-виняток може бути й вимкненим.
		$exclude = null;
		$exclude_id = isset($this->request->get['exclude']) ? (string)$this->request->get['exclude'] : '';

		// повний каталог (без профілю або «весь каталог без профілю») — лише якщо його явно дозволено в адмінці
		$full = (bool)$this->config->get('feed_google_base_full');

		if ($profile_id === '' && !$full && !($refresh && !empty($this->request->get['all']))) {
			$this->response->addHeader('HTTP/1.1 404 Not Found');
			$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
			$this->response->setOutput('Not Found');

			return;
		}

		if ($exclude_id !== '') {
			$exclude = preg_match('/^[a-z0-9-]{1,40}$/', $exclude_id) ? $this->model_extension_feed_google_base_profile->getProfile($exclude_id) : null;

			if (!$exclude || $profile_id !== '') {
				$this->response->addHeader('HTTP/1.1 404 Not Found');
				$this->response->setOutput('Not Found');

				return;
			}
		}

		if ($profile_id !== '') {
			$profile = $this->model_extension_feed_google_base_profile->getProfile($profile_id);

			if (!$profile || empty($profile['status'])) {
				$this->response->addHeader('HTTP/1.1 404 Not Found');
				$this->response->setOutput('Not Found');

				return;
			}
		}

		// ?refresh=<ключ>&all=1 — перебудувати повний фід і всі увімкнені профілі (для крона)
		if ($refresh && !empty($this->request->get['all']) && !$profile) {
			@set_time_limit(0);
			@ignore_user_abort(true);
			@ini_set('memory_limit', '1024M');

			$this->load->model('catalog/product');

			$products = $this->model_catalog_product->getProducts(array('filter_filter' => false));
			$report = array();

			if ($full) {
				@file_put_contents(DIR_CACHE . 'google_base.xml', $this->render($products, null), LOCK_EX);
				$report[] = 'full';
			}

			foreach ($this->model_extension_feed_google_base_profile->getProfiles() as $item) {
				if (!empty($item['status'])) {
					@file_put_contents(DIR_CACHE . 'google_base-' . $item['id'] . '.xml', $this->render($products, $this->model_extension_feed_google_base_profile->getProductIds($item)), LOCK_EX);
					$report[] = $item['id'];
				}

				// варіант «весь каталог без профілю» перебудовуємо, якщо його вже хтось запитував (є файл кешу)
				if ($full && is_file(DIR_CACHE . 'google_base-without-' . $item['id'] . '.xml')) {
					@file_put_contents(DIR_CACHE . 'google_base-without-' . $item['id'] . '.xml', $this->render($products, null, $this->model_extension_feed_google_base_profile->getProductIds($item)), LOCK_EX);
					$report[] = 'without-' . $item['id'];
				}
			}

			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->setOutput($report ? 'OK: ' . implode(', ', $report) : 'Nothing to build: no enabled profiles');

			return;
		}

		// Кеш готового XML: збірка великого каталогу з мініатюрами 800px може тривати хвилини, тому фід віддається з файлу
		// (оновлення — кроном раз на 6 год або при першому запиті після протухання). ?refresh=<ключ> примусово перебудовує.
		$cache_file = DIR_CACHE . ($profile ? 'google_base-' . $profile['id'] . '.xml' : ($exclude ? 'google_base-without-' . $exclude['id'] . '.xml' : 'google_base.xml'));

		if (!$refresh && is_file($cache_file) && filemtime($cache_file) > time() - 6 * 3600) {
			$this->send(file_get_contents($cache_file));

			return;
		}

		@set_time_limit(0);
		@ignore_user_abort(true);
		@ini_set('memory_limit', '1024M');

		$this->load->model('catalog/product');

		$output = $this->render($this->model_catalog_product->getProducts(array('filter_filter' => false)), $profile ? $this->model_extension_feed_google_base_profile->getProductIds($profile) : null, $exclude ? $this->model_extension_feed_google_base_profile->getProductIds($exclude) : array());

		@file_put_contents($cache_file, $output, LOCK_EX);

		$this->send($output);
	}

	// Браузер людини (Chrome/Firefox/Safari, Accept: text/html) бачить таблицю; Merchant, боти й скрипти — XML.
	// Примусово: &format=html / &format=xml. (XSLT у Chrome прибрано, тому таблицю малюємо на сервері.)
	private function send($xml_string) {
		$format = isset($this->request->get['format']) ? (string)$this->request->get['format'] : '';
		$ua = isset($this->request->server['HTTP_USER_AGENT']) ? (string)$this->request->server['HTTP_USER_AGENT'] : '';
		$accept = isset($this->request->server['HTTP_ACCEPT']) ? (string)$this->request->server['HTTP_ACCEPT'] : '';
		$browser = preg_match('~Mozilla/5\.0.*(Chrome|Firefox|Safari|Edg)/~', $ua) && !preg_match('~google|bot|crawl|spider|feed|fetch|curl|python|wget~i', $ua) && strpos($accept, 'text/html') !== false;

		$this->response->addHeader('Vary: Accept, User-Agent');

		if ($format === 'html' || ($format !== 'xml' && $browser)) {
			$this->response->addHeader('Content-Type: text/html; charset=utf-8');
			$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
			$this->response->setOutput($this->htmlView($xml_string));

			return;
		}

		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->setOutput($xml_string);
	}

	private function htmlView($xml_string) {
		$e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
		$doc = @simplexml_load_string($xml_string, 'SimpleXMLElement', LIBXML_NOCDATA);
		$items = $doc && isset($doc->channel->item) ? $doc->channel->item : array();
		$rows = ''; $total = 0; $sale = 0; $out = 0; $n = 0;
		foreach ($items as $item) {
			$g = $item->children('http://base.google.com/ns/1.0');
			$total++; $n++;
			$has_sale = trim((string)$g->sale_price) !== '';
			if ($has_sale) $sale++;
			$in = (string)$g->availability === 'in_stock';
			if (!$in) $out++;
			$price = $has_sale ? '<span class="sale">' . $e($g->sale_price) . '</span><s>' . $e($g->price) . '</s>' : $e($g->price);
			$rows .= '<tr><td class="n">' . $n . '</td><td class="img"><img loading="lazy" alt="" src="' . $e($g->image_link) . '"></td>'
				. '<td><a href="' . $e($item->link) . '" target="_blank" rel="noopener">' . $e($item->title) . '</a><div class="id">id ' . $e($g->id) . '</div></td>'
				. '<td class="price">' . $price . '</td><td>' . ($in ? '<span class="badge in">в наявності</span>' : '<span class="badge out">немає</span>') . '</td>'
				. '<td class="c-brand">' . $e($g->brand) . '</td><td class="c-type type">' . $e($g->product_type) . '</td></tr>';
		}
		$title = $doc ? $e($doc->channel->title) : '';
		$xml_url = $e(preg_replace('~([?&])format=[^&]*&?~', '$1', (string)$this->request->server['REQUEST_URI']) . (strpos((string)$this->request->server['REQUEST_URI'], '?') === false ? '?' : '&') . 'format=xml');

		return '<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
			. '<title>Фід Merchant — ' . $total . ' товарів</title><style>'
			. ':root{color-scheme:light dark;--bg:#f6f7f9;--card:#fff;--ink:#1b1f24;--muted:#6b7280;--line:#e5e7eb;--brand:#0077a6;--sale:#d92d20}'
			. '@media (prefers-color-scheme:dark){:root{--bg:#12171c;--card:#1b232b;--ink:#e8edf1;--muted:#9aa5b1;--line:#2c3842;--brand:#4cc3ec}}'
			. '*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
			. 'header{position:sticky;top:0;z-index:2;background:var(--card);border-bottom:1px solid var(--line);padding:12px 20px;display:flex;flex-wrap:wrap;gap:8px 20px;align-items:center}'
			. 'h1{margin:0;font-size:18px}header span{color:var(--muted)}header input{margin-left:auto;min-width:260px;height:38px;padding:0 12px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink);font:inherit}'
			. 'header input:focus{border-color:var(--brand);outline:1px solid var(--brand);outline-offset:-1px}'
			. 'main{padding:16px 20px 40px}table{width:100%;border-collapse:collapse;background:var(--card);border:1px solid var(--line)}'
			. 'th,td{padding:8px 10px;border-bottom:1px solid var(--line);text-align:left;vertical-align:middle}th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}'
			. 'tr:hover td{background:rgba(0,119,166,.05)}td.n{color:var(--muted);width:1%}td.img{width:72px}td.img img{width:60px;height:60px;object-fit:contain;background:#fff;border-radius:6px;border:1px solid var(--line);display:block}'
			. 'td.price{white-space:nowrap;font-weight:600}td.price s{color:var(--muted);font-weight:400;margin-left:6px}.sale{color:var(--sale)}'
			. '.badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;white-space:nowrap}.in{background:rgba(31,157,85,.14);color:#1f9d55}.out{background:rgba(217,45,32,.12);color:var(--sale)}'
			. 'a{color:var(--brand);text-decoration:none}a:hover{text-decoration:underline}.type{color:var(--muted);font-size:13px}.id{color:var(--muted);font-size:12px}'
			. '@media (max-width:767px){.c-type,.c-brand{display:none}main{padding:12px}header input{min-width:0;width:100%;margin-left:0}}</style></head><body>'
			. '<header><h1>' . $title . ' — фід Google Merchant</h1><span>Товарів: <b>' . $total . '</b></span><span>З акційною ціною: <b>' . $sale . '</b></span><span>Немає в наявності: <b>' . $out . '</b></span>'
			. '<a href="' . $xml_url . '">XML для Merchant</a><input type="search" placeholder="Пошук у фіді…" oninput="var q=this.value.toLowerCase();document.querySelectorAll(\'tbody tr\').forEach(function(r){r.style.display=r.textContent.toLowerCase().indexOf(q)>-1?\'\':\'none\'})"></header>'
			. '<main><table><thead><tr><th>#</th><th>Фото</th><th>Товар</th><th>Ціна</th><th>Наявність</th><th class="c-brand">Бренд</th><th class="c-type">Категорія</th></tr></thead><tbody>' . $rows . '</tbody></table></main></body></html>';
	}

	// Збірка XML. $allowed — набір product_id профілю (product_id => true) або null для повного фіду
	private function render($products, $allowed, $denied = array()) {
		$this->load->model('extension/feed/google_base');
		$this->load->model('catalog/category');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$currency_code = 'UAH'; // фід завжди в гривнях: ціни в базі в UAH, Merchant Center — Україна
		$base = rtrim((string)($this->config->get('config_ssl') ?: $this->config->get('config_url')), '/') . '/';

		$https = function ($url) {
			return preg_replace('~^http://~i', 'https://', (string)$url);
		};

		$xml = function ($value) {
			return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
		};

		// чистий текст без HTML, із зведеними пробілами й обмеженням довжини
		$text = function ($value, $limit) {
			$value = trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'))));

			return utf8_strlen($value) > $limit ? rtrim(utf8_substr($value, 0, $limit - 1)) . '…' : $value;
		};

		$cdata = function ($value) {
			return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', (string)$value) . ']]>';
		};

		$output  = '<?xml version="1.0" encoding="UTF-8" ?>';
		$output .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">';
		$output .= '<channel>';
		$output .= '<title>' . $cdata($text($this->config->get('config_name'), 150)) . '</title>';
		$output .= '<description>' . $cdata($text($this->config->get('config_meta_description'), 500)) . '</description>';
		$output .= '<link>' . $xml($https($base)) . '</link>';

		// дерево активних категорій і привʼязки до категорій Google (category_id => google_base_category_id)
		$tree = $this->model_extension_feed_google_base->getCategoryTree();
		$product_categories = $this->model_extension_feed_google_base->getProductCategoryIds();
		$google_map = array();

		foreach ($this->model_extension_feed_google_base->getCategories() as $row) {
			$google_map[(int)$row['category_id']] = (int)$row['google_base_category_id'];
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

		// категорії-вітрини (напр. «Розпродаж»): шлях і мапінг беремо з інших категорій товару, якщо вони є. У шокерів таких нема
		$showcase_ids = array();

		$group = function ($amount) {
			if ($amount < 300) {
				return 'до 300 грн';
			}

			return $amount < 1000 ? '300–1000 грн' : '1000+ грн';
		};

		foreach ($products as $product) {
			if ($allowed !== null && !isset($allowed[(int)$product['product_id']])) {
				continue;
			}

			// ?exclude=<профіль>: товари платного джерела сюди не йдуть (щоб не було дублів між джерелами)
			if (isset($denied[(int)$product['product_id']])) {
				continue;
			}

			$price_value = (float)$product['price'];
			$special_value = (float)$product['special'] > 0 ? (float)$product['special'] : 0;
			$final = $this->tax->calculate($special_value ?: $price_value, $product['tax_class_id'], $this->config->get('config_tax'));

			// без опису, без фото або дешевше 5 грн — Merchant Center такі все одно відхилить
			if ($price_value < 5 || $final < 5 || trim(strip_tags((string)$product['description'])) === '' || !$product['image']) {
				continue;
			}

			// без жодної активної категорії — не пускаємо в жоден фід (правило власника 2026-12-02, як і в price_feeds)
			$has_category = false;

			foreach (isset($product_categories[(int)$product['product_id']]) ? $product_categories[(int)$product['product_id']] : array() as $category_id) {
				if (isset($tree[$category_id])) {
					$has_category = true;
					break;
				}
			}

			if (!$has_category) {
				continue;
			}

			$title = $text($product['name'], 150);
			$description = $text($product['description'], 5000);
			$brand = $text($product['manufacturer'], 70);
			$mpn = $text($product['mpn'], 70);
			$gtin = '';

			foreach (array('ean', 'upc', 'jan', 'isbn') as $code) {
				if (!empty($product[$code]) && preg_match('/^\d{8,14}$/', (string)$product[$code])) {
					$gtin = (string)$product[$code];
					break;
				}
			}

			$output .= '<item>';
			$output .= '<g:id>' . (int)$product['product_id'] . '</g:id>';
			$output .= '<title>' . $cdata($title) . '</title>';
			$output .= '<description>' . $cdata($description) . '</description>';
			// канонічне посилання (ЧПУ, якщо увімкнене), завжди https
			$output .= '<link>' . $xml($https(html_entity_decode($this->url->link('product/product', 'product_id=' . (int)$product['product_id']), ENT_QUOTES, 'UTF-8'))) . '</link>';
			$output .= '<g:image_link>' . $xml($https($this->model_tool_image->resize($product['image'], 800, 800))) . '</g:image_link>';
			$output .= '<g:condition>new</g:condition>';
			$output .= '<g:availability>' . ((int)$product['quantity'] > 0 ? 'in_stock' : 'out_of_stock') . '</g:availability>';

			// ціна з податком у валюті магазину; акційна — окремим полем
			$output .= '<g:price>' . number_format($this->tax->calculate($price_value, $product['tax_class_id'], $this->config->get('config_tax')), 2, '.', '') . ' ' . $currency_code . '</g:price>';

			if ($special_value > 0 && $special_value < $price_value) {
				$output .= '<g:sale_price>' . number_format($final, 2, '.', '') . ' ' . $currency_code . '</g:sale_price>';
			}

			if ($brand !== '') {
				$output .= '<g:brand>' . $cdata($brand) . '</g:brand>';
			}

			if ($gtin !== '') {
				$output .= '<g:gtin>' . $gtin . '</g:gtin>';
			}

			if ($mpn !== '') {
				$output .= '<g:mpn>' . $cdata($mpn) . '</g:mpn>';
			}

			// без бренду або без GTIN/MPN Google вимагає явного identifier_exists=false
			if ($brand === '' || ($gtin === '' && $mpn === '')) {
				$output .= '<g:identifier_exists>false</g:identifier_exists>';
			}

			// категорії товару: лише активні; найглибша (без «Розпродажу», якщо є інші) задає шлях і розділ
			$candidates = array();

			foreach (isset($product_categories[(int)$product['product_id']]) ? $product_categories[(int)$product['product_id']] : array() as $category_id) {
				$ids = $chain($category_id);

				if ($ids) {
					$candidates[$category_id] = $ids;
				}
			}

			$main = $candidates;

			if (count($main) > 1) {
				$main = array_diff_key($main, array_flip($showcase_ids)) ?: $main;
			}

			$best_id = 0;
			$best_depth = 0;

			foreach ($main as $category_id => $ids) {
				if (count($ids) > $best_depth || (count($ids) == $best_depth && $category_id < $best_id)) {
					$best_id = $category_id;
					$best_depth = count($ids);
				}
			}

			// google_product_category: найглибша категорія з мапінгом (сама або найближчий батько)
			$google_id = 0;
			$google_depth = 0;

			foreach ($main as $ids) {
				for ($i = count($ids) - 1; $i >= 0; $i--) {
					if (isset($google_map[$ids[$i]])) {
						if ($i + 1 > $google_depth) {
							$google_depth = $i + 1;
							$google_id = $google_map[$ids[$i]];
						}

						break;
					}
				}
			}

			if ($google_id) {
				$output .= '<g:google_product_category>' . $google_id . '</g:google_product_category>';
			}

			// product_type — повні шляхи категорій магазину: головний першим, далі до 4 інших, без повторів
			$types = array();

			if ($best_id) {
				foreach (array($best_id => $candidates[$best_id]) + $candidates as $ids) {
					$names = array();

					foreach ($ids as $path_id) {
						$names[] = $text($tree[$path_id]['name'], 100);
					}

					$types[implode(' > ', $names)] = true;
				}
			}

			foreach (array_slice(array_keys($types), 0, 5) as $type) {
				$output .= '<g:product_type>' . $cdata($type) . '</g:product_type>';
			}

			// custom_label_0 — кореневий розділ каталогу, custom_label_1 — цінова група
			if ($best_id) {
				$output .= '<g:custom_label_0>' . $cdata($text($tree[$candidates[$best_id][0]]['name'], 100)) . '</g:custom_label_0>';
			}

			$output .= '<g:custom_label_1>' . $cdata($group($final)) . '</g:custom_label_1>';

			$output .= '</item>';
		}

		$output .= '</channel>';
		$output .= '</rss>';

		return $output;
	}
}
