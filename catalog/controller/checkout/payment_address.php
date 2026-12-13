<?php
class ControllerCheckoutPaymentAddress extends Controller {
	public function index() {
		$this->load->language('checkout/checkout');

		$this->load->model('account/address');

		$current_address = array();

		if ($this->customer->getAddressId()) {
			$current_address = $this->model_account_address->getAddress($this->customer->getAddressId());
		}

		if (isset($this->session->data['payment_address']['address_id'])) {
			$data['address_id'] = $this->session->data['payment_address']['address_id'];
		} else {
			$data['address_id'] = $this->customer->getAddressId();
		}

		$data['addresses'] = $this->model_account_address->getAddresses();
		$data['firstname'] = isset($this->session->data['payment_address']['firstname']) ? $this->session->data['payment_address']['firstname'] : (!empty($current_address['firstname']) ? $current_address['firstname'] : $this->customer->getFirstName());
		$data['lastname'] = isset($this->session->data['payment_address']['lastname']) ? $this->session->data['payment_address']['lastname'] : (!empty($current_address['lastname']) ? $current_address['lastname'] : $this->customer->getLastName());
		$data['telephone'] = $this->customer->getTelephone();
		$data['email'] = $this->customer->getEmail();
		$data['company'] = isset($this->session->data['payment_address']['company']) ? $this->session->data['payment_address']['company'] : (!empty($current_address['company']) ? $current_address['company'] : '');
		$data['address_1'] = isset($this->session->data['payment_address']['address_1']) ? $this->session->data['payment_address']['address_1'] : (!empty($current_address['address_1']) ? $current_address['address_1'] : '---');
		$data['address_2'] = isset($this->session->data['payment_address']['address_2']) ? $this->session->data['payment_address']['address_2'] : (!empty($current_address['address_2']) ? $current_address['address_2'] : '');
		$data['city'] = isset($this->session->data['payment_address']['city']) ? $this->session->data['payment_address']['city'] : (!empty($current_address['city']) ? $current_address['city'] : '---');
		$data['postcode'] = isset($this->session->data['payment_address']['postcode']) ? $this->session->data['payment_address']['postcode'] : (!empty($current_address['postcode']) ? $current_address['postcode'] : '00000');

		if (isset($this->session->data['payment_address']['country_id'])) {
			$data['country_id'] = $this->session->data['payment_address']['country_id'];
		} else {
			$data['country_id'] = $this->config->get('config_country_id');
		}

		if (isset($this->session->data['payment_address']['zone_id'])) {
			$data['zone_id'] = $this->session->data['payment_address']['zone_id'];
		} else {
			$data['zone_id'] = '';
		}

		$this->load->model('localisation/country');

		$data['countries'] = $this->model_localisation_country->getCountries();

		// Custom Fields
		$data['custom_fields'] = array();
		
		$this->load->model('account/custom_field');

		$custom_fields = $this->model_account_custom_field->getCustomFields($this->config->get('config_customer_group_id'));

		foreach ($custom_fields as $custom_field) {
			if ($custom_field['location'] == 'address') {
				$data['custom_fields'][] = $custom_field;
			}
		}

		if (isset($this->session->data['payment_address']['custom_field'])) {
			$data['payment_address_custom_field'] = $this->session->data['payment_address']['custom_field'];
		} else {
			$data['payment_address_custom_field'] = array();
		}

		$this->response->setOutput($this->load->view('checkout/payment_address', $data));
	}

	public function save() {
		$this->load->language('checkout/checkout');

		$json = array();

		// Validate if customer is logged in.
		if (!$this->customer->isLogged()) {
			$json['redirect'] = $this->url->link('checkout/checkout', '', true);
		}

		// Validate cart has products and has stock.
		if ((!$this->cart->hasProducts() && empty($this->session->data['vouchers'])) || (!$this->cart->hasStock() && !$this->config->get('config_stock_checkout'))) {
			$json['redirect'] = $this->url->link('checkout/cart');
		}

		// Validate minimum quantity requirements.
		$products = $this->cart->getProducts();

		foreach ($products as $product) {
			$product_total = 0;

			foreach ($products as $product_2) {
				if ($product_2['product_id'] == $product['product_id']) {
					$product_total += $product_2['quantity'];
				}
			}

			if ($product['minimum'] > $product_total) {
				$json['redirect'] = $this->url->link('checkout/cart');

				break;
			}
		}

		if (!$json) {
			$this->load->model('account/address');
							
			if (isset($this->request->post['payment_address']) && $this->request->post['payment_address'] == 'existing') {
				if (empty($this->request->post['address_id'])) {
					$json['error']['warning'] = $this->language->get('error_address');
				} elseif (!in_array($this->request->post['address_id'], array_keys($this->model_account_address->getAddresses()))) {
					$json['error']['warning'] = $this->language->get('error_address');
				}

				if (!$json) {
					$this->session->data['payment_address'] = $this->model_account_address->getAddress($this->request->post['address_id']);

					unset($this->session->data['payment_method']);
					unset($this->session->data['payment_methods']);
				}
			} else {
				foreach (array('firstname', 'lastname', 'telephone', 'address_1', 'address_2', 'city', 'company') as $key) {
					$this->request->post[$key] = trim(isset($this->request->post[$key]) && is_scalar($this->request->post[$key]) ? (string)$this->request->post[$key] : '');
				}

				// ті самі правила, що й для гостя (checkout/guest): ім'я з апострофом/дефісом, прізвище необов'язкове
				$name_re = '/^[A-Za-zА-ЯЁІЇЄҐа-яёіїєґ][A-Za-zА-ЯЁІЇЄҐа-яёіїєґ\'’ʼ`\- ]{0,30}[A-Za-zА-ЯЁІЇЄҐа-яёіїєґ]$/u';

				if (!preg_match($name_re, $this->request->post['firstname'])) {
					$json['error']['firstname'] = $this->language->get('co_error_firstname');
				}

				if ($this->request->post['lastname'] !== '' && !preg_match($name_re, $this->request->post['lastname'])) {
					$json['error']['lastname'] = $this->language->get('co_error_lastname');
				}

				if ($this->request->post['telephone'] !== '') {
					$this->load->library('phone');

					if (!Phone::valid($this->request->post['telephone'])) {
						$json['error']['telephone'] = $this->language->get('co_error_telephone');
					}
				}

				if ((utf8_strlen($this->request->post['address_1']) < 3) || (utf8_strlen($this->request->post['address_1']) > 128)) {
					$json['error']['address_1'] = $this->language->get('co_error_np_point');
				}

				if ((utf8_strlen($this->request->post['city']) < 2) || (utf8_strlen($this->request->post['city']) > 128)) {
					$json['error']['city'] = $this->language->get('co_error_city');
				}

				$this->load->model('localisation/country');

				$country_info = $this->model_localisation_country->getCountry($this->request->post['country_id']);

				if ($country_info && $country_info['postcode_required'] && (utf8_strlen($this->request->post['postcode']) < 2 || utf8_strlen($this->request->post['postcode']) > 10)) {
					$json['error']['postcode'] = $this->language->get('error_postcode');
				}

				if ($this->request->post['country_id'] == '') {
					$json['error']['country'] = $this->language->get('error_country');
				}

				if (!isset($this->request->post['zone_id']) || $this->request->post['zone_id'] == '' || !is_numeric($this->request->post['zone_id'])) {
					$json['error']['zone'] = $this->language->get('error_zone');
				}

				// Custom field validation
				$this->load->model('account/custom_field');

				$custom_fields = $this->model_account_custom_field->getCustomFields($this->config->get('config_customer_group_id'));

				foreach ($custom_fields as $custom_field) {
					if ($custom_field['location'] == 'address') {
						if ($custom_field['required'] && empty($this->request->post['custom_field'][$custom_field['location']][$custom_field['custom_field_id']])) {
							$json['error']['custom_field' . $custom_field['custom_field_id']] = sprintf($this->language->get('error_custom_field'), $custom_field['name']);
						} elseif (($custom_field['type'] == 'text') && !empty($custom_field['validation']) && !filter_var($this->request->post['custom_field'][$custom_field['location']][$custom_field['custom_field_id']], FILTER_VALIDATE_REGEXP, array('options' => array('regexp' => $custom_field['validation'])))) {
							$json['error']['custom_field' . $custom_field['custom_field_id']] = sprintf($this->language->get('error_custom_field'), $custom_field['name']);
						}
					}
				}

				if (!$json) {
					$this->load->model('localisation/country');
					$this->load->model('localisation/zone');

					$country_info = $this->model_localisation_country->getCountry($this->request->post['country_id']);
					$zone_info = $this->model_localisation_zone->getZone($this->request->post['zone_id']);

					$this->session->data['payment_address'] = array(
						'address_id'      => $this->customer->getAddressId(),
						'firstname'       => $this->request->post['firstname'],
						'lastname'        => $this->request->post['lastname'],
						'company'         => $this->request->post['company'],
						'address_1'       => $this->request->post['address_1'],
						'address_2'       => $this->request->post['address_2'],
						'city'            => $this->request->post['city'],
						'postcode'        => $this->request->post['postcode'],
						'country_id'      => $this->request->post['country_id'],
						'zone_id'         => $this->request->post['zone_id'],
						'country'         => $country_info ? $country_info['name'] : '',
						'iso_code_2'      => $country_info ? $country_info['iso_code_2'] : '',
						'iso_code_3'      => $country_info ? $country_info['iso_code_3'] : '',
						'address_format'  => $country_info ? $country_info['address_format'] : '',
						'zone'            => $zone_info ? $zone_info['name'] : '',
						'zone_code'       => $zone_info ? $zone_info['code'] : '',
						'custom_field'    => isset($this->request->post['custom_field']['address']) ? $this->request->post['custom_field']['address'] : array()
					);

					unset($this->session->data['payment_method']);
					unset($this->session->data['payment_methods']);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
