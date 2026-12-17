<?php
/**
 * Людська назва джерела замовлення з oc_order.tracking (формат «код:деталь:кампанія», напр. google_ads:search:24634522925).
 * Для адмінки (картка й список замовлень); вітрина пише tracking сама. Копія Acsource з autochemicals. 2026-12-17.
 */
class Ncgsource {
	private static $names = array(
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
		'ai'            => 'AI-асистент',
	);

	private static $map = null;

	public static function label($tracking) {
		$tracking = trim((string)$tracking);

		if ($tracking === '') {
			return '';
		}

		$parts = explode(':', $tracking);
		$code = $parts[0];
		$extra = array_slice($parts, 1);
		$label = isset(self::$names[$code]) ? self::$names[$code] : $code;

		if ($code === 'google_ads') {
			// назва кампанії з довідника campaigns.json, якщо він є; реклама Google завжди платна
			$campaign = $extra ? (string)end($extra) : '';
			$map = self::campaigns();
			$name = ($campaign !== '' && isset($map[$campaign]['name'])) ? $map[$campaign]['name'] : '';
			$label .= $name !== '' ? ' · ' . $name . ' (платний клік)' : ' (платний клік' . ($campaign !== '' ? ', кампанія ' . $campaign : '') . ')';
		} elseif (in_array($code, array('organic', 'referral', 'utm', 'meta', 'ai'), true) && $extra && $extra[0] !== '') {
			$label .= ' · ' . $extra[0];
		}

		return $label;
	}

	// коротка назва для колонки списку замовлень; повна (кампанія, пошуковик) — у картці замовлення
	public static function short($tracking) {
		$code = explode(':', trim((string)$tracking))[0];
		$short = array(
			'google_ads'    => 'Реклама Google',
			'merchant_free' => 'Merchant',
			'meta'          => 'FB / Instagram',
			'organic'       => 'Органіка',
			'referral'      => 'З сайтів',
			'direct'        => 'Прямий захід',
			'utm'           => 'UTM',
		);

		if ($code === '') {
			return '';
		}

		return isset($short[$code]) ? $short[$code] : (isset(self::$names[$code]) ? self::$names[$code] : $code);
	}

	// платні джерела — для позначки в адмінці
	public static function isPaid($tracking) {
		$code = explode(':', (string)$tracking)[0];

		return in_array($code, array('ekatalog', 'hotline', 'prom', 'priceua', 'rozetka', 'google_ads'), true);
	}

	private static function campaigns() {
		if (self::$map === null) {
			$file = DIR_STORAGE . 'ncg-traffic/campaigns.json';
			$data = is_file($file) ? json_decode((string)file_get_contents($file), true) : array();
			self::$map = isset($data['campaigns']) && is_array($data['campaigns']) ? $data['campaigns'] : array();
		}

		return self::$map;
	}
}
