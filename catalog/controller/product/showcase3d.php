<?php
// Тестова сторінка «3D-вітрина» (index.php?route=product/showcase3d): карусель із чотирьох шокерів на весь екран —
// великий шокер по центру, решта дрібні й розмиті позаду, фон перетікає кольором під кожну модель.
// Картинки — рендери тих самих GLB, що в 3D-огляді головної (theme/shokeru/media/3d/show/*.webp).
// Закрита від індексації: X-Robots-Tag noindex, слага й посилань на неї нема, у sitemap не потрапляє.
class ControllerProductShowcase3d extends Controller {
	private $promo_links = array();

	public function index() {
		// спершу описи моделей з 3D-огляду, потім свої рядки (інакше heading_title огляду перетер би заголовок сторінки)
		$this->load->language('extension/module/shokers3d');
		$this->load->language('product/showcase3d');
		$this->load->model('catalog/product');

		$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
		$this->document->setTitle($this->language->get('heading_title'));

		// 3D-карусель — той самий блок, що на головній замість «Хітів», але зі своїм набором товарів
		$this->load->model('extension/module/sc3d');
		$data['sc3d_html'] = $this->model_extension_module_sc3d->render($this->model_extension_module_sc3d->demoIds());
		$data['heading_title'] = $this->language->get('heading_title');

		// секція категорій — той самий модуль html_repeater #36, що й на головній (до header: він додає scc.css/scc.js у <head>)
		$data['cats_html'] = $this->load->controller('extension/module/html_repeater', array('module_id' => 36));

		// промо-банер розпродажу, темний варіант (тест; на /katalog лишається старий) — налаштування першого модуля special_banner
		$data['promo_html'] = $this->promo();
		$data['promo_links'] = $this->promo_links;

		// скрол-хедер з обертом моделі (тест, головну не чіпає) — замість слайдшоу з роликом
		$data['skh'] = $this->skh();

		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('product/showcase3d', $data));
	}

	private function promo() {
		$query = $this->db->query("SELECT setting FROM `" . DB_PREFIX . "module` WHERE code = 'special_banner' ORDER BY module_id LIMIT 1");
		$setting = $query->num_rows ? json_decode($query->row['setting'], true) : null;

		if (!is_array($setting)) {
			return '';
		}

		// перегляд ролика під категорію: ?promo_cat=<category_id> (перемикач над банером — лише на цій тестовій сторінці)
		$cat = isset($this->request->get['promo_cat']) ? (int)$this->request->get['promo_cat'] : 0;

		$setting['promo'] = 1;
		$setting['category_id'] = $cat;

		$this->load->model('catalog/category');

		$links = array(array('name' => $this->language->get('text_promo_all'), 'href' => $this->url->link('product/showcase3d') . '#promo', 'active' => !$cat));

		foreach ($this->model_catalog_category->getCategories(0) as $c) {
			$links[] = array(
				'name'   => $c['name'],
				'href'   => $this->url->link('product/showcase3d', 'promo_cat=' . (int)$c['category_id']) . '#promo',
				'active' => $cat == $c['category_id'],
				'video'  => is_file(DIR_ROOT . 'catalog/view/theme/shokeru/media/promo/cat-' . (int)$c['category_id'] . '.mp4')
			);
		}

		$this->promo_links = $links;

		return (string)$this->load->controller('extension/module/special_banner', $setting);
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
}
