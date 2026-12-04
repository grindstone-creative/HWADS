<?php
/**
 * Plugin Name: High Pockets Menu Manager
 * Description: Visual menu editing, fixed print and TV layouts, and published revisions.
 * Version: 0.10.6
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit;

const HPM_STATE = 'hpm_menu_state_v1';
const HPM_PAGE_DEFAULTS = 'hpm_page_defaults';

require_once __DIR__ . '/pages.php';
require_once __DIR__ . '/transfer.php';
require_once __DIR__ . '/typography.php';

register_activation_hook(__FILE__, function () {
    if (get_option(HPM_STATE, false) !== false) {
        return;
    }
    $seed = json_decode(file_get_contents(__DIR__ . '/assets/seed.json'), true, 512, JSON_THROW_ON_ERROR);
    $seed['version'] = 1;
    add_option(HPM_STATE, $seed, '', false);
});

const HPM_POST = 'hpm_menu';

add_action('init', function () {
    register_post_type(HPM_POST, [
        'labels' => ['name' => 'Menus', 'singular_name' => 'Menu', 'add_new_item' => 'Add Menu', 'edit_item' => 'Edit Menu'],
        'show_ui' => true, 'public' => false, 'menu_icon' => 'dashicons-food',
        'supports' => ['title', 'author'], 'map_meta_cap' => false,
        'capabilities' => array_fill_keys(['edit_post', 'read_post', 'delete_post', 'edit_posts',
            'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
            'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts',
            'create_posts'], 'manage_options'),
    ]);
});

function hpm_editor_url($menu = '', $mode = '') {
    return add_query_arg(array_filter(['page' => 'hpm-menu-manager', 'menu' => $menu, 'mode' => $mode]), admin_url('admin.php'));
}

function hpm_menu_post($id) {
    $post = get_page_by_path($id, OBJECT, HPM_POST);
    if ($post) return $post;
    $matches = get_posts(['post_type' => HPM_POST, 'post_status' => 'trash', 'numberposts' => 1,
        'meta_key' => '_hpm_menu_id', 'meta_value' => $id]);
    return $matches[0] ?? null;
}

function hpm_sync_posts($state) {
    foreach ($state['menus'] ?? [] as $menu) {
        $post = hpm_menu_post($menu['id']);
        if ($post && $post->post_status === 'trash') continue;
        $revision = ($state['history'][$menu['id']] ?? []);
        $last = end($revision);
        $status = $last ? 'publish' : 'draft';
        if ($post && $post->post_status === $status && $post->post_title === $menu['name']
            && get_post_meta($post->ID, '_hpm_last_revision', true) === ($last['id'] ?? '')) continue;
        $data = ['post_type' => HPM_POST, 'post_name' => $menu['id'], 'post_title' => $menu['name'], 'post_status' => $status];
        if ($post) {
            $data['ID'] = $post->ID;
            $data['post_author'] = $post->post_author;
        }
        if ($last) {
            $date = new DateTimeImmutable($last['at']);
            $data['post_date'] = $date->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
            $data['post_date_gmt'] = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        $postId = wp_insert_post(wp_slash($data), true);
        if (!is_wp_error($postId) && $postId) {
            update_post_meta($postId, '_hpm_menu_id', $menu['id']);
            update_post_meta($postId, '_hpm_last_revision', $last['id'] ?? '');
        }
    }
}

add_action('load-edit.php', function () {
    if (get_current_screen()->post_type === HPM_POST && hpm_can_manage()) {
        hpm_sync_posts(hpm_upgrade(maybe_unserialize(hpm_raw_state())));
    }
});

add_action('load-post-new.php', function () {
    if (get_current_screen()->post_type === HPM_POST && hpm_can_manage()) {
        wp_safe_redirect(hpm_editor_url('', 'new'));
        exit;
    }
});

add_action('load-post.php', function () {
    if (!hpm_can_manage() || ($_REQUEST['action'] ?? '') !== 'edit') return;
    $post = get_post(absint($_GET['post'] ?? 0));
    if ($post && $post->post_type === HPM_POST && $post->post_status !== 'trash') {
        wp_safe_redirect(hpm_editor_url($post->post_name));
        exit;
    }
});

function hpm_public_url($id, $format) {
    return add_query_arg(['hpm_menu' => $id, 'hpm_format' => $format], home_url('/'));
}

add_filter('post_row_actions', function ($actions, $post) {
    if ($post->post_type !== HPM_POST) return $actions;
    unset($actions['inline hide-if-no-js'], $actions['delete']);
    if ($post->post_status !== 'trash') {
        $actions['hpm_export'] = '<a href="' . esc_url(hpm_export_url($post->post_name)) . '">Export menu</a>';
        $actions['duplicate'] = '<a href="' . esc_url(hpm_editor_url($post->post_name, 'duplicate')) . '">Duplicate</a>';
        if ($post->post_status === 'publish') {
            $actions['view'] = '<a href="' . esc_url(hpm_public_url($post->post_name, 'pdf')) . '">View</a>';
        }
    }
    return $actions;
}, 10, 2);

add_filter('manage_hpm_menu_posts_columns', function ($columns) {
    $date = $columns['date'];
    unset($columns['date']);
    return $columns + ['hpm_preview' => 'Preview', 'date' => $date];
});
add_action('manage_hpm_menu_posts_custom_column', function ($column, $postId) {
    $post = get_post($postId);
    if ($column === 'hpm_preview' && $post->post_status === 'publish') {
        $url = hpm_public_url($post->post_name, 'png');
        echo '<a href="' . esc_url($url) . '"><img loading="lazy" alt="Published TV menu" width="100" src="' . esc_url($url) . '"></a>';
    } elseif ($column === 'hpm_preview') {
        echo '—';
    }
}, 10, 2);

add_filter('pre_delete_post', function ($delete, $post) {
    return $post->post_type === HPM_POST ? false : $delete;
}, 10, 2);
add_filter('bulk_actions-edit-hpm_menu', function ($actions) {
    unset($actions['edit'], $actions['delete']);
    return $actions;
});
add_filter('wp_untrash_post_status', function ($new, $postId, $previous) {
    return get_post_type($postId) === HPM_POST ? $previous : $new;
}, 10, 3);

function hpm_page_defaults() {
    $saved=get_option(HPM_PAGE_DEFAULTS,[]);$saved=is_array($saved)?$saved:[];
    return ['width'=>min(32767,max(1,absint($saved['width']??1920))),'height'=>min(32767,max(1,absint($saved['height']??1080))),
        'fontSize'=>min(144,max(1,absint($saved['fontSize']??28))),'inset'=>min(2000,max(0,absint($saved['inset']??24)))];
}
add_action('admin_init',function(){
    register_setting('hpm_page_settings',HPM_PAGE_DEFAULTS,['type'=>'array','sanitize_callback'=>function($input){$d=is_array($input)?$input:[];$width=absint($d['width']??1920);$height=absint($d['height']??1080);$font=absint($d['fontSize']??28);$inset=absint($d['inset']??24);if(!$width||!$height||$width>32767||$height>32767||$width*$height>16000000||!$font||$font>144||$inset>2000)add_settings_error(HPM_PAGE_DEFAULTS,'invalid','Use positive page dimensions up to 16 million pixels, a font size from 1–144, and inset up to 2,000 pixels.');return ['width'=>min(32767,max(1,$width)),'height'=>min(32767,max(1,$height)),'fontSize'=>min(144,max(1,$font)),'inset'=>min(2000,max(0,$inset))];}]);
    add_settings_section('hpm_page_defaults_section','New page defaults',function(){echo '<p>These defaults apply when creating a Custom page. Existing page sizes and layouts are not changed.</p>';},'hpm-menu-page-settings');
    foreach(['width'=>'Custom page width (pixels)','height'=>'Custom page height (pixels)','fontSize'=>'Starting text size (pixels)','inset'=>'Starting page inset (pixels)'] as $key=>$label)add_settings_field('hpm_page_'.$key,$label,function()use($key){$d=hpm_page_defaults();printf('<input type="number" min="%s" max="%s" step="1" name="%s[%s]" value="%d" class="small-text">',$key==='inset'?0:1,$key==='fontSize'?144:($key==='inset'?2000:32767),esc_attr(HPM_PAGE_DEFAULTS),esc_attr($key),$d[$key]);},'hpm-menu-page-settings','hpm_page_defaults_section');
});

add_action('admin_menu', function () {
    $hook = add_menu_page('Menu Manager', 'Menu Manager', 'manage_options', 'hpm-menu-manager', function () {
        echo '<div class="wrap hpm"><h1>Menu Manager</h1><div id="hpm-app">Loading menu…</div></div>';
    }, 'dashicons-food');
    add_submenu_page('hpm-menu-manager','Menu Manager Settings','Settings','manage_options','hpm-menu-page-settings',function(){echo '<div class="wrap"><h1>Menu Manager Settings</h1><form action="options.php" method="post">';settings_fields('hpm_page_settings');do_settings_sections('hpm-menu-page-settings');submit_button('Save settings');echo '</form></div>';});
    add_action('load-' . $hook, function () {
        wp_enqueue_media();
        wp_enqueue_style('hpm', plugins_url('assets/admin.css', __FILE__), [], '0.10.6');
        wp_enqueue_script('hpm-render', plugins_url('assets/render.js', __FILE__), [], '0.10.6', true);
        wp_enqueue_script('hpm-pages',plugins_url('assets/pages.js',__FILE__),['hpm-render'],'0.10.6',true);
        wp_enqueue_style('hpm-pages',plugins_url('assets/pages.css',__FILE__),[],'0.10.6');
        wp_enqueue_script('hpm-admin', plugins_url('assets/admin.js', __FILE__), ['hpm-render','hpm-pages'], '0.10.6', true);
        wp_localize_script('hpm-admin', 'hpmConfig', [
            'menu' => sanitize_key(is_string($_GET['menu'] ?? null) ? wp_unslash($_GET['menu']) : ''),
            'mode' => sanitize_key(is_string($_GET['mode'] ?? null) ? wp_unslash($_GET['mode']) : ''),
            'list' => admin_url('edit.php?post_type=' . HPM_POST),
            'editor' => hpm_editor_url(),
            'endpoint' => rest_url('hpm/v1/menu'),
            'nonce' => wp_create_nonce('wp_rest'),
            'installedFonts' => hpm_installed_fonts(),
            'logo' => plugins_url('assets/high-pockets.png', __FILE__),
            'output' => rtrim(home_url('/'), '/') . '/',
            'pageDefaults' => hpm_page_defaults(),
            'settings' => admin_url('admin.php?page=hpm-menu-page-settings'),
        ]);
    });
});

add_action('admin_head', function () {
    remove_menu_page('hpm-menu-manager');
});

add_action('rest_api_init', function () {
    register_rest_route('hpm/v1', '/menu', [
        [
            'methods' => 'GET',
            'permission_callback' => 'hpm_can_manage',
            'callback' => function () { return hpm_state_response(maybe_unserialize(hpm_raw_state())); },
        ],
        [
            'methods' => 'POST',
            'permission_callback' => 'hpm_can_manage',
            'callback' => 'hpm_save',
        ],
    ]);
});

function hpm_can_manage() {
    return current_user_can('manage_options');
}

function hpm_id($value) {
    if (!is_string($value) || !preg_match('/^[a-z][a-z0-9-]{0,63}$/D', $value)) {
        throw new InvalidArgumentException('Invalid identifier.');
    }
    return $value;
}

function hpm_text($value, $limit = 240, $required = false) {
    if (!is_string($value) || strlen($value) > $limit) {
        throw new InvalidArgumentException('A text field is missing or too long.');
    }
    if (wp_check_invalid_utf8($value) !== $value || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        throw new InvalidArgumentException('Text fields must contain valid single-line text.');
    }
    if ($required && trim($value) === '') {
        throw new InvalidArgumentException('Names cannot be empty.');
    }
    return $value;
}

function hpm_price($value) {
    if (!is_string($value) || ($value !== '' && !preg_match('/^(0|[1-9][0-9]{0,3})\.[0-9]{2}$/D', $value))) {
        throw new InvalidArgumentException('Prices must be blank or between 0.00 and 9999.99.');
    }
    return $value;
}

function hpm_list($value, $limit) {
    if (!is_array($value) || !array_is_list($value) || count($value) > $limit) {
        throw new InvalidArgumentException('A list is invalid or exceeds the plugin limit.');
    }
    return $value;
}

function hpm_upgrade_legacy($state) {
    if (isset($state['schema'])) return $state;
    foreach ($state['menus'] as &$menu) {
        $menu['items'] = [];
        $menu['categories'] = $state['categories'];
        $selection = (array) $menu['selections'];
        foreach ($state['items'] as $item) {
            if (array_key_exists($item['id'], $selection)) {
                $menu['items'][] = array_replace($item, (array) $selection[$item['id']]);
            }
        }
        $menu['categories'][] = ['id' => 'venue-info', 'name' => 'Venue Info'];
        $menu['categories'][] = ['id' => 'notice', 'name' => 'Notice'];
        $print = $menu['templates']['print'];
        $menu['venue'] = ['contact' => $print['contact'], 'website' => $print['website'], 'logo' => $print['logo']];
        $menu['notice'] = $print['footer'];
        $menu['sections'] = [];
        foreach ($print['blocks'] as $block) {
            $menu['sections'][$block['category']] = ['note' => $block['note']];
        }
        foreach ($menu['templates'] as $format => &$template) {
            $template['margins'] = array_fill_keys(['top', 'right', 'bottom', 'left'], 2);
            $existing = array_column($template['blocks'], 'category', 'category');
            foreach ($state['categories'] as $category) {
                $key = $category['id'];
                if (!isset($existing[$key])) {
                    $template['blocks'][] = ['category' => $key, 'column' => 3];
                }
            }
            array_unshift($template['blocks'], ['category' => 'venue-info', 'column' => 1]);
            $template['blocks'][] = ['category' => 'notice', 'column' => 3];
        }
        unset($template);
        unset($menu['selections']);
    }
    unset($menu, $state['items'], $state['categories']);
    $state['schema'] = 3;
    return $state;
}

function hpm_portrait_defaults($state) {
    if (!is_array($state)) return $state;
    foreach ($state['menus'] ?? [] as $index => $menu) {
        if (!isset($menu['templates']['portrait']) && isset($menu['templates']['tv'])) {
            $template=$menu['templates']['tv'];$template['mode']='column';
            foreach ($template['blocks'] as &$block) unset($block['position']);unset($block);
            $state['menus'][$index]['templates']['portrait']=$template;
        }
    }
    return $state;
}
function hpm_upgrade($state) {
    if (!is_array($state) || ($state['schema'] ?? 0) >= 4) return hpm_portrait_defaults($state);
    $state = hpm_upgrade_legacy($state);
    foreach ($state['menus'] as &$menu) {
        foreach ($menu['categories'] as &$category) {
            $category['type'] = in_array($category['id'], ['venue-info', 'notice', 'seasonings', 'sauces', 'sauces-dressings'], true)
                || in_array(strtolower($category['name']), ['seasonings', 'sauces / dressings'], true)
                ? 'info' : 'list';
        }
        unset($category);
        foreach ($menu['templates'] as $format => &$template) {
            $dimensions = $format === 'print' ? [3300, 2550] : ($format === 'portrait' ? [1080, 1920] : [1920, 1080]);
            foreach ($template['margins'] as $side => &$margin) {
                $axis = in_array($side, ['top', 'bottom'], true) ? 1 : 0;
                $margin = (int) round($margin * $dimensions[$axis] / 100);
            }
            unset($margin);
            $template['header'] = $template['accent'];
            unset($template['accent']);
            $template['image'] = ['id' => 0, 'url' => '', 'opacity' => 25, 'size' => 100, 'blend' => 'source-over'];
            $template['outline'] = ['width' => 0, 'color' => ''];
            foreach ($template['blocks'] as &$block) $block['align'] = 'left';
            unset($block);
        }
        unset($template);
    }
    unset($menu);
    $state['schema'] = 4;
    return hpm_portrait_defaults($state);
}

function hpm_draft($draft, $current) {
    $draft=hpm_portrait_defaults($draft);
    $menus = [];
    foreach (hpm_list($draft['menus'] ?? null, 100) as $menu) {
        $id = hpm_id($menu['id'] ?? null);
        if (isset($menus[$id])) throw new InvalidArgumentException('Duplicate menu ID.');
        $categories = [];
        foreach (hpm_list($menu['categories'] ?? null, 60) as $category) {
            $key = hpm_id($category['id'] ?? null);
            if (isset($categories[$key])) throw new InvalidArgumentException('Duplicate section ID.');
            $type = $category['type'] ?? 'list';
            if (!in_array($type, ['list', 'info', 'spacer'], true)) throw new InvalidArgumentException('Invalid section type.');
            $categories[$key] = ['id' => $key, 'name' => hpm_text($category['name'] ?? null, 100, true),
                'type' => in_array($key, ['venue-info','notice'], true) ? 'info' : $type];
        }
        if (!isset($categories['venue-info'], $categories['notice'])) {
            throw new InvalidArgumentException('Venue Info and Notice are required sections.');
        }
        $items = [];
        foreach (hpm_list($menu['items'] ?? null, 500) as $item) {
            $key = hpm_id($item['id'] ?? null);
            $category = hpm_id($item['category'] ?? null);
            if (isset($items[$key]) || !isset($categories[$category]) || in_array($category, ['venue-info', 'notice'], true) || $categories[$category]['type'] === 'spacer') {
                throw new InvalidArgumentException('Each item needs a unique ID and valid item section.');
            }
            $items[$key] = ['id' => $key, 'category' => $category,
                'name' => hpm_text($item['name'] ?? null, 180, true),
                'description' => hpm_text($item['description'] ?? null),
                'price' => hpm_price($item['price'] ?? null)];
        }
        $sections = [];
        foreach ($categories as $key => $category) {
            $section = $menu['sections'][$key] ?? [];
            $sections[$key] = ['note' => hpm_text($section['note'] ?? '')];
        }
        $templates = [];
        foreach (['print', 'tv', 'portrait'] as $format) {
            $template = $menu['templates'][$format] ?? [];
            $clean = [];
            foreach (['header', 'background', 'ink'] as $field) {
                $color = is_string($template[$field] ?? null) ? sanitize_hex_color($template[$field]) : null;
                if (!$color || strlen($color) !== 7) throw new InvalidArgumentException('Invalid template color.');
                $clean[$field] = $color;
            }
            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                $margin = $template['margins'][$side] ?? null;
                $max = 1000;
                if (!is_int($margin) || $margin < 0 || $margin > $max) {
                    throw new InvalidArgumentException('Enter a valid pixel margin.');
                }
                $clean['margins'][$side] = $margin;
            }
            $image = $template['image'] ?? [];
            $mediaId = $image['id'] ?? 0;
            $opacity = $image['opacity'] ?? 25;
            $size = $image['size'] ?? 100;
            $blend = $image['blend'] ?? 'source-over';
            if (!is_int($mediaId) || $mediaId < 0 || !is_int($opacity) || $opacity < 0 || $opacity > 100
                || !is_int($size) || $size < 10 || $size > 200
                || !in_array($blend, ['source-over','multiply','screen','overlay','darken','lighten','soft-light'], true)) {
                throw new InvalidArgumentException('Invalid background image settings.');
            }
            $url = $mediaId && wp_attachment_is_image($mediaId) ? wp_get_attachment_image_url($mediaId, 'full') : '';
            $clean['image'] = ['id' => $mediaId, 'url' => $url ?: '', 'opacity' => $opacity, 'size' => $size, 'blend' => $blend];
            $outline = $template['outline'] ?? [];
            $stroke = $outline['width'] ?? 0;
            $strokeColor = $outline['color'] ?? '';
            if ((!is_int($stroke) && !is_float($stroke)) || $stroke < 0 || $stroke > 3
                || !is_string($strokeColor) || ($strokeColor !== '' && (!sanitize_hex_color($strokeColor) || strlen($strokeColor) !== 7))) {
                throw new InvalidArgumentException('Invalid text outline settings.');
            }
            $clean['outline'] = ['width' => $stroke, 'color' => $strokeColor];
            $fonts = $template['fonts'] ?? [];
            $defaults = $format === 'print' ? ['heading' => 19, 'text' => 12.8, 'description' => 8.6]
                : ['heading' => 18, 'text' => 13.1, 'description' => 9.1];
            foreach ($defaults as $role => $defaultSize) {
                $clean['fonts'][$role] = hpm_font_style($fonts[$role] ?? []) +
                    ['family' => 'Arial', 'size' => $defaultSize, 'lineSpacing' => 0, 'letterSpacing' => 0];
            }
            $descriptionColor = $template['descriptionColor'] ?? '';
            if (!is_string($descriptionColor) || ($descriptionColor !== ''
                && (!sanitize_hex_color($descriptionColor) || strlen($descriptionColor) !== 7))) {
                throw new InvalidArgumentException('Invalid description color.');
            }
            $clean['descriptionColor'] = $descriptionColor;
            $mode = $template['mode'] ?? 'column';
            if (!in_array($mode, ['column','freeform'], true)) {
                throw new InvalidArgumentException('Invalid output layout mode.');
            }
            $clean['mode'] = $mode;
            $clean['snap'] = (bool) ($template['snap'] ?? true);

            $logoHeight = $template['venueLogoHeight'] ?? ($format === 'print' ? 111 : 55.5);
            if ((!is_int($logoHeight) && !is_float($logoHeight)) || $logoHeight < 1 || $logoHeight > 1000) {
                throw new InvalidArgumentException('Venue logo height must be between 1 and 1,000 px.');
            }
            $clean['venueLogoHeight'] = $logoHeight;
            $title = $template['venueTitle'] ?? [];
            $titleFamily = $title['family'] ?? '';
            $titleSize = $title['size'] ?? null;
            $titleColor = $title['color'] ?? '';
            $titleCase = $title['case'] ?? 'as-entered';
            if (($titleFamily !== '' && !hpm_font_family_allowed($titleFamily))
                || ($titleSize !== null && ((!is_int($titleSize) && !is_float($titleSize)) || $titleSize < 6 || $titleSize > 48))
                || !is_string($titleColor) || ($titleColor !== '' && (!sanitize_hex_color($titleColor) || strlen($titleColor) !== 7))
                || !in_array($titleCase, ['as-entered', 'uppercase', 'lowercase'], true)) {
                throw new InvalidArgumentException('Invalid venue name formatting.');
            }
            $clean['venueTitle'] = ['show' => (bool) ($title['show'] ?? true), 'family' => $titleFamily,
                'size' => $titleSize, 'color' => $titleColor, 'case' => $titleCase,
                'bold' => (bool) ($title['bold'] ?? true), 'italic' => (bool) ($title['italic'] ?? false)];

            $blocks = [];
            foreach (hpm_list($template['blocks'] ?? null, 60) as $block) {
                $key = hpm_id($block['category'] ?? null);
                $column = $block['column'] ?? null;
                if (!isset($categories[$key]) || isset($blocks[$key]) || !in_array($column, [1, 2, 3], true)) {
                    throw new InvalidArgumentException('Invalid section position.');
                }
                $align = $block['align'] ?? 'left';
                if (!in_array($align, ['left','center','right'], true)) throw new InvalidArgumentException('Invalid section alignment.');
                $blocks[$key] = ['category' => $key, 'column' => $column, 'align' => $align];
                if (in_array($key, ['venue-info','notice'], true)) {
                    $blocks[$key]['hidden'] = !empty($block['hidden']);
                }
                foreach (['heading','text','description'] as $role) {
                    if (isset($block['fonts'][$role])) {
                        $override = hpm_font_style($block['fonts'][$role], true);
                        if ($override) $blocks[$key]['fonts'][$role] = $override;
                    }
                }

                if (isset($block['position'])) {
                    $dimensions = $format === 'print' ? [3300, 2550] : ($format === 'portrait' ? [1080, 1920] : [1920, 1080]);
                    $limits = ['x' => [0, $dimensions[0]], 'y' => [0, $dimensions[1]], 'width' => [40, $dimensions[0]]];
                    foreach ($limits as $axis => [$minimum, $maximum]) {
                        $value = $block['position'][$axis] ?? null;
                        if (!is_int($value) || $value < $minimum || $value > $maximum) {
                            throw new InvalidArgumentException('Invalid freeform position or width.');
                        }
                        $blocks[$key]['position'][$axis] = $value;
                    }
                }

                if ($categories[$key]['type'] === 'spacer') {
                    $height = $block['spacerHeight'] ?? 0;
                    if (!is_int($height) || $height < 0 || $height > 1000) {
                        throw new InvalidArgumentException('Enter a spacer height from 0 to 1,000 px.');
                    }
                    $blocks[$key]['spacerHeight'] = $height;
                }

            }
            $content = array_filter($categories, fn($category) => $category['type'] !== 'spacer');
            if (array_diff_key($content, $blocks)) {
                throw new InvalidArgumentException('Place each section on both outputs.');
            }
            $clean['blocks'] = array_values($blocks);
            $templates[$format] = $clean;
        }
        $menus[$id] = ['id' => $id, 'name' => hpm_text($menu['name'] ?? null, 100, true),
            'categories' => array_values($categories), 'items' => array_values($items), 'sections' => $sections,
            'pages'=>hpm_pages_draft($menu['pages']??(array_column($current['menus'],null,'id')[$id]['pages']??[]),$categories),
            'templates' => $templates,
            'venue' => ['contact' => hpm_text($menu['venue']['contact'] ?? null),
                'website' => hpm_text($menu['venue']['website'] ?? null), 'logo' => !empty($menu['venue']['logo'])],
            'notice' => hpm_text($menu['notice'] ?? null)];
    }
    foreach ($current['menus'] as $menu) {
        if (!isset($menus[$menu['id']])) throw new InvalidArgumentException('Existing menu IDs are permanent.');
    }
    return ['schema' => 4, 'version' => $current['version'] + 1,
        'menus' => array_values($menus), 'history' => $current['history']];
}

function hpm_snapshot($menu) {
    if (!$menu['items']) throw new InvalidArgumentException('Add at least one menu item to publish.');
    foreach ($menu['templates'] as $format => $template) {
        if ($template['image']['id'] && $template['image']['opacity'] && !$template['image']['url']) {
            throw new InvalidArgumentException(strtoupper($format) . ': choose an available background image.');
        }

    }
    unset($menu['id']);
    return $menu;
}

function hpm_image($encoded, $width, $height, $type) {
    if (!is_string($encoded) || strlen($encoded) > 12000000) {
        throw new InvalidArgumentException('The rendered output exceeds the upload limit.');
    }
    $bytes = base64_decode($encoded, true);
    $info = $bytes === false ? false : @getimagesizefromstring($bytes);
    if (!$info || $info[0] !== $width || $info[1] !== $height || $info[2] !== $type
        || ($type === IMAGETYPE_JPEG && ($info['channels'] ?? null) !== 3)) {
        throw new InvalidArgumentException('The rendered image has an invalid format or size.');
    }
    return $bytes;
}

function hpm_pdf($jpeg,$width=3300,$height=2550,$point_width=792,$point_height=612) {
    $drawing = "q\n$point_width 0 0 $point_height 0 0 cm\n/Menu Do\nQ\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '. $point_width.' '.$point_height .'] /Resources << /XObject << /Menu 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /XObject /Subtype /Image /Width '.$width.' /Height '.$height.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '
            . strlen($jpeg) . " >>\nstream\n" . $jpeg . "\nendstream",
        '<< /Length ' . strlen($drawing) . " >>\nstream\n" . $drawing . 'endstream',
    ];
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = ["0000000000 65535 f \n"];
    foreach ($objects as $index => $object) {
        $offsets[] = sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref = strlen($pdf);
    return $pdf . "xref\n0 6\n" . implode('', $offsets) . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

function hpm_raw_state() {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", HPM_STATE));
}

function hpm_next_revision($state) {
    $prefix = 'rev' . wp_date('mdY');
    $sequence = 0;
    foreach ($state['history'] as $history) {
        foreach ($history as $revision) {
            if (str_starts_with($revision['id'], $prefix)) {
                $sequence = max($sequence, (int) substr($revision['id'], -2));
            }
        }
    }
    return $sequence < 99 ? $prefix . sprintf('%02d', $sequence + 1) : null;
}

function hpm_state_response($state) {
    if (!is_array($state)) {
        return new WP_Error('hpm_state', 'Menu Manager could not find its saved data.', ['status' => 500]);
    }
    $state = hpm_upgrade($state);
    $state['nextRevision'] = hpm_next_revision($state);
    return rest_ensure_response($state);
}

function hpm_commit_state($state, $raw) {
    global $wpdb;
    $changed = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
        maybe_serialize($state), HPM_STATE, $raw
    ));
    if ($changed === false) throw new RuntimeException('WordPress could not save the menu data.');
    if ($changed !== 1) return false;
    wp_cache_delete(HPM_STATE, 'options');
    return true;
}

function hpm_save(WP_REST_Request $request) {
    // Compare the same serialized value read here so simultaneous saves cannot overwrite each other.
    $raw = hpm_raw_state();
    $current = hpm_upgrade(maybe_unserialize($raw));
    $body = $request->get_json_params();
    if (!is_array($body)) {
        return new WP_Error('hpm_invalid', 'The request could not be read. Check the hosting request size limit.', ['status' => 400]);
    }
    if (!is_array($current) || ($body['version'] ?? null) !== $current['version']) {
        return new WP_Error('hpm_conflict', 'Another save changed these menus. Reload before applying your edits.', ['status' => 409]);
    }

    $files = [];
    $committed = false;
    try {
        $state = hpm_draft($body['draft'] ?? [], $current);
        if (isset($body['publish'])) {
            $id = hpm_id($body['publish']);
            $menu = array_column($state['menus'], null, 'id')[$id] ?? null;
            if (!$menu) {
                throw new InvalidArgumentException('Select a valid menu.');
            }
            $snapshot = hpm_snapshot($menu);
            $page_exports=hpm_pages_exports($menu,$body['pages']??[]);
            $png = hpm_image($body['png'] ?? null, 1920, 1080, IMAGETYPE_PNG);
            $portrait = isset($body['portrait']) ? hpm_image($body['portrait'],1080,1920,IMAGETYPE_PNG) : null;
            $jpeg = hpm_image($body['jpeg'] ?? null, 3300, 2550, IMAGETYPE_JPEG);
            $revisionId = hpm_next_revision($state);
            if (!$revisionId) {
                throw new InvalidArgumentException('The site has reached its 99-publication limit for today.');
            }
            if (($body['revision'] ?? null) !== $revisionId) {
                return new WP_Error('hpm_conflict', 'The publication date changed. Save the draft and publish again.', ['status' => 409]);
            }
            $uploads = wp_get_upload_dir();
            $folder = trailingslashit($uploads['basedir']) . 'hpm-revisions';
            if ($uploads['error'] || !wp_mkdir_p($folder)) {
                throw new RuntimeException('WordPress cannot write to the menu output directory.');
            }
            $key = $id . '-' . $revisionId . '-' . bin2hex(random_bytes(16));
            foreach (array_merge(array_filter(['pdf' => hpm_pdf($jpeg), 'png' => $png, 'portrait.png'=>$portrait],fn($v)=>$v!==null),$page_exports['files']) as $ext => $bytes) {
                $path = "$folder/$key.$ext";
                $files[] = $path;
                if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) {
                    throw new RuntimeException('A menu output could not be written.');
                }
            }
            $state['history'][$id][] = [
                'pages'=>$page_exports['metadata'],
                'outputs'=>$portrait?['landscape','portrait']:['landscape'],
                'id' => $revisionId, 'key' => $key, 'at' => wp_date(DATE_ATOM),
                'author' => wp_get_current_user()->display_name,
                'note' => hpm_text($body['note'] ?? ''),
                'snapshot' => $snapshot,
            ];
        }
        if (!hpm_commit_state($state, $raw)) {
            return new WP_Error('hpm_conflict', 'Another save changed these menus. Reload before applying your edits.', ['status' => 409]);
        }
        $committed = true;
        hpm_sync_posts($state);
        if(isset($body['publish'])) do_action('hpm_menu_published',$id,$revisionId);
        return hpm_state_response($state);
    } catch (InvalidArgumentException $error) {
        return new WP_Error('hpm_invalid', $error->getMessage(), ['status' => 422]);
    } catch (RuntimeException $error) {
        return new WP_Error('hpm_storage', $error->getMessage(), ['status' => 500]);
    } finally {
        if (!$committed) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}

/**
 * Get the latest published TV asset for a same-site integration to copy into its media.
 */
function hpm_published_tv_asset(string $menu_id, string $output='landscape'): ?array {
    if(!in_array($output,['landscape','portrait'],true))return null;
    if (sanitize_key($menu_id) !== $menu_id || $menu_id === '') {
        return null;
    }
    $post = hpm_menu_post($menu_id);
    if ($post && $post->post_status === 'trash') {
        return null;
    }
    $state = maybe_unserialize(hpm_raw_state());
    $history = $state['history'][$menu_id] ?? [];
    $revision = end($history);
    if (!$revision) {
        return null;
    }
    $uploads = wp_get_upload_dir();
    $path = trailingslashit($uploads['basedir']) . 'hpm-revisions/' . $revision['key'] . ($output==='portrait'?'.portrait.png':'.png');
    if (!is_readable($path)) {
        return null;
    }
    $dimensions=$output==='portrait'?[1080,1920]:[1920,1080];$info=@getimagesize($path);
    if(!$info||$info[0]!==$dimensions[0]||$info[1]!==$dimensions[1]||$info[2]!==IMAGETYPE_PNG)return null;
    return [
        'output'=>$output,
        'menu_id' => $menu_id,
        'revision' => $revision['id'],
        'path' => $path,
        'mime_type' => 'image/png',
        'width' => $dimensions[0],
        'height' => $dimensions[1],
    ];
}

add_action('template_redirect', function () {
    if (!isset($_GET['hpm_menu'], $_GET['hpm_format'])) {
        return;
    }
    $id = is_string($_GET['hpm_menu']) ? sanitize_key(wp_unslash($_GET['hpm_menu'])) : '';
    $format = is_string($_GET['hpm_format']) ? wp_unslash($_GET['hpm_format']) : '';
    if (!in_array($format, ['pdf', 'png','portrait'], true)) {
        status_header(404);
        exit;
    }
    $state = maybe_unserialize(hpm_raw_state());
    $post = hpm_menu_post($id);
    $history = ($post && $post->post_status === 'trash') ? [] : ($state['history'][$id] ?? []);
    $revision = end($history);
    if (isset($_GET['hpm_revision'])) {
        $wanted = is_string($_GET['hpm_revision']) ? wp_unslash($_GET['hpm_revision']) : '';
        $revision = array_column($history, null, 'id')[$wanted] ?? false;
    }
    $uploads = wp_get_upload_dir();
    $path = $revision ? trailingslashit($uploads['basedir']) . 'hpm-revisions/' . $revision['key'] . '.' . ($format==='portrait'?'portrait.png':$format) : '';
    nocache_headers();
    if (!$path || !is_readable($path)) {
        status_header(404);
        exit;
    }
    status_header(200);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($format === 'pdf' ? 'application/pdf' : 'image/png'));
    header('Content-Disposition: inline; filename="' . $id . '-' . $revision['id'] . '.' . ($format==='portrait'?'png':$format) . '"');
    header('X-Menu-Revision: ' . $revision['id']);
    header('Content-Length: ' . filesize($path));
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
        readfile($path);
    }
    exit;
}, 0);
