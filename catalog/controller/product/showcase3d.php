<?php
// Тестова сторінка «3D-вітрина» (index.php?route=product/showcase3d): карусель із чотирьох шокерів на весь екран —
// великий шокер по центру, решта дрібні й розмиті позаду, фон перетікає кольором під кожну модель.
// Картинки — рендери тих самих GLB, що в 3D-огляді головної (theme/shokeru/media/3d/show/*.webp).
// Закрита від індексації: X-Robots-Tag noindex, слага й посилань на неї нема, у sitemap не потрапляє.
class ControllerProductShowcase3d extends Controller {
	public function index() {
		// спершу описи моделей з 3D-огляду, потім свої рядки (інакше heading_title огляду перетер би заголовок сторінки)
		$this->load->language('extension/module/shokers3d');
		$this->load->language('product/showcase3d');
		$this->load->model('catalog/product');

		$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
		$this->document->setTitle($this->language->get('heading_title'));

		$theme = 'catalog/view/theme/shokeru/';
		$v = function ($f) { return $f . '?v=' . (int)@filemtime(DIR_ROOT . $f); };

		// ключ → товар, рендер і пара кольорів (фон сторінки, підкладка)
		$items = array(
			'osa'     => array('product_id' => 69,  'img' => 'osa-928.webp', 'bg' => '#F4845F', 'panel' => '#F79B7F'),
			'hyx10'   => array('product_id' => 162, 'img' => 'hy-x10.webp',  'bg' => '#6BBF7A', 'panel' => '#85CC92'),
			'phazzer' => array('product_id' => 157, 'img' => 'phazzer.webp', 'bg' => '#E882B4', 'panel' => '#ED9DC4'),
			'osa800'  => array('product_id' => 62,  'img' => 'osa-800.webp', 'bg' => '#6EB5FF', 'panel' => '#8DC4FF')
		);

		$data['items'] = array();

		foreach ($items as $key => $item) {
			$product = $this->model_catalog_product->getProduct($item['product_id']);
			$file = $theme . 'media/3d/show/' . $item['img'];

			if (!$product || !is_file(DIR_ROOT . $file)) {
				continue;
			}

			$price = $this->currency->format($this->tax->calculate($product['special'] ? $product['special'] : $product['price'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

			$data['items'][] = array(
				'src'   => $v($file),
				'bg'    => $item['bg'],
				'panel' => $item['panel'],
				'name'  => $product['name'],
				'lead'  => $this->language->get($key . '_lead'),
				'price' => $price,
				'href'  => $this->url->link('product/product', 'product_id=' . $item['product_id'])
			);
		}

		foreach (array('heading_title', 'text_brand', 'text_ghost', 'text_more', 'text_prev', 'text_next') as $key) {
			$data[$key] = $this->language->get($key);
		}

		$data['style'] = $v('catalog/view/css/showcase3d.css');
		$data['script'] = $v('catalog/view/js/showcase3d.js');

		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('product/showcase3d', $data));
	}
}
