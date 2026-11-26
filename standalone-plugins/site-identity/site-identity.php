<?php
/**
 * Plugin Name: Site Identity — Admin Footer & Login Logo
 * Description: Uses your site name in the WordPress admin footer credit and your site logo on the login screen. Works independently of Hivertise.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: site-identity
 */
if (!defined('ABSPATH')) { exit; }
final class Hivertise_Site_Identity {
    static function footer($text) {
        $replacement='<a href="'.esc_url(home_url('/')).'">'.esc_html(get_bloginfo('name')).'</a>';
        // Change only the WordPress.org credit, leaving the rest of the footer intact.
        return preg_replace_callback('~<a\b[^>]*href=[\'"]https?://(?:www\.)?wordpress\.org/?[\'"][^>]*>\s*WordPress\s*</a>~i', static function() use ($replacement) { return $replacement; }, $text);
    }
    static function hivertise_handles_logo() {
        return false !== has_action('login_enqueue_scripts', ['HPADS_Public_Device', 'logo']);
    }
    static function logo() {
        if (self::hivertise_handles_logo()) { return; }
        $logo=wp_get_attachment_image_url((int)get_theme_mod('custom_logo'), 'full');
        if (!$logo) { $logo=get_site_icon_url(192); }
        if (!$logo) { return; }
        // JSON encodes a quoted CSS URL; HTML escaping prevents style-tag injection.
        $url=wp_json_encode(esc_url_raw($logo), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        echo '<style id="site-identity-login-logo">body.login h1 a{background-image:url('.$url.');background-size:contain;background-position:center;background-repeat:no-repeat;width:260px;max-width:100%;height:100px}</style>';
    }
    static function login_url($url) { return self::hivertise_handles_logo() ? $url : home_url('/'); }
    static function login_text($text) { return self::hivertise_handles_logo() ? $text : get_bloginfo('name'); }
}
add_filter('admin_footer_text', ['Hivertise_Site_Identity', 'footer'], 100);
add_action('login_enqueue_scripts', ['Hivertise_Site_Identity', 'logo'], 100);
add_filter('login_headerurl', ['Hivertise_Site_Identity', 'login_url'], 100);
add_filter('login_headertext', ['Hivertise_Site_Identity', 'login_text'], 100);
