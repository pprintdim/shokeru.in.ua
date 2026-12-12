<?php
// Довідники для сторінки «Агрегатори й маркетплейси»: дерево категорій і виробники (лише читання)
class ModelExtensionFeedPriceFeeds extends Model {
	// Категорії в порядку шляху: [{id, name, path, level, search}]
	public function getCategoryList() {
		$this->load->model('catalog/category');

		$result = array();

		foreach ($this->model_catalog_category->getCategories(array('sort' => 'name', 'start' => 0, 'limit' => 100000)) as $row) {
			$parts = explode('&nbsp;&nbsp;&gt;&nbsp;&nbsp;', $row['name']);
			$path = html_entity_decode(implode(' > ', $parts), ENT_QUOTES, 'UTF-8');

			$result[] = array(
				'id'     => (int)$row['category_id'],
				'name'   => html_entity_decode(end($parts), ENT_QUOTES, 'UTF-8'),
				'path'   => $path,
				'level'  => count($parts) - 1,
				'search' => utf8_strtolower($path)
			);
		}

		return $result;
	}

	public function getManufacturerList() {
		$query = $this->db->query("SELECT manufacturer_id, name FROM `" . DB_PREFIX . "manufacturer` ORDER BY name ASC");

		$result = array();

		foreach ($query->rows as $row) {
			$name = html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8');

			$result[] = array('id' => (int)$row['manufacturer_id'], 'name' => $name, 'search' => utf8_strtolower($name));
		}

		return $result;
	}
}
