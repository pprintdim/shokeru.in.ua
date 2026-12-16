<?php
// Облік джерел трафіку для щоденного зведення (без таблиць у БД).
// Відвідувачі й події пишуться в денні файли DIR_STORAGE/ncg-traffic/YYYY-MM-DD.log (JSON-рядки),
// джерело замовлення ще й у oc_order.tracking (поле партнерки, у нас порожнє).
// Атрибуція: cookie ncg_src 14 днів, «останній непрямий клік» — фід/реклама не перезаписуються органікою чи прямим заходом.
class ModelNcgTraffic extends Model {
	const TTL = 1209600; // 14 днів (цикл рішення в автохімії 1–3 дні; порада Gemini)
	const KEEP_DAYS = 180;

	// майданчики прайс-фідів: utm_source / домен реферера => код джерела
	private static $feeds = array(
		'ekatalog' => array('e-katalog.ua', 'ek.ua'),
		'hotline'  => array('hotline.ua'),
		'prom'     => array('prom.ua'),
		'priceua'  => array('price.ua'),
		'rozetka'  => array('rozetka.com.ua'),
	);

	private static $paid = array('ekatalog', 'hotline', 'prom', 'priceua', 'rozetka', 'google_ads', 'merchant_free', 'meta', 'utm');

	private $src = null;

	// Викликається з common/header (лише повні HTML-сторінки).
	public function capture() {
		try {
			if ($this->isBot()) {
				return;
			}

			$now = time();
			$hit = $this->detect();
			$saved = $this->saved();

			// перехід усередині сайту (реферер — свій домен) не є новим заходом
			$internal = $hit['s'] === 'direct' && $this->refHost() !== '' && $this->refHost() === $this->ownHost();

			// останній непрямий клік: фід/реклама перебиває все; органіка/реферал — лише не-платне; прямий — нічого
			if (in_array($hit['s'], self::$paid, true)) {
				$src = $hit + array('t' => $now);
			} elseif ($saved && ($hit['s'] === 'direct' || in_array($saved['s'], self::$paid, true))) {
				$src = $saved;
			} else {
				$src = $hit + array('t' => $now);
			}

			if (!$saved || $src !== $saved) {
				$this->cookie('ncg_src', base64_encode(json_encode($src)), ($src['t'] ?: $now) + self::TTL);
			}

			$this->src = $src;

			$vid = isset($this->request->cookie['ncg_vid']) && preg_match('/^[a-f0-9]{20}$/', $this->request->cookie['ncg_vid']) ? $this->request->cookie['ncg_vid'] : '';

			if ($vid === '') {
				$vid = bin2hex(random_bytes(10));
				$this->cookie('ncg_vid', $vid, $now + 365 * 86400);
			}

			// один рядок на відвідувача/день/джерело заходу; внутрішні переходи — лише якщо сьогодні ще не рахували
			$seen = isset($this->request->cookie['ncg_vd']) ? (string)$this->request->cookie['ncg_vd'] : '';

			if ($internal) {
				$hit = array('s' => $src['s'], 'd' => $src['d'], 'c' => $src['c']);
			}

			$mark = $this->kyiv('Ymd') . '|' . $hit['s'] . '|' . $hit['d'];

			// у лічильник відвідувачів — лише справжні браузери (Sec-Fetch-Mode шлють Chrome 76+, Firefox 90+, Safari 16.4+);
			// хмарні скрейпери з фейковим UA його не мають. Cookie джерела ставиться всім — для атрибуції замовлень.
			$browser = !empty($this->request->server['HTTP_SEC_FETCH_MODE']);

			if ($browser && ($internal ? $seen === '' : $seen !== substr(md5($mark), 0, 12))) {
				$this->cookie('ncg_vd', substr(md5($mark), 0, 12), (new DateTime('tomorrow', new DateTimeZone('Europe/Kyiv')))->getTimestamp());
				$this->write(array(
					'e' => 'visit',
					'v' => $vid,
					's' => $hit['s'],
					'd' => $hit['d'],
					'c' => $hit['c'],
					'ih' => $this->ipHash(),
					'u' => substr($this->path(), 0, 200)
				));
			}
		} catch (\Throwable $e) {
			$this->log->write('ncg_traffic capture: ' . $e->getMessage());
		}
	}

	// Подія з джерелом за атрибуцією: order | quick | tap
	public function event($type, $data = array()) {
		try {
			if ($type === 'tap' && $this->isBot()) {
				return;
			}

			$src = $this->current();

			$this->write(array(
				'e' => $type,
				'v' => isset($this->request->cookie['ncg_vid']) ? substr(preg_replace('/[^a-f0-9]/', '', $this->request->cookie['ncg_vid']), 0, 20) : '',
				's' => $src['s'],
				'd' => $src['d'],
				'c' => $src['c'],
				'st' => isset($src['t']) ? (int)$src['t'] : 0,
				'ih' => $this->ipHash()
			) + $data);
		} catch (\Throwable $e) {
			$this->log->write('ncg_traffic event: ' . $e->getMessage());
		}
	}

	// Короткий рядок для oc_order.tracking (64 символи): ekatalog | google_ads:search:24634522925
	public function trackingValue() {
		$src = $this->current();

		return substr(implode(':', array_filter(array($src['s'], $src['d'], $src['c']), 'strlen')), 0, 64);
	}

	// Людська назва джерела з oc_order.tracking — для сповіщення про замовлення в Telegram
	public function label($tracking) {
		$parts = explode(':', (string)$tracking);
		$code = $parts[0];
		$names = array(
			'ekatalog'      => 'E-Katalog',
			'hotline'       => 'Hotline',
			'prom'          => 'Prom',
			'priceua'       => 'Price.ua',
			'rozetka'       => 'Rozetka',
			'google_ads'    => 'Реклама Google',
			'merchant_free' => 'Merchant (безкоштовно)',
			'meta'          => 'Facebook / Instagram',
			'organic'       => 'Пошук (органіка)',
			'referral'      => 'Перехід з сайту',
			'direct'        => 'Прямий захід',
			'utm'           => 'Мітка UTM',
		);

		if ($code === '') {
			return '';
		}

		$label = isset($names[$code]) ? $names[$code] : $code;
		$extra = array_slice($parts, 1);

		if ($code === 'google_ads' && $extra) {
			$label .= ' (кампанія ' . end($extra) . ')';
		} elseif (in_array($code, array('organic', 'referral', 'utm', 'meta'), true) && $extra && $extra[0] !== '') {
			$label .= ' · ' . $extra[0];
		}

		return $label;
	}

	public function current() {
		if ($this->src) {
			return $this->src;
		}

		$saved = $this->saved();

		return $saved ? $saved : array('s' => 'direct', 'd' => '', 'c' => '');
	}

	// ---- визначення джерела поточного заходу ----

	private function detect() {
		$get = $this->request->get;
		$val = function ($key) use ($get) {
			return isset($get[$key]) ? strtolower(trim(substr((string)$get[$key], 0, 100))) : '';
		};

		$utm_source = $val('utm_source');
		$ref_host = $this->refHost();
		$campaign = preg_replace('/\D/', '', $val('gad_campaignid') !== '' ? $val('gad_campaignid') : $val('utm_campaign'));
		$campaign = strlen($campaign) >= 8 ? $campaign : '';

		// 1. прайс-агрегатори: utm або реферер
		foreach (self::$feeds as $code => $hosts) {
			if ($utm_source === $code || $utm_source === str_replace('-', '', $code)) {
				return array('s' => $code, 'd' => $val('utm_content'), 'c' => '');
			}
		}

		foreach (self::$feeds as $code => $hosts) {
			foreach ($hosts as $host) {
				if ($ref_host === $host || substr($ref_host, -strlen('.' . $host)) === '.' . $host) {
					return array('s' => $code, 'd' => 'ref', 'c' => '');
				}
			}
		}

		// 2. реклама Google (клік з автотегуванням)
		if ($val('gclid') !== '' || $val('gbraid') !== '' || $val('wbraid') !== '' || $val('gad_source') !== '' || $campaign !== '' && $utm_source === 'google') {
			$network = preg_replace('/[^a-z0-9_]/', '', $val('utm_content'));

			return array('s' => 'google_ads', 'd' => $network, 'c' => $campaign);
		}

		// 3. безкоштовні оголошення Merchant
		if ($val('srsltid') !== '') {
			return array('s' => 'merchant_free', 'd' => preg_replace('/[^a-z0-9_-]/', '', $val('utm_content')), 'c' => '');
		}

		// 4. Meta / інші UTM
		if ($val('fbclid') !== '' || in_array($utm_source, array('facebook', 'instagram', 'fb', 'ig', 'meta'), true)) {
			return array('s' => 'meta', 'd' => $utm_source, 'c' => $campaign);
		}

		if ($utm_source !== '') {
			return array('s' => 'utm', 'd' => preg_replace('/[^a-z0-9_.-]/', '', $utm_source), 'c' => $campaign);
		}

		// 5. органіка / реферали / прямі
		if ($ref_host !== '' && $ref_host !== $this->ownHost()) {
			if (preg_match('/(^|\.)(google|bing|yahoo|duckduckgo|ecosia|yandex)\./', $ref_host)) {
				return array('s' => 'organic', 'd' => preg_replace('/^www\./', '', $ref_host), 'c' => '');
			}

			return array('s' => 'referral', 'd' => substr($ref_host, 0, 64), 'c' => '');
		}

		return array('s' => 'direct', 'd' => '', 'c' => '');
	}

	private function saved() {
		if (empty($this->request->cookie['ncg_src'])) {
			return null;
		}

		$src = json_decode(base64_decode((string)$this->request->cookie['ncg_src'], true) ?: '', true);

		if (!is_array($src) || empty($src['s']) || !preg_match('/^[a-z_]{2,24}$/', $src['s'])) {
			return null;
		}

		return array(
			's' => $src['s'],
			'd' => isset($src['d']) ? substr(preg_replace('/[^a-z0-9_.-]/', '', (string)$src['d']), 0, 64) : '',
			'c' => isset($src['c']) ? substr(preg_replace('/\D/', '', (string)$src['c']), 0, 20) : '',
			't' => isset($src['t']) ? (int)$src['t'] : 0
		);
	}

	private function refHost() {
		$ref = isset($this->request->server['HTTP_REFERER']) ? (string)$this->request->server['HTTP_REFERER'] : '';
		$host = $ref !== '' ? strtolower((string)parse_url($ref, PHP_URL_HOST)) : '';

		return preg_replace('/^www\./', '', $host);
	}

	private function ownHost() {
		return preg_replace('/^www\./', '', strtolower((string)(isset($this->request->server['HTTP_HOST']) ? $this->request->server['HTTP_HOST'] : '')));
	}

	private function path() {
		$uri = isset($this->request->server['REQUEST_URI']) ? (string)$this->request->server['REQUEST_URI'] : '/';

		return (string)parse_url($uri, PHP_URL_PATH);
	}

	// анонімний хеш IP з добовою сіллю — для звірки з білінгом «унікальні за IP за добу» (E-Katalog)
	private function ipHash() {
		$ip = isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '';

		return $ip === '' ? '' : substr(hash('sha256', $ip . '|' . $this->kyiv('Ymd') . '|' . (defined('DB_DATABASE') ? DB_DATABASE : '') . DIR_STORAGE), 0, 16);
	}

	private function isBot() {
		$ua = isset($this->request->server['HTTP_USER_AGENT']) ? (string)$this->request->server['HTTP_USER_AGENT'] : '';

		// справжні браузери завжди шлють Accept-Language
		if (empty($this->request->server['HTTP_ACCEPT_LANGUAGE'])) {
			return true;
		}

		return $ua === '' || preg_match('~bot|crawl|spider|slurp|fetch|preview|scan|monitor|headless|lighthouse|pagespeed|curl|wget|python|java/|go-http|okhttp|axios|php|facebookexternalhit|google-|adsbot|mediapartners|storebot|inspectiontool~i', $ua);
	}

	// доба зведення — за Києвом (сервер у UTC)
	private function kyiv($format) {
		return (new DateTime('now', new DateTimeZone('Europe/Kyiv')))->format($format);
	}

	private function cookie($name, $value, $expires) {
		setcookie($name, $value, array(
			'expires'  => $expires,
			'path'     => '/',
			'secure'   => !empty($this->request->server['HTTPS']) && $this->request->server['HTTPS'] !== 'off',
			'httponly' => true,
			'samesite' => 'Lax'
		));
		$this->request->cookie[$name] = $value;
	}

	private function write($row) {
		$dir = DIR_STORAGE . 'ncg-traffic/';

		if (!is_dir($dir)) {
			@mkdir($dir, 0750, true);
		}

		$file = $dir . $this->kyiv('Y-m-d') . '.log';
		$fresh = !is_file($file);

		file_put_contents($file, json_encode(array('ts' => $this->kyiv('H:i:s')) + $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);

		// раз на добу — прибрати файли старші за KEEP_DAYS
		if ($fresh) {
			foreach (glob($dir . '*.log') ?: array() as $old) {
				if (filemtime($old) < time() - self::KEEP_DAYS * 86400) {
					@unlink($old);
				}
			}
		}
	}
}
