<?php
/**
 * Карта сайту: лише сторінки, відкриті для індексації (див. common/header::getRobots).
 * Товари (і карта їхніх картинок) — тільки коли config_index_products = 1; виробники, акції й новинки
 * закриті noindex, тому в карті їх нема.
 *   /sitemap/videos.xml   відео (video:video): ролики hero на головній + відео товарів (oc_product.video, коли товари відкриті)
 *   /sitemap/style.xml    XSL для людей (sitemap.xsl у корені сайту), як у secured
 */
class ControllerExtensionFeedGoogleSitemap extends Controller {

	private function xmlText($str) {
		$str = html_entity_decode((string)$str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$str = strip_tags($str);
		$str = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $str);
		return htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}

	private function xmlUrl($url) {
		$url = (string)$url;
		$url = str_replace('&amp;', '&', $url);
		return htmlspecialchars($url, ENT_XML1, 'UTF-8');
	}

	// у карті — лише https-адреси, незалежно від того, яким протоколом її запросили
	private function baseUrl() {
		$server = $this->config->get('config_ssl') ?: (defined('HTTPS_SERVER') ? HTTPS_SERVER : '') ?: $this->config->get('config_url');
		return rtrim($server, '/');
	}

	// товари закриті noindex, поки config_index_products не увімкнений (common/header::getRobots)
	private function productsIndexable() {
		return (bool)$this->config->get('config_index_products');
	}

	private function emptyUrlset() {
		return $this->xmlHead() . $this->openUrlset() . "\n</urlset>";
	}

	// XML-декларація + XSL для людей (браузер малює таблицю, роботи читають XML як є)
	private function xmlHead() {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . $this->xmlUrl($this->baseUrl() . '/sitemap/style.xml') . '"?>' . "\n";
	}

	public function index() {
		$uri  = parse_url($this->request->server['REQUEST_URI'], PHP_URL_PATH);
		$type = trim(str_replace('/sitemap', '', $uri), '/');
		$type = preg_replace('/\.xml$/', '', $type);
		if (!$type && isset($this->request->get['sitemap_section'])) {
			$type = preg_replace('/[^a-z]/', '', (string)$this->request->get['sitemap_section']);
		}

		// XSL для людей: віддається завжди, навіть коли фід вимкнений (на нього посилаються всі розділи)
		if ($type === 'style') {
			$this->response->addHeader('Content-Type: text/xsl; charset=UTF-8');
			$this->response->setOutput(is_file(DIR_ROOT . 'sitemap.xsl') ? (string)file_get_contents(DIR_ROOT . 'sitemap.xsl') : '');

			return;
		}

		if (!$this->config->get('feed_google_sitemap_status')) {
			return;
		}

		ob_start();

		$this->response->addHeader('Content-Type: application/xml; charset=UTF-8');

		switch ($type) {
			case 'products':
				$output = $this->productsIndexable() ? $this->sitemapProducts() : $this->emptyUrlset();
				break;
			case 'pages':
				$output = $this->sitemapPages();
				break;
			case 'categories':
				$output = $this->sitemapCategories();
				break;
			case 'posts':
				$output = $this->sitemapPosts();
				break;
			case 'brands':
				// сторінки виробників — noindex: порожній набір, розділ лишається лише для старих посилань
				$output = $this->emptyUrlset();
				break;
			case 'videos':
				$output = $this->sitemapVideos();
				break;
			case 'images':
				// тут адреси товарів — тому лише разом із ними
				$output = $this->productsIndexable() ? $this->sitemapImages() : $this->emptyUrlset();
				break;
			default:
				$output = $this->sitemapIndex();
				break;
		}

		ob_end_clean();

		$this->response->setOutput($output);
	}

	private function sitemapIndex() {
		$base = $this->baseUrl();

		$output  = $this->xmlHead();
		$output .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

		// розділи як у secured.in.ua: категорії й статті блогу — окремими картами
		$sections = $this->productsIndexable() ? array('pages', 'categories', 'products', 'posts', 'images', 'videos') : array('pages', 'categories', 'posts', 'videos');

		foreach ($sections as $section) {
			$output .= '<sitemap>';
			$output .= '<loc>' . $this->xmlUrl($base . '/sitemap/' . $section . '.xml') . '</loc>';
			$output .= '<lastmod>' . date('Y-m-d') . '</lastmod>';
			$output .= '</sitemap>';
		}

		$output .= '</sitemapindex>';

		return $output;
	}

	private function sitemapPages() {
		$this->load->model('catalog/information');

		$output  = $this->xmlHead();
		$output .= $this->openUrlset();

		$pages = [
			['route' => 'common/home',        'changefreq' => 'daily',   'priority' => '1.0'],
			['route' => 'product/shop',        'changefreq' => 'weekly',  'priority' => '0.8'],
			// новинки й акції (product/latest, product/special) — noindex, у карту не йдуть
			['route' => 'information/about',    'changefreq' => 'monthly', 'priority' => '0.5'],
			['route' => 'information/contact',  'changefreq' => 'monthly', 'priority' => '0.5'],
			['route' => 'information/customer', 'changefreq' => 'monthly', 'priority' => '0.5'],
			['route' => 'information/payment_delivery', 'changefreq' => 'monthly', 'priority' => '0.5'],
			// рейтинг за відгуками — відкритий для індексації (/promo, як і акції, — noindex)
			['route' => 'information/rating',   'changefreq' => 'weekly',  'priority' => '0.6'],
		];

		foreach ($pages as $page) {
			$output .= $this->localizedUrlXml($page['route'], [], [
				'changefreq' => $page['changefreq'],
				'priority'   => $page['priority']
			]);
		}

		foreach ($this->model_catalog_information->getInformations() as $information) {
			$output .= $this->localizedUrlXml('information/information', ['information_id' => $information['information_id']], [
				'changefreq' => 'monthly',
				'priority'   => '0.5'
			]);
		}

		// Блог: лістинг (статті — окремо, /sitemap/posts.xml)
		$output .= $this->localizedUrlXml('extension/blog', [], [
			'changefreq' => 'weekly',
			'priority'   => '0.6'
		]);

		$output .= "\n</urlset>";

		return $output;
	}

	private function sitemapCategories() {
		$this->load->model('catalog/category');

		$output  = $this->xmlHead();
		$output .= $this->openUrlset();

		// lastmod категорії = найсвіжіша з дат: сама категорія або будь-який активний товар її гілки
		$this->category_lastmod = array();

		$query = $this->db->query("SELECT cp.path_id AS category_id, MAX(p.date_modified) AS lastmod FROM " . DB_PREFIX . "category_path cp JOIN " . DB_PREFIX . "product_to_category pc ON (pc.category_id = cp.category_id) JOIN " . DB_PREFIX . "product p ON (p.product_id = pc.product_id AND p.status = '1') GROUP BY cp.path_id");

		foreach ($query->rows as $row) {
			$this->category_lastmod[(int)$row['category_id']] = (string)$row['lastmod'];
		}

		$output .= $this->getCategories(0);

		$output .= "\n</urlset>";

		return $output;
	}

	private function sitemapPosts() {
		$output  = $this->xmlHead();
		$output .= $this->openUrlset();

		$blog_query = $this->db->query("
			SELECT p.post_id, p.date_modified
			FROM " . DB_PREFIX . "post p
			LEFT JOIN " . DB_PREFIX . "post_to_store p2s ON (p.post_id = p2s.post_id)
			WHERE p.status = '1' AND DATE(p.date) <= NOW()
			  AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'
			GROUP BY p.post_id
			ORDER BY p.date DESC, p.post_id DESC
		");

		foreach ($blog_query->rows as $post) {
			$output .= $this->localizedUrlXml('extension/post', ['post_id' => $post['post_id']], [
				'changefreq' => 'monthly',
				'priority'   => '0.6',
				'lastmod'    => date('Y-m-d', strtotime($post['date_modified']))
			]);
		}

		$output .= "\n</urlset>";

		return $output;
	}

	private function sitemapProducts() {
		$output  = $this->xmlHead();
		$output .= $this->openUrlset();

		$query = $this->db->query("
			SELECT p.product_id, p.date_modified
			FROM " . DB_PREFIX . "product p
			LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id)
			WHERE p.status = '1'
			  AND p.date_available <= NOW()
			  AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'
			GROUP BY p.product_id
			ORDER BY p.sort_order ASC
		");

		foreach ($query->rows as $product) {
			$output .= $this->localizedUrlXml('product/product', ['product_id' => $product['product_id']], [
				'changefreq' => 'weekly',
				'lastmod'    => date('Y-m-d\TH:i:sP', strtotime($product['date_modified'])),
				'priority'   => '1.0'
			]);
		}

		$output .= "\n</urlset>";

		return $output;
	}

	private function sitemapBrands() {
		$this->load->model('catalog/manufacturer');

		$output  = $this->xmlHead();
		$output .= $this->openUrlset();

		foreach ($this->model_catalog_manufacturer->getManufacturers() as $manufacturer) {
			$output .= $this->localizedUrlXml('product/manufacturer/info', ['manufacturer_id' => $manufacturer['manufacturer_id']], [
				'changefreq' => 'weekly',
				'priority'   => '0.7'
			]);
		}

		$output .= "\n</urlset>";

		return $output;
	}

	private function sitemapImages() {
		$this->load->model('tool/image');

		$width  = (int)$this->config->get('theme_' . $this->config->get('config_theme') . '_image_popup_width')  ?: 1800;
		$height = (int)$this->config->get('theme_' . $this->config->get('config_theme') . '_image_popup_height') ?: 1800;

		$output  = $this->xmlHead();
		$output .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';

		$lang_id  = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');

		$query = $this->db->query("
			SELECT p.product_id, p.image, pd.name
			FROM " . DB_PREFIX . "product p
			LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id AND pd.language_id = '" . $lang_id . "')
			LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id)
			WHERE p.status = '1'
			  AND p.date_available <= NOW()
			  AND p2s.store_id = '" . $store_id . "'
			  AND p.image != ''
			GROUP BY p.product_id
			ORDER BY p.sort_order ASC
		");

		foreach ($query->rows as $product) {
			$image_url = $this->model_tool_image->resize($product['image'], $width, $height);
			if (empty($image_url)) continue;

			$raw_loc = html_entity_decode($this->url->link('product/product', 'product_id=' . $product['product_id']), ENT_QUOTES, 'UTF-8');
			if (strpos($raw_loc, 'index.php?route=') !== false || strpos($raw_loc, '?route=') !== false || strpos($raw_loc, '_route_=') !== false) continue;

			$loc       = $this->xmlUrl($raw_loc);
			$image_loc = $this->xmlUrl($image_url);
			$caption   = $this->xmlText($product['name']);

			if (!$loc || !$image_loc) continue;

			$output .= "\n<url>";
			$output .= '<loc>' . $loc . '</loc>';
			$output .= '<image:image>';
			$output .= '<image:loc>' . $image_loc . '</image:loc>';
			$output .= '<image:caption>' . $caption . '</image:caption>';
			$output .= '<image:title>' . $caption . '</image:title>';
			$output .= '</image:image>';
			$output .= '</url>';
		}

		$output .= "\n</urlset>";

		return $output;
	}

	private $category_lastmod = array();

	protected function getCategories($parent_id) {
		$output = '';

		foreach ($this->model_catalog_category->getCategories($parent_id) as $result) {
			$lastmod = max(isset($result['date_modified']) ? (string)$result['date_modified'] : '', isset($this->category_lastmod[(int)$result['category_id']]) ? $this->category_lastmod[(int)$result['category_id']] : '');

			$output .= $this->localizedUrlXml('product/category', ['path' => $result['category_id']], [
				'changefreq' => 'weekly',
				'priority'   => '0.8',
				'lastmod'    => ($lastmod !== '' && strpos($lastmod, '0000') !== 0 && strtotime($lastmod) > 0) ? date('Y-m-d\TH:i:sP', strtotime($lastmod)) : ''
			]);

			$output .= $this->getCategories($result['category_id']);
		}

		return $output;
	}

	private function openUrlset($extra_namespace = '') {
		return '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml"' . $extra_namespace . '>';
	}

	private function localizedUrlXml($route, array $args = [], array $meta = []) {
		$languages = $this->getActiveLanguages();
		$default_code = $this->config->get('config_language');
		$alternates = [];

		foreach ($languages as $code => $language) {
			$href = $this->localizedUrl($route, $args, $code, (int)$language['language_id']);
			if ($href) {
				$alternates[$code] = $href;
			}
		}

		if (!$alternates) {
			return '';
		}

		$x_default = isset($alternates[$default_code]) ? $alternates[$default_code] : reset($alternates);
		$output = '';

		// слаги каталогу однакові для всіх мов — один <url> на унікальну адресу, інакше кожен товар іде тричі
		foreach (array_unique($alternates) as $href) {
			$output .= "\n<url>";
			$output .= '<loc>' . $this->xmlUrl($href) . '</loc>';

			foreach ($alternates as $code => $alternate_href) {
				$output .= '<xhtml:link rel="alternate" hreflang="' . $this->xmlText($this->hreflang($code)) . '" href="' . $this->xmlUrl($alternate_href) . '" />';
			}

			$output .= '<xhtml:link rel="alternate" hreflang="x-default" href="' . $this->xmlUrl($x_default) . '" />';

			if (!empty($meta['lastmod'])) {
				$output .= '<lastmod>' . $this->xmlText($meta['lastmod']) . '</lastmod>';
			}
			if (!empty($meta['changefreq'])) {
				$output .= '<changefreq>' . $this->xmlText($meta['changefreq']) . '</changefreq>';
			}
			if (!empty($meta['priority'])) {
				$output .= '<priority>' . $this->xmlText($meta['priority']) . '</priority>';
			}

			$output .= '</url>';
		}

		return $output;
	}

	private function getActiveLanguages() {
		$this->load->model('localisation/language');

		$languages = [];

		foreach ($this->model_localisation_language->getLanguages() as $code => $language) {
			if (!empty($language['status'])) {
				$languages[$code] = $language;
			}
		}

		return $languages;
	}

	private function localizedUrl($route, array $args, $language_code, $language_id) {
		$old_language = isset($this->session->data['language']) ? $this->session->data['language'] : null;
		$old_language_id = $this->config->get('config_language_id');

		$this->session->data['language'] = $language_code;
		$this->config->set('config_language_id', $language_id);

		$query = http_build_query($args, '', '&');
		$url = html_entity_decode($this->url->link($route, $query, true), ENT_QUOTES, 'UTF-8');

		// посилання з config_url може бути http:// — у карті лише https
		if (stripos($this->baseUrl(), 'https:') === 0) {
			$url = preg_replace('~^http:~i', 'https:', $url);
		}

		if ($old_language === null) {
			unset($this->session->data['language']);
		} else {
			$this->session->data['language'] = $old_language;
		}

		$this->config->set('config_language_id', $old_language_id);

		if (strpos($url, 'index.php?route=') !== false || strpos($url, '?route=') !== false || strpos($url, '_route_=') !== false) {
			return '';
		}

		return $url;
	}

	private function hreflang($code) {
		$parts = explode('-', strtolower($code));
		return $parts[0];
	}

	/**
	 * Відео (video:video): ролики hero-слайдшоу на головній (банери типу «Відео») і відео товарів
	 * (oc_product.video: mp4 або YouTube) — останні лише коли товари відкриті для індексації.
	 * Google вимагає назву, опис і мініатюру — без них ролик пропускаємо.
	 */
	private function sitemapVideos() {
		$base = $this->baseUrl();
		$name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$entries = array(); // loc => videos

		// 1) hero-слайдшоу: усі екземпляри модуля slideshow, банери типу video мовою за замовчуванням
		try {
			$language_id = (int)$this->config->get('config_language_id');
			$modules = $this->db->query("SELECT setting FROM " . DB_PREFIX . "module WHERE code = 'slideshow'");
			$seen = array();

			foreach ($modules->rows as $module) {
				$setting = json_decode($module['setting'], true);

				if (empty($setting['banner_id']) || (isset($setting['status']) && !$setting['status'])) {
					continue;
				}

				$rows = $this->db->query("SELECT bi.* FROM " . DB_PREFIX . "banner_image bi JOIN " . DB_PREFIX . "banner b ON (b.banner_id = bi.banner_id AND b.status = '1') WHERE bi.banner_id = '" . (int)$setting['banner_id'] . "' AND bi.language_id = '" . $language_id . "' ORDER BY bi.sort_order ASC");

				foreach ($rows->rows as $row) {
					$file = isset($row['video']) ? ltrim((string)$row['video'], '/') : '';

					if ((isset($row['type']) && $row['type'] !== 'video') || $file === '' || isset($seen[$file]) || !is_file(DIR_IMAGE . $file)) {
						continue;
					}

					$seen[$file] = true;

					$title = $this->plain(isset($row['title']) ? $row['title'] : '');
					$text = $this->plain(isset($row['description']) ? $row['description'] : '');

					if ($title === '') {
						$title = $name;
					}

					if ($text === '') {
						$text = $this->plain((string)$this->config->get('config_meta_description'));
					}

					$poster = (!empty($row['image']) && is_file(DIR_IMAGE . $row['image'])) ? $base . '/image/' . $this->encodePath($row['image']) : '';

					if ($text === '' || $poster === '') {
						continue;
					}

					$entries[$base . '/'][] = array(
						'title'       => $title,
						'description' => $text,
						'thumbnail'   => $poster,
						'content'     => $base . '/image/' . $this->encodePath($file),
						'player'      => '',
						'duration'    => $this->mp4Seconds(DIR_IMAGE . $file),
						'published'   => date('c', filemtime(DIR_IMAGE . $file))
					);
				}
			}
		} catch (Exception $e) {
			// стара схема banner_image без колонок type/video — розділ просто без роликів hero
		}

		// 2) відео товарів
		if ($this->productsIndexable()) {
			try {
				$query = $this->db->query("SELECT p.product_id, p.image, p.video, p.date_modified, pd.name, pd.meta_description, pd.description FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p.video <> '' AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' GROUP BY p.product_id ORDER BY p.sort_order ASC");
			} catch (Exception $e) {
				$query = null;
			}

			foreach ($query ? $query->rows : array() as $product) {
				$loc = html_entity_decode($this->url->link('product/product', 'product_id=' . (int)$product['product_id']), ENT_QUOTES, 'UTF-8');

				if (strpos($loc, 'index.php') !== false) {
					continue;
				}

				$loc = preg_replace('~^http:~i', 'https:', $loc);
				$raw = trim((string)$product['video']);
				$title = $this->plain($product['name']);
				$text = $this->plain($product['meta_description']);

				if ($text === '') {
					$text = utf8_substr($this->plain($product['description']), 0, 300);
				}

				$item = array('title' => $title, 'description' => $text, 'thumbnail' => '', 'content' => '', 'player' => '', 'duration' => 0, 'published' => date('c', strtotime($product['date_modified'])));

				if (preg_match('~(?:youtu\.be/|v=|embed/|shorts/)([A-Za-z0-9_-]{11})~', $raw, $m) || (preg_match('~^[A-Za-z0-9_-]{11}$~', $raw, $m) && ($m[1] = $m[0]))) {
					$item['player'] = 'https://www.youtube.com/embed/' . $m[1];
					$item['thumbnail'] = 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg';
				} else {
					if (preg_match('~^https?://~i', $raw)) {
						$item['content'] = $raw;
					} else {
						$path = ltrim($raw, '/');
						$file = (strpos($path, 'image/') === 0) ? DIR_ROOT . $path : DIR_IMAGE . $path;

						if (!is_file($file)) {
							continue;
						}

						$item['content'] = $base . '/' . ((strpos($path, 'image/') === 0) ? '' : 'image/') . $this->encodePath($path);
						$item['duration'] = $this->mp4Seconds($file);
					}

					if ($product['image'] && is_file(DIR_IMAGE . $product['image'])) {
						$item['thumbnail'] = $base . '/image/' . $this->encodePath($product['image']);
					}
				}

				if ($title === '' || $text === '' || $item['thumbnail'] === '') {
					continue;
				}

				$entries[$loc][] = $item;
			}
		}

		$output  = $this->xmlHead();
		$output .= $this->openUrlset(' xmlns:video="http://www.google.com/schemas/sitemap-video/1.1"');

		foreach ($entries as $loc => $videos) {
			$output .= "\n<url><loc>" . $this->xmlUrl($loc) . '</loc>';

			foreach ($videos as $video) {
				$output .= '<video:video>';
				$output .= '<video:thumbnail_loc>' . $this->xmlUrl($video['thumbnail']) . '</video:thumbnail_loc>';
				$output .= '<video:title>' . $this->xmlText($video['title']) . '</video:title>';
				$output .= '<video:description>' . $this->xmlText(utf8_substr($video['description'], 0, 2000)) . '</video:description>';

				if ($video['content'] !== '') {
					$output .= '<video:content_loc>' . $this->xmlUrl($video['content']) . '</video:content_loc>';
				}

				if ($video['player'] !== '') {
					$output .= '<video:player_loc>' . $this->xmlUrl($video['player']) . '</video:player_loc>';
				}

				if ($video['duration'] > 0) {
					$output .= '<video:duration>' . (int)$video['duration'] . '</video:duration>';
				}

				$output .= '<video:publication_date>' . $this->xmlText($video['published']) . '</video:publication_date>';
				$output .= '<video:family_friendly>yes</video:family_friendly>';
				$output .= '<video:live>no</video:live>';
				$output .= '</video:video>';
			}

			$output .= '</url>';
		}

		$output .= "\n</urlset>";

		return $output;
	}

	// текст без тегів і зайвих пробілів (для video:title / video:description)
	private function plain($text) {
		$text = html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');
		$text = str_ireplace(array('<br>', '<br/>', '<br />'), ' ', $text);

		return trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
	}

	// шлях файла для URL: кожен сегмент через rawurlencode
	private function encodePath($path) {
		return implode('/', array_map('rawurlencode', explode('/', ltrim((string)$path, '/'))));
	}

	// тривалість mp4 у секундах з атома mvhd (без ffprobe на сервері); 0 — не вдалося прочитати (як у secured)
	private function mp4Seconds($file) {
		if (!is_file($file)) {
			return 0;
		}

		$data = (string)@file_get_contents($file, false, null, 0, 4194304);
		$pos = strpos($data, 'mvhd');

		if ($pos === false && filesize($file) <= 67108864) {
			$data = (string)@file_get_contents($file);
			$pos = strpos($data, 'mvhd');
		}

		if ($pos === false || strlen($data) < $pos + 36) {
			return 0;
		}

		if (ord($data[$pos + 4]) == 1) {
			$timescale = unpack('N', substr($data, $pos + 24, 4));
			$duration = unpack('J', substr($data, $pos + 28, 8));
		} else {
			$timescale = unpack('N', substr($data, $pos + 16, 4));
			$duration = unpack('N', substr($data, $pos + 20, 4));
		}

		if (empty($timescale[1])) {
			return 0;
		}

		return max(1, (int)round($duration[1] / $timescale[1]));
	}
}
