<?php
// «Купити в 1 клік» → справжнє замовлення OpenCart (oc_order), щоб воно було в адмінці, CRM, Telegram-боті й звітах.
// Позначка — спосіб оплати payment_code = 'one_click' («Купити в 1 клік — передзвонити»): адреси й доставки нема,
// менеджер дзвонить і доводить замовлення до звичайного. Статус — штатний «новий» (config_order_status_id).
// Нових таблиць і статусів не створює. Помилка ніколи не ламає форму: повертає 0, причину — в журнал.
//
//   $this->load->model('ncg/quick_order');
//   $order_id = $this->model_ncg_quick_order->create(array(
//       'product_id' => $product_id, 'quantity' => 1, 'name' => $name, 'telephone' => $telephone,
//       'email' => '', 'comment' => '', 'option_name' => '', 'price' => null, // price: ціна за од. (якщо контролер уже порахував з опціями)
//       'tracking' => null, // джерело трафіку; null — візьметься з ncg/traffic, якщо модель є
//   ));
// Для перенесення старих заявок: 'date_added' => 'Y-m-d H:i:s' (дата заявки) і 'no_stock' => true (не списувати залишок).
class ModelNcgQuickOrder extends Model {
	const CODE = 'one_click';

	public function create($in) {
		try {
			return $this->add($in);
		} catch (\Throwable $e) {
			$this->log->write('ncg quick_order: ' . $e->getMessage());

			return 0;
		}
	}

	private function add($in) {
		$product_id = (int)(isset($in['product_id']) ? $in['product_id'] : 0);
		$quantity = max(1, (int)(isset($in['quantity']) ? $in['quantity'] : 1));
		$name = trim((string)(isset($in['name']) ? $in['name'] : ''));
		$telephone = trim((string)(isset($in['telephone']) ? $in['telephone'] : ''));

		if (!$product_id || $telephone === '') {
			return 0;
		}

		$this->load->model('catalog/product');
		$product = $this->model_catalog_product->getProduct($product_id);

		if (!$product) {
			return 0;
		}

		$price = isset($in['price']) && $in['price'] !== null ? (float)$in['price']
			: ((float)$product['special'] > 0 ? (float)$product['special'] : (float)$product['price']);

		$tax_unit = $this->tax->getTax($price, $product['tax_class_id']);
		$total = ($price + ($this->config->get('config_tax') ? $tax_unit : 0)) * $quantity;

		$item_name = $product['name'] . (!empty($in['option_name']) ? ' (' . $in['option_name'] . ')' : '');

		$parts = preg_split('/\s+/u', $name, 2);
		$firstname = utf8_substr($parts[0] !== '' ? $parts[0] : '—', 0, 32);
		$lastname = utf8_substr(isset($parts[1]) ? $parts[1] : '', 0, 32);

		$customer_id = $this->customer->isLogged() ? (int)$this->customer->getId() : 0;
		$customer_group_id = $this->customer->isLogged() ? (int)$this->customer->getGroupId() : (int)$this->config->get('config_customer_group_id');
		$email = trim((string)(isset($in['email']) ? $in['email'] : ''));

		if ($email === '' && $this->customer->isLogged()) {
			$email = (string)$this->customer->getEmail();
		}

		$tracking = isset($in['tracking']) && $in['tracking'] !== null ? (string)$in['tracking'] : '';

		if (!isset($in['tracking']) || $in['tracking'] === null) {
			if (is_file(DIR_APPLICATION . 'model/ncg/traffic.php')) {
				$this->load->model('ncg/traffic');
				$tracking = $this->model_ncg_traffic->trackingValue();
			}
		}

		$currency = isset($this->session->data['currency']) ? $this->session->data['currency'] : $this->config->get('config_currency');
		$method = 'Купити в 1 клік — передзвонити';

		$address = array(
			'firstname' => $firstname, 'lastname' => $lastname, 'company' => '', 'address_1' => '', 'address_2' => '',
			'city' => '', 'postcode' => '', 'country' => '', 'country_id' => 0, 'zone' => '', 'zone_id' => 0,
			'address_format' => '', 'custom_field' => array(),
		);

		$order_data = array(
			'invoice_prefix'    => (string)$this->config->get('config_invoice_prefix'),
			'store_id'          => (int)$this->config->get('config_store_id'),
			'store_name'        => (string)$this->config->get('config_name'),
			'store_url'         => $this->config->get('config_store_id') ? (string)$this->config->get('config_url') : (defined('HTTPS_SERVER') ? HTTPS_SERVER : HTTP_SERVER),
			'customer_id'       => $customer_id,
			'customer_group_id' => $customer_group_id,
			'firstname'         => $firstname,
			'lastname'          => $lastname,
			'email'             => $email,
			'telephone'         => utf8_substr($telephone, 0, 32),
			'custom_field'      => array(),
			'payment_method'    => $method,
			'payment_code'      => self::CODE,
			'shipping_method'   => '',
			'shipping_code'     => '',
			'products'          => array(array(
				'product_id' => $product_id,
				'name'       => $item_name,
				'model'      => $product['model'],
				'option'     => array(),
				'download'   => array(),
				'quantity'   => $quantity,
				'subtract'   => !empty($in['no_stock']) ? 0 : $product['subtract'],
				'price'      => $price,
				'total'      => $price * $quantity,
				'tax'        => $tax_unit,
				'reward'     => 0,
			)),
			'vouchers'          => array(),
			'totals'            => array(
				array('code' => 'sub_total', 'title' => $this->totalTitle('sub_total', 'Сума'), 'value' => $price * $quantity, 'sort_order' => (int)$this->config->get('total_sub_total_sort_order')),
				array('code' => 'total', 'title' => $this->totalTitle('total', 'Разом'), 'value' => $total, 'sort_order' => (int)$this->config->get('total_total_sort_order')),
			),
			'comment'           => trim('Купити в 1 клік. ' . (string)(isset($in['comment']) ? $in['comment'] : '')),
			'total'             => $total,
			'affiliate_id'      => 0,
			'commission'        => 0,
			'marketing_id'      => 0,
			'tracking'          => utf8_substr($tracking, 0, 64),
			'language_id'       => (int)$this->config->get('config_language_id'),
			'currency_id'       => (int)$this->currency->getId($currency),
			'currency_code'     => $currency,
			'currency_value'    => (float)$this->currency->getValue($currency),
			'ip'                => isset($this->request->server['REMOTE_ADDR']) ? $this->request->server['REMOTE_ADDR'] : '',
			'forwarded_ip'      => !empty($this->request->server['HTTP_X_FORWARDED_FOR']) ? $this->request->server['HTTP_X_FORWARDED_FOR'] : (!empty($this->request->server['HTTP_CLIENT_IP']) ? $this->request->server['HTTP_CLIENT_IP'] : ''),
			'user_agent'        => isset($this->request->server['HTTP_USER_AGENT']) ? $this->request->server['HTTP_USER_AGENT'] : '',
			'accept_language'   => isset($this->request->server['HTTP_ACCEPT_LANGUAGE']) ? $this->request->server['HTTP_ACCEPT_LANGUAGE'] : '',
		);

		foreach ($address as $key => $value) {
			$order_data['payment_' . $key] = $value;
			$order_data['shipping_' . $key] = $value;
		}

		$this->load->model('checkout/order');
		$order_id = (int)$this->model_checkout_order->addOrder($order_data);

		if ($order_id && !empty($in['date_added']) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $in['date_added'])) {
			$this->db->query("UPDATE `" . DB_PREFIX . "order` SET date_added = '" . $this->db->escape($in['date_added']) . "', date_modified = '" . $this->db->escape($in['date_added']) . "' WHERE order_id = '" . (int)$order_id . "'");
		}

		if ($order_id) {
			// перший статус: замовлення стає видимим (адмінка, CRM), спрацьовує order_notify → Telegram
			$this->model_checkout_order->addOrderHistory($order_id, (int)$this->config->get('config_order_status_id'), 'Купити в 1 клік — менеджер має передзвонити', false);
		}

		return $order_id;
	}

	private function totalTitle($code, $default) {
		$this->load->language('extension/total/' . $code);
		$title = $this->language->get('text_' . $code);

		return $title && $title !== 'text_' . $code ? $title : $default;
	}
}
