<?php
// Заявка без замовлення («купити в 1 клік», «передзвоніть», форма) → Telegram-бот замовлень порталу.
// Адреса й токен — ті самі, що в модуля order_notify (oc_setting: order_notify_status/_url/_token);
// бот розсилає заявку тим самим людям, що й замовлення магазину. Помилка відправки ніколи не ламає форму.
//
//   $this->load->model('ncg/lead_notify');
//   $this->model_ncg_lead_notify->send('quick', array(
//       'name' => $name, 'telephone' => $phone, 'email' => '', 'comment' => '',
//       'product' => array('name' => $product_name, 'url' => $product_url, 'quantity' => 1, 'price' => '616 грн'),
//   ));
// Типи: quick | callback | contact | question. source_label (джерело трафіку) додається сам з ncg/traffic,
// якщо його не передали явно.
class ModelNcgLeadNotify extends Model {
	public function send($type, $data = array()) {
		try {
			if (!$this->config->get('order_notify_status')) {
				return false;
			}

			$url = (string)$this->config->get('order_notify_url');
			$token = (string)$this->config->get('order_notify_token');

			if ($url === '' || $token === '') {
				return false;
			}

			if (!isset($data['source_label']) && is_file(DIR_APPLICATION . 'model/ncg/traffic.php')) {
				$this->load->model('ncg/traffic');
				$data['source_label'] = $this->model_ncg_traffic->label($this->model_ncg_traffic->trackingValue());
			}

			$clean = function ($v, $len) {
				return mb_substr(trim(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, $len);
			};

			$product = isset($data['product']) && is_array($data['product']) ? $data['product'] : array();

			$payload = array(
				'kind'         => 'lead',
				'uid'          => bin2hex(random_bytes(8)),
				'type'         => in_array($type, array('quick', 'callback', 'contact', 'question'), true) ? $type : 'callback',
				'store_name'   => $clean($this->config->get('config_name'), 80),
				'name'         => $clean(isset($data['name']) ? $data['name'] : '', 80),
				'telephone'    => $clean(isset($data['telephone']) ? $data['telephone'] : '', 32),
				'email'        => $clean(isset($data['email']) ? $data['email'] : '', 120),
				'comment'      => $clean(isset($data['comment']) ? $data['comment'] : '', 500),
				'source_label' => $clean(isset($data['source_label']) ? $data['source_label'] : '', 120),
				'product'      => $product ? array(
					'name'     => $clean(isset($product['name']) ? $product['name'] : '', 200),
					'url'      => (string)(isset($product['url']) ? $product['url'] : ''),
					'quantity' => (int)(isset($product['quantity']) ? $product['quantity'] : 1),
					'price'    => $clean(isset($product['price']) ? $product['price'] : '', 40),
				) : array(),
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
				$this->log->write('ncg lead_notify: ' . $payload['type'] . ' → HTTP ' . $code);
			}

			return $code === 202;
		} catch (\Throwable $e) {
			$this->log->write('ncg lead_notify: ' . $e->getMessage());

			return false;
		}
	}
}
