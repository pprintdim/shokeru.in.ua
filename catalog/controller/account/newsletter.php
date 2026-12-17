<?php
// Окремої сторінки підписки нема: перемикач живе в профілі (форма account/edit на сторінці кабінету), як у ядрі групи.
class ControllerAccountNewsletter extends Controller {
	public function index() {
		$this->response->redirect($this->url->link('account/account', '', true), 301);
	}
}
