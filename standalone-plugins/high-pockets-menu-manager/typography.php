<?php

defined('ABSPATH') || exit;

function hpm_font_family_allowed($family) {
    return is_string($family) && (in_array($family, ['Arial','Verdana','Georgia','Trebuchet MS','Courier New'], true)
        || preg_match('/^wpfont:[a-z0-9-]{1,180}$/D', $family));
}

function hpm_installed_fonts() {
    if (!post_type_exists('wp_font_family') || !current_user_can('edit_theme_options')) return [];
    $fonts = [];
    foreach (get_posts(['post_type' => 'wp_font_family', 'post_status' => 'publish', 'numberposts' => -1]) as $family) {
        $id = 'wpfont:' . $family->post_name;
        if (!hpm_font_family_allowed($id)) continue;
        $settings = json_decode($family->post_content, true);
        $faces = [];
        foreach (get_posts(['post_type' => 'wp_font_face', 'post_parent' => $family->ID,
            'post_status' => 'publish', 'numberposts' => -1]) as $post) {
            $face = json_decode($post->post_content, true);
            $sources = array_values(array_filter(array_map(
                fn($src) => is_string($src) ? esc_url_raw($src, ['http','https']) : '',
                (array) ($face['src'] ?? [])
            )));
            if (!$sources) continue;
            $faces[] = [
                'src' => $sources,
                'weight' => (string) ($face['fontWeight'] ?? '400'),
                'style' => (string) ($face['fontStyle'] ?? 'normal'),
                'unicodeRange' => (string) ($face['unicodeRange'] ?? 'U+0-10FFFF'),
            ];
        }
        if ($faces) $fonts[$id] = ['label' => $settings['name'] ?? $family->post_title, 'faces' => $faces];
    }
    return $fonts;
}

function hpm_font_style($style, $partial = false) {
    if (!is_array($style)) throw new InvalidArgumentException('Invalid typography settings.');
    $clean = [];
    if (array_key_exists('family', $style)) {
        if (!hpm_font_family_allowed($style['family'])) throw new InvalidArgumentException('Invalid font family.');
        $clean['family'] = $style['family'];
    }
    foreach (['size' => [6, 48], 'lineSpacing' => [-4, 24], 'letterSpacing' => [-2, 8]] as $key => [$min, $max]) {
        if (!array_key_exists($key, $style)) continue;
        $value = $style[$key];
        if ((!is_int($value) && !is_float($value)) || $value < $min || $value > $max) {
            throw new InvalidArgumentException('Invalid font size or spacing.');
        }
        $clean[$key] = $value;
    }
    if ($partial && array_key_exists('color', $style)) {
        $color = $style['color'];
        if (!is_string($color) || strlen($color) !== 7 || !sanitize_hex_color($color)) {
            throw new InvalidArgumentException('Invalid section text color.');
        }
        $clean['color'] = $color;
    }
    return $clean;
}
