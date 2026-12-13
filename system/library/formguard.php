<?php
/**
 * Formguard — спільний захист публічних форм від спаму, ботів і брутфорсу
 * (порт з autochemicals.com.ua, 2026-12-13; зараз ним користується account/checkout_auth).
 *
 *   $this->load->library('formguard');
 *   if ($error = $this->formguard->check('quick_order', array('ip' => array(5, 600)))) { ...json error... }
 *
 * - honeypot: приховане поле `website` має бути порожнім (боти заповнюють усе);
 * - ліміти частоти: на IP та/або на довільний ключ (email, телефон) — лічильники у файлах
 *   DIR_CACHE/formguard/, вікно «N спроб за T секунд»; переживають зміну сесії/кукі,
 *   тому брутфорс OTP новими сесіями не працює;
 * - clean(): обрізання й чистка рядків (керівні символи, довжина).
 */
class Formguard {
	const OTP_HOUR = 4;  // кодів на годину (пошта / IP)
	const OTP_DAY = 30;  // кодів на добу
	const OTP_TTL = 1200;  // скільки діє код, с (20 хв; новий запит одразу замінює старий код)
	const OTP_RESEND = 180; // пауза між повторними відправками, с (кільце-таймер у попапі)

	private $request;
	private $language;
	private $dir;

	public function __construct($registry) {
		$this->request = $registry->get('request');
		$this->language = $registry->get('language');
		$this->dir = DIR_CACHE . 'formguard/';

		if (!is_dir($this->dir)) {
			@mkdir($this->dir, 0770, true);
		}
	}

	// текст помилки з мовного файлу (uk-ua.php / ru-ua.php), фолбек — український
	private function text($key, $default) {
		$text = $this->language ? $this->language->get($key) : '';

		return ($text && $text !== $key) ? $text : $default;
	}

	// IP для лімітів; IPv6 — за підмережею /64 (у клієнта їх ціла /64, інакше ліміти обходяться перебором адрес)
	public function ip() {
		$ip = (string)($this->request->server['REMOTE_ADDR'] ?? '0.0.0.0');

		if (strpos($ip, ':') !== false && ($bin = @inet_pton($ip)) !== false && strlen($bin) === 16) {
			return bin2hex(substr($bin, 0, 8)) . '::/64';
		}

		return $ip;
	}

	/**
	 * @param string $action  назва форми
	 * @param array  $limits  ['ip' => [max, seconds], 'key:<значення>' => [max, seconds], ...]
	 * @return string         текст помилки або '' якщо все гаразд
	 */
	public function check($action, array $limits = array(), $honeypot = true) {
		if ($honeypot && !empty($this->request->post['website'])) {
			return $this->text('ac_formguard_rejected', 'Запит відхилено.');
		}

		foreach ($limits as $scope => $rule) {
			$subject = $scope === 'ip' ? $this->ip() : substr($scope, 4);

			if (!$this->hit($action . '|' . $scope . '|' . mb_strtolower($subject), (int)$rule[0], (int)$rule[1])) {
				return $this->text('ac_formguard_limit', 'Забагато спроб. Спробуйте трохи пізніше.');
			}
		}

		return '';
	}

	public function clean($value, $max = 255) {
		$value = is_scalar($value) ? (string)$value : '';
		$value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
		$value = trim(preg_replace('/\s+/u', ' ', $value));

		return mb_substr($value, 0, $max);
	}

	/**
	 * Телефон → E.164 (+380XXXXXXXXX) з перевіркою довжини за кодом країни; '' якщо номер некоректний.
	 * Фронт валідує точно (intl-tel-input + libphonenumber), тут — серверна страховка й нормалізація.
	 * Прощає копіпаст: невидимі символи напрямку (Telegram/Viber/контакти), пробіли, дужки, «380…» без плюса,
	 * «0XX…» / «80XX…» (український формат), «00» замість «+».
	 */
	public function phone($value) {
		$value = is_scalar($value) ? (string)$value : '';
		$plus = (bool)preg_match('/^\D*(\+|00)/u', $value);
		$digits = preg_replace('/\D+/', '', $value);

		if ($plus && strpos($value, '+') === false) {
			$digits = substr($digits, 2); // «00» міжнародного префікса
		}

		if (!$plus) {
			if (strlen($digits) === 10 && $digits[0] === '0') {
				$digits = '38' . $digits;          // 0XX XXX XX XX
			} elseif (strlen($digits) === 11 && substr($digits, 0, 2) === '80') {
				$digits = '3' . $digits;           // 80XX XXX XX XX
			} elseif (strlen($digits) === 9 && $digits[0] !== '0') {
				$digits = '380' . $digits;         // XX XXX XX XX (без коду)
			}
		}

		// довжина національної частини для країн зі списку вибору; решта — загальне правило E.164
		$countries = array(
			'380' => array(9, 9),   // Україна
			'48'  => array(9, 9),   // Польща
			'373' => array(8, 8),   // Молдова
			'40'  => array(9, 9),   // Румунія
			'421' => array(9, 9),   // Словаччина
			'36'  => array(8, 9),   // Угорщина
			'420' => array(9, 9),   // Чехія
			'49'  => array(6, 13),  // Німеччина
			'1'   => array(10, 10), // США / Канада
			'44'  => array(10, 10), // Велика Британія
		);

		foreach ($countries as $code => $len) {
			if (strpos($digits, (string)$code) === 0) {
				$national = substr($digits, strlen($code));

				// «+380 096…» — зайвий нуль після коду країни
				if (strlen($national) === $len[1] + 1 && $national[0] === '0') {
					$national = substr($national, 1);
					$digits = $code . $national;
				}

				if (strlen($national) < $len[0] || strlen($national) > $len[1] || $national[0] === '0') {
					return '';
				}

				return '+' . $digits;
			}
		}

		if (strlen($digits) < 8 || strlen($digits) > 15 || $digits[0] === '0') {
			return '';
		}

		return '+' . $digits;
	}

	/**
	 * Ліміт відправки OTP-кодів: 4 на годину і 30 на добу — окремо на пошту й на IP.
	 * Повертає текст помилки з часом очікування або ''.
	 */
	public function otp($email) {
		$who = array('ip:' . $this->ip(), 'mail:' . mb_strtolower(trim((string)$email)));
		$rules = array(array('h', self::OTP_HOUR, 3600), array('d', self::OTP_DAY, 86400));

		foreach ($who as $subject) {
			foreach ($rules as $rule) {
				$until = 0;

				if (!$this->hit('otp|' . $rule[0] . '|' . $subject, $rule[1], $rule[2], $until)) {
					$left = max(60, $until - time());
					$wait = $left >= 5400 ? ceil($left / 3600) . ' ' . $this->text('ac_unit_hour', 'год') : ceil($left / 60) . ' ' . $this->text('ac_unit_min', 'хв');

					return sprintf($this->text('ac_otp_limit', 'Ліміт кодів: %d на годину і %d на добу. Наступний можна отримати через %s.'), self::OTP_HOUR, self::OTP_DAY, $wait);
				}
			}
		}

		return '';
	}

	private function hit($key, $max, $seconds, &$until = 0) {
		$file = $this->file($key);
		$now = time();

		$handle = @fopen($file, 'c+');

		if (!$handle) {
			return true; // не можемо рахувати — не блокуємо покупця
		}

		flock($handle, LOCK_EX);

		$data = json_decode(stream_get_contents($handle), true);

		if (!is_array($data) || ($data['until'] ?? 0) <= $now) {
			$data = array('count' => 0, 'until' => $now + $seconds);
		}

		$data['count']++;

		ftruncate($handle, 0);
		rewind($handle);
		fwrite($handle, json_encode($data));
		fflush($handle);
		flock($handle, LOCK_UN);
		fclose($handle);

		$until = (int)$data['until'];

		if (mt_rand(1, 200) === 1) {
			$this->gc();
		}

		return $data['count'] <= $max;
	}

	private function file($key) {
		return $this->dir . hash('sha256', $key) . '.json';
	}

	private function gc() {
		foreach ((array)glob($this->dir . '*.json') as $file) {
			if (is_file($file) && filemtime($file) < time() - 86400) {
				@unlink($file);
			}
		}
	}
}
