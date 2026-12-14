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

		// хедер як на головній (той самий модуль slideshow), але з новим роликом — оберт моделі (тест, головну не чіпає)
		$data['hero'] = $this->hero();

		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('product/showcase3d', $data));
	}

	// перший увімкнений модуль slideshow з макета головної; ролик і постери підміняються файлами з image/catalog/hero/test/
	private function hero() {
		$this->load->model('design/layout');
		$this->load->model('setting/module');

		$layout_id = (int)$this->model_design_layout->getLayout('common/home');
		$modules = array();

		foreach (array('content_top', 'content_bottom', 'column_left', 'column_right') as $position) {
			$modules = array_merge($modules, $this->model_design_layout->getLayoutModules($layout_id, $position));
		}

		foreach ($modules as $module) {
			$part = explode('.', $module['code']);

			if ($part[0] !== 'slideshow' || empty($part[1])) {
				continue;
			}

			$setting = $this->model_setting_module->getModule($part[1]);

			if (!$setting || empty($setting['status'])) {
				continue;
			}

			$html = (string)$this->load->controller('extension/module/slideshow', $setting);

			// слайдер героя ініціалізує script.js лише коли є Swiper (на головній його підключають інші модулі)
			$this->document->addStyle('https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css');
			$this->document->addScript('https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js');
			$dir = 'image/catalog/hero/test/';
			$v = function ($f) use ($dir) { return $dir . $f . '?v=' . (int)@filemtime(DIR_IMAGE . 'catalog/hero/test/' . $f); };

			if ($html === '' || !is_file(DIR_IMAGE . 'catalog/hero/test/hero-video-turn.mp4')) {
				return $html;
			}

			$html = preg_replace('~(data-src=")[^"]*hero-video-mobile\.mp4"~', '$1' . $v('hero-video-turn-mobile.mp4') . '"', $html);
			$html = preg_replace('~(data-src=")[^"]*hero-video\.mp4"~', '$1' . $v('hero-video-turn.mp4') . '"', $html);
			$html = preg_replace('~(poster="|href=")[^"]*/slide-mobile\.webp"~', '$1' . $v('hero-video-turn-mobile.webp') . '"', $html);
			$html = preg_replace('~(poster="|href=")[^"]*/slide\.webp"~', '$1' . $v('hero-video-turn.webp') . '"', $html);

			return $html;
		}

		return '';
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
