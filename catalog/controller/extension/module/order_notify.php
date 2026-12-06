<?php
/**
 * Сповіщення про нове замовлення: коли замовлення вперше отримує статус (оформлення завершене),
 * коротка картка замовлення відправляється POST-ом на адресу з налаштувань (Bearer-токен магазину).
 *
 * Подія: catalog/model/checkout/order/addOrderHistory/after → extension/module/order_notify/send
 * Налаштування (oc_setting, code = order_notify): order_notify_status, order_notify_url, order_notify_token.
 * Помилка відправки ніколи не ламає оформлення замовлення.
 */
class ControllerExtensionModuleOrderNotify extends Controller {
	public function send($route = '', $args = array(), $output = null) {
		try {
			$this->handle((int)($args[0] ?? 0), (int)($args[1] ?? 0));
		} catch (\Throwable $e) {
			$this->log->write('order_notify: ' . $e->getMessage());
		}
	}

	private function handle($order_id, $order_status_id) {
		if (!$this->config->get('order_notify_status') || $order_id <= 0 || $order_status_id <= 0) {
			return;
		}
		$url = (string)$this->config->get('order_notify_url');
		$token = (string)$this->config->get('order_notify_token');
		if ($url === '' || $token === '') {
			return;
		}

		// нове = це перший запис історії з ненульовим статусом (далі — зміни статусу, їх не шлемо)
		$count = $this->db->query("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "order_history` WHERE order_id = '" . (int)$order_id . "' AND order_status_id > 0");
		if ((int)$count->row['n'] !== 1) {
			return;
		}

		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder($order_id);
		if (!$order) {
			return;
		}

		$language_id = (int)$order['language_id'] ?: (int)$this->config->get('config_language_id');
		$status = $this->db->query("SELECT name FROM `" . DB_PREFIX . "order_status` WHERE order_status_id = '" . (int)$order_status_id . "' AND language_id = '" . $language_id . "'");

		$products = array();
		$rows = $this->db->query("SELECT product_id, name, model, quantity FROM `" . DB_PREFIX . "order_product` WHERE order_id = '" . (int)$order_id . "'");
		foreach ($rows->rows as $row) {
			$products[] = array(
				'name'     => html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'),
				'model'    => $row['model'],
				'quantity' => (int)$row['quantity'],
				'url'      => (int)$row['product_id'] > 0 ? str_replace('&amp;', '&', $this->url->link('product/product', 'product_id=' . (int)$row['product_id'])) : '',
			);
		}

		$address = function ($prefix) use ($order) {
			$parts = array();
			foreach (array('zone', 'city', 'address_1', 'address_2') as $key) {
				$value = trim((string)($order[$prefix . '_' . $key] ?? ''));
				if ($value !== '' && !in_array($value, $parts, true)) {
					$parts[] = $value;
				}
			}
			return html_entity_decode(implode(', ', $parts), ENT_QUOTES, 'UTF-8');
		};
		$shipping = $address('shipping');

		$payload = array(
			'order_id'        => (int)$order_id,
			'date_added'      => $order['date_added'],
			'store_name'      => html_entity_decode((string)$order['store_name'], ENT_QUOTES, 'UTF-8'),
			'status'          => $status->num_rows ? $status->row['name'] : '',
			'customer'        => array(
				'id'        => (int)$order['customer_id'],
				'firstname' => html_entity_decode((string)$order['firstname'], ENT_QUOTES, 'UTF-8'),
				'lastname'  => html_entity_decode((string)$order['lastname'], ENT_QUOTES, 'UTF-8'),
				'telephone' => (string)$order['telephone'],
				'email'     => (string)$order['email'],
			),
			'shipping'        => array(
				'method'  => html_entity_decode((string)$order['shipping_method'], ENT_QUOTES, 'UTF-8'),
				'address' => $shipping !== '' ? $shipping : $address('payment'),
			),
			'payment'         => array(
				'method' => html_entity_decode((string)$order['payment_method'], ENT_QUOTES, 'UTF-8'),
			),
			'comment'         => html_entity_decode((string)$order['comment'], ENT_QUOTES, 'UTF-8'),
			'products'        => $products,
			'total'           => (float)$order['total'],
			'currency'        => $order['currency_code'],
			'total_formatted' => html_entity_decode($this->currency->format($order['total'], $order['currency_code'], $order['currency_value']), ENT_QUOTES, 'UTF-8'),
		);

		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			CURLOPT_HTTPHEADER     => array('Content-Type: application/json', 'Authorization: Bearer ' . $token),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 2,
			CURLOPT_TIMEOUT        => 3,
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_SSL_VERIFYHOST => 0,
		));
		curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);
		if ($code !== 202) {
			$this->log->write('order_notify: order ' . (int)$order_id . ' → HTTP ' . $code);
		}
	}
}
