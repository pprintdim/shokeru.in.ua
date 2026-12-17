<?php
class ControllerStartupSeoUrl extends Controller {
	// SEO-сортування shokeru: слаг → sort + order (синхронно з extension/module/filter.php: sort_slugs)
	private $sort_seo = array(
		'name-az'    => array('pd.name', 'ASC'),
		'name-za'    => array('pd.name', 'DESC'),
		'cheap'      => array('p.price', 'ASC'),
		'expensive'  => array('p.price', 'DESC'),
		'popular'    => array('rating', 'DESC'),
		'rating-low' => array('rating', 'ASC'),
	);

	// формат групи (shoker/secured/shokstore): /sort-<ключ>-<asc|desc> — приймаємо як синонім
	private $sort_alias = array(
		'price'   => 'p.price',
		'name'    => 'pd.name',
		'rating'  => 'rating',
		'model'   => 'p.model',
		'new'     => 'p.date_added',
		'popular' => 'p.viewed',
		'stock'   => 'p.quantity'
	);

	// лістинги, де параметри (сортування, кількість, сторінка) йдуть сегментами шляху
	private $listing_routes = array('product/shop', 'product/special', 'product/category', 'product/latest', 'product/search', 'information/promo');

	public function index() {
		// Add rewrite to url class
		if ($this->config->get('config_seo_url')) {
			$this->url->addRewrite($this);

			// 301-канонікалізація: index.php?route=X → ЧПУ (лише GET, не AJAX, і лише якщо є слаг)
			if (!isset($this->request->get['_route_'])
				&& isset($this->request->get['route'])
				&& (($this->request->server['REQUEST_METHOD'] ?? 'GET') === 'GET')
				&& empty($this->request->server['HTTP_X_REQUESTED_WITH'])) {

				$route = (string)$this->request->get['route'];
				$params = $this->request->get;
				unset($params['route'], $params['_route_']);

				$link = $this->url->link($route, http_build_query($params));

				// якщо лінк став ЧПУ (без index.php) — це сторінка зі слагом → редірект
				// (вхід/реєстрація/відновлення — не сторінки: їхні контролери самі одним 301 ведуть на /?auth=…)
				if (strpos($link, 'index.php') === false && !in_array($route, array('account/login', 'account/register', 'account/forgotten'))) {
					$this->response->redirect(str_replace('&amp;', '&', $link), 301);
				}
			}
		}

		// Знято зі сторінок: вхід і реєстрація — попап у шапці, тож старі слаги (і слаги з БД) 301 на головну,
		// яка відкриває попап з ?auth= (js/features.js)
		if (isset($this->request->get['_route_'])) {
			$retired = array('login' => 'login', 'register' => 'register', 'forgot-password' => 'login', 'forgotten' => 'login', 'vhod' => 'login', 'registraciya' => 'register', 'vhid' => 'login', 'reyestratsiya' => 'register', 'vidnovlennya-parolya' => 'login');
			$slug = trim((string)$this->request->get['_route_'], '/');

			// /wishlist → канонічний слаг обраного (/obrane тощо), якщо він інший
			if ($slug === 'wishlist') {
				$wl = str_replace('&amp;', '&', $this->url->link('account/wishlist'));
				if (strpos($wl, 'index.php') === false && rtrim(parse_url($wl, PHP_URL_PATH), '/') !== '/wishlist') {
					$this->response->redirect($wl, 301);
				}
			}

			if (isset($retired[$slug])) {
				$this->response->redirect($this->url->link('common/home', 'auth=' . $retired[$slug]), 301);
			}
		}

		// Decode URL
		if (isset($this->request->get['_route_'])) {
			$parts = explode('/', $this->request->get['_route_']);

			// remove any empty arrays from trailing
			if (utf8_strlen(end($parts)) == 0) {
				array_pop($parts);
			}

			// /sitemap.xml і /sitemap/<розділ>.xml (у т.ч. style.xml — XSL для людей) — контролер фіда карти сайту
			if (isset($parts[0]) && ($parts[0] === 'sitemap.xml' || ($parts[0] === 'sitemap' && isset($parts[1]) && preg_match('/^[a-z]+\.xml$/', $parts[1])))) {
				$this->request->get['route'] = 'extension/feed/google_sitemap';
				$this->request->get['sitemap_section'] = $parts[0] === 'sitemap' ? substr($parts[1], 0, -4) : '';

				return;
			}

			$sort_seo = $this->sort_seo;

			$seg_page = false;
			$seg_sort = '';
			$seg_alias = false;

			foreach ($parts as $part) {
				if (preg_match('/^page-(\d+)$/', $part, $pm)) {
					$this->request->get['page'] = max(1, (int)$pm[1]);
					$seg_page = true;
					continue;
				}

				if (isset($sort_seo[$part])) {
					$seg_sort = $part;
					$this->request->get['sort']  = $sort_seo[$part][0];
					$this->request->get['order'] = $sort_seo[$part][1];
					continue;
				}

				// /limit-N — кількість товарів на сторінці
				if (preg_match('/^limit-(\d{1,3})$/', $part, $lm) && (int)$lm[1] > 0) {
					$this->request->get['limit'] = min(100, (int)$lm[1]);
					continue;
				}

				// /sort-<ключ>-<asc|desc> (формат інших сайтів групи) — синонім; 301 на слаг shokeru робить canonicalListing
				if (preg_match('/^sort-([a-z]+)-(asc|desc)$/', $part, $sm) && isset($this->sort_alias[$sm[1]])) {
					$this->request->get['sort']  = $this->sort_alias[$sm[1]];
					$this->request->get['order'] = strtoupper($sm[2]);
					$seg_alias = true;
					continue;
				}

				// /search/<запит>: перший невідомий сегмент після слага пошуку — сам запит
				if (isset($this->request->get['route']) && $this->request->get['route'] == 'product/search' && !isset($this->request->get['search']) && !isset($this->request->get['tag'])) {
					$probe = $this->db->query("SELECT 1 FROM " . DB_PREFIX . "seo_url WHERE keyword = '" . $this->db->escape($part) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");

					if (!$probe->num_rows) {
						$this->request->get['search'] = $part;
						continue;
					}
				}

				$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "seo_url WHERE keyword = '" . $this->db->escape($part) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "'");

				if ($query->num_rows) {
					$url = explode('=', $query->row['query']);

					if ($url[0] == 'product_id') {
						$this->request->get['product_id'] = $url[1];
					}

					if ($url[0] == 'category_id') {
						if (!isset($this->request->get['path'])) {
							$this->request->get['path'] = $url[1];
						} else {
							$this->request->get['path'] .= '_' . $url[1];
						}
					}

					if ($url[0] == 'manufacturer_id') {
						$this->request->get['manufacturer_id'] = $url[1];
					}

					if ($url[0] == 'information_id') {
						$this->request->get['information_id'] = $url[1];
					}

					if ($url[0] == 'filter') {
						if (empty($this->request->get['filter'])) {
							$this->request->get['filter'] = $url[1];
						} else {
							$this->request->get['filter'] .= ',' . $url[1];
						}
					}

					// Блог: /blog/post-slug та /blog/cat-slug
					if ($url[0] == 'post_id') {
						$this->request->get['post_id'] = $url[1];
					}

					if ($url[0] == 'blog_category_id') {
						$this->request->get['bpath'] = $url[1];
					}

					if ($query->row['query'] && $url[0] != 'information_id' && $url[0] != 'manufacturer_id' && $url[0] != 'category_id' && $url[0] != 'product_id' && $url[0] != 'filter' && $url[0] != 'post_id' && $url[0] != 'blog_category_id') {
						$this->request->get['route'] = $query->row['query'];
					}
				} else {
					$this->request->get['route'] = 'error/not_found';

					break;
				}
			}

			// Блог: пост має пріоритет над route=extension/blog (від сегмента 'blog')
			if (isset($this->request->get['post_id'])) {
				$this->request->get['route'] = 'extension/post';
			}

			if (!isset($this->request->get['route'])) {
				if (isset($this->request->get['product_id'])) {
					$this->request->get['route'] = 'product/product';
				} elseif (isset($this->request->get['path'])) {
					$this->request->get['route'] = 'product/category';
				} elseif (isset($this->request->get['manufacturer_id'])) {
					$this->request->get['route'] = 'product/manufacturer/info';
				} elseif (isset($this->request->get['bpath'])) {
					$this->request->get['route'] = 'extension/blog';
				} elseif (isset($this->request->get['information_id'])) {
					$this->request->get['route'] = 'information/information';
				}
			}

			$this->canonicalListing($seg_page, $seg_sort, $seg_alias);
		}
	}

	// 301: ?filter=1,2, ?page=N, ?sort=&order=, ?limit=N, ?search= у листингах → слаг-URL
	// (/katalog/<фільтри>/<сортування>/limit-N/page-N, /search/<запит>); синонім /sort-<ключ>-<dir> → слаг shokeru
	private function canonicalListing($seg_page, $seg_sort, $seg_alias = false) {
		$route = $this->request->get['route'] ?? '';

		if (!in_array($route, $this->listing_routes)
			|| ($this->request->server['REQUEST_METHOD'] ?? 'GET') !== 'GET'
			|| !empty($this->request->server['HTTP_X_REQUESTED_WITH'])
			|| isset($this->request->get['ajax'])) {
			return;
		}

		parse_str((string)($this->request->server['QUERY_STRING'] ?? ''), $qs);
		unset($qs['_route_'], $qs['route']);

		$has_filter_q = !empty($this->request->get['filter']) && isset($qs['filter']);
		$has_page_q = isset($this->request->get['page']) && !$seg_page;
		$has_sort_q = (isset($qs['sort']) || $seg_alias) && $this->sortSlug($this->request->get['sort'] ?? '', $this->request->get['order'] ?? '') !== '';
		$has_limit_q = isset($qs['limit']) && ctype_digit((string)$qs['limit']);
		$has_search_q = ($route == 'product/search') && isset($qs['search']) && trim((string)$qs['search']) !== '' && !isset($qs['tag']);

		if (!$has_filter_q && !$has_page_q && !$has_sort_q && !$has_limit_q && !$has_search_q) {
			return;
		}

		$params = $this->request->get;
		unset($params['route'], $params['_route_']);

		if (isset($params['page']) && (int)$params['page'] <= 1) {
			unset($params['page']);
		}

		$link = str_replace('&amp;', '&', $this->url->link($route, http_build_query($params)));

		if (strpos($link, 'index.php') !== false) {
			return;
		}

		if ($has_filter_q && strpos($link, 'filter=') !== false) {
			return;
		}

		// захист від петлі: та сама адреса, з якої прийшли (QUERY_STRING на nginx містить і _route_ — порівнюємо без нього)
		parse_str((string)parse_url($link, PHP_URL_QUERY), $target_qs);
		ksort($qs);
		ksort($target_qs);

		$current = rawurldecode(rtrim((string)parse_url((string)($this->request->server['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/')) . '?' . http_build_query($qs);
		$target = rawurldecode(rtrim((string)parse_url($link, PHP_URL_PATH), '/')) . '?' . http_build_query($target_qs);

		if ($current === $target) {
			return;
		}

		$this->response->redirect($link, 301);
	}

	// слаг сортування shokeru для пари sort/order; '' — слага нема (лишається ?sort=)
	private function sortSlug($sort, $order) {
		$sort = (string)$sort;
		$order = strtoupper((string)$order) == 'DESC' ? 'DESC' : 'ASC';

		if ($sort === 'ps.price') {
			$sort = 'p.price';
		}

		foreach ($this->sort_seo as $slug => $pair) {
			if ($pair[0] === $sort && $pair[1] === $order) {
				return $slug;
			}
		}

		return '';
	}

	// сегменти сортування й кількості для лістингу (сторінку додає pageSeg)
	private function listingSeg(&$data, $route) {
		if (!in_array($route, $this->listing_routes)) {
			return '';
		}

		$seg = '';

		if (isset($data['sort'])) {
			$order = isset($data['order']) ? $data['order'] : 'ASC';

			if ($data['sort'] === 'p.sort_order' && strtoupper((string)$order) !== 'DESC') {
				unset($data['sort'], $data['order']); // типове сортування — без сегмента
			} elseif (($slug = $this->sortSlug($data['sort'], $order)) !== '') {
				$seg .= '/' . $slug;
				unset($data['sort'], $data['order']);
			}
		}

		if (isset($data['limit']) && ctype_digit((string)$data['limit']) && (int)$data['limit'] > 0) {
			$seg .= '/limit-' . (int)$data['limit'];
			unset($data['limit']);
		}

		return $seg;
	}

	private function pageSeg(&$data, $route) {
		if (!in_array($route, $this->listing_routes) || !isset($data['page'])) {
			return '';
		}

		$p = (string)$data['page'];

		if ($p === '{page}' || (ctype_digit($p) && (int)$p > 1)) {
			unset($data['page']);
			return '/page-' . $p;
		}

		if (ctype_digit($p)) {
			unset($data['page']);
		}

		return '';
	}

	public function rewrite($link) {
		$url_info = parse_url(str_replace('&amp;', '&', $link));

		$url = '';

		$data = array();

		parse_str($url_info['query'], $data);

		// Вхід/реєстрація/відновлення — попап, без власних слагів: лінк лишається index.php?route=…,
		// а контролер одним 301 веде на /?auth=…
		if (isset($data['route']) && in_array($data['route'], array('account/login', 'account/register', 'account/forgotten'))) {
			return $link;
		}

		// Custom: common/home → корінь домену (/)
		if (isset($data['route']) && $data['route'] == 'common/home' && !isset($data['product_id']) && !isset($data['path']) && !isset($data['manufacturer_id']) && !isset($data['information_id'])) {
			unset($data['route']);
			$base = $url_info['scheme'] . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . rtrim(str_replace('/index.php', '', $url_info['path']), '/') . '/';
			$query = '';
			if ($data) {
				foreach ($data as $key => $value) {
					$query .= '&' . rawurlencode((string)$key) . '=' . rawurlencode((is_array($value) ? http_build_query($value) : (string)$value));
				}
				if ($query) { $query = '?' . str_replace('&', '&amp;', trim($query, '&')); }
			}
			return $base . $query;
		}

		// Блог: /blog/post-slug і /blog/cat-slug
		if (isset($data['route']) && ($data['route'] == 'extension/post' || $data['route'] == 'extension/blog')) {
			$bq = '';

			if ($data['route'] == 'extension/post' && isset($data['post_id'])) {
				$bq = 'post_id=' . (int)$data['post_id'];
				unset($data['post_id']);
			} elseif ($data['route'] == 'extension/blog' && isset($data['bpath'])) {
				$bq = 'blog_category_id=' . (int)$data['bpath'];
				unset($data['bpath']);
			}

			if ($bq) {
				$kq = $this->db->query("SELECT keyword FROM " . DB_PREFIX . "seo_url WHERE `query` = '" . $this->db->escape($bq) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");

				if ($kq->num_rows && $kq->row['keyword']) {
					unset($data['route']);

					$query = '';
					if ($data) {
						foreach ($data as $key => $value) {
							$query .= '&' . rawurlencode((string)$key) . '=' . rawurlencode((is_array($value) ? http_build_query($value) : (string)$value));
						}
						if ($query) { $query = '?' . str_replace('&', '&amp;', trim($query, '&')); }
					}

					return $url_info['scheme'] . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . str_replace('/index.php', '', $url_info['path']) . '/blog/' . $kq->row['keyword'] . $query;
				}
			}
		}

		// Custom: ЧПУ для route-сторінок без сутності (product/shop, information/about тощо)
		if (isset($data['route']) && !isset($data['product_id']) && !isset($data['path']) && !isset($data['manufacturer_id']) && !isset($data['information_id'])) {
			$rq = $this->db->query("SELECT keyword FROM " . DB_PREFIX . "seo_url WHERE `query` = '" . $this->db->escape($data['route']) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "' LIMIT 1");

			if ($rq->num_rows && $rq->row['keyword']) {
				$rq_route = $data['route'];
				unset($data['route']);

				$fpath = '';

				if (!empty($data['filter'])) {
					$okall = true;
					foreach (explode(',', (string)$data['filter']) as $fid) {
						$fq = $this->db->query("SELECT keyword FROM " . DB_PREFIX . "seo_url WHERE `query` = 'filter=" . (int)$fid . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "' LIMIT 1");
						if ($fq->num_rows && $fq->row['keyword']) {
							$fpath .= '/' . $fq->row['keyword'];
						} else {
							$okall = false;
							break;
						}
					}
					if ($okall && $fpath !== '') { unset($data['filter']); } else { $fpath = ''; }
				}

				// пошук: /search/<запит>/... (запит — першим сегментом після слага)
				if ($rq_route == 'product/search' && isset($data['search']) && !is_array($data['search']) && trim((string)$data['search']) !== '' && !isset($data['tag']) && strpos((string)$data['search'], '/') === false) {
					$fpath = '/' . rawurlencode(trim((string)$data['search'])) . $fpath;
					unset($data['search']);
				}

				$fpath .= $this->listingSeg($data, $rq_route);
				$fpath .= $this->pageSeg($data, $rq_route);

				$query = '';

				if ($data) {
					foreach ($data as $key => $value) {
						$query .= '&' . rawurlencode((string)$key) . '=' . rawurlencode((is_array($value) ? http_build_query($value) : (string)$value));
					}

					if ($query) {
						$query = '?' . str_replace('&', '&amp;', trim($query, '&'));
					}
				}

				return $url_info['scheme'] . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . str_replace('/index.php', '', $url_info['path']) . '/' . $rq->row['keyword'] . $fpath . $query;
			}
		}

		foreach ($data as $key => $value) {
			if (isset($data['route'])) {
				if (($data['route'] == 'product/product' && $key == 'product_id') || (($data['route'] == 'product/manufacturer/info' || $data['route'] == 'product/product') && $key == 'manufacturer_id') || ($data['route'] == 'information/information' && $key == 'information_id')) {
					$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "seo_url WHERE `query` = '" . $this->db->escape($key . '=' . (int)$value) . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'");

					if ($query->num_rows && $query->row['keyword']) {
						$url .= '/' . $query->row['keyword'];

						unset($data[$key]);
					}
				} elseif ($key == 'path') {
					$categories = explode('_', $value);

					foreach ($categories as $category) {
						$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "seo_url WHERE `query` = 'category_id=" . (int)$category . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'");

						if ($query->num_rows && $query->row['keyword']) {
							$url .= '/' . $query->row['keyword'];
						} else {
							$url = '';

							break;
						}
					}

					unset($data[$key]);
				} elseif ($key == 'filter' && $data['route'] != 'product/product' && $data['route'] != 'product/manufacturer/info') {
					$filters = explode(',', (string)$value);
					$fpath = '';
					$okall = true;

					foreach ($filters as $fid) {
						$query = $this->db->query("SELECT keyword FROM " . DB_PREFIX . "seo_url WHERE `query` = 'filter=" . (int)$fid . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "' LIMIT 1");

						if ($query->num_rows && $query->row['keyword']) {
							$fpath .= '/' . $query->row['keyword'];
						} else {
							$okall = false;
							break;
						}
					}

					if ($okall && $fpath !== '') {
						$url .= $fpath;
						unset($data['filter']);
					}
				}
			}
		}

		if ($url) {
			$url .= $this->listingSeg($data, $data['route'] ?? '');
			$url .= $this->pageSeg($data, $data['route'] ?? '');
			unset($data['route']);

			$query = '';

			if ($data) {
				foreach ($data as $key => $value) {
					$query .= '&' . rawurlencode((string)$key) . '=' . rawurlencode((is_array($value) ? http_build_query($value) : (string)$value));
				}

				if ($query) {
					$query = '?' . str_replace('&', '&amp;', trim($query, '&'));
				}
			}

			return $url_info['scheme'] . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . str_replace('/index.php', '', $url_info['path']) . $url . $query;
		} else {
			return $link;
		}
	}
}
