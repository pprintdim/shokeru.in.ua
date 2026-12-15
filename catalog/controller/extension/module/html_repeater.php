<?php
class ControllerExtensionModuleHtmlRepeater extends Controller {
    private function parseBannerText($text) {

        // force string
        $text = (string)$text;

        // decode html
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');

        // wrap [ ... ] into <span>
        $text = preg_replace_callback(
            '/\[([^\]]+)\]/u',
            function ($m) {
                return '<span>' . trim($m[1]) . '</span>';
            },
            $text
        );

        // keep new lines
        return nl2br($text);
    }
    public function index($setting) {


        // 1️⃣ якщо прийшов зі Layout — ок
        if (!empty($setting['module_id'])) {
            $module_id = (int)$setting['module_id'];
        }
        // 2️⃣ fallback: вручну переданий
        elseif (!empty($setting['html_repeater_module_id'])) {
            $module_id = (int)$setting['html_repeater_module_id'];
        }
        else {
            return '';
        }



        $this->load->model('extension/module/html_repeater');

        $language_id = (int)$this->config->get('config_language_id');

        $items = $this->model_extension_module_html_repeater->getItems($module_id);

        if (empty($items)) {
            return '';
        }

        // Секція «шокери по категоріях» (заміна safemode з 2026-12-15): товар великим планом, вкладки 01/02/03,
        // мінікарусель товарів категорії. Шаблон — html_repeater.twig, стилі css/scc.css, логіка js/scc.js
        $this->load->language('extension/module/html_repeater');
        $this->load->model('tool/image');
        $this->load->model('catalog/product');

        $data['cats'] = $this->cats($items);

        if (!$data['cats']) {
            return '';
        }

        foreach (array('text_cats', 'text_cats_all', 'text_cart_add', 'text_cart_added') as $key) {
            $data[$key] = $this->language->get($key);
        }

        $v = function ($f) { return $f . '?v=' . (int)@filemtime(DIR_ROOT . $f); };
        $this->document->addStyle($v('catalog/view/css/scc.css'));
        $this->document->addScript($v('catalog/view/js/scc.js'));
        // swiper лишається: на головній ним користуються інші слайдери, а safemode раніше підвантажував його для всієї сторінки
        $this->document->addScript('https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js');

        return $this->load->view(
            'extension/module/html_repeater',
            $data
        );
    }

    // слайди: назва категорії й акцент з «Назва [акцент]», абзаци опису, фото, посилання, кількість товарів і до 5 товарів категорії
    private function cats($items) {
        $language_id = (int)$this->config->get('config_language_id');
        $cats = array();
        $in_cart = array();

        foreach ($this->cart->getProducts() as $line) {
            $in_cart[(int)$line['product_id']] = true;
        }

        usort($items, function ($a, $b) { return (int)($a['meta']['sort_order'] ?? 0) <=> (int)($b['meta']['sort_order'] ?? 0); });

        foreach ($items as $item) {
            if (empty($item['meta']['status']) || empty($item['lang'][$language_id])) {
                continue;
            }

            $lang = $item['lang'][$language_id];
            $title = trim(html_entity_decode((string)$lang['title'], ENT_QUOTES, 'UTF-8'));
            $accent = '';

            if (preg_match('/\[([^\]]+)\]/u', $title, $m)) {
                $accent = trim($m[1]);
                $title = trim(str_replace($m[0], '', $title));
            }

            preg_match_all('~<p[^>]*>(.*?)</p>~su', html_entity_decode((string)$lang['content'], ENT_QUOTES, 'UTF-8'), $pm);
            $paras = array_values(array_filter(array_map(function ($t) { return trim(strip_tags($t)); }, $pm[1])));

            // посилання слайда: повний URL (http…) або шлях категорії (напр. "4" чи "20_4")
            $path = preg_replace('~^path=~i', '', trim((string)($item['meta']['link'] ?? '')));
            $link = $path === '' ? '' : (preg_match('~^https?://~i', $path) ? $path : $this->url->link('product/category', 'path=' . $path));
            $parts = explode('_', $path);
            $category_id = preg_match('~^https?://~i', $path) ? 0 : (int)end($parts);
            $total = $category_id ? (int)$this->model_catalog_product->getTotalProducts(array('filter_category_id' => $category_id, 'filter_sub_category' => true)) : 0;

            // мінікарусель: до 5 товарів категорії (у наявності першими, далі за порядком сортування)
            $products = array();

            if ($category_id) {
                foreach ($this->model_catalog_product->getProducts(array('filter_category_id' => $category_id, 'filter_sub_category' => true, 'sort' => 'p.sort_order', 'order' => 'ASC', 'start' => 0, 'limit' => 12)) as $product) {
                    if (!$product['image'] || !is_file(DIR_IMAGE . $product['image'])) {
                        continue;
                    }

                    // велике фото обраного товару в слайді — вирізка без фону (image/catalog/cutout/<шлях без catalog/>.png), якщо є
                    $cutout = 'catalog/cutout/' . preg_replace('~\.[a-z0-9]+$~i', '.png', preg_replace('~^catalog/~', '', $product['image']));

                    $products[] = array(
                        'name'    => $product['name'],
                        'thumb'   => $this->model_tool_image->resize($product['image'], 320, 320),
                        'big'     => is_file(DIR_IMAGE . $cutout) ? $this->model_tool_image->webp($cutout) : '',
                        'price'   => $this->currency->format($this->tax->calculate($product['special'] ? $product['special'] : $product['price'], $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']),
                        'href'    => $this->url->link('product/product', 'product_id=' . $product['product_id']),
                        'id'      => (int)$product['product_id'],
                        'min'     => max(1, (int)$product['minimum']),
                        'in_cart' => isset($in_cart[(int)$product['product_id']]),
                        'stock'   => (int)$product['quantity'] > 0 ? 0 : 1
                    );
                }

                usort($products, function ($a, $b) { return $a['stock'] - $b['stock']; });
                $products = array_slice($products, 0, 5);
            }

            $cats[] = array(
                'products' => count($products) >= 3 ? $products : array(),
                'name'     => $title,
                'accent'   => $accent,
                'paras'    => $paras,
                'image'    => !empty($item['meta']['image']) ? $this->model_tool_image->webp($item['meta']['image']) : '',
                'link'     => $link,
                'count'    => $total ? sprintf($this->language->get('text_cats_count'), $total) : ''
            );
        }

        return $cats;
    }
}
