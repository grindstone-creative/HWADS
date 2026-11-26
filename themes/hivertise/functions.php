<?php
if (!defined('ABSPATH')) { exit; }
function hivertise_setup() {
    load_theme_textdomain('hivertise', get_template_directory() . '/languages');
    foreach (['title-tag', 'automatic-feed-links', 'post-thumbnails', 'responsive-embeds', 'align-wide', 'editor-styles', 'wp-block-styles'] as $feature) { add_theme_support($feature); }
    add_theme_support('custom-logo', ['height'=>80, 'width'=>240, 'flex-height'=>true, 'flex-width'=>true]);
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script', 'navigation-widgets']);
    add_editor_style('style.css');
    register_nav_menus(['primary'=>__('Primary menu', 'hivertise'), 'footer'=>__('Footer menu', 'hivertise')]);
    if (!isset($GLOBALS['content_width'])) { $GLOBALS['content_width']=1120; }
}
add_action('after_setup_theme', 'hivertise_setup');
function hivertise_assets() {
    wp_enqueue_style('hivertise', get_stylesheet_uri(), [], wp_get_theme()->get('Version'));
    if (is_singular() && comments_open() && get_option('thread_comments')) { wp_enqueue_script('comment-reply'); }
}
add_action('wp_enqueue_scripts', 'hivertise_assets');
