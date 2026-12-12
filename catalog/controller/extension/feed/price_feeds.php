<?php
// Фіди «Агрегатори й маркетплейси». Увімкнення й налаштування — адмінка: Розширення → Канали (Feeds) → «Агрегатори й маркетплейси».
// Адреси (одна на майданчик):
//   index.php?route=extension/feed/price_feeds&for=prom      — Prom.ua (YML)
//   index.php?route=extension/feed/price_feeds&for=priceua   — Price.ua (рідний XML Price.ua)
//   index.php?route=extension/feed/price_feeds&for=ekatalog  — E-Katalog (YML)
//   index.php?route=extension/feed/price_feeds&for=hotline   — Hotline.ua (XML Hotline)
// Готовий файл лежить у кеші 6 год. Протухлий віддається одразу, а перебудовується вже після відповіді (fastcgi_finish_request),
// щоб робот майданчика не чекав хвилинну збірку (E-Katalog прямо забороняє «динамічне формування» файлу).
// &refresh=<ключ> — примусова перебудова; &refresh=<ключ>&all=1 — усі увімкнені (крон); &refresh=<ключ>&stats=1 — JSON зі статистикою (адмінка);
// &key=<ключ> — перегляд вимкненого майданчика з адмінки. &format=html / &format=xml — примусовий вигляд.
// Невідомий або вимкнений майданчик — 404; модуль вимкнено — порожня відповідь (як google_base).
class ControllerExtensionFeedPriceFeeds extends Controller {
	public function index() {
		$this->load->model('extension/feed/price_feeds');

		$model = $this->model_extension_feed_price_feeds;
		$key = $model->key();
		$get = $this->request->get;

		$refresh = isset($get['refresh']) && hash_equals($key, (string)$get['refresh']);
		$admin = $refresh || (isset($get['key']) && hash_equals($key, (string)$get['key']));
		$settings = $model->getSettings();

		if (!$settings['status'] && !$admin) {
			return;
		}

		// крон: перебудувати всі увімкнені майданчики за один прохід по каталогу
		if ($refresh && !empty($get['all'])) {
			$codes = array();

			if ($settings['status']) {
				foreach ($settings['platforms'] as $code => $platform) {
					if ($platform['status']) {
						$codes[] = $code;
					}
				}
			}

			$report = array();

			foreach ($codes ? (array)$model->buildLocked($codes, 'force') : array() as $code => $stats) {
				$report[] = $code . ' ' . $stats['count'] . ' (' . $stats['seconds'] . ' s' . ($stats['ok'] ? '' : ', ERROR') . ')';
			}

			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
			$this->response->setOutput($codes ? 'OK: ' . implode(', ', $report) : 'Nothing to build: module or platforms disabled');

			return;
		}

		$code = isset($get['for']) ? (string)$get['for'] : '';

		if (!$model->isPlatform($code) || (!$admin && empty($settings['platforms'][$code]['status']))) {
			$this->response->addHeader('HTTP/1.1 404 Not Found');
			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->setOutput('Not Found');

			return;
		}

		$file = $model->cacheFile($code);

		if ($refresh) {
			$stats = $model->buildLocked(array($code), 'force');

			// адмінка («Перебудувати зараз») чекає лише статистику
			if (!empty($get['stats'])) {
				$stats = isset($stats[$code]) ? $stats[$code] : null;

				$this->response->addHeader('Content-Type: application/json; charset=utf-8');
				$this->response->addHeader('Cache-Control: no-store');
				$this->response->setOutput(json_encode($stats ? array('success' => true, 'stats' => $stats) : array('error' => 'build failed'), JSON_UNESCAPED_UNICODE));

				return;
			}
		} elseif (!is_file($file)) {
			// файлу ще нема — збираємо зараз (або чекаємо збірку, яку вже запустив інший запит)
			$model->buildLocked(array($code), 'stale');
		}

		clearstatcache(true, $file);

		if (!is_file($file)) {
			$this->response->addHeader('HTTP/1.1 503 Service Unavailable');
			$this->response->addHeader('Retry-After: 600');
			$this->response->setOutput('Feed is not ready');

			return;
		}

		$stale = !$model->isFresh($code);

		if ($this->wantsHtml()) {
			// людині — свіжі дані одразу
			if ($stale) {
				$model->buildLocked(array($code), 'stale');
			}

			$this->response->addHeader('Content-Type: text/html; charset=utf-8');
			$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
			$this->response->addHeader('Vary: Accept, User-Agent');
			$this->response->setOutput($this->htmlView($code, $file, $admin ? $key : ''));

			return;
		}

		$background = $stale && function_exists('fastcgi_finish_request');

		if ($stale && !$background) {
			$model->buildLocked(array($code), 'stale');
			clearstatcache(true, $file);
		}

		$this->sendFile($file);

		if ($background) {
			fastcgi_finish_request();
			$model->buildLocked(array($code), 'try');
		}

		exit;
	}

	// Браузер людини (Chrome/Firefox/Safari, Accept: text/html) бачить таблицю; майданчики, боти й скрипти — XML
	private function wantsHtml() {
		$format = isset($this->request->get['format']) ? (string)$this->request->get['format'] : '';

		if ($format === 'html' || $format === 'xml') {
			return $format === 'html';
		}

		$ua = isset($this->request->server['HTTP_USER_AGENT']) ? (string)$this->request->server['HTTP_USER_AGENT'] : '';
		$accept = isset($this->request->server['HTTP_ACCEPT']) ? (string)$this->request->server['HTTP_ACCEPT'] : '';

		return preg_match('~Mozilla/5\.0.*(Chrome|Firefox|Safari|Edg)/~', $ua) && !preg_match('~google|bot|crawl|spider|feed|fetch|curl|python|wget|hotline|price|prom|katalog~i', $ua) && strpos($accept, 'text/html') !== false;
	}

	// XML віддається потоком з файлу, без читання в памʼять (файл на 20 тис. товарів — десятки МБ)
	private function sendFile($file) {
		while (ob_get_level() > 0) {
			ob_end_clean();
		}

		if (!headers_sent()) {
			header('Content-Type: application/xml; charset=utf-8');
			header('Content-Length: ' . filesize($file));
			header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($file)) . ' GMT');
			header('Cache-Control: public, max-age=600');
			header('X-Robots-Tag: noindex, nofollow');
			header('Vary: Accept, User-Agent');
		}

		if (!isset($this->request->server['REQUEST_METHOD']) || $this->request->server['REQUEST_METHOD'] !== 'HEAD') {
			readfile($file);
		}

		flush();
	}

	// HTML-перегляд для людини: читаємо готовий XML потоково (XMLReader), рядок на пропозицію
	private function htmlView($code, $file, $key) {
		$this->load->model('extension/feed/price_feeds');

		$model = $this->model_extension_feed_price_feeds;
		$platforms = $model->getPlatforms();
		$format = $platforms[$code]['format'];
		$stats = $model->getStats($code);

		$e = function ($value) {
			return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};

		$limit = (isset($this->request->get['rows']) && $this->request->get['rows'] === 'all') ? PHP_INT_MAX : 3000;
		$categories = array();
		$rows = '';
		$total = 0;
		$sale = 0;
		$out = 0;

		$reader = new XMLReader();

		if (@$reader->open($file, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
			$dom = new DOMDocument();

			// після next() курсор уже на наступному вузлі, тому read() викликаємо лише для решти вузлів
			$more_nodes = @$reader->read();

			while ($more_nodes) {
				if ($reader->nodeType !== XMLReader::ELEMENT) {
					$more_nodes = @$reader->read();

					continue;
				}

				$name = $reader->name;

				if ($name === 'category') {
					$node = @simplexml_import_dom($dom->importNode($reader->expand(), true));

					if ($node) {
						if ($format === 'hotline') {
							$categories[(string)$node->id] = (string)$node->name;
						} else {
							$categories[(string)$node['id']] = (string)$node;
						}
					}

					$more_nodes = @$reader->next();

					continue;
				}

				if (($format === 'yml' && $name === 'offer') || ($format !== 'yml' && $name === 'item')) {
					$node = @simplexml_import_dom($dom->importNode($reader->expand(), true));
					$more_nodes = @$reader->next();

					if (!$node) {
						continue;
					}

					$total++;

					if ($format === 'yml') {
						$id = (string)$node['id'];
						$available = (string)$node['available'] === 'true';
						$price = (string)$node->price;
						$old = (string)$node->oldprice;
						$image = (string)$node->picture;
					} elseif ($format === 'hotline') {
						$id = (string)$node->id;
						$available = (string)$node->stock === 'В наявності';
						$price = (string)$node->priceRUAH;
						$old = '';
						$image = (string)$node->image;
					} else {
						$id = (string)$node['id'];
						$available = true;
						$price = (string)$node->price;
						$old = (string)$node->oldprice;
						$image = (string)$node->image;
					}

					if ($old !== '') {
						$sale++;
					}

					if (!$available) {
						$out++;
					}

					if ($total > $limit) {
						continue;
					}

					$category_id = (string)$node->categoryId;
					$images = $format === 'yml' ? count($node->picture) : count($node->image);

					$rows .= '<tr><td class="n">' . $total . '</td>'
						. '<td class="img">' . ($image !== '' ? '<img loading="lazy" alt="" src="' . $e($image) . '">' : '') . '</td>'
						. '<td><a href="' . $e($node->url) . '" target="_blank" rel="noopener">' . $e($node->name) . '</a><div class="id">id ' . $e($id) . ($images > 1 ? ' · фото: ' . $images : '') . '</div></td>'
						. '<td class="price">' . ($old !== '' ? '<span class="sale">' . $e($price) . '</span><s>' . $e($old) . '</s>' : $e($price)) . '</td>'
						. '<td>' . ($available ? '<span class="badge in">в наявності</span>' : '<span class="badge out">під замовлення</span>') . '</td>'
						. '<td class="c-brand">' . $e($node->vendor) . '</td>'
						. '<td class="c-type type">' . $e(isset($categories[$category_id]) ? $categories[$category_id] : $category_id) . '</td></tr>';

					continue;
				}

				$more_nodes = @$reader->read();
			}

			$reader->close();
		}

		$base = 'index.php?route=extension/feed/price_feeds&for=' . rawurlencode($code) . ($key !== '' ? '&key=' . rawurlencode($key) : '');
		$skipped = '';

		$labels = array(
			'excluded'       => 'виключено фільтром',
			'out_of_stock'   => 'немає в наявності',
			'no_price'       => 'без ціни / дешевші за мінімум',
			'no_description' => 'без опису',
			'no_image'       => 'без фото',
			'no_category'    => 'без активної категорії',
			'no_vendor'      => 'без виробника'
		);

		if ($stats && !empty($stats['skipped'])) {
			foreach ($stats['skipped'] as $reason => $count) {
				if ($count && isset($labels[$reason])) {
					$skipped .= '<span class="chip">' . $e($labels[$reason]) . ': <b>' . (int)$count . '</b></span>';
				}
			}
		}

		$more_rows = $total > $limit ? '<p class="more">Показано перші ' . $limit . ' з ' . $total . '. <a href="' . $e($base . '&format=html&rows=all') . '">Показати всі</a></p>' : '';

		return '<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
			. '<title>Фід ' . $e($platforms[$code]['title']) . ' — ' . $total . ' товарів</title><style>'
			. ':root{color-scheme:light dark;--bg:#f6f7f9;--card:#fff;--ink:#1b1f24;--muted:#6b7280;--line:#e5e7eb;--brand:#0077a6;--sale:#d92d20;--chip:#eef2f7}'
			. '@media (prefers-color-scheme:dark){:root{--bg:#12171c;--card:#1b232b;--ink:#e8edf1;--muted:#9aa5b1;--line:#2c3842;--brand:#4cc3ec;--chip:#25303a}}'
			. '*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
			. 'header{position:sticky;top:0;z-index:2;background:var(--card);border-bottom:1px solid var(--line);padding:12px 20px;display:flex;flex-wrap:wrap;gap:8px 20px;align-items:center}'
			. 'h1{margin:0;font-size:18px}header span{color:var(--muted)}header input{margin-left:auto;min-width:260px;height:38px;padding:0 12px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink);font:inherit}'
			. 'header input:focus{border-color:var(--brand);outline:1px solid var(--brand);outline-offset:-1px;box-shadow:none}'
			. '.why{padding:10px 20px 0;display:flex;flex-wrap:wrap;gap:6px 8px;align-items:center;color:var(--muted)}.chip{display:inline-block;padding:3px 10px;border-radius:999px;background:var(--chip);color:var(--ink);font-size:13px}'
			. 'main{padding:16px 20px 40px}table{width:100%;border-collapse:collapse;background:var(--card);border:1px solid var(--line)}'
			. 'th,td{padding:8px 10px;border-bottom:1px solid var(--line);text-align:left;vertical-align:middle}th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}'
			. 'tr:hover td{background:rgba(0,119,166,.05)}td.n{color:var(--muted);width:1%}td.img{width:72px}td.img img{width:60px;height:60px;object-fit:contain;background:#fff;border-radius:6px;border:1px solid var(--line);display:block}'
			. 'td.price{white-space:nowrap;font-weight:600}td.price s{color:var(--muted);font-weight:400;margin-left:6px}.sale{color:var(--sale)}'
			. '.badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;white-space:nowrap}.in{background:rgba(31,157,85,.14);color:#1f9d55}.out{background:rgba(217,45,32,.12);color:var(--sale)}'
			. 'a{color:var(--brand);text-decoration:none}a:hover{text-decoration:underline}.type{color:var(--muted);font-size:13px}.id{color:var(--muted);font-size:12px}.more{color:var(--muted)}'
			. '@media (max-width:767px){.c-type,.c-brand{display:none}main{padding:12px}header input{min-width:0;width:100%;margin-left:0}.why{padding:10px 12px 0}}</style></head><body>'
			. '<header><h1>Фід ' . $e($platforms[$code]['title']) . '</h1><span>Товарів: <b>' . $total . '</b></span><span>З акційною ціною: <b>' . $sale . '</b></span>'
			. ($format !== 'priceua' ? '<span>Під замовлення: <b>' . $out . '</b></span>' : '')
			. ($stats ? '<span>Зібрано: <b>' . $e(date('d.m.Y H:i', (int)$stats['timestamp'])) . '</b> за ' . $e($stats['seconds']) . ' с</span>' : '')
			. '<a href="' . $e($base . '&format=xml') . '">XML</a><input type="search" placeholder="Пошук у фіді…" oninput="var q=this.value.toLowerCase();document.querySelectorAll(\'tbody tr\').forEach(function(r){r.style.display=r.textContent.toLowerCase().indexOf(q)>-1?\'\':\'none\'})"></header>'
			. ($skipped !== '' ? '<div class="why">Відсіяно: ' . $skipped . '</div>' : '')
			. '<main>' . $more_rows . '<table><thead><tr><th>#</th><th>Фото</th><th>Товар</th><th>Ціна, грн</th><th>Наявність</th><th class="c-brand">Бренд</th><th class="c-type">Категорія</th></tr></thead><tbody>' . $rows . '</tbody></table></main></body></html>';
	}
}
