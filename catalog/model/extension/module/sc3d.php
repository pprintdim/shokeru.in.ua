<?php
// 3D-карусель «Обери свій захист» (data-sc3d): товари → картки каруселі. Головна — список «Хіти» модуля featured,
// тестова product/showcase3d — свій набір. Візуал товару: рендер GLB або вирізане фото з теми (media/3d/show/*.webp),
// інакше вирізка каталогу без фону (image/catalog/cutout/…png); товар без вирізки в карусель не йде — на темному фоні
// звичайне фото з білим тлом виглядає плямою.
class ModelExtensionModuleSc3d extends Model {
	// product_id → [картинка теми, фон, лаймова підкладка, ключ короткого опису в мовному файлі shokers3d, чи це фото]
	private $look = array(
		69  => array('osa-928.webp',   '#202222', 'rgba(197, 255, 36, .26)', 'osa'),
		38  => array('photo-38.webp',  '#1F2223', 'rgba(197, 255, 36, .2)',  '', true),
		162 => array('hy-x10.webp',    '#1E2222', 'rgba(197, 255, 36, .2)',  'hyx10'),
		124 => array('photo-124.webp', '#222220', 'rgba(197, 255, 36, .22)', '', true),
		157 => array('phazzer.webp',   '#222224', 'rgba(197, 255, 36, .24)', 'phazzer'),
		50  => array('photo-50.webp',  '#202222', 'rgba(197, 255, 36, .22)', '', true),
		62  => array('osa-800.webp',   '#1F2124', 'rgba(197, 255, 36, .18)', 'osa800'),
		127 => array('photo-127.webp', '#222220', 'rgba(197, 255, 36, .24)', '', true),
		32  => array('photo-32.webp',  '#1E2222', 'rgba(197, 255, 36, .2)',  '', true),
		46  => array('photo-46.webp',  '#1F2124', 'rgba(197, 255, 36, .22)', '', true),
		30  => array('photo-30.webp',  '#202222', 'rgba(197, 255, 36, .2)',  '', true),
		150 => array('photo-150.webp', '#222224', 'rgba(197, 255, 36, .24)', '', true)
	);

	// набір тестової сторінки (порядок — як у вітрині)
	public function demoIds() {
		return array(69, 38, 162, 124, 157, 50, 62, 127, 32, 46, 30, 150);
	}

	public function getItems($ids) {
		$this->load->model('catalog/product');
		$this->load->model('tool/image');
		$this->load->language('extension/module/shokers3d');

		$dir = 'catalog/view/theme/shokeru/media/3d/show/';
		$tones = array(array('#202222', 'rgba(197, 255, 36, .22)'), array('#1F2223', 'rgba(197, 255, 36, .2)'), array('#222220', 'rgba(197, 255, 36, .24)'), array('#1F2124', 'rgba(197, 255, 36, .2)'));
		$items = array();

		foreach ($ids as $n => $product_id) {
			$product_id = (int)$product_id;
			$product = $this->model_catalog_product->getProduct($product_id);

			if (!$product) {
				continue;
			}

			$look = isset($this->look[$product_id]) ? $this->look[$product_id] : null;
			$src = '';

			if ($look && is_file(DIR_ROOT . $dir . $look[0])) {
				$src = $dir . $look[0] . '?v=' . (int)filemtime(DIR_ROOT . $dir . $look[0]);
				$photo = !empty($look[4]);
			} elseif ($product['image']) {
				$cutout = 'catalog/cutout/' . preg_replace('~\.[a-z0-9]+$~i', '.png', preg_replace('~^catalog/~', '', $product['image']));

				if (is_file(DIR_IMAGE . $cutout)) {
					$src = $this->model_tool_image->webp($cutout);
					$photo = true;
				}
			}

			if (!$src) {
				continue;
			}

			$tone = $look ? array($look[1], $look[2]) : $tones[$n % count($tones)];

			// короткий опис: свій рядок у мовному файлі, інакше початок опису товару (meta description — запасний)
			$key = $look ? $look[3] : '';
			$lead = $key !== '' ? $this->language->get($key . '_lead') : '';

			if ($lead === '' || $lead === $key . '_lead') {
				$lead = html_entity_decode($product['description'] ? $product['description'] : $product['meta_description'], ENT_QUOTES, 'UTF-8');
				$lead = trim(strip_tags(preg_replace('#<h[1-6][^>]*>.*?</h[1-6]>#isu', ' ', $lead))); // підзаголовки опису («Коротко про модель») не тягнемо
				$lead = preg_replace('/\s+/u', ' ', $lead);

				if (utf8_strlen($lead) > 140) {
					$lead = rtrim(utf8_substr($lead, 0, 137), " ,.;:-") . '…';
				}
			}

			$items[] = array(
				'src'   => $src,
				'photo' => $photo,
				'bg'    => $tone[0],
				'panel' => $tone[1],
				'name'  => $product['name'],
				'lead'  => $lead,
				'price' => $this->currency->format($this->tax->calculate($product['special'] ? $product['special'] : $product['price'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']),
				'href'  => $this->url->link('product/product', 'product_id=' . $product_id),
				'id'    => $product_id,
				'min'   => max(1, (int)$product['minimum'])
			);
		}

		return $items;
	}

	// готова секція: стилі й скрипт каруселі додаються в <head> (викликати до common/header)
	public function render($ids) {
		$items = $this->getItems($ids);

		if (count($items) < 3) {
			return '';
		}

		$this->load->language('extension/module/sc3d');

		$data['items'] = $items;

		foreach (array('text_label', 'text_title', 'text_title_accent', 'text_ghost', 'text_more', 'text_prev', 'text_next', 'button_cart') as $key) {
			$data[$key] = $this->language->get($key);
		}

		$v = function ($f) { return $f . '?v=' . (int)@filemtime(DIR_ROOT . $f); };
		$this->document->addStyle($v('catalog/view/css/showcase3d.css'));
		$this->document->addScript($v('catalog/view/js/showcase3d.js'));

		return $this->load->view('extension/module/sc3d', $data);
	}
}
