<?php
// Фільтр ботів для форм (заявки, «1 клік», «передзвоніть», контакти, питання, відгуки, підписка, відправка OTP-коду).
// Скрипт catalog/view/javascript/ncg-guard.js на кожен POST зі сторінки додає мітку «секунд на сторінці»:
// заголовок X-NCG-T (fetch / XHR / jQuery.ajax) або поле ncg_t (звичайна форма). Бот, що шле POST напряму, її не має.
// Ще дві пастки: поле-приманка (website / ncg_hp — людина його не бачить і не заповнює) і надто швидка відправка (< 2 с).
//
//   $this->load->model('ncg/guard');
//   if ($this->model_ncg_guard->isBot('callback')) {
//       // відповісти ТІЄЮ САМОЮ «успішною» відповіддю, що й людині, але нічого не робити: ні листа, ні замовлення, ні Telegram
//   }
//
// Старі мітки шокерів (поле ss_t + X-Requested-With) теж приймаються.
class ModelNcgGuard extends Model {
	const MIN_SECONDS = 2;

	public function isBot($form = '') {
		$server = $this->request->server;
		$post = $this->request->post;
		$why = '';

		$t = '';
		if (isset($server['HTTP_X_NCG_T'])) {
			$t = (string)$server['HTTP_X_NCG_T'];
		} elseif (isset($post['ncg_t'])) {
			$t = (string)$post['ncg_t'];
		} elseif (isset($post['ss_t']) && isset($server['HTTP_X_REQUESTED_WITH'])) {
			$t = (string)$post['ss_t'];
		}

		foreach (array('ncg_hp', 'website') as $trap) {
			if (isset($post[$trap]) && trim((string)$post[$trap]) !== '') {
				$why = 'honeypot';
			}
		}

		if ($why === '') {
			if ($t === '' || !ctype_digit($t)) {
				$why = 'no mark';
			} elseif ((int)$t < self::MIN_SECONDS) {
				$why = 'too fast';
			}
		}

		if ($why === '') {
			return false;
		}

		$ip = isset($server['REMOTE_ADDR']) ? (string)$server['REMOTE_ADDR'] : '';
		$this->log->write('Form spam blocked (' . $form . '): ' . $why . ', ip ' . $ip);

		return true;
	}
}
