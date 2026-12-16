<?php
// Подія «тап по номеру телефону» (navigator.sendBeacon з ncg-traffic.js) — в облік джерел.
class ControllerNcgTraffic extends Controller {
	public function tap() {
		if ($this->request->server['REQUEST_METHOD'] === 'POST') {
			$key = 'ncg_tap_' . date('YmdH');
			$count = isset($this->session->data[$key]) ? (int)$this->session->data[$key] : 0;

			// не більше 5 тапів на сесію за годину — від накруток і подвійних кліків
			if ($count < 5) {
				$this->session->data[$key] = $count + 1;
				$this->load->model('ncg/traffic');
				$this->model_ncg_traffic->event('tap', array('u' => substr((string)parse_url(isset($this->request->server['HTTP_REFERER']) ? $this->request->server['HTTP_REFERER'] : '', PHP_URL_PATH), 0, 200)));
			}
		}

		$this->response->addHeader('Cache-Control: no-store');
		$this->response->addHeader('Content-Type: text/plain');
		$this->response->setOutput('');
	}
}
