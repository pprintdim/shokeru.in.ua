<?php
/**
 * /promo — товари зі спеціальною ціною окремою сторінкою акцій (як information/promo у shoker):
 * сітка карток, пагінація /promo/page-N, блок «Умови акцій». Порожньо — повідомлення без помилки.
 */
class ControllerInformationPromo extends Controller {
	public function index() {
		$this->load->language('product/category');
		$this->load->language('information/promo');

		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$this->document->setTitle($this->language->get('meta_title'));
		$this->document->setDescription($this->language->get('meta_description'));

		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = (int)$this->config->get('theme_' . $this->config->get('config_theme') . '_product_limit');

		if ($limit <= 0) {
			$limit = 12;
		}

		$data['home'] = $this->url->link('common/home');
		$data['promo'] = $this->url->link('information/promo');
		$data['heading_title'] = $this->language->get('heading_title');
		$data['text_lead'] = $this->language->get('text_lead');
		$data['text_terms_title'] = $this->language->get('text_terms_title');
		$data['text_empty'] = $this->language->get('text_empty');
		$data['terms'] = array($this->language->get('text_term_1'), $this->language->get('text_term_2'), $this->language->get('text_term_3'));

		$product_total = (int)$this->model_catalog_product->getTotalProductSpecials();

		$results = $this->model_catalog_product->getProductSpecials(array(
			'sort'  => 'p.sort_order',
			'order' => 'ASC',
			'start' => ($page - 1) * $limit,
			'limit' => $limit
		));

		$data['products'] = array();

		foreach ($results as $result) {
			$data['products'][] = $this->card($result);
		}

		// пагінація: /promo/page-N (startup/seo_url)
		$total_pages = $limit ? (int)ceil($product_total / $limit) : 1;
		$data['pagination_pages'] = array();

		for ($i = 1; $total_pages > 1 && $i <= $total_pages; $i++) {
			$data['pagination_pages'][] = array(
				'text'   => $i,
				'href'   => $this->url->link('information/promo', $i > 1 ? 'page=' . $i : ''),
				'active' => ($i == $page)
			);
		}

		$data['text_pages'] = $this->language->get('text_pages');

		if ($page > 1) {
			$this->document->addLink($this->url->link('information/promo'), 'canonical');
			$this->document->addLink($this->url->link('information/promo', $page > 2 ? 'page=' . ($page - 1) : ''), 'prev');
		}

		if ($page < $total_pages) {
			$this->document->addLink($this->url->link('information/promo', 'page=' . ($page + 1)), 'next');
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('information/promo', $data));
	}

	private function card($result) {
		$theme = 'theme_' . $this->config->get('config_theme');
		$width = (int)$this->config->get($theme . '_image_product_width') ?: 300;
		$height = (int)$this->config->get($theme . '_image_product_height') ?: 300;

		$image = $this->model_tool_image->resize($result['image'] ? $result['image'] : 'placeholder.png', $width, $height);

		$price = ($this->customer->isLogged() || !$this->config->get('config_customer_price'))
			? $this->currency->format($this->tax->calculate($result['price'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency'])
			: false;

		$special = (!is_null($result['special']) && (float)$result['special'] >= 0)
			? $this->currency->format($this->tax->calculate($result['special'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency'])
			: false;

		return array(
			'product_id' => $result['product_id'],
			'thumb'      => $image,
			'name'       => $result['name'],
			'price'      => $price,
			'special'    => $special,
			'rating'     => isset($result['rating']) ? (float)$result['rating'] : 0,
			'reviews'    => isset($result['reviews']) ? (int)$result['reviews'] : 0,
			'minimum'    => $result['minimum'] > 0 ? $result['minimum'] : 1,
			'href'       => $this->url->link('product/product', 'product_id=' . $result['product_id'])
		);
	}
}
