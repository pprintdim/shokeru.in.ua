<?php
// Профілі фіду Google Merchant: окремі адреси фіду з власними правилами добору товарів.
// Профілі лежать в oc_setting (feed_google_base_profiles, serialized). Дубль логіки добору — в shk_panel/model/extension/feed/google_base.php (profileFromWhere).
class ModelExtensionFeedGoogleBaseProfile extends Model {
	public function getProfiles() {
		$profiles = $this->config->get('feed_google_base_profiles');

		return is_array($profiles) ? array_values($profiles) : array();
	}

	public function getProfile($id) {
		foreach ($this->getProfiles() as $profile) {
			if (isset($profile['id']) && $profile['id'] === $id) {
				return $profile;
			}
		}

		return null;
	}

	private function ints($value) {
		return array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : array()))));
	}

	// category_id вибраних категорій + (за потреби) усі їхні нащадки
	private function categoryIds($ids, $with_children) {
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
	private function words($value) {
		$result = array();

		foreach (preg_split('/[,;\r\n]+/u', is_array($value) ? implode(',', $value) : (string)$value) as $word) {
			$word = utf8_strtolower(trim($word));

			if (utf8_strlen($word) >= 2 && utf8_strlen($word) <= 40) {
				$result[$word] = $word;
			}
		}

		return array_slice(array_values($result), 0, 100);
	}

	private function wordsCondition($words) {
		$like = array();

		foreach ($words as $word) {
			$like[] = "pdw.name LIKE '%" . $this->db->escape(addcslashes($word, '%_\\')) . "%'";
		}

		return "p.product_id NOT IN (SELECT pdw.product_id FROM `" . DB_PREFIX . "product_description` pdw WHERE " . implode(' OR ', $like) . ")";
	}

	// Набір product_id профілю (product_id => true); без включень (категорій/виробників/товарів) = весь каталог
	public function getProductIds($profile) {
		$categories = $this->ints(isset($profile['categories']) ? $profile['categories'] : array());
		$manufacturers = $this->ints(isset($profile['manufacturers']) ? $profile['manufacturers'] : array());
		$products = $this->ints(isset($profile['products']) ? $profile['products'] : array());
		$exclude_products = $this->ints(isset($profile['exclude_products']) ? $profile['exclude_products'] : array());
		$exclude_categories = $this->ints(isset($profile['exclude_categories']) ? $profile['exclude_categories'] : array());
		$exclude_words = $this->words(isset($profile['exclude_words']) ? $profile['exclude_words'] : '');

		$where = array(
			"p.status = '1'",
			"p.date_available <= NOW()",
			"p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'"
		);

		$include = array();

		if ($categories) {
			$include[] = "p.product_id IN (SELECT p2c.product_id FROM `" . DB_PREFIX . "product_to_category` p2c WHERE p2c.category_id IN (" . implode(',', $this->categoryIds($categories, !empty($profile['with_subcategories']))) . "))";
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
			$where[] = "p.product_id NOT IN (SELECT p2c.product_id FROM `" . DB_PREFIX . "product_to_category` p2c WHERE p2c.category_id IN (" . implode(',', $this->categoryIds($exclude_categories, true)) . "))";
		}

		if ($exclude_words) {
			$where[] = $this->wordsCondition($exclude_words);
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

		$query = $this->db->query("SELECT p.product_id FROM `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id) WHERE " . implode(' AND ', $where));

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']] = true;
		}

		return $result;
	}
}
