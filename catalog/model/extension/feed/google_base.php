<?php
class ModelExtensionFeedGoogleBase extends Model {
    public function getCategories() {
		$query = $this->db->query("SELECT google_base_category_id, (SELECT name FROM `" . DB_PREFIX . "google_base_category` gbc WHERE gbc.google_base_category_id = gbc2c.google_base_category_id) AS google_base_category, category_id, (SELECT name FROM `" . DB_PREFIX . "category_description` cd WHERE cd.category_id = gbc2c.category_id AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "') AS category FROM `" . DB_PREFIX . "google_base_category_to_category` gbc2c ORDER BY google_base_category ASC");

		return $query->rows;
    }

	public function getTotalCategories() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "google_base_category_to_category`");

		return $query->row['total'];
    }

	// Дерево активних категорій магазину: category_id => [parent_id, name]
	public function getCategoryTree() {
		$query = $this->db->query("SELECT c.category_id, c.parent_id, cd.name FROM `" . DB_PREFIX . "category` c LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = c.category_id AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "') INNER JOIN `" . DB_PREFIX . "category_to_store` c2s ON (c2s.category_id = c.category_id AND c2s.store_id = '" . (int)$this->config->get('config_store_id') . "') WHERE c.status = '1'");

		$tree = array();

		foreach ($query->rows as $row) {
			$tree[(int)$row['category_id']] = array('parent_id' => (int)$row['parent_id'], 'name' => (string)$row['name']);
		}

		return $tree;
	}

	// Привʼязки товарів до категорій одним запитом: product_id => [category_id, ...]
	public function getProductCategoryIds() {
		$query = $this->db->query("SELECT product_id, category_id FROM `" . DB_PREFIX . "product_to_category`");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']][] = (int)$row['category_id'];
		}

		return $result;
	}
}
