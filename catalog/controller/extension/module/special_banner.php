<?php
class ControllerExtensionModuleSpecialBanner extends Controller {
    public function index($setting) {
        if (empty($setting['status'])) {
            return;
        }

        $this->load->model('tool/image');

        $language_id = (int)$this->config->get('config_language_id');

        // ---- репітер: збираємо увімкнені банери ----
        $banners = array();

        if (!empty($setting['banners']) && is_array($setting['banners'])) {
            foreach ($setting['banners'] as $banner) {
                if (empty($banner['status'])) {
                    continue;
                }

                $title = trim((string)($banner['title'][$language_id] ?? ''));
                $descr = trim((string)($banner['description'][$language_id] ?? ''));

                if ($title === '' && $descr === '') {
                    continue;
                }

                $banners[] = $banner;
            }
        }

        // ---- зворотна сумісність зі старим форматом (один банер) ----
        if (!$banners && (!empty($setting['title']) || !empty($setting['image']))) {
            $banners[] = array(
                'title'       => $setting['title'] ?? array(),
                'description' => $setting['description'] ?? array(),
                'image'       => $setting['image'] ?? '',
            );
        }

        if (!$banners) {
            return;
        }

        // ---- випадковий банер при кожному завантаженні ----
        $banner = $banners[array_rand($banners)];

        $data['title']       = (string)($banner['title'][$language_id] ?? '');
        $data['description'] = html_entity_decode((string)($banner['description'][$language_id] ?? ''), ENT_QUOTES, 'UTF-8');

        $image = $banner['image'] ?? '';

        $data['image'] = ($image && is_file(DIR_IMAGE . $image))
            ? 'image/' . $image
            : 'image/placeholder.png';

        if (!empty($setting['promo'])) {
            return $this->promo($data, isset($setting['category_id']) ? (int)$setting['category_id'] : null);
        }

        return $this->load->view('extension/module/special_banner', $data);
    }

    // Темний промо-варіант (поки лише тестова product/showcase3d): фон як на головній, праворуч ролик (або фото банера),
    // велика контурна знижка «-40%» спливає по знаках, надзаголовок і кнопка на сторінку знижок. Сайт рендерить старий вигляд.
    private function promo($data, $category_id = null) {
        $this->load->language('extension/module/special_banner');

        $v = function ($f) { return $f . '?v=' . (int)@filemtime(DIR_ROOT . $f); };
        $dir = 'catalog/view/theme/shokeru/media/promo/';

        $this->document->addStyle($v('catalog/view/css/promo.css'));
        $this->document->addScript($v('catalog/view/js/promo.js'));

        // знижка з тексту банера («-40% на весь товар…») — контурний акцент позаду; нема відсотка — без акценту
        $ghost = '';

        if (preg_match('~[-−–]?\s?\d{1,2}\s?%~u', strip_tags($data['title'] . ' ' . $data['description']), $m)) {
            $ghost = preg_replace('~[\s−–]~u', '', str_replace(array('−', '–'), '-', $m[0]));
        }

        $data['ghost']   = $ghost === '' ? array() : preg_split('~~u', $ghost, -1, PREG_SPLIT_NO_EMPTY);
        // банер зі знижкою — чип «Акція» і кнопка на знижки; інші банери репітера (гарантія, оригінал…) — кнопка в каталог
        $data['label']    = $ghost !== '' ? $this->language->get('text_label') : '';
        $data['cta']      = $this->language->get($ghost !== '' ? 'text_cta' : 'text_cta_catalog');
        $data['cta_href'] = $this->url->link($ghost !== '' ? 'product/special' : 'product/shop');
        // ролик під категорію: media/promo/cat-<id>.{mp4,-m.mp4,webp}; нема — загальний sale.* (каталог, акції, решта сторінок)
        if ($category_id === null && !empty($this->request->get['path'])) {
            $parts = explode('_', (string)$this->request->get['path']);
            $category_id = (int)end($parts);
        }

        $base = ($category_id && is_file(DIR_ROOT . $dir . 'cat-' . $category_id . '.mp4')) ? 'cat-' . $category_id : 'sale';

        $data['video']   = is_file(DIR_ROOT . $dir . $base . '.mp4') ? $v($dir . $base . '.mp4') : '';
        $data['video_m'] = is_file(DIR_ROOT . $dir . $base . '-m.mp4') ? $v($dir . $base . '-m.mp4') : '';
        $data['poster']  = is_file(DIR_ROOT . $dir . $base . '.webp') ? $v($dir . $base . '.webp') : $data['image'];

        return $this->load->view('extension/module/special_banner_promo', $data);
    }
}
