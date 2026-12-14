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

		// ключ → товар, картинка і пара кольорів (фон, лаймова підкладка). 3D — рендери GLB (media/3d/show/*.webp),
		// photo — вирізані фото товарів без фону (materials/images-cutout → photo-<id>.webp)
		$g = '#202222';
		$items = array(
			'osa'     => array('product_id' => 69,  'img' => 'osa-928.webp',   'bg' => $g,        'panel' => 'rgba(197, 255, 36, .26)'),
			'p38'     => array('product_id' => 38,  'img' => 'photo-38.webp',  'bg' => '#1F2223', 'panel' => 'rgba(197, 255, 36, .2)', 'photo' => true),
			'hyx10'   => array('product_id' => 162, 'img' => 'hy-x10.webp',    'bg' => '#1E2222', 'panel' => 'rgba(197, 255, 36, .2)'),
			'p124'    => array('product_id' => 124, 'img' => 'photo-124.webp', 'bg' => '#222220', 'panel' => 'rgba(197, 255, 36, .22)', 'photo' => true),
			'phazzer' => array('product_id' => 157, 'img' => 'phazzer.webp',   'bg' => '#222224', 'panel' => 'rgba(197, 255, 36, .24)'),
			'p50'     => array('product_id' => 50,  'img' => 'photo-50.webp',  'bg' => $g,        'panel' => 'rgba(197, 255, 36, .22)', 'photo' => true),
			'osa800'  => array('product_id' => 62,  'img' => 'osa-800.webp',   'bg' => '#1F2124', 'panel' => 'rgba(197, 255, 36, .18)'),
			'p127'    => array('product_id' => 127, 'img' => 'photo-127.webp', 'bg' => '#222220', 'panel' => 'rgba(197, 255, 36, .24)', 'photo' => true),
			'p32'     => array('product_id' => 32,  'img' => 'photo-32.webp',  'bg' => '#1E2222', 'panel' => 'rgba(197, 255, 36, .2)', 'photo' => true),
			'p46'     => array('product_id' => 46,  'img' => 'photo-46.webp',  'bg' => '#1F2124', 'panel' => 'rgba(197, 255, 36, .22)', 'photo' => true),
			'p30'     => array('product_id' => 30,  'img' => 'photo-30.webp',  'bg' => $g,        'panel' => 'rgba(197, 255, 36, .2)', 'photo' => true),
			'p150'    => array('product_id' => 150, 'img' => 'photo-150.webp', 'bg' => '#222224', 'panel' => 'rgba(197, 255, 36, .24)', 'photo' => true)
		);

		$data['items'] = array();

		foreach ($items as $key => $item) {
			$product = $this->model_catalog_product->getProduct($item['product_id']);
			$file = $theme . 'media/3d/show/' . $item['img'];

			if (!$product || !is_file(DIR_ROOT . $file)) {
				continue;
			}

			$price = $this->currency->format($this->tax->calculate($product['special'] ? $product['special'] : $product['price'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

			// короткий опис: свій рядок у мовному файлі, інакше початок опису товару (meta description — запасний)
			$lead = $this->language->get($key . '_lead');

			if ($lead === $key . '_lead') {
				$lead = html_entity_decode($product['description'] ? $product['description'] : $product['meta_description'], ENT_QUOTES, 'UTF-8');
				$lead = trim(strip_tags(preg_replace('#<h[1-6][^>]*>.*?</h[1-6]>#isu', ' ', $lead))); // підзаголовки опису («Коротко про модель») не тягнемо
				$lead = preg_replace('/\s+/u', ' ', $lead);

				if (utf8_strlen($lead) > 140) {
					$lead = rtrim(utf8_substr($lead, 0, 137), " ,.;:-") . '…';
				}
			}

			$data['items'][] = array(
				'src'   => $v($file),
				'photo' => !empty($item['photo']),
				'bg'    => $item['bg'],
				'panel' => $item['panel'],
				'name'  => $product['name'],
				'lead'  => $lead,
				'price' => $price,
				'href'  => $this->url->link('product/product', 'product_id=' . $item['product_id']),
				'id'    => (int)$item['product_id'],
				'min'   => max(1, (int)$product['minimum'])
			);
		}

		foreach (array('heading_title', 'text_title', 'text_title_accent', 'text_ghost', 'text_more', 'text_prev', 'text_next', 'button_cart', 'text_cart_add', 'text_cart_added') as $key) {
			$data[$key] = $this->language->get($key);
		}

		$data['style'] = $v('catalog/view/css/showcase3d.css');
		$data['script'] = $v('catalog/view/js/showcase3d.js');

		// нова секція категорій (тест на заміну safemode головної): ті самі слайди модуля html_repeater #36
		$data['cats'] = $this->cats(36);
		$data['text_cats'] = $this->language->get('text_cats');
		$data['text_cats_count'] = $this->language->get('text_cats_count');
		$data['text_cats_all'] = $this->language->get('text_cats_all');

		// скрол-хедер з обертом моделі (тест, головну не чіпає) — замість слайдшоу з роликом
		$data['skh'] = $this->skh();

		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('product/showcase3d', $data));
	}

	// скрол-хедер: оберт ОСА 928 Power кадрами на canvas (листи 4×4 по 16 кадрів, 15 fps) — media/hero3d/{d,m}/sNN.webp;
	// 5 карток по кроках скролу (тексти — skh_* у мовному файлі), ціна й телефон — живі з магазину
	private function skh() {
		$dir = 'catalog/view/theme/shokeru/media/hero3d/';
		$model = 'catalog/view/theme/shokeru/media/3d/osa-928.glb';
		$three = 'catalog/view/theme/shokeru/vendor/three/';

		if (!is_file(DIR_ROOT . $model) || !is_file(DIR_ROOT . $three . 'three.module.min.js')) {
			return array();
		}

		$v = function ($f) use ($dir) { return $dir . $f . '?v=' . (int)@filemtime(DIR_ROOT . $dir . $f); };
		$product_id = 69;
		$product = $this->model_catalog_product->getProduct($product_id);
		$price = $product ? $this->currency->format($this->tax->calculate($product['special'] ? $product['special'] : $product['price'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']) : '';
		$href = $this->url->link('product/product', 'product_id=' . $product_id);
		$phone = (string)$this->config->get('config_telephone');
		$l = $this->language;

		// 4 кроки: мовні ключі skh_1/2/3/5 (картку skh_4 «гарантія» прибрано — гарантію називає фінальна картка);
		// бік картки на ПК (модель — з протилежного боку), поза моделі на кожному кроці — у js/skh.js
		$keys = array(1, 2, 3, 5);
		$pos = array('r', 'l', 'r', 'l');
		$cards = array();

		foreach ($keys as $k => $i) {
			$buttons = array();

			if ($i == 1) {
				$buttons[] = array('class' => 'btn', 'text' => $l->get('skh_btn_more'), 'href' => $href);
				$buttons[] = array('class' => 'btn-5', 'text' => $l->get('skh_btn_catalog'), 'href' => $this->url->link('product/shop'));
			} elseif ($i == 3) {
				$buttons[] = array('class' => 'btn-5', 'text' => $l->get('skh_btn_specs'), 'href' => $href);
			} elseif ($i == 5) {
				if ($product) {
					$buttons[] = array('class' => 'btn', 'text' => $l->get('skh_btn_quick'), 'quick' => $product_id, 'name' => $product['name'], 'price' => $price, 'min' => max(1, (int)$product['minimum']));
				}

				if ($phone !== '') {
					$buttons[] = array('class' => 'btn-5', 'text' => $l->get('skh_btn_call'), 'href' => 'tel:' . preg_replace('~[^0-9+]~', '', $phone));
				}
			}

			$cards[] = array(
				'n'       => sprintf('%02d', $k + 1),
				'pos'     => $pos[$k],
				'eyebrow' => sprintf($l->get('skh_' . $i . '_eyebrow'), $price),
				'title'   => $l->get('skh_' . $i . '_title'),
				'accent'  => $i == 1 ? $l->get('skh_1_accent') : '',
				'text'    => sprintf($l->get('skh_' . $i . '_text'), $price),
				'buttons' => $buttons
			);
		}

		return array(
			'label'    => $l->get('skh_label'),
			'hint'     => $l->get('skh_hint'),
			// абсолютна адреса: модулі вантажаться import() і мають резолвитись однаково на /ru/ і /en/
			'three'    => (!empty($this->request->server['HTTPS']) ? $this->config->get('config_ssl') : $this->config->get('config_url')) . $three,
			'model'    => $model . '?v=' . (int)@filemtime(DIR_ROOT . $model),
			'poster'   => $v('poster.webp'),
			'mposter'  => $v('poster-m.webp'),
			'script'   => 'catalog/view/js/skh.js?v=' . (int)@filemtime(DIR_ROOT . 'catalog/view/js/skh.js'),
			'style'    => 'catalog/view/css/skh.css?v=' . (int)@filemtime(DIR_ROOT . 'catalog/view/css/skh.css'),
			'cards'    => $cards
		);
	}

	// слайди html_repeater: назва категорії й акцент з «Назва [акцент]», абзаци опису, вирізане фото, посилання й кількість товарів
	private function cats($module_id) {
		$this->load->model('extension/module/html_repeater');
		$this->load->model('tool/image');

		$language_id = (int)$this->config->get('config_language_id');
		$cats = array();

		foreach ($this->model_extension_module_html_repeater->getItems($module_id) as $item) {
			if (empty($item['meta']['status']) || empty($item['lang'][$language_id])) {
				continue;
			}

			$lang = $item['lang'][$language_id];
			$title = trim(html_entity_decode((string)$lang['title'], ENT_QUOTES, 'UTF-8'));
			$accent = '';

			if (preg_match('/\[([^\]]+)\]/u', $title, $m)) {
				$accent = trim($m[1]);
				$title = trim(str_replace($m[0], '', $title));
			}

			preg_match_all('~<p[^>]*>(.*?)</p>~su', html_entity_decode((string)$lang['content'], ENT_QUOTES, 'UTF-8'), $pm);
			$paras = array_values(array_filter(array_map(function ($t) { return trim(strip_tags($t)); }, $pm[1])));

			$path = preg_replace('~^path=~i', '', trim((string)($item['meta']['link'] ?? '')));
			$link = $path === '' ? '' : (preg_match('~^https?://~i', $path) ? $path : $this->url->link('product/category', 'path=' . $path));
			$parts = explode('_', $path);
			$category_id = (int)end($parts);
			$total = $category_id ? (int)$this->model_catalog_product->getTotalProducts(array('filter_category_id' => $category_id, 'filter_sub_category' => true)) : 0;

			// мінікарусель: до 5 товарів категорії (у наявності першими, далі за порядком сортування)
			$products = array();

			if (!isset($in_cart)) {
				$in_cart = array();

				foreach ($this->cart->getProducts() as $line) {
					$in_cart[(int)$line['product_id']] = true;
				}
			}

			if ($category_id) {
				foreach ($this->model_catalog_product->getProducts(array('filter_category_id' => $category_id, 'filter_sub_category' => true, 'sort' => 'p.sort_order', 'order' => 'ASC', 'start' => 0, 'limit' => 12)) as $product) {
					if (!$product['image'] || !is_file(DIR_IMAGE . $product['image'])) {
						continue;
					}

					// велике фото обраного товару в слайді — вирізка без фону (image/catalog/cutout/<шлях без catalog/>.png), якщо є
					$cutout = 'catalog/cutout/' . preg_replace('~\.[a-z0-9]+$~i', '.png', preg_replace('~^catalog/~', '', $product['image']));

					$products[] = array(
						'name'  => $product['name'],
						'thumb' => $this->model_tool_image->resize($product['image'], 320, 320),
						'big'   => is_file(DIR_IMAGE . $cutout) ? $this->model_tool_image->webp($cutout) : '',
						'price' => $this->currency->format($this->tax->calculate($product['special'] ? $product['special'] : $product['price'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']),
						'href'  => $this->url->link('product/product', 'product_id=' . $product['product_id']),
						'id'    => (int)$product['product_id'],
						'min'   => max(1, (int)$product['minimum']),
						'in_cart' => isset($in_cart[(int)$product['product_id']]),
						'stock' => (int)$product['quantity'] > 0 ? 0 : 1
					);
				}

				usort($products, function ($a, $b) { return $a['stock'] - $b['stock']; });
				$products = array_slice($products, 0, 5);
			}

			$cats[] = array(
				'products' => count($products) >= 3 ? $products : array(),
				'name'   => $title,
				'accent' => $accent,
				'paras'  => $paras,
				'image'  => !empty($item['meta']['image']) ? $this->model_tool_image->webp($item['meta']['image']) : '',
				'link'   => $link,
				'count'  => $total ? sprintf($this->language->get('text_cats_count'), $total) : ''
			);
		}

		return $cats;
	}
}
