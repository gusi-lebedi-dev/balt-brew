<?php
/**
 * ACF fields for the home page editor.
 */

if (!defined('ABSPATH')) {
    exit;
}

function baltic_design_copy(string $key): string
{
    static $copy;
    if ($copy === null) {
        $copy = json_decode(file_get_contents(__DIR__ . '/design-copy.json'), true) ?: [];
    }
    return (string) ($copy[$key] ?? '');
}

add_action('acf/init', 'baltic_register_home_acf');
add_action('init', 'baltic_register_home_acf', 20);

/**
 * Show the same initial menu in the editor and on the site until it is first saved.
 * Repeater load values use subfield keys; get_field() later formats them by name.
 */
add_filter('acf/load_value/key=field_baltic_header_menu_items', static function ($value, $post_id, array $field) {
    if (!in_array((string) $post_id, ['option', 'options'], true)
        || get_option('options_header_menu_items', null) !== null) {
        return $value;
    }

    $keys = [];
    foreach ((array) ($field['sub_fields'] ?? []) as $sub_field) {
        if (!empty($sub_field['name']) && !empty($sub_field['key'])) {
            $keys[$sub_field['name']] = $sub_field['key'];
        }
    }
    if (!isset($keys['label'], $keys['url'])) {
        return $value;
    }

    $rows = [];
    foreach (baltic_nav_header_default_menu_items() as $item) {
        $rows[] = [
            $keys['label'] => $item['label'],
            $keys['url'] => $item['url'],
        ];
    }

    return $rows;
}, 10, 3);

foreach (baltic_nav_home_anchor_defaults() as $anchor_section => $default_anchor) {
    add_filter('acf/validate_value/key=field_baltic_anchor_' . $anchor_section, static function ($valid, $value) use ($anchor_section, $default_anchor) {
        if ($valid !== true) {
            return $valid;
        }

        $anchor = ltrim(trim((string) $value), '#');
        if ($anchor !== '' && !preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $anchor)) {
            return 'Используйте латинские буквы, цифры, дефис или подчёркивание; первый символ — буква.';
        }
        $anchor = $anchor !== '' ? $anchor : $default_anchor;
        $submitted = isset($_POST['acf']) && is_array($_POST['acf']) ? wp_unslash($_POST['acf']) : [];

        foreach (baltic_nav_home_anchor_defaults() as $other_section => $other_default) {
            if ($other_section === $anchor_section) {
                continue;
            }
            $key = 'field_baltic_anchor_' . $other_section;
            $other_value = array_key_exists($key, $submitted)
                ? $submitted[$key]
                : baltic_option('anchor_' . $other_section, $other_default);
            $other_anchor = baltic_nav_home_anchor_normalize($other_value, $other_default);
            if ($anchor === $other_anchor) {
                return 'Этот якорь уже указан для другого блока главной.';
            }
        }

        return true;
    }, 10, 2);
}
function baltic_register_home_acf(): void
{
    static $registered = false;

    if ($registered) {
        return;
    }

    if (!function_exists('acf_add_options_page') || !function_exists('acf_add_local_field_group')) {
        return;
    }

    $registered = true;

    acf_add_options_page([
        'page_title' => 'Хедер',
        'menu_title' => 'Хедер',
        'menu_slug'  => 'baltic-header',
        'capability' => 'edit_theme_options',
        'redirect'   => false,
        'position'   => 20,
        'icon_url'   => 'dashicons-menu',
    ]);

    acf_add_options_page([
        'page_title' => 'Футер',
        'menu_title' => 'Футер',
        'menu_slug'  => 'baltic-home',
        'capability' => 'edit_theme_options',
        'redirect'   => false,
        'position'   => 21,
        'icon_url'   => 'dashicons-editor-kitchensink',
    ]);

    $fields = [
        [
            'key' => 'field_baltic_tab_hero',
            'label' => 'Первый экран',
            'name' => '',
            'type' => 'tab',
            'placement' => 'top',
        ],
        baltic_acf_hide_section_field('hero'),
        baltic_acf_anchor_field('hero'),
        baltic_acf_file_field('hero_desktop_intro', 'Видео для компьютера: начало', 'mp4,webm'),
        baltic_acf_file_field('hero_desktop_loop', 'Видео для компьютера: повтор', 'mp4,webm'),
        baltic_acf_file_field('hero_mobile_intro', 'Видео для телефона: начало', 'mp4,webm'),
        baltic_acf_file_field('hero_mobile_loop', 'Видео для телефона: повтор', 'mp4,webm'),

        [
            'key' => 'field_baltic_tab_products',
            'label' => 'Ассортимент',
            'name' => '',
            'type' => 'tab',
            'placement' => 'top',
        ],
        baltic_acf_hide_section_field('products'),
        baltic_acf_anchor_field('products'),
        [
            'key' => 'field_baltic_product_items',
            'label' => 'Товары',
            'name' => 'product_items',
            'type' => 'repeater',
            'instructions' => 'Добавляйте позиции ассортимента в том порядке, в котором они должны идти в карусели.',
            'layout' => 'block',
            'button_label' => 'Добавить товар',
            'min' => 1,
            'collapsed' => 'field_baltic_product_item_title',
            'sub_fields' => [
                [
                    'key' => 'field_baltic_product_item_title',
                    'label' => 'Название',
                    'name' => 'title',
                    'type' => 'text',
                    'wrapper' => ['width' => '50'],
                ],
                [
                    'key' => 'field_baltic_product_item_modifier',
                    'label' => 'Оформление сцены',
                    'name' => 'modifier',
                    'type' => 'select',
                    'instructions' => 'Определяет фон, напиток и отражение из макета. Ниже можно заменить изображения для этой позиции.',
                    'choices' => array_map(static function (array $scene): string {
                        return $scene['label'];
                    }, baltic_product_panorama_scenes()),
                    'default_value' => 'product1',
                    'wrapper' => ['width' => '50'],
                ],
                [
                    'key' => 'field_baltic_product_item_reflection',
                    'label' => 'Отражение на полу',
                    'name' => 'reflection',
                    'type' => 'select',
                    'choices' => [
                        'scene' => 'Как в макете',
                        'show' => 'Показывать',
                        'hide' => 'Скрыть',
                    ],
                    'default_value' => 'scene',
                ],
                [
                    'key' => 'field_baltic_product_item_description',
                    'label' => 'Описание',
                    'name' => 'description',
                    'type' => 'textarea',
                    'rows' => 5,
                    'new_lines' => '',
                ],
                [
                    'key' => 'field_baltic_product_item_alcohol',
                    'label' => 'Алкоголь',
                    'name' => 'alcohol',
                    'type' => 'text',
                    'wrapper' => ['width' => '33'],
                ],
                [
                    'key' => 'field_baltic_product_item_density',
                    'label' => 'Плотность',
                    'name' => 'density',
                    'type' => 'text',
                    'wrapper' => ['width' => '33'],
                ],
                [
                    'key' => 'field_baltic_product_item_ibu',
                    'label' => 'IBU',
                    'name' => 'ibu',
                    'type' => 'text',
                    'wrapper' => ['width' => '34'],
                ],
                [
                    'key' => 'field_baltic_product_item_background',
                    'label' => 'Фон слайда',
                    'name' => 'background',
                    'type' => 'image',
                    'return_format' => 'url',
                    'preview_size' => 'medium',
                    'wrapper' => ['width' => '50'],
                ],
                [
                    'key' => 'field_baltic_product_item_bottle',
                    'label' => 'Бутылка',
                    'name' => 'bottle',
                    'type' => 'image',
                    'return_format' => 'url',
                    'preview_size' => 'medium',
                    'wrapper' => ['width' => '50'],
                ],
            ],
        ],

        [
            'key' => 'field_baltic_tab_about',
            'label' => 'О бренде',
            'name' => '',
            'type' => 'tab',
            'placement' => 'top',
        ],
        baltic_acf_hide_section_field('about'),
        baltic_acf_anchor_field('about'),
        baltic_acf_text_field('about_title', 'Заголовок блока', 'о нас'),
        baltic_acf_image_field('about_background', 'Фон блока (компьютер)', 'Рекомендуемый размер: 1765 × 891 px. Если изображение не выбрано, используется встроенный фон.'),
        baltic_acf_image_field('about_background_mobile', 'Фон блока (телефон)', 'Рекомендуемый размер: 460 × 560 px. Если изображение не выбрано, используется встроенный фон.'),
        [
            'key' => 'field_baltic_about_tabs',
            'label' => 'Вкладки блока',
            'name' => 'about_tabs',
            'type' => 'repeater',
            'instructions' => 'Редактируйте содержимое вкладок. Стандартные вкладки выводятся в порядке: «Концепция», «История», «Пивовары», «Пивоварни»; дополнительные — после них. Чекбокс «Скрыть вкладку» убирает её с сайта, сохраняя содержимое. Отметьте одну вкладку как активную после загрузки; если отмечено несколько, используется первая видимая.',
            'layout' => 'block',
            'button_label' => 'Добавить вкладку',
            'min' => 0,
            'max' => 0,
            'collapsed' => 'field_baltic_about_tab_label',
            'sub_fields' => [
                [
                    'key' => 'field_baltic_about_tab_hidden',
                    'label' => 'Скрыть вкладку',
                    'name' => 'hidden',
                    'type' => 'true_false',
                    'message' => 'Не показывать эту вкладку на сайте',
                    'default_value' => 0,
                ],
                [
                    'key' => 'field_baltic_about_tab_initially_active',
                    'label' => 'Активная вкладка после загрузки',
                    'name' => 'initially_active',
                    'type' => 'true_false',
                    'message' => 'Показывать эту вкладку активной после загрузки страницы',
                    'default_value' => 0,
                ],
                [
                    'key' => 'field_baltic_about_tab_kind',
                    'label' => 'Тип вкладки',
                    'name' => 'kind',
                    'type' => 'select',
                    'instructions' => 'Тип определяет поведение вкладки. Таймлайн доступен только для типа «История».',
                    'choices' => [
                        'concept' => 'Концепция',
                        'history' => 'История с таймлайном',
                        'brewers' => 'Пивовары',
                        'breweries' => 'Пивоварни',
                        'custom' => 'Обычная вкладка',
                    ],
                    'default_value' => 'custom',
                    'return_format' => 'value',
                    'wrapper' => ['width' => '25'],
                ],
                [
                    'key' => 'field_baltic_about_tab_label',
                    'label' => 'Название вкладки',
                    'name' => 'label',
                    'type' => 'text',
                    'wrapper' => ['width' => '35'],
                ],
                [
                    'key' => 'field_baltic_about_tab_heading',
                    'label' => 'Заголовок текста',
                    'name' => 'heading',
                    'type' => 'text',
                    'wrapper' => ['width' => '40'],
                ],
                [
                    'key' => 'field_baltic_about_tab_text',
                    'label' => 'Текст вкладки',
                    'name' => 'text',
                    'type' => 'wysiwyg',
                    'instructions' => 'Можно выделять текст жирным и курсивом, а также вставлять изображения между абзацами через кнопку «Добавить медиафайл».',
                    'toolbar' => 'full',
                    'media_upload' => 1,
                    'delay' => 1,
                ],
                [
                    'key' => 'field_baltic_about_tab_active_timeline_item',
                    'label' => 'Активное событие по умолчанию',
                    'name' => 'active_timeline_item',
                    'type' => 'number',
                    'instructions' => 'Укажите номер события из списка ниже: 1, 2, 3 и так далее.',
                    'default_value' => 1,
                    'min' => 1,
                    'step' => 1,
                    'wrapper' => ['width' => '50'],
                    'conditional_logic' => [[[
                        'field' => 'field_baltic_about_tab_kind',
                        'operator' => '==',
                        'value' => 'history',
                    ]]],
                ],
                [
                    'key' => 'field_baltic_about_tab_timeline',
                    'label' => 'События таймлайна',
                    'name' => 'timeline_items',
                    'type' => 'repeater',
                    'instructions' => 'Каждое событие может иметь свой большой текст. При выборе даты на сайте этот заголовок и текст подставятся в основной блок.',
                    'layout' => 'block',
                    'button_label' => 'Добавить событие',
                    'min' => 0,
                    'collapsed' => 'field_baltic_about_timeline_heading',
                    'conditional_logic' => [[[
                        'field' => 'field_baltic_about_tab_kind',
                        'operator' => '==',
                        'value' => 'history',
                    ]]],
                    'sub_fields' => [
                        [
                            'key' => 'field_baltic_about_timeline_year',
                            'label' => 'Год',
                            'name' => 'year',
                            'type' => 'text',
                            'wrapper' => ['width' => '25'],
                        ],
                        [
                            'key' => 'field_baltic_about_timeline_month',
                            'label' => 'Месяц',
                            'name' => 'month',
                            'type' => 'text',
                            'wrapper' => ['width' => '25'],
                        ],
                        [
                            'key' => 'field_baltic_about_timeline_heading',
                            'label' => 'Заголовок события',
                            'name' => 'heading',
                            'type' => 'text',
                            'wrapper' => ['width' => '50'],
                        ],
                        [
                            'key' => 'field_baltic_about_timeline_text',
                            'label' => 'Большой текст события',
                            'name' => 'text',
                            'type' => 'wysiwyg',
                            'instructions' => 'Можно выделять текст жирным и курсивом, а также вставлять изображения между абзацами через кнопку «Добавить медиафайл».',
                            'toolbar' => 'full',
                            'media_upload' => 1,
                            'delay' => 1,
                        ],
                    ],
                ],
            ],
        ],

        [
            'key' => 'field_baltic_tab_news',
            'label' => 'Блок новостей',
            'name' => '',
            'type' => 'tab',
            'placement' => 'top',
        ],
        baltic_acf_hide_section_field('news'),
        baltic_acf_anchor_field('news'),
        [
            'key' => 'field_baltic_news_admin_hint',
            'label' => 'Содержание новостей',
            'name' => '',
            'type' => 'message',
            'message' => 'Добавление и редактирование новостей находится в отдельном разделе «Новости» в левом меню. На главной автоматически показываются до трёх последних опубликованных новостей.',
        ],
        baltic_acf_text_field('news_title', 'Название секции', 'новости'),
        baltic_acf_text_field('news_all_label', 'Текст ссылки на все новости', 'Все новости'),
        baltic_acf_image_field('news_background', 'Фон блока (компьютер)', 'Рекомендуемая ширина: 1920 px. Пустое поле оставляет встроенный фон, подходящий под количество новостей.'),
        baltic_acf_image_field('news_background_mobile', 'Фон блока (телефон)', 'Рекомендуемая ширина: 460 px. Пустое поле оставляет встроенный фон, подходящий под количество новостей.'),

        [
            'key' => 'field_baltic_tab_video',
            'label' => 'Видео',
            'name' => '',
            'type' => 'tab',
            'placement' => 'top',
        ],
        baltic_acf_hide_section_field('video'),
        baltic_acf_anchor_field('video'),
        baltic_acf_image_field('video_background', 'Фон блока (компьютер)', 'Рекомендуемый размер: 1535 × 1024 px. Если изображение не выбрано, используется встроенный фон.'),
        baltic_acf_image_field('video_background_mobile', 'Фон блока (телефон)', 'Рекомендуемый размер: 375 × 566 px. Если изображение не выбрано, используется встроенный фон.'),
        baltic_acf_text_field('video_title', 'Название видео', 'Название видео'),
        baltic_acf_url_field(
            'video_iframe_src',
            'Ссылка на видео для iframe',
            'https://vk.com/video_ext.php?oid=-206889227&id=456240392&hash=fbe8cad821c65ff9&hd=3',
            'Вставьте только адрес из атрибута src, а не весь HTML-код iframe. Ссылки vkvideo.ru автоматически открываются через совместимый с мобильными устройствами домен vk.com.'
        ),
        baltic_acf_textarea_field('video_description', 'Описание', baltic_design_copy('video_description'), 4),

        [
            'key' => 'field_baltic_tab_author',
            'label' => 'Слово автора',
            'name' => '',
            'type' => 'tab',
            'placement' => 'top',
        ],
        baltic_acf_hide_section_field('author'),
        baltic_acf_anchor_field('author'),
        baltic_acf_image_field('author_background', 'Фон блока (компьютер)', 'Рекомендуемая ширина: 1920 px. Если изображение не выбрано, используется встроенный фон.'),
        baltic_acf_image_field('author_background_mobile', 'Фон блока (телефон)', 'Рекомендуемая ширина: 460 px. Если изображение не выбрано, используется встроенный фон.'),
        baltic_acf_text_field('author_title', 'Название секции', 'Слово автора'),
        baltic_acf_text_field('author_all_label', 'Текст ссылки на все записи', 'Все записи'),
        [
            'key' => 'field_baltic_author_admin_hint',
            'label' => 'Публикации автора',
            'name' => '',
            'type' => 'message',
            'message' => 'Добавляйте публикации в разделе «Записи». На главной автоматически показываются до трёх последних опубликованных записей. Поля ниже служат запасным текстом, если записей пока нет.',
        ],
        baltic_acf_text_field('author_heading', 'Заголовок', 'С ДНЁМ ГОРОДА, КАЛИНИНГРАД'),
        baltic_acf_textarea_field('author_text', 'Текст', baltic_design_copy('author_text'), 8),
    ];

    $header_fields = [
        [
            'key' => 'field_baltic_hide_header',
            'label' => 'Скрыть хедер',
            'name' => 'hide_header',
            'type' => 'true_false',
            'instructions' => 'Скрывает навигационную шапку на всех страницах сайта.',
            'message' => 'Не показывать хедер на сайте',
            'default_value' => 0,
            'ui' => 1,
        ],
        baltic_acf_image_field('header_logo', 'Логотип хедера', 'Загруженный логотип используется на компьютере и телефоне. Если поле пустое, остаются встроенные версии логотипа.'),
        [
            'key' => 'field_baltic_header_menu_items',
            'label' => 'Пункты меню',
            'name' => 'header_menu_items',
            'type' => 'repeater',
            'instructions' => 'Добавьте до шести ссылок в нужном порядке. При нечётном количестве дополнительный пункт будет слева от логотипа. Если список ещё не сохранён, используются исходные ссылки.',
            'layout' => 'row',
            'button_label' => 'Добавить пункт',
            'min' => 0,
            'max' => 6,
            'collapsed' => 'field_baltic_header_menu_label',
            'sub_fields' => [
                [
                    'key' => 'field_baltic_header_menu_label',
                    'label' => 'Название пункта',
                    'name' => 'label',
                    'type' => 'text',
                    'wrapper' => ['width' => '40'],
                ],
                [
                    'key' => 'field_baltic_header_menu_url',
                    'label' => 'Ссылка',
                    'name' => 'url',
                    'type' => 'text',
                    'instructions' => 'Допустимы якорь #about, путь /news/ или полный адрес https://example.com/.',
                    'wrapper' => ['width' => '60'],
                ],
            ],
        ],
    ];

    $footer_fields = [
        baltic_acf_image_field('footer_logo', 'Логотип футера'),
        baltic_acf_url_field('footer_vk_url', 'Ссылка VK', 'https://vk.ru/baltikabrew'),
        baltic_acf_text_field('footer_phone', 'Телефон', '8 (800) 700 28 80'),
        baltic_acf_text_field('footer_phone_href', 'Телефон для ссылки', '+78007002880', 'Только цифры и плюс: +78007002880'),
        baltic_acf_text_field('footer_phone_subtitle', 'Подпись телефона', 'Бесплатно по всей России'),
        baltic_acf_text_field('footer_company', 'Юридическое название', 'ООО «ПИВОВАРЕННАЯ КОМПАНИЯ «БАЛТИКА»'),
        baltic_acf_text_field('footer_feedback_label', 'Текст кнопки обратной связи', 'Оставить обращение'),
        [
            'key' => 'field_baltic_feedback_recipient_notice',
            'label' => 'Получатель обращений',
            'name' => '',
            'type' => 'message',
            'message' => 'Заявки из формы отправляются на <strong>bsite.robot@dialogforce.tech</strong>.',
        ],
        baltic_acf_file_field('personal_pdf', 'PDF: персональные данные', 'pdf'),
        baltic_acf_file_field('cookie_pdf', 'PDF: cookie', 'pdf'),
        baltic_acf_textarea_field('cookie_text', 'Текст cookie-баннера', 'Мы используем файлы cookie, чтобы сайт работал лучше.', 3),
        baltic_acf_text_field('cookie_button', 'Кнопка cookie-баннера', 'ПРИНЯТЬ'),
    ];

    acf_add_local_field_group([
        'key' => 'group_baltic_home',
        'title' => 'Редактирование главной страницы',
        'fields' => $fields,
        'location' => [[[
            'param' => 'page_type',
            'operator' => '==',
            'value' => 'front_page',
        ]]],
        'menu_order' => 0,
        'position' => 'normal',
        'style' => 'seamless',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ]);

    acf_add_local_field_group([
        'key' => 'group_baltic_header',
        'title' => 'Хедер',
        'fields' => $header_fields,
        'location' => [[[
            'param' => 'options_page',
            'operator' => '==',
            'value' => 'baltic-header',
        ]]],
        'menu_order' => 0,
        'position' => 'normal',
        'style' => 'seamless',
        'label_placement' => 'top',
        'active' => true,
    ]);

    acf_add_local_field_group([
        'key' => 'group_baltic_footer',
        'title' => 'Футер',
        'fields' => $footer_fields,
        'location' => [[[
            'param' => 'options_page',
            'operator' => '==',
            'value' => 'baltic-home',
        ]]],
        'menu_order' => 0,
        'position' => 'normal',
        'style' => 'seamless',
        'label_placement' => 'top',
        'active' => true,
    ]);

    baltic_migrate_home_fields($fields);
    baltic_migrate_panorama_products();
    baltic_migrate_alcohol_free_product();
    baltic_migrate_about_tab_kinds();
}

add_action('admin_enqueue_scripts', static function (string $hook): void {
    $front_page_id = (int) get_option('page_on_front');
    $is_front_page_editor = $front_page_id > 0
        && in_array($hook, ['post.php', 'post-new.php'], true)
        && isset($_GET['post']) && (int) $_GET['post'] === $front_page_id;

    if (!in_array($hook, ['toplevel_page_baltic-home', 'toplevel_page_baltic-header'], true) && !$is_front_page_editor) {
        return;
    }

    wp_add_inline_style('acf-global', '
        .acf-field[data-type="tab"] .acf-tab-wrap { margin-top: 8px; }
        .acf-postbox.seamless > .acf-fields { border: 0; }
        .acf-field-tab .acf-tab-group li a {
            border-radius: 8px 8px 0 0;
            font-weight: 600;
        }
        .acf-field-accordion .acf-accordion-title {
            background: #f7f3ea;
            border-radius: 8px;
        }
        .acf-field-accordion .acf-accordion-title label {
            font-size: 15px;
        }
        .acf-fields > .acf-field {
            padding: 18px 20px;
        }
        .acf-field .description {
            color: #6b6254;
        }
    ');
});

const BALTIC_PRODUCT_PLACEHOLDER_STATS = [
    'alcohol' => '5,3 %',
    'density' => '12,7 %',
    'ibu' => '23',
];

function baltic_acf_products(): array
{
    $products = [
        [
            'label' => 'Продукт 1: Анти-лагер Кёльш',
            'title' => 'Анти-лагер Кёльш',
            'description' => 'Кёльш - гибридный стиль: светлый эль с солодовым вкусом, фруктовой сладостью и мягкими пшеничными полутонами.',
            'modifier' => 'product1',
        ],
        [
            'label' => 'Анти-лагер безалкогольный',
            'title' => 'Анти-лагер безалкогольный',
            'description' => 'Безалкогольный кёльш.',
            'modifier' => 'kolsch_zero',
            'alcohol' => '0,0 %',
            'density' => '',
            'ibu' => '',
        ],
        [
            'label' => 'Продукт 2: Техно IPA',
            'title' => 'Техно IPA',
            'description' => 'IPA с ярким хвойно-цитрусовым ароматом и выразительной хмелевой горечью.',
            'modifier' => 'product2',
            'alcohol' => '6,0 %',
            'density' => '14,0 %',
            'ibu' => '45',
        ],
        [
            'label' => 'Продукт 3: Аэронавт Бланш',
            'title' => 'Аэронавт Бланш',
            'description' => 'Пшеничный напиток с освежающим цитрусово-кориандровым профилем.',
            'modifier' => 'product4',
            'density' => '11,8 %',
            'ibu' => '9,5',
        ],
        [
            'label' => 'Продукт 4: Заводной Крик',
            'title' => 'Заводной Крик',
            'description' => 'Ягодный ламбик с насыщенным характером и выразительной кислинкой.',
            'modifier' => 'product3',
            'alcohol' => '5,1 %',
            'density' => '14,5 %',
            'ibu' => '11',
        ],
        [
            'label' => 'Продукт 5: Пневмо-сидр',
            'title' => 'Пневмо-сидр<br> Полусухой',
            'description' => baltic_design_copy('cider_description'),
            'modifier' => 'cider',
            'alcohol' => '5,5 %',
        ],
    ];

    $placeholder = 'Попробуйте изысканный пшеничный напиток, доведённый до совершенства в нашей лаборатории. Мы взяли за основу проверенный временем подход к стилю «Бланш» и вывернули тумблер на полную мощность. Пышный, как облако, и освежающий, как дуновение цитрусово-кориандрового вихря.';
    $scenes = baltic_product_panorama_scenes();

    foreach ([
        'blond' => ['description' => 'Светлый эль.', 'alcohol' => '8,7 %', 'density' => '14,7 %', 'ibu' => '12'],
        'bruin' => ['description' => 'Тёмный эль.', 'alcohol' => '6,5 %', 'density' => '14,7 %', 'ibu' => '18'],
        'stout' => ['description' => $placeholder],
        'helles' => ['description' => $placeholder],
    ] as $modifier => $content) {
        $products[] = $content + [
            'label' => $scenes[$modifier]['label'],
            'title' => $scenes[$modifier]['label'],
            'modifier' => $modifier,
        ];
    }

    foreach ($products as &$product) {
        $product += BALTIC_PRODUCT_PLACEHOLDER_STATS;
        $asset = $scenes[$product['modifier']]['asset'];
        $product['background'] = baltic_product_panorama_asset($asset . '-scene');
        $product['bottle'] = baltic_product_panorama_asset($asset . '-drink');
    }
    unset($product);

    return $products;
}

function baltic_home_products(): array
{
    $front_page_id = (int) get_option('page_on_front');
    $rows = [];

    if (function_exists('get_field') && $front_page_id > 0) {
        $rows = get_field('product_items', $front_page_id) ?: [];
    }

    if (!$rows && function_exists('get_field')) {
        $rows = get_field('product_items', 'option') ?: [];
    }

    $defaults = baltic_acf_products();
    $defaults_by_scene = array_column($defaults, null, 'modifier');
    $scenes = baltic_product_panorama_scenes();
    $products = [];

    foreach (array_values($rows ?: $defaults) as $index => $row) {
        $modifier = $row['modifier'] ?? $defaults[$index % count($defaults)]['modifier'];
        if (!isset($scenes[$modifier])) {
            $modifier = 'product1';
        }

        $default = $defaults_by_scene[$modifier];
        $scene = $scenes[$modifier];
        $reflection = $row['reflection'] ?? 'scene';
        if ($reflection === 'hide') {
            unset($scene['reflection']);
        } elseif ($reflection === 'show' && !isset($scene['reflection'])) {
            $scene['reflection'] = [$scene['drink'][1] + $scene['drink'][2] - 8, .5, 'normal'];
        }

        // The stock art is mirrored as in the design. Uploaded images retain their orientation.
        if (!empty($row['background'])) {
            unset($scene['flip']);
        }

        $products[] = [
            'title' => $row['title'] ?? $default['title'],
            'description' => $row['description'] ?? $default['description'],
            'alcohol' => $row['alcohol'] ?? $default['alcohol'],
            'density' => $row['density'] ?? $default['density'],
            'ibu' => $row['ibu'] ?? $default['ibu'],
            'scene' => $scene,
            'background' => baltic_product_media_url($row['background'] ?? '', $default['background']),
            'bottle' => baltic_product_media_url($row['bottle'] ?? '', $default['bottle']),
        ];
    }

    return $products;
}

function baltic_acf_about_tabs(): array
{
    $concept_text = 'В нашей пивоваренной лаборатории многолетний опыт соединяется с технологическим прогрессом и щепоткой пивоваренного волшебства. При помощи магических машин мы довели рецептурные формулы до совершенства. Так, в союзе мастерства и волшебства рождается вкус Балтики Brew.' . "\n" . 'Это магия пива. Это Балтика Brew.';

    return [
        [
            'label' => 'Концепция',
            'kind' => 'concept',
            'heading' => 'Концепция пивоварни',
            'text' => $concept_text,
            'initially_active' => true,
            'active_timeline_item' => 1,
            'timeline_items' => [],
        ],
        [
            'label' => 'История',
            'kind' => 'history',
            'heading' => baltic_design_copy('history_heading'),
            'text' => baltic_design_copy('history_text'),
            'initially_active' => false,
            'active_timeline_item' => 4,
            'timeline_items' => array_map(static function (array $date): array {
                return [
                    'year' => $date[0],
                    'month' => $date[1],
                    'heading' => baltic_design_copy('history_heading'),
                    'text' => baltic_design_copy('history_text'),
                ];
            }, [['2010', 'декабрь'], ['2011', 'май'], ['2011', 'июнь'], ['2011', 'декабрь'], ['2012', 'апрель'], ['2012', 'август']]),
        ],
        [
            'label' => 'Пивовары',
            'kind' => 'brewers',
            'heading' => 'Пивовары',
            'text' => 'Расскажите о команде пивоваров, их опыте, подходе к рецептурам и авторском взгляде на линейку Балтики Brew.',
            'initially_active' => false,
            'active_timeline_item' => 1,
            'timeline_items' => [],
        ],
        [
            'label' => 'Пивоварни',
            'kind' => 'breweries',
            'heading' => 'Наши пивоварни',
            'text' => 'Добавьте описание пивоварен, производственных площадок и особенностей технологического процесса.',
            'initially_active' => false,
            'active_timeline_item' => 1,
            'timeline_items' => [],
        ],
    ];
}

/**
 * Render both legacy plain text and ACF editor markup in About panels.
 */
function baltic_about_content_html(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    if (!preg_match('/<\s*(?:p|div|figure|ul|ol|blockquote|h[1-6])\b/i', $text)) {
        $text = wpautop($text);
    }

    // KSES strips responsive image attributes added by ACF. Regenerate them
    // from attachment metadata after sanitizing, preserving the display size.
    return wp_filter_content_tags(wp_kses_post($text), 'baltic_about_content');
}

function baltic_home_about_tabs(): array
{
    $front_page_id = (int) get_option('page_on_front');
    $rows = null;

    if (function_exists('get_field') && $front_page_id > 0 && metadata_exists('post', $front_page_id, 'about_tabs')) {
        $rows = get_field('about_tabs', $front_page_id) ?: [];
    }

    if ($rows === null && function_exists('get_field') && get_option('options_about_tabs', null) !== null) {
        $rows = get_field('about_tabs', 'option') ?: [];
    }

    if ($rows === null) {
        $rows = baltic_acf_about_tabs();
    }

    $tabs = [];
    $label_aliases = [
        'Наши пивовары' => 'Пивовары',
        'Наши пивоварни' => 'Пивоварни',
    ];

    foreach ($rows as $row) {
        if (!is_array($row) || !empty($row['hidden'])) {
            continue;
        }

        $label = trim((string) ($row['label'] ?? ''));
        $label = $label_aliases[$label] ?? $label;
        $kind_from_label = [
            'Концепция' => 'concept',
            'История' => 'history',
            'Пивовары' => 'brewers',
            'Пивоварни' => 'breweries',
        ][$label] ?? 'custom';
        $kind = (string) ($row['kind'] ?? '');
        if (
            !in_array($kind, ['concept', 'history', 'brewers', 'breweries', 'custom'], true)
            || ($kind === 'custom' && $kind_from_label !== 'custom')
        ) {
            $kind = $kind_from_label;
        }

        $events = [];
        $event_rows = $kind === 'history' ? ($row['timeline_items'] ?? []) : [];

        foreach ((array) $event_rows as $event) {
            if (!is_array($event)) {
                continue;
            }
            $events[] = [
                'year' => (string) ($event['year'] ?? ''),
                'month' => (string) ($event['month'] ?? ''),
                'heading' => (string) ($event['heading'] ?? ''),
                'text' => (string) ($event['text'] ?? ''),
            ];
        }

        $active_timeline_item = max(1, (int) ($row['active_timeline_item'] ?? 1));
        if ($events) {
            $active_timeline_item = min($active_timeline_item, count($events));
        }

        $tabs[] = [
            'label' => $label,
            'kind' => $kind,
            'heading' => (string) ($row['heading'] ?? ''),
            'text' => (string) ($row['text'] ?? ''),
            'initially_active' => !empty($row['initially_active']),
            'active_timeline_item' => $active_timeline_item,
            'timeline_items' => $events,
        ];
    }

    $tab_order = ['concept' => 0, 'history' => 1, 'brewers' => 2, 'breweries' => 3, 'custom' => 4];
    usort($tabs, static function (array $left, array $right) use ($tab_order): int {
        return ($tab_order[$left['kind']] ?? 4) <=> ($tab_order[$right['kind']] ?? 4);
    });

    $active_tab_index = array_search(true, array_column($tabs, 'initially_active'), true);
    $active_tab_index = $active_tab_index === false ? 0 : $active_tab_index;

    foreach ($tabs as $tab_index => &$tab) {
        $tab['initially_active'] = $tab_index === $active_tab_index;
    }
    unset($tab);

    return $tabs;
}

function baltic_product_media_url($value, string $fallback_path): string
{
    if (is_array($value)) {
        $value = $value['url'] ?? '';
    }

    if ($value) {
        return esc_url((string) $value);
    }

    return esc_url(baltic_asset($fallback_path));
}

function baltic_product_default(int $number, string $key): string
{
    $products = baltic_acf_products();
    $index = $number - 1;

    if (!isset($products[$index][$key])) {
        return '';
    }

    return (string) $products[$index][$key];
}

/**
 * Copy fields from the old options screen to the actual front page once.
 * Existing page values, including intentionally empty values, always win.
 */
function baltic_migrate_home_fields(array $fields): void
{
    $front_page_id = (int) get_option('page_on_front');
    if ($front_page_id <= 0 || get_option('baltic_front_page_acf_migrated_' . $front_page_id)) {
        return;
    }

    foreach ($fields as $field) {
        $name = $field['name'] ?? '';
        if ($name === '' || metadata_exists('post', $front_page_id, $name)) {
            continue;
        }

        if (get_option('options_' . $name, null) !== null) {
            update_field($field['key'], get_field($field['key'], 'option', false), $front_page_id);
        } elseif ($name === 'product_items') {
            update_field($field['key'], baltic_default_product_rows(), $front_page_id);
        } elseif ($name === 'about_tabs') {
            update_field($field['key'], baltic_acf_about_tabs(), $front_page_id);
        }
    }

    update_option('baltic_front_page_acf_migrated_' . $front_page_id, 1, false);
}

/**
 * Add stable behavior types to About rows created before the field existed.
 */
function baltic_migrate_about_tab_kinds(): void
{
    $front_page_id = (int) get_option('page_on_front');
    $migration_key = 'baltic_about_tab_kinds_migrated_1_' . $front_page_id;

    if ($front_page_id <= 0 || get_option($migration_key)) {
        return;
    }

    $rows = get_field('about_tabs', $front_page_id);
    if (!is_array($rows) || !$rows) {
        return;
    }

    $kind_by_label = [
        'Концепция' => 'concept',
        'История' => 'history',
        'Пивовары' => 'brewers',
        'Наши пивовары' => 'brewers',
        'Пивоварни' => 'breweries',
        'Наши пивоварни' => 'breweries',
    ];
    $valid_kinds = ['concept', 'history', 'brewers', 'breweries', 'custom'];
    $changed = false;

    foreach ($rows as $row_index => &$row) {
        if (!is_array($row)) {
            continue;
        }

        $kind = (string) ($row['kind'] ?? '');
        $kind_was_saved = metadata_exists('post', $front_page_id, 'about_tabs_' . $row_index . '_kind');
        if ($kind_was_saved && in_array($kind, $valid_kinds, true)) {
            continue;
        }

        $label = trim((string) ($row['label'] ?? ''));
        $row['kind'] = $kind_by_label[$label] ?? 'custom';
        $changed = true;
    }
    unset($row);

    if ($changed) {
        update_field('field_baltic_about_tabs', $rows, $front_page_id);
    }

    update_option($migration_key, 1, false);
}

/**
 * Add the new scenes and replace the old shared stats on unedited product rows.
 */
function baltic_migrate_panorama_products(): void
{
    $page_id = (int) get_option('page_on_front');
    $migration_key = 'baltic_panorama_products_v1_' . $page_id;

    if ($page_id <= 0 || get_option($migration_key)) {
        return;
    }

    $field_key = 'field_baltic_product_items';
    $modifier_key = 'field_baltic_product_item_modifier';
    $rows = get_field($field_key, $page_id, false);
    $defaults = baltic_default_product_rows();
    $changed = false;

    if (!$rows) {
        $rows = $defaults;
        $changed = true;
    } else {
        $defaults_by_scene = array_column($defaults, null, 'modifier');
        $old_stats = [];
        foreach (BALTIC_PRODUCT_PLACEHOLDER_STATS as $stat => $value) {
            $old_stats['field_baltic_product_item_' . $stat] = $value;
        }
        foreach ($rows as &$row) {
            $default = $defaults_by_scene[$row[$modifier_key] ?? ''] ?? null;
            if (!$default || ($row['field_baltic_product_item_title'] ?? '') !== $default['title']
                || !empty($row['field_baltic_product_item_bottle'])
                || array_intersect_key($row, $old_stats) != $old_stats) {
                continue;
            }
            foreach (BALTIC_PRODUCT_PLACEHOLDER_STATS as $stat => $value) {
                if ($default[$stat] !== $value) {
                    $row['field_baltic_product_item_' . $stat] = $default[$stat];
                    $changed = true;
                }
            }
        }
        unset($row);

        $modifiers = array_column($rows, $modifier_key);
        foreach (array_slice($defaults, 5) as $row) {
            if (!in_array($row['modifier'], $modifiers, true)) {
                $rows[] = $row;
                $changed = true;
            }
        }
    }

    if (!$changed || update_field($field_key, $rows, $page_id)) {
        update_option($migration_key, 1, false);
    }
}

/** Add the alcohol-free scene once, immediately after the original Kolsch. */
function baltic_migrate_alcohol_free_product(): void
{
    $page_id = (int) get_option('page_on_front');
    $migration_key = 'baltic_alcohol_free_product_v1_' . $page_id;
    if ($page_id <= 0 || get_option($migration_key)) {
        return;
    }

    $field = 'field_baltic_product_items';
    $modifier = 'field_baltic_product_item_modifier';
    $rows = get_field($field, $page_id, false) ?: [];
    $modifiers = array_column($rows, $modifier);
    if (in_array('kolsch_zero', $modifiers, true)) {
        update_option($migration_key, 1, false);
        return;
    }

    $defaults = array_column(baltic_default_product_rows(), null, 'modifier');
    $kolsch_index = array_search('product1', $modifiers, true);
    $position = $kolsch_index === false ? count($rows) : $kolsch_index + 1;
    array_splice($rows, $position, 0, [$defaults['kolsch_zero']]);
    if (update_field($field, $rows, $page_id)) {
        update_option($migration_key, 1, false);
    }
}

function baltic_default_product_rows(): array
{
    return array_map(static function (array $product): array {
        return [
            'title' => $product['title'],
            'description' => $product['description'],
            'alcohol' => $product['alcohol'],
            'density' => $product['density'],
            'ibu' => $product['ibu'],
            'modifier' => $product['modifier'],
            'background' => '',
            'bottle' => '',
        ];
    }, baltic_acf_products());
}

function baltic_acf_anchor_field(string $section): array
{
    $default = baltic_nav_home_anchor_defaults()[$section] ?? '';

    return [
        'key' => 'field_baltic_anchor_' . $section,
        'label' => 'Якорь блока',
        'name' => 'anchor_' . $section,
        'type' => 'text',
        'instructions' => 'Уникальное имя для ссылки на этот блок: латинские буквы, цифры, дефис и подчёркивание. Можно писать с # или без него, например #' . $default . '.',
        'default_value' => $default,
        'placeholder' => $default,
        'wrapper' => ['width' => '50'],
    ];
}

function baltic_acf_hide_section_field(string $section): array
{
    return [
        'key' => 'field_baltic_hide_' . $section,
        'label' => 'Скрыть с главной страницы',
        'name' => 'hide_' . $section,
        'type' => 'true_false',
        'message' => 'Не показывать эту секцию на главной',
        'default_value' => 0,
    ];
}

function baltic_acf_text_field(string $name, string $label, string $default = '', string $instructions = ''): array
{
    return [
        'key' => 'field_baltic_' . $name,
        'label' => $label,
        'name' => $name,
        'type' => 'text',
        'instructions' => $instructions,
        'default_value' => $default,
        'wrapper' => ['width' => '50'],
    ];
}

function baltic_acf_textarea_field(string $name, string $label, string $default = '', int $rows = 4): array
{
    return [
        'key' => 'field_baltic_' . $name,
        'label' => $label,
        'name' => $name,
        'type' => 'textarea',
        'default_value' => $default,
        'rows' => $rows,
        'new_lines' => 'br',
    ];
}

function baltic_acf_url_field(string $name, string $label, string $default = '', string $instructions = ''): array
{
    return [
        'key' => 'field_baltic_' . $name,
        'label' => $label,
        'name' => $name,
        'type' => 'url',
        'instructions' => $instructions,
        'default_value' => $default,
        'wrapper' => ['width' => '50'],
    ];
}

function baltic_acf_image_field(string $name, string $label, string $instructions = ''): array
{
    return [
        'key' => 'field_baltic_' . $name,
        'label' => $label,
        'name' => $name,
        'type' => 'image',
        'instructions' => $instructions,
        'return_format' => 'url',
        'preview_size' => 'medium',
        'library' => 'all',
        'wrapper' => ['width' => '50'],
    ];
}

function baltic_acf_file_field(string $name, string $label, string $mime_types = ''): array
{
    return [
        'key' => 'field_baltic_' . $name,
        'label' => $label,
        'name' => $name,
        'type' => 'file',
        'mime_types' => $mime_types,
        'return_format' => 'url',
        'library' => 'all',
        'wrapper' => ['width' => '50'],
    ];
}
