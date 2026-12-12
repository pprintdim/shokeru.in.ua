<?php
// Адмінка фідів «Агрегатори й маркетплейси» (Prom.ua, Price.ua, E-Katalog, Hotline.ua). Розширення → Канали (Feeds).
// Налаштування — oc_setting, code feed_price_feeds. editSetting() стирає всі ключі коду й пише лише те, що прийшло з POST,
// тому форма завжди віддає ПОВНИЙ набір ключів: fromPost() будує їх явно, навіть якщо чекбокс не відмічено.
// Збірку фідів робить каталог (catalog/model/extension/feed/price_feeds.php); «Перебудувати зараз» викликає його з ключем.
class ControllerExtensionFeedPriceFeeds extends Controller {
	const TTL = 21600; // 6 год — як у каталозі

	private $error = array();

	// дубль переліку з catalog/model/extension/feed/price_feeds.php — міняти разом
	private $platforms = array(
		'prom'     => array('title' => 'Prom.ua',    'format' => 'YML',          'out_of_stock' => 1),
		'priceua'  => array('title' => 'Price.ua',   'format' => 'XML Price.ua', 'out_of_stock' => 0),
		'ekatalog' => array('title' => 'E-Katalog',  'format' => 'YML',          'out_of_stock' => 0),
		'hotline'  => array('title' => 'Hotline.ua', 'format' => 'XML Hotline',  'out_of_stock' => 0)
	);

	private $reasons = array('excluded', 'out_of_stock', 'no_price', 'no_description', 'no_image', 'no_category', 'no_vendor');

	public function index() {
		$this->load->language('extension/feed/price_feeds');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');
		$this->load->model('extension/feed/price_feeds');

		$posted = ($this->request->server['REQUEST_METHOD'] == 'POST');
		$settings = $posted ? $this->fromPost($this->request->post) : $this->fromConfig();

		if ($posted && $this->validate()) {
			$this->model_setting_setting->editSetting('feed_price_feeds', $settings);

			// налаштування змінились — готові файли вважаємо протухлими: наступний запит віддасть старий файл і перебудує у фоні
			foreach (array_keys($this->platforms) as $code) {
				if (is_file(DIR_CACHE . 'price_feeds-' . $code . '.xml')) {
					@touch(DIR_CACHE . 'price_feeds-' . $code . '.xml', time() - self::TTL - 60);
				}
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/feed/price_feeds', 'user_token=' . $this->session->data['user_token'], true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['errors'] = $this->error;

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=feed', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/feed/price_feeds', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/feed/price_feeds', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=feed', true);
		$data['user_token'] = $this->session->data['user_token'];

		$data['feed_price_feeds_status'] = $settings['feed_price_feeds_status'];
		$data['feed_price_feeds_only_in_stock'] = $settings['feed_price_feeds_only_in_stock'];
		$data['feed_price_feeds_min_price'] = $settings['feed_price_feeds_min_price'];
		$data['feed_price_feeds_max_images'] = $settings['feed_price_feeds_max_images'];
		$data['feed_price_feeds_exclude_categories'] = $settings['feed_price_feeds_exclude_categories'];
		$data['feed_price_feeds_exclude_manufacturers'] = $settings['feed_price_feeds_exclude_manufacturers'];
		$data['feed_price_feeds_exclude_products'] = $settings['feed_price_feeds_exclude_products'];

		$data['categories'] = $this->model_extension_feed_price_feeds->getCategoryList();
		$data['manufacturers'] = $this->model_extension_feed_price_feeds->getManufacturerList();

		// ключ показуємо лише в закритій адмінці; у публічних адресах фідів його нема
		$key = $this->key();
		$catalog = HTTPS_CATALOG . 'index.php?route=extension/feed/price_feeds';

		$data['cron_url'] = $catalog . '&refresh=' . $key . '&all=1';
		$data['cron_line'] = '0 */6 * * * curl -fsS --max-time 1800 "' . $data['cron_url'] . '" > /dev/null';

		$data['platforms'] = array();

		foreach ($this->platforms as $code => $info) {
			$data['platforms'][] = array(
				'code'     => $code,
				'title'    => $info['title'],
				'format'   => $info['format'],
				'hint'     => $this->language->get('hint_platform_' . $code),
				'settings' => $settings['feed_price_feeds_platforms'][$code],
				'url'      => $catalog . '&for=' . $code,
				'view_url' => $catalog . '&for=' . $code . '&format=html&key=' . $key,
				'xml_url'  => $catalog . '&for=' . $code . '&format=xml&key=' . $key,
				'stats'    => $this->statsHtml($this->readStats($code))
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/feed/price_feeds', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/feed/price_feeds')) {
			$this->error['warning'] = $this->language->get('error_permission');

			return false;
		}

		$post = $this->request->post;
		$min_price = str_replace(',', '.', trim(isset($post['feed_price_feeds_min_price']) ? (string)$post['feed_price_feeds_min_price'] : ''));
		$max_images = trim(isset($post['feed_price_feeds_max_images']) ? (string)$post['feed_price_feeds_max_images'] : '');

		if ($min_price === '' || !is_numeric($min_price) || (float)$min_price < 0) {
			$this->error['min_price'] = $this->language->get('error_min_price');
		}

		if (!ctype_digit($max_images) || (int)$max_images < 1 || (int)$max_images > 10) {
			$this->error['max_images'] = $this->language->get('error_max_images');
		}

		foreach (array_keys($this->platforms) as $code) {
			$row = isset($post['feed_price_feeds_platforms'][$code]) && is_array($post['feed_price_feeds_platforms'][$code]) ? $post['feed_price_feeds_platforms'][$code] : array();
			$days = trim(isset($row['shipping_days']) ? (string)$row['shipping_days'] : '');
			$images = trim(isset($row['max_images']) ? (string)$row['max_images'] : '');

			if ($days !== '' && (!ctype_digit($days) || (int)$days > 60)) {
				$this->error['shipping_days_' . $code] = $this->language->get('error_shipping_days');
			}

			if ($images !== '' && (!ctype_digit($images) || (int)$images < 1 || (int)$images > 10)) {
				$this->error['max_images_' . $code] = $this->language->get('error_max_images');
			}
		}

		if ($this->error) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install() {
		$this->load->model('setting/setting');

		// модуль і майданчики вимкнені, доки їх не ввімкнуть у формі
		$this->model_setting_setting->editSetting('feed_price_feeds', $this->fromConfig());
	}

	public function uninstall() {
		// налаштування стирає штатний uninstall (model_setting_extension); тут — лише власні файли кешу
		foreach (array_keys($this->platforms) as $code) {
			foreach (array('xml', 'json') as $ext) {
				if (is_file(DIR_CACHE . 'price_feeds-' . $code . '.' . $ext)) {
					@unlink(DIR_CACHE . 'price_feeds-' . $code . '.' . $ext);
				}
			}
		}
	}

	// ajax «Перебудувати зараз»: адмінка просить каталог зібрати фід (ключ + stats=1) і повертає статистику
	public function rebuild() {
		$this->load->language('extension/feed/price_feeds');

		$json = array();
		$code = isset($this->request->get['for']) ? (string)$this->request->get['for'] : '';

		if (!$this->user->hasPermission('modify', 'extension/feed/price_feeds')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!isset($this->platforms[$code])) {
			$json['error'] = sprintf($this->language->get('error_rebuild'), 'unknown platform');
		}

		if (!$json) {
			@set_time_limit(0);

			$url = HTTPS_CATALOG . 'index.php?route=extension/feed/price_feeds&for=' . $code . '&refresh=' . $this->key() . '&stats=1';
			$result = $this->callCatalog($url);

			if (isset($result['stats']) && is_array($result['stats'])) {
				$stats = $result['stats'];

				$json['success'] = sprintf($this->language->get('text_rebuilt'), (int)$stats['count'], $stats['seconds'], $this->size($stats['size']));
				$json['html'] = $this->statsHtml($stats);
			} else {
				$json['error'] = sprintf($this->language->get('error_rebuild'), isset($result['error']) ? $result['error'] : '?');
				// запасний шлях: браузер адміна сам звернеться до каталогу (той самий домен, ті самі креди basic-auth)
				$json['direct'] = $url;
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// HTML блоку статистики для JS-фолбеку (коли браузер сам отримав JSON від каталогу)
	public function statsBlock() {
		$this->load->language('extension/feed/price_feeds');

		$json = array();
		$code = isset($this->request->get['for']) ? (string)$this->request->get['for'] : '';

		if (!$this->user->hasPermission('access', 'extension/feed/price_feeds') || !isset($this->platforms[$code])) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$stats = $this->readStats($code);

			$json['html'] = $this->statsHtml($stats);

			if ($stats) {
				$json['success'] = sprintf($this->language->get('text_rebuilt'), (int)$stats['count'], $stats['seconds'], $this->size($stats['size']));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// ---- допоміжне ----

	private function key() {
		return substr(hash_hmac('sha256', 'price-feeds-refresh', DB_PASSWORD), 0, 24);
	}

	private function callCatalog($url) {
		if (!function_exists('curl_init')) {
			return array('error' => 'curl');
		}

		$headers = array('Accept: application/json');
		$server = $this->request->server;

		// сайт під basic-auth (етап розробки) — передаємо ті самі креди, з якими адмін зайшов
		if (!empty($server['HTTP_AUTHORIZATION'])) {
			$headers[] = 'Authorization: ' . $server['HTTP_AUTHORIZATION'];
		} elseif (!empty($server['REDIRECT_HTTP_AUTHORIZATION'])) {
			$headers[] = 'Authorization: ' . $server['REDIRECT_HTTP_AUTHORIZATION'];
		} elseif (isset($server['PHP_AUTH_USER'])) {
			$headers[] = 'Authorization: Basic ' . base64_encode($server['PHP_AUTH_USER'] . ':' . (isset($server['PHP_AUTH_PW']) ? $server['PHP_AUTH_PW'] : ''));
		}

		$curl = curl_init($url);

		curl_setopt_array($curl, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 1800,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_USERAGENT      => !empty($server['HTTP_USER_AGENT']) ? html_entity_decode($server['HTTP_USER_AGENT'], ENT_QUOTES, 'UTF-8') : 'Mozilla/5.0 (OpenCart admin)'
		));

		$body = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$error = curl_error($curl);

		curl_close($curl);

		if ($body === false) {
			return array('error' => $error ?: 'curl');
		}

		$result = json_decode((string)$body, true);

		if ($status !== 200 || !is_array($result)) {
			return array('error' => 'HTTP ' . $status);
		}

		return $result;
	}

	private function readStats($code) {
		$file = DIR_CACHE . 'price_feeds-' . $code . '.json';

		if (!is_file($file)) {
			return null;
		}

		$stats = json_decode((string)file_get_contents($file), true);

		if (!is_array($stats)) {
			return null;
		}

		// «протух» — за часом самого XML (після збереження налаштувань його mtime зсувається назад)
		$xml = DIR_CACHE . 'price_feeds-' . $code . '.xml';
		$stats['stale'] = !is_file($xml) || filemtime($xml) <= time() - self::TTL;

		return $stats;
	}

	private function size($bytes) {
		$bytes = (int)$bytes;

		if ($bytes >= 1048576) {
			return number_format($bytes / 1048576, 1, ',', ' ') . ' MB';
		}

		return number_format(max(1, $bytes) / 1024, 0, ',', ' ') . ' KB';
	}

	// Блок статистики картки (і для сторінки, і для ajax)
	private function statsHtml($stats) {
		$e = function ($value) {
			return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
		};

		if (!$stats) {
			return '<p class="pf-empty">' . $e($this->language->get('text_no_stats')) . '</p>';
		}

		$html = '<dl class="pf-dl">'
			. '<div><dt>' . $e($this->language->get('text_stats_count')) . '</dt><dd class="pf-big">' . (int)$stats['count'] . '</dd></div>'
			. '<div><dt>' . $e($this->language->get('text_stats_built')) . '</dt><dd>' . $e(date('d.m.Y H:i', isset($stats['timestamp']) ? (int)$stats['timestamp'] : time())) . '</dd></div>'
			. '<div><dt>' . $e($this->language->get('text_stats_time')) . '</dt><dd>' . $e(sprintf($this->language->get('text_seconds'), $stats['seconds'])) . '</dd></div>'
			. '<div><dt>' . $e($this->language->get('text_stats_size')) . '</dt><dd>' . $e($this->size($stats['size'])) . '</dd></div>'
			. '</dl>';

		if (!empty($stats['stale'])) {
			$html .= '<p class="pf-stale"><i class="fa fa-clock-o"></i> ' . $e($this->language->get('text_stale')) . '</p>';
		}

		if (isset($stats['ok']) && !$stats['ok']) {
			$html .= '<p class="text-danger">' . $e($this->language->get('text_write_failed')) . '</p>';
		}

		$chips = '';

		foreach ($this->reasons as $reason) {
			$count = isset($stats['skipped'][$reason]) ? (int)$stats['skipped'][$reason] : 0;

			if ($count) {
				$chips .= '<span class="pf-chip">' . $e($this->language->get('reason_' . $reason)) . ': <b>' . $count . '</b></span>';
			}
		}

		$html .= '<div class="pf-why"><span class="pf-why-title">' . $e(sprintf($this->language->get('text_stats_skipped'), isset($stats['checked']) ? (int)$stats['checked'] : 0)) . '</span> '
			. ($chips !== '' ? $chips : '<span class="pf-chip">' . $e($this->language->get('text_stats_none_skipped')) . '</span>') . '</div>';

		return $html;
	}

	private function ints($value) {
		if (!is_array($value)) {
			$value = preg_split('/[^0-9]+/', (string)$value);
		}

		return array_values(array_unique(array_filter(array_map('intval', $value))));
	}

	private function short($value, $limit) {
		$value = trim(strip_tags((string)$value));

		return utf8_strlen($value) > $limit ? utf8_substr($value, 0, $limit) : $value;
	}

	// Поточні налаштування з дефолтами — для форми й install()
	private function fromConfig() {
		$config = $this->config;
		$shop_name = (string)$config->get('config_name');
		$saved = $config->get('feed_price_feeds_platforms');

		$settings = array(
			'feed_price_feeds_status'                => (int)$config->get('feed_price_feeds_status'),
			'feed_price_feeds_only_in_stock'         => (int)$config->get('feed_price_feeds_only_in_stock'),
			'feed_price_feeds_min_price'             => $config->get('feed_price_feeds_min_price') === null ? '5' : (string)$config->get('feed_price_feeds_min_price'),
			'feed_price_feeds_max_images'            => $config->get('feed_price_feeds_max_images') === null ? '10' : (string)$config->get('feed_price_feeds_max_images'),
			'feed_price_feeds_exclude_categories'    => $this->ints($config->get('feed_price_feeds_exclude_categories') ?: array()),
			'feed_price_feeds_exclude_manufacturers' => $this->ints($config->get('feed_price_feeds_exclude_manufacturers') ?: array()),
			'feed_price_feeds_exclude_products'      => implode(', ', $this->ints((string)$config->get('feed_price_feeds_exclude_products'))),
			'feed_price_feeds_platforms'             => array()
		);

		foreach ($this->platforms as $code => $info) {
			$row = (is_array($saved) && isset($saved[$code]) && is_array($saved[$code])) ? $saved[$code] : array();

			$get = function ($key, $default) use ($row) {
				return (array_key_exists($key, $row) && $row[$key] !== null) ? $row[$key] : $default;
			};

			$settings['feed_price_feeds_platforms'][$code] = array(
				'status'             => (int)$get('status', 0),
				'out_of_stock'       => (int)$get('out_of_stock', $info['out_of_stock']),
				'utm_source'         => (string)$get('utm_source', $code),
				'utm_medium'         => (string)$get('utm_medium', 'cpc'),
				'utm_campaign'       => (string)$get('utm_campaign', 'price_feed'),
				'exclude_categories' => $this->ints($get('exclude_categories', array())),
				'shop_name'          => (string)$get('shop_name', $shop_name),
				'company'            => (string)$get('company', $shop_name),
				'firm_id'            => (string)$get('firm_id', ''),
				'shipping_days'      => (string)$get('shipping_days', '1'),
				'max_images'         => (string)$get('max_images', '')
			);
		}

		return $settings;
	}

	// Повний набір ключів з POST (чекбокси без галочки = 0, порожні списки = порожні масиви)
	private function fromPost($post) {
		$min_price = str_replace(',', '.', trim(isset($post['feed_price_feeds_min_price']) ? (string)$post['feed_price_feeds_min_price'] : ''));
		$max_images = trim(isset($post['feed_price_feeds_max_images']) ? (string)$post['feed_price_feeds_max_images'] : '');

		$settings = array(
			'feed_price_feeds_status'                => !empty($post['feed_price_feeds_status']) ? 1 : 0,
			'feed_price_feeds_only_in_stock'         => !empty($post['feed_price_feeds_only_in_stock']) ? 1 : 0,
			'feed_price_feeds_min_price'             => is_numeric($min_price) ? (string)(float)$min_price : $min_price,
			'feed_price_feeds_max_images'            => $max_images,
			'feed_price_feeds_exclude_categories'    => $this->ints(isset($post['feed_price_feeds_exclude_categories']) ? $post['feed_price_feeds_exclude_categories'] : array()),
			'feed_price_feeds_exclude_manufacturers' => $this->ints(isset($post['feed_price_feeds_exclude_manufacturers']) ? $post['feed_price_feeds_exclude_manufacturers'] : array()),
			'feed_price_feeds_exclude_products'      => implode(', ', $this->ints(isset($post['feed_price_feeds_exclude_products']) ? (string)$post['feed_price_feeds_exclude_products'] : '')),
			'feed_price_feeds_platforms'             => array()
		);

		foreach (array_keys($this->platforms) as $code) {
			$row = isset($post['feed_price_feeds_platforms'][$code]) && is_array($post['feed_price_feeds_platforms'][$code]) ? $post['feed_price_feeds_platforms'][$code] : array();

			$get = function ($key) use ($row) {
				return isset($row[$key]) && !is_array($row[$key]) ? (string)$row[$key] : '';
			};

			$settings['feed_price_feeds_platforms'][$code] = array(
				'status'             => $get('status') !== '' && $get('status') !== '0' ? 1 : 0,
				'out_of_stock'       => $get('out_of_stock') !== '' && $get('out_of_stock') !== '0' ? 1 : 0,
				'utm_source'         => $this->short($get('utm_source'), 100),
				'utm_medium'         => $this->short($get('utm_medium'), 100),
				'utm_campaign'       => $this->short($get('utm_campaign'), 100),
				'exclude_categories' => $this->ints(isset($row['exclude_categories']) ? $row['exclude_categories'] : array()),
				'shop_name'          => $this->short($get('shop_name'), 255),
				'company'            => $this->short($get('company'), 255),
				'firm_id'            => preg_replace('/[^0-9A-Za-z_-]/', '', $get('firm_id')),
				'shipping_days'      => trim($get('shipping_days')),
				'max_images'         => trim($get('max_images'))
			);
		}

		return $settings;
	}
}
