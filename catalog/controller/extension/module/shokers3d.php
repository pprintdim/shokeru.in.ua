<?php
// 3D-огляд шокерів на головній (одразу під hero, вставляє common/content_top): дві моделі — OSA 928 Power і
// HY-X10 Police — в одній сцені three.js. Обертання мишею/пальцем, клік/тап — розряд між електродами
// (дуга, спалах, тріск), кнопка — ліхтар. Моделі — GLB з Meshy за фото товарів, стиснуті meshopt + webp
// (theme/media/3d); сцена й three.js вантажаться лише коли секція підʼїжджає до екрана, під велкомом файли
// тягнуться в кеш із низьким пріоритетом. Назва, ціна, фото й посилання — з картки товару.
class ControllerExtensionModuleShokers3d extends Controller {
	public function index() {
		$this->load->language('extension/module/shokers3d');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$theme = 'catalog/view/theme/shokeru/';

		// версія = час зміни файлу: кеш браузера тримає файл, доки той не зміниться
		$v = function ($f) { return $f . '?v=' . (int)@filemtime(DIR_ROOT . $f); };

		// ключ → товар і файл моделі; ключ також задає геометрію (електроди, ліхтар) у shokers3d.js
		$items = array(
			'osa'     => array('product_id' => 69,  'file' => 'media/3d/osa-928.glb'),
			'hyx10'   => array('product_id' => 162, 'file' => 'media/3d/hy-x10.glb'),
			'phazzer' => array('product_id' => 157, 'file' => 'media/3d/phazzer.glb'),
			'osa800'  => array('product_id' => 62,  'file' => 'media/3d/osa-800.glb')
		);

		$data['models'] = array();

		foreach ($items as $key => $item) {
			$product = $this->model_catalog_product->getProduct($item['product_id']);

			if (!$product || !is_file(DIR_ROOT . $theme . $item['file'])) {
				continue;
			}

			$price = $this->currency->format($this->tax->calculate($product['price'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
			$special = (float)$product['special'] > 0 ? $this->currency->format($this->tax->calculate($product['special'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']) : '';

			$features = array();

			for ($i = 1; $i <= 4; $i++) {
				$features[] = array(
					'value' => $this->language->get($key . '_feature_' . $i . '_value'),
					'label' => $this->language->get($key . '_feature_' . $i . '_label')
				);
			}

			$data['models'][] = array(
				'key'      => $key,
				'src'      => $v($theme . $item['file']),
				'name'     => $product['name'],
				'lead'     => $this->language->get($key . '_lead'),
				'features' => $features,
				'price'    => $special ? $special : $price,
				'old'      => $special ? $price : '',
				'href'     => $this->url->link('product/product', 'product_id=' . $item['product_id']),
				'thumb'    => $product['image'] ? $this->model_tool_image->resize($product['image'], 160, 160) : '',
				'in_stock' => (int)$product['quantity'] > 0
			);
		}

		if (!$data['models']) {
			return '';
		}

		foreach (array('heading_title', 'heading_accent', 'text_kicker', 'text_hint', 'text_loading', 'text_in_stock', 'text_out_stock', 'button_fire', 'button_light', 'button_more', 'text_sound_on', 'text_sound_off') as $key) {
			$data[$key] = $this->language->get($key);
		}

		// абсолютна адреса: модулі вантажаться import() і мають резолвитись однаково на /ru/ теж
		$server = !empty($this->request->server['HTTPS']) ? $this->config->get('config_ssl') : $this->config->get('config_url');

		$data['three'] = $server . $theme . 'vendor/three/';
		$data['script'] = $v('catalog/view/js/shokers3d.js');
		$data['style'] = $v('catalog/view/css/shokers3d.css');

		// що прогріти в кеш, поки йде велком (shokers3d.js тягне з низьким пріоритетом після hero-роликів)
		$warm = array(
			$theme . 'vendor/three/three.module.min.js',
			$theme . 'vendor/three/addons/loaders/GLTFLoader.js',
			$theme . 'vendor/three/addons/utils/BufferGeometryUtils.js',
			$theme . 'vendor/three/addons/environments/RoomEnvironment.js',
			$theme . 'vendor/three/addons/libs/meshopt_decoder.module.js'
		);

		foreach ($data['models'] as $model) {
			$warm[] = $model['src'];
		}

		$data['warm'] = json_encode($warm, JSON_UNESCAPED_SLASHES);

		$list = array();

		foreach ($data['models'] as $model) {
			$list[] = array('key' => $model['key'], 'src' => $model['src']);
		}

		$data['models_json'] = json_encode($list, JSON_UNESCAPED_SLASHES);

		return $this->load->view('extension/module/shokers3d', $data);
	}
}
