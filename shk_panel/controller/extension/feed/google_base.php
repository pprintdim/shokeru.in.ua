<?php
class ControllerExtensionFeedGoogleBase extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/feed/google_base');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;

			// editSetting() стирає всі feed_google_base_*, яких нема в POST: профілі живуть окремо (ajax) — переносимо їх у збереження
			$this->load->model('extension/feed/google_base');

			if (!isset($post['feed_google_base_profiles'])) {
				$post['feed_google_base_profiles'] = $this->model_extension_feed_google_base->getProfiles();
			}

			$this->model_setting_setting->editSetting('feed_google_base', $post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=feed', true));
		}

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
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
			'href' => $this->url->link('extension/feed/google_base', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/feed/google_base', 'user_token=' . $this->session->data['user_token'], true);

		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=feed', true);

		$data['user_token'] = $this->session->data['user_token'];

		$data['data_feed'] = HTTP_CATALOG . 'index.php?route=extension/feed/google_base';
		$data['feed_base_url'] = HTTP_CATALOG . 'index.php?route=extension/feed/google_base&profile=';

		if (isset($this->request->post['feed_google_base_full'])) {
			$data['feed_google_base_full'] = $this->request->post['feed_google_base_full'];
		} else {
			$data['feed_google_base_full'] = $this->config->get('feed_google_base_full');
		}

		if (isset($this->request->post['feed_google_base_status'])) {
			$data['feed_google_base_status'] = $this->request->post['feed_google_base_status'];
		} else {
			$data['feed_google_base_status'] = $this->config->get('feed_google_base_status');
		}

		// адреса крона: перебудова повного фіду і всіх профілів (ключ — той самий HMAC, що в каталозі)
		$data['cron_url'] = $this->user->hasPermission('modify', 'extension/feed/google_base') ? HTTP_CATALOG . 'index.php?route=extension/feed/google_base&refresh=' . substr(hash_hmac('sha256', 'feed-refresh', DB_PASSWORD), 0, 24) . '&all=1' : '';

		$data['text_confirm_delete'] = $this->language->get('text_profile_confirm_delete');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/feed/google_base', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/feed/google_base')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/feed/google_base');

		$this->model_extension_feed_google_base->install();
	}

	public function uninstall() {
		$this->load->model('extension/feed/google_base');

		$this->model_extension_feed_google_base->uninstall();
	}

	public function import() {
		$this->load->language('extension/feed/google_base');

		$json = array();

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'extension/feed/google_base')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			if (!empty($this->request->files['file']['name']) && is_file($this->request->files['file']['tmp_name'])) {
				// Sanitize the filename
				$filename = basename(html_entity_decode($this->request->files['file']['name'], ENT_QUOTES, 'UTF-8'));

				// Allowed file extension types
				if (utf8_strtolower(utf8_substr(strrchr($filename, '.'), 1)) != 'txt') {
					$json['error'] = $this->language->get('error_filetype');
				}

				// Allowed file mime types
				if ($this->request->files['file']['type'] != 'text/plain') {
					$json['error'] = $this->language->get('error_filetype');
				}

				// Return any upload error
				if ($this->request->files['file']['error'] != UPLOAD_ERR_OK) {
					$json['error'] = $this->language->get('error_upload_' . $this->request->files['file']['error']);
				}
			} else {
				$json['error'] = $this->language->get('error_upload');
			}
		}

		if (!$json) {
			$json['success'] = $this->language->get('text_success');

			$this->load->model('extension/feed/google_base');

			// Get the contents of the uploaded file
			$content = file_get_contents($this->request->files['file']['tmp_name']);

			$this->model_extension_feed_google_base->import($content);

			unlink($this->request->files['file']['tmp_name']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function category() {
		$this->load->language('extension/feed/google_base');

		if (isset($this->request->get['page'])) {
			$page = $this->request->get['page'];
		} else {
			$page = 1;
		}

		$data['google_base_categories'] = array();

		$this->load->model('extension/feed/google_base');

		$results = $this->model_extension_feed_google_base->getCategories(($page - 1) * 10, 10);

		foreach ($results as $result) {
			$data['google_base_categories'][] = array(
				'google_base_category_id' => $result['google_base_category_id'],
				'google_base_category'    => $result['google_base_category'],
				'category_id'             => $result['category_id'],
				'category'                => $result['category']
			);
		}

		$category_total = $this->model_extension_feed_google_base->getTotalCategories();

		$pagination = new Pagination();
		$pagination->total = $category_total;
		$pagination->page = $page;
		$pagination->limit = 10;
		$pagination->url = $this->url->link('extension/feed/google_base/category', 'user_token=' . $this->session->data['user_token'] . '&page={page}', true);

		$data['pagination'] = $pagination->render();

		$data['results'] = sprintf($this->language->get('text_pagination'), ($category_total) ? (($page - 1) * 10) + 1 : 0, ((($page - 1) * 10) > ($category_total - 10)) ? $category_total : ((($page - 1) * 10) + 10), $category_total, ceil($category_total / 10));

		$this->response->setOutput($this->load->view('extension/feed/google_base_category', $data));
	}

	public function addCategory() {
		$this->load->language('extension/feed/google_base');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/feed/google_base')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!empty($this->request->post['google_base_category_id']) && !empty($this->request->post['category_id'])) {
			$this->load->model('extension/feed/google_base');

			$this->model_extension_feed_google_base->addCategory($this->request->post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function removeCategory() {
		$this->load->language('extension/feed/google_base');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/feed/google_base')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('extension/feed/google_base');

			$this->model_extension_feed_google_base->deleteCategory($this->request->post['category_id']);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function autocomplete() {
		$json = array();

		if (isset($this->request->get['filter_name'])) {
			$this->load->model('extension/feed/google_base');

			if (isset($this->request->get['filter_name'])) {
				$filter_name = $this->request->get['filter_name'];
			} else {
				$filter_name = '';
			}

			$filter_data = array(
				'filter_name' => html_entity_decode($filter_name, ENT_QUOTES, 'UTF-8'),
				'start'       => 0,
				'limit'       => 5
			);

			$results = $this->model_extension_feed_google_base->getGoogleBaseCategories($filter_data);

			foreach ($results as $result) {
				$json[] = array(
					'google_base_category_id' => $result['google_base_category_id'],
					'name'                    => strip_tags(html_entity_decode($result['name'], ENT_QUOTES, 'UTF-8'))
				);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// ---- Профілі фіду: ajax ----

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Перевірка прав; повертає true, якщо можна працювати далі
	private function allowed(&$json) {
		$this->load->language('extension/feed/google_base');

		if (!$this->user->hasPermission('modify', 'extension/feed/google_base')) {
			$json['error'] = $this->language->get('error_permission');

			return false;
		}

		return true;
	}

	// JSON-поле з POST (request->post проходить htmlspecialchars, тому спершу декодуємо)
	private function postJson($key) {
		$raw = isset($this->request->post[$key]) ? html_entity_decode((string)$this->request->post[$key], ENT_QUOTES, 'UTF-8') : '';
		$data = json_decode($raw, true);

		return is_array($data) ? $data : array();
	}

	private function intList($value) {
		return array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : array()))));
	}

	// «шокер, Балончик;  stun» → «шокер, балончик, stun» (як рядок: так його й показує форма)
	private function wordList($value) {
		$result = array();

		foreach (preg_split('/[,;\r\n]+/u', is_array($value) ? implode(',', $value) : (string)$value) as $word) {
			$word = utf8_strtolower(trim(strip_tags($word)));

			if (utf8_strlen($word) >= 2 && utf8_strlen($word) <= 40) {
				$result[$word] = $word;
			}
		}

		return implode(', ', array_slice(array_values($result), 0, 100));
	}

	private function cleanProfile($input) {
		$price = function ($value) {
			$value = str_replace(',', '.', trim((string)$value));

			return ($value !== '' && is_numeric($value) && (float)$value >= 0) ? (string)(float)$value : '';
		};

		return array(
			'id'                 => trim((string)(isset($input['id']) ? $input['id'] : '')),
			'name'               => trim(strip_tags((string)(isset($input['name']) ? $input['name'] : ''))),
			'status'             => !empty($input['status']) ? 1 : 0,
			'categories'         => $this->intList(isset($input['categories']) ? $input['categories'] : array()),
			'with_subcategories' => !empty($input['with_subcategories']) ? 1 : 0,
			'manufacturers'      => $this->intList(isset($input['manufacturers']) ? $input['manufacturers'] : array()),
			'products'           => $this->intList(isset($input['products']) ? $input['products'] : array()),
			'exclude_products'   => $this->intList(isset($input['exclude_products']) ? $input['exclude_products'] : array()),
			'exclude_categories' => $this->intList(isset($input['exclude_categories']) ? $input['exclude_categories'] : array()),
			'exclude_words'      => $this->wordList(isset($input['exclude_words']) ? $input['exclude_words'] : ''),
			'only_in_stock'      => !empty($input['only_in_stock']) ? 1 : 0,
			'only_with_image'    => !empty($input['only_with_image']) ? 1 : 0,
			'price_min'          => $price(isset($input['price_min']) ? $input['price_min'] : ''),
			'price_max'          => $price(isset($input['price_max']) ? $input['price_max'] : '')
		);
	}

	// Список профілів з кількістю товарів і адресою фіду
	public function profileList() {
		$json = array();

		if ($this->allowed($json)) {
			$this->load->model('extension/feed/google_base');

			$json['profiles'] = array();

			foreach ($this->model_extension_feed_google_base->getProfiles() as $profile) {
				$json['profiles'][] = array(
					'id'            => $profile['id'],
					'name'          => $profile['name'],
					'status'        => (int)$profile['status'],
					'count'         => $this->model_extension_feed_google_base->countProfile($profile),
					'url'           => HTTP_CATALOG . 'index.php?route=extension/feed/google_base&profile=' . $profile['id'],
					'date_modified' => isset($profile['date_modified']) ? $profile['date_modified'] : ''
				);
			}
		}

		$this->json($json);
	}

	// Довідники для форми: дерево категорій і виробники
	public function profileMeta() {
		$json = array();

		if ($this->allowed($json)) {
			$this->load->model('extension/feed/google_base');

			$json['categories'] = $this->model_extension_feed_google_base->getCategoryList();
			$json['manufacturers'] = $this->model_extension_feed_google_base->getManufacturerList();
		}

		$this->json($json);
	}

	// Один профіль + дані товарів для чіпів
	public function loadProfile() {
		$json = array();

		if ($this->allowed($json)) {
			$this->load->model('extension/feed/google_base');

			$id = isset($this->request->get['id']) ? (string)$this->request->get['id'] : '';
			$found = null;

			foreach ($this->model_extension_feed_google_base->getProfiles() as $profile) {
				if ($profile['id'] === $id) {
					$found = $profile;
				}
			}

			if ($found) {
				$json['profile'] = $found;
				$json['products_info'] = $this->model_extension_feed_google_base->getProductsInfo(isset($found['products']) ? $found['products'] : array());
				$json['exclude_products_info'] = $this->model_extension_feed_google_base->getProductsInfo(isset($found['exclude_products']) ? $found['exclude_products'] : array());
			} else {
				$json['error'] = $this->language->get('error_profile_not_found');
			}
		}

		$this->json($json);
	}

	public function saveProfile() {
		$json = array();

		if ($this->allowed($json)) {
			$this->load->model('extension/feed/google_base');

			$profile = $this->cleanProfile($this->postJson('profile'));
			$original_id = isset($this->request->post['original_id']) ? (string)$this->request->post['original_id'] : '';

			if ($profile['name'] === '') {
				$json['error'] = $this->language->get('error_profile_name');
			} elseif (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $profile['id']) || strlen($profile['id']) > 60) {
				$json['error'] = $this->language->get('error_profile_slug');
			}

			$profiles = $this->model_extension_feed_google_base->getProfiles();

			if (!$json) {
				foreach ($profiles as $item) {
					if ($item['id'] === $profile['id'] && $item['id'] !== $original_id) {
						$json['error'] = $this->language->get('error_profile_slug_used');
					}
				}
			}

			if (!$json) {
				$profile['date_modified'] = date('Y-m-d H:i:s');

				$replaced = false;

				foreach ($profiles as $key => $item) {
					if ($original_id !== '' && $item['id'] === $original_id) {
						$profiles[$key] = $profile;
						$replaced = true;
					}
				}

				if (!$replaced) {
					$profiles[] = $profile;
				}

				$this->model_extension_feed_google_base->saveProfiles($profiles);

				// кеш XML цього профілю протух
				foreach (array_unique(array($original_id, $profile['id'])) as $cache_id) {
					if ($cache_id !== '' && preg_match('/^[a-z0-9-]+$/', $cache_id) && is_file(DIR_CACHE . 'google_base-' . $cache_id . '.xml')) {
						@unlink(DIR_CACHE . 'google_base-' . $cache_id . '.xml');
					}
				}

				$json['success'] = $this->language->get('text_profile_saved');
				$json['id'] = $profile['id'];
			}
		}

		$this->json($json);
	}

	public function deleteProfile() {
		$json = array();

		if ($this->allowed($json)) {
			$this->load->model('extension/feed/google_base');

			$id = isset($this->request->post['id']) ? (string)$this->request->post['id'] : '';
			$profiles = array();

			foreach ($this->model_extension_feed_google_base->getProfiles() as $item) {
				if ($item['id'] !== $id) {
					$profiles[] = $item;
				}
			}

			$this->model_extension_feed_google_base->saveProfiles($profiles);

			if (preg_match('/^[a-z0-9-]+$/', $id) && is_file(DIR_CACHE . 'google_base-' . $id . '.xml')) {
				@unlink(DIR_CACHE . 'google_base-' . $id . '.xml');
			}

			$json['success'] = $this->language->get('text_profile_deleted');
		}

		$this->json($json);
	}

	// Лічильник і перші 20 товарів для поточного стану форми (без збереження)
	public function previewProfile() {
		$json = array();

		if ($this->allowed($json)) {
			$this->load->model('extension/feed/google_base');

			$profile = $this->cleanProfile($this->postJson('profile'));

			$json['total'] = $this->model_extension_feed_google_base->countProfile($profile);
			$json['items'] = array();

			foreach ($this->model_extension_feed_google_base->previewProfile($profile, 20) as $row) {
				$json['items'][] = array(
					'id'    => (int)$row['product_id'],
					'name'  => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
					'model' => (string)$row['model'],
					'price' => number_format((float)$row['price'], 2, '.', '')
				);
			}
		}

		$this->json($json);
	}

	// Імпорт списку (текст і/або .txt/.csv): значення через рядок, кому або крапку з комою; збіг за product_id, model, sku
	public function importProfileProducts() {
		$json = array();

		if ($this->allowed($json)) {
			$this->load->model('extension/feed/google_base');

			$raw = isset($this->request->post['list']) ? html_entity_decode((string)$this->request->post['list'], ENT_QUOTES, 'UTF-8') : '';

			if (!empty($this->request->files['file']['tmp_name']) && is_file($this->request->files['file']['tmp_name']) && $this->request->files['file']['error'] == UPLOAD_ERR_OK) {
				if ($this->request->files['file']['size'] > 2 * 1024 * 1024) {
					$json['error'] = $this->language->get('error_upload');
				} else {
					$raw .= "\n" . file_get_contents($this->request->files['file']['tmp_name']);
				}
			}

			if (!$json) {
				$raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
				$values = array();

				foreach (preg_split('/[\r\n,;\t]+/u', $raw) as $value) {
					$value = trim($value, " \t\"'");

					if ($value !== '' && utf8_strlen($value) <= 64) {
						$values[] = $value;
					}
				}

				$values = array_slice(array_values(array_unique($values)), 0, 5000);

				if (!$values) {
					$json['error'] = $this->language->get('error_import_empty');
				} else {
					list($ids, $unmatched) = $this->model_extension_feed_google_base->matchProducts($values);

					$json['ids'] = $ids;
					$json['products'] = $this->model_extension_feed_google_base->getProductsInfo($ids);
					$json['unmatched'] = $unmatched;
				}
			}
		}

		$this->json($json);
	}
}
