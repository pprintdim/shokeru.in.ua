<?php
class ControllerExtensionModuleBenefits extends Controller {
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
        $this->load->model('tool/image');

        $data = [];

        $language_id = $this->config->get('config_language_id');

        // Заголовок та опис модуля
        $content_settings = $setting['benefits_content'][$language_id] ?? [];
        $data['title'] = $this->parseBannerText($content_settings['title'] ?? '');
        $data['description'] = html_entity_decode($content_settings['description'] ?? '', ENT_QUOTES, 'UTF-8');

        // Пункти Benefits
        $items = $setting['benefits'][$language_id] ?? [];
        $data['items'] = [];
        // іконка пункту — за ключовими словами назви (uk/ru/en), інакше по колу з набору; лише внутрішні контури (lucide, 24×24)
        $icons = [
            'shield'  => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
            'truck'   => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
            'percent' => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m15 9-6 6"/><path d="M9 9h.01"/><path d="M15 15h.01"/>',
            'repeat'  => '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>',
            'camera'  => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/>',
            'clock'   => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
            'bolt'    => '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
            'support' => '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/>'
        ];
        $rules = [
            'shield'  => '~гарант|guarant|warrant~iu',
            'truck'   => '~доставк|deliver|shipping~iu',
            'percent' => '~знижк|скидк|discount~iu',
            'repeat'  => '~тест|обмін|обмен|test|return~iu',
            'camera'  => '~відповідн|соответств|match|accura|фото~iu',
            'clock'   => '~оформлен|швидк|быстр|fast|quick~iu',
            'support' => '~підтримк|поддержк|support|консульт~iu',
            'bolt'    => '~актуальн|електрошок|электрошок|stun~iu'
        ];
        $cycle = array_keys($icons);

        $num = 0;
        foreach ($items as $item) {
            $num ++;
            $icon = $cycle[($num - 1) % count($cycle)];

            foreach ($rules as $key => $re) {
                if (preg_match($re, (string)($item['title'] ?? ''))) { $icon = $key; break; }
            }

            $data['items'][] = [
                // pathLength="1" — щоб анімація «домальовування» (stroke-dash) була однакова для будь-якої форми
                'icon'       => preg_replace('~<(path|circle|polyline)\b~', '<$1 pathLength="1"', $icons[$icon]),
                'icon_key'   => $icon,
                'title'      => $item['title'] ?? '',
                'descr'      => html_entity_decode($item['description'] ?? '', ENT_QUOTES, 'UTF-8'),
                'order'      => sprintf('%02d', $num)
            ];
        }

        // Додатковий контент модуля (якщо є)
        $data['content'] = [];
        if (!empty($content_settings['items']) && is_array($content_settings['items'])) {
            foreach ($content_settings['items'] as $item) {
                if (!is_array($item) || empty($item['image'])) continue;
                $data['content'][] = [
                    'content'    => html_entity_decode($item['content'] ?? '', ENT_QUOTES, 'UTF-8'),
                    'full_thumb' => 'image/' . $item['image'],
                    'thumb'      => $this->model_tool_image->resize($item['image'], 600, 400),
                ];
            }
        }

        // Статус модуля
        $data['status'] = $setting['status'] ?? 1;

        // розряд по скролу: стилі й логіка секції
        $v = function ($f) { return $f . '?v=' . (int)@filemtime(DIR_ROOT . $f); };
        $this->document->addStyle($v('catalog/view/css/adv.css'));
        $this->document->addScript($v('catalog/view/js/adv.js'));

        return $this->load->view('extension/module/benefits', $data);
    }
}