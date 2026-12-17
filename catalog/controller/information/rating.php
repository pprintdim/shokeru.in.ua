<?php
/**
 * /rating — рейтинг товарів за оцінками покупців (як information/rating у shoker):
 * середня оцінка відгуків за спаданням, нічиї й товари без відгуків — за переглядами; до 50 позицій.
 */
class ControllerInformationRating extends Controller {
	public function index() {
		$this->load->language('product/category');
		$this->load->language('information/rating');

		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$this->document->setTitle($this->language->get('meta_title'));
		$this->document->setDescription($this->language->get('meta_description'));

		$data['home'] = $this->url->link('common/home');
		$data['rating_href'] = $this->url->link('information/rating');
		$data['heading_title'] = $this->language->get('heading_title');
		$data['text_lead'] = $this->language->get('text_lead');
		$data['text_list_label'] = $this->language->get('text_list_label');
		$data['text_rating'] = $this->language->get('text_rating');
		$data['text_reviews'] = $this->language->get('text_reviews_count');
		$data['text_empty'] = $this->language->get('text_empty');

		$results = $this->model_catalog_product->getProducts(array(
			'sort'  => 'rating',
			'order' => 'DESC',
			'start' => 0,
			'limit' => 50
		));

		// getProducts() сортує лише за оцінкою; нічиї (і товари без відгуків) — за переглядами
		usort($results, function ($a, $b) {
			$ra = isset($a['rating']) ? (float)$a['rating'] : 0;
			$rb = isset($b['rating']) ? (float)$b['rating'] : 0;

			if ($ra != $rb) {
				return ($rb > $ra) ? 1 : -1;
			}

			return (isset($b['viewed']) ? (int)$b['viewed'] : 0) - (isset($a['viewed']) ? (int)$a['viewed'] : 0);
		});

		$theme = 'theme_' . $this->config->get('config_theme');
		$width = (int)$this->config->get($theme . '_image_product_width') ?: 300;
		$height = (int)$this->config->get($theme . '_image_product_height') ?: 300;

		$data['products'] = array();

		foreach ($results as $result) {
			$price = ($this->customer->isLogged() || !$this->config->get('config_customer_price'))
				? $this->currency->format($this->tax->calculate($result['price'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency'])
				: false;

			$special = (!is_null($result['special']) && (float)$result['special'] >= 0)
				? $this->currency->format($this->tax->calculate($result['special'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency'])
				: false;

			$data['products'][] = array(
				'product_id' => $result['product_id'],
				'thumb'      => $this->model_tool_image->resize($result['image'] ? $result['image'] : 'placeholder.png', $width, $height),
				'name'       => $result['name'],
				'price'      => $price,
				'special'    => $special,
				'rating'     => isset($result['rating']) ? round((float)$result['rating'], 1) : 0,
				'reviews'    => isset($result['reviews']) ? (int)$result['reviews'] : 0,
				'minimum'    => $result['minimum'] > 0 ? $result['minimum'] : 1,
				'href'       => $this->url->link('product/product', 'product_id=' . $result['product_id'])
			);
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('information/rating', $data));
	}
}
