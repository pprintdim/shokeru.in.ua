<?php
class ModelExtensionFeedGoogleBase extends Model {
	public function install() {
		$this->db->query("
			CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "google_base_category` (
				`google_base_category_id` INT(11) NOT NULL AUTO_INCREMENT,
				`name` varchar(255) NOT NULL,
				PRIMARY KEY (`google_base_category_id`)
			) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
		");

		$this->db->query("
			CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "google_base_category_to_category` (
				`google_base_category_id` INT(11) NOT NULL,
				`category_id` INT(11) NOT NULL,
				PRIMARY KEY (`google_base_category_id`, `category_id`)
			) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
		");
	}

	public function uninstall() {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "google_base_category`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "google_base_category_to_category`");
	}

    public function import($string) {
        $this->db->query("DELETE FROM " . DB_PREFIX . "google_base_category");

        $lines = explode("\n", $string);

        foreach ($lines as $line) {
			if (substr($line, 0, 1) != '#') {
	            $part = explode(' - ', $line, 2);

	            if (isset($part[1])) {
	                $this->db->query("INSERT INTO " . DB_PREFIX . "google_base_category SET google_base_category_id = '" . (int)$part[0] . "', name = '" . $this->db->escape($part[1]) . "'");
	            }
			}
        }
    }

    public function getGoogleBaseCategories($data = array()) {
        $sql = "SELECT * FROM `" . DB_PREFIX . "google_base_category` WHERE name LIKE '%" . $this->db->escape($data['filter_name']) . "%' ORDER BY name ASC";

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
    }

	public function addCategory($data) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "google_base_category_to_category WHERE category_id = '" . (int)$data['category_id'] . "'");

		$this->db->query("INSERT INTO " . DB_PREFIX . "google_base_category_to_category SET google_base_category_id = '" . (int)$data['google_base_category_id'] . "', category_id = '" . (int)$data['category_id'] . "'");
	}

	public function deleteCategory($category_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "google_base_category_to_category WHERE category_id = '" . (int)$category_id . "'");
	}

    public function getCategories($data = array()) {
        $sql = "SELECT google_base_category_id, (SELECT name FROM `" . DB_PREFIX . "google_base_category` gbc WHERE gbc.google_base_category_id = gbc2c.google_base_category_id) AS google_base_category, category_id, (SELECT name FROM `" . DB_PREFIX . "category_description` cd WHERE cd.category_id = gbc2c.category_id AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "') AS category FROM `" . DB_PREFIX . "google_base_category_to_category` gbc2c ORDER BY google_base_category ASC";

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
    }

	public function getTotalCategories() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "google_base_category_to_category`");

		return $query->row['total'];
    }

	// ---- Профілі фіду (feed_google_base_profiles) ----

	public function getProfiles() {
		$query = $this->db->query("SELECT `value`, serialized FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `code` = 'feed_google_base' AND `key` = 'feed_google_base_profiles'");

		if ($query->num_rows) {
			$profiles = json_decode($query->row['value'], true);

			return is_array($profiles) ? array_values($profiles) : array();
		}

		return array();
	}

	// Пише лише один ключ — editSetting() форми налаштувань чіпає решту feed_google_base_*
	public function saveProfiles($profiles) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `code` = 'feed_google_base' AND `key` = 'feed_google_base_profiles'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET store_id = '0', `code` = 'feed_google_base', `key` = 'feed_google_base_profiles', `value` = '" . $this->db->escape(json_encode(array_values($profiles))) . "', serialized = '1'");
	}

	private function profileInts($value) {
		return array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : array()))));
	}

	private function profileCategoryIds($ids, $with_children) {
		if (!$ids) {
			return array();
		}

		if (!$with_children) {
			return $ids;
		}

		$query = $this->db->query("SELECT DISTINCT category_id FROM `" . DB_PREFIX . "category_path` WHERE path_id IN (" . implode(',', $ids) . ")");

		$result = $ids;

		foreach ($query->rows as $row) {
			$result[] = (int)$row['category_id'];
		}

		return array_values(array_unique($result));
	}

	// Слова-виключення профілю (exclude_words): «шокер, балончик, …» → ['шокер', 'балончик']; збіг — частина назви товару будь-якою мовою
	private function profileWords($value) {
		$result = array();

		foreach (preg_split('/[,;\r\n]+/u', is_array($value) ? implode(',', $value) : (string)$value) as $word) {
			$word = utf8_strtolower(trim($word));

			if (utf8_strlen($word) >= 2 && utf8_strlen($word) <= 40) {
				$result[$word] = $word;
			}
		}

		return array_slice(array_values($result), 0, 100);
	}

	private function profileWordsCondition($words) {
		$like = array();

		foreach ($words as $word) {
			$like[] = "pdw.name LIKE '%" . $this->db->escape(addcslashes($word, '%_\\')) . "%'";
		}

		return "p.product_id NOT IN (SELECT pdw.product_id FROM `" . DB_PREFIX . "product_description` pdw WHERE " . implode(' OR ', $like) . ")";
	}

	// FROM/WHERE добору товарів профілю — те саме правило, що в catalog/model/extension/feed/google_base_profile.php
	private function profileFromWhere($profile) {
		$categories = $this->profileInts(isset($profile['categories']) ? $profile['categories'] : array());
		$manufacturers = $this->profileInts(isset($profile['manufacturers']) ? $profile['manufacturers'] : array());
		$products = $this->profileInts(isset($profile['products']) ? $profile['products'] : array());
		$exclude_products = $this->profileInts(isset($profile['exclude_products']) ? $profile['exclude_products'] : array());
		$exclude_categories = $this->profileInts(isset($profile['exclude_categories']) ? $profile['exclude_categories'] : array());
		$exclude_words = $this->profileWords(isset($profile['exclude_words']) ? $profile['exclude_words'] : '');

		$where = array("p.status = '1'", "p.date_available <= NOW()", "p2s.store_id = '0'");
		$include = array();

		if ($categories) {
			$include[] = "p.product_id IN (SELECT p2c.product_id FROM `" . DB_PREFIX . "product_to_category` p2c WHERE p2c.category_id IN (" . implode(',', $this->profileCategoryIds($categories, !empty($profile['with_subcategories']))) . "))";
		}

		if ($manufacturers) {
			$include[] = "p.manufacturer_id IN (" . implode(',', $manufacturers) . ")";
		}

		if ($products) {
			$include[] = "p.product_id IN (" . implode(',', $products) . ")";
		}

		if ($include) {
			$where[] = '(' . implode(' OR ', $include) . ')';
		}

		if ($exclude_products) {
			$where[] = "p.product_id NOT IN (" . implode(',', $exclude_products) . ")";
		}

		if ($exclude_categories) {
			$where[] = "p.product_id NOT IN (SELECT p2c.product_id FROM `" . DB_PREFIX . "product_to_category` p2c WHERE p2c.category_id IN (" . implode(',', $this->profileCategoryIds($exclude_categories, true)) . "))";
		}

		if ($exclude_words) {
			$where[] = $this->profileWordsCondition($exclude_words);
		}

		if (!empty($profile['only_in_stock'])) {
			$where[] = "p.quantity > 0";
		}

		if (!empty($profile['only_with_image'])) {
			$where[] = "p.image <> ''";
		}

		if (isset($profile['price_min']) && $profile['price_min'] !== '' && is_numeric($profile['price_min'])) {
			$where[] = "p.price >= '" . (float)$profile['price_min'] . "'";
		}

		if (isset($profile['price_max']) && $profile['price_max'] !== '' && is_numeric($profile['price_max'])) {
			$where[] = "p.price <= '" . (float)$profile['price_max'] . "'";
		}

		return " FROM `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id) LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE " . implode(' AND ', $where);
	}

	public function countProfile($profile) {
		$query = $this->db->query("SELECT COUNT(DISTINCT p.product_id) AS total" . $this->profileFromWhere($profile));

		return (int)$query->row['total'];
	}

	public function previewProfile($profile, $limit = 20) {
		$query = $this->db->query("SELECT DISTINCT p.product_id, pd.name, p.model, p.price" . $this->profileFromWhere($profile) . " ORDER BY p.product_id ASC LIMIT " . (int)$limit);

		return $query->rows;
	}

	// Категорії для дерева: [{id, name, level}] у порядку шляху
	public function getCategoryList() {
		$this->load->model('catalog/category');

		$result = array();

		foreach ($this->model_catalog_category->getCategories(array('sort' => 'name', 'start' => 0, 'limit' => 100000)) as $row) {
			$parts = explode('&nbsp;&nbsp;&gt;&nbsp;&nbsp;', $row['name']);

			$result[] = array(
				'id'    => (int)$row['category_id'],
				'name'  => html_entity_decode(end($parts), ENT_QUOTES, 'UTF-8'),
				'path'  => html_entity_decode(implode(' > ', $parts), ENT_QUOTES, 'UTF-8'),
				'level' => count($parts) - 1
			);
		}

		return $result;
	}

	public function getManufacturerList() {
		$query = $this->db->query("SELECT manufacturer_id, name FROM `" . DB_PREFIX . "manufacturer` ORDER BY name ASC");

		$result = array();

		foreach ($query->rows as $row) {
			$result[] = array('id' => (int)$row['manufacturer_id'], 'name' => html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'));
		}

		return $result;
	}

	// Короткі дані товарів для «чіпів»
	public function getProductsInfo($ids) {
		$ids = $this->profileInts($ids);

		if (!$ids) {
			return array();
		}

		$query = $this->db->query("SELECT p.product_id, pd.name, p.model, p.sku FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE p.product_id IN (" . implode(',', $ids) . ")");

		$by_id = array();

		foreach ($query->rows as $row) {
			$by_id[(int)$row['product_id']] = array('id' => (int)$row['product_id'], 'name' => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'), 'model' => (string)$row['model'], 'sku' => (string)$row['sku']);
		}

		$result = array();

		foreach ($ids as $id) {
			if (isset($by_id[$id])) {
				$result[] = $by_id[$id];
			}
		}

		return $result;
	}

	// Зіставлення списку значень з товарами: product_id, далі model, далі sku. Повертає [matched ids, unmatched values]
	public function matchProducts($values) {
		$values = array_values(array_unique($values));
		$matched = array();
		$by_id = array();

		$numeric = array();

		foreach ($values as $value) {
			if (ctype_digit($value)) {
				$numeric[] = (int)$value;
			}
		}

		if ($numeric) {
			$query = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE product_id IN (" . implode(',', $numeric) . ")");

			foreach ($query->rows as $row) {
				$by_id[(int)$row['product_id']] = true;
			}
		}

		$rest = array();

		foreach ($values as $value) {
			if (ctype_digit($value) && isset($by_id[(int)$value])) {
				$matched[(int)$value] = true;
			} else {
				$rest[] = $value;
			}
		}

		$by_model = array();
		$by_sku = array();

		foreach (array_chunk($rest, 500) as $chunk) {
			$escaped = array();

			foreach ($chunk as $value) {
				$escaped[] = "'" . $this->db->escape($value) . "'";
			}

			$query = $this->db->query("SELECT product_id, model, sku FROM `" . DB_PREFIX . "product` WHERE model IN (" . implode(',', $escaped) . ") OR sku IN (" . implode(',', $escaped) . ")");

			foreach ($query->rows as $row) {
				$by_model[utf8_strtolower((string)$row['model'])][] = (int)$row['product_id'];

				if ((string)$row['sku'] !== '') {
					$by_sku[utf8_strtolower((string)$row['sku'])][] = (int)$row['product_id'];
				}
			}
		}

		$unmatched = array();

		foreach ($rest as $value) {
			$key = utf8_strtolower($value);

			if (isset($by_model[$key])) {
				$found = $by_model[$key];
			} elseif (isset($by_sku[$key])) {
				$found = $by_sku[$key];
			} else {
				$unmatched[] = $value;

				continue;
			}

			foreach ($found as $id) {
				$matched[$id] = true;
			}
		}

		return array(array_keys($matched), $unmatched);
	}
}
