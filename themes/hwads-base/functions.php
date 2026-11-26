<?php
if (!defined('ABSPATH')) { exit; }
function hwads_base_setup() {
    load_theme_textdomain('hwads-base',get_template_directory().'/languages');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('custom-logo',['height'=>90,'width'=>240,'flex-height'=>true,'flex-width'=>true]);
    add_theme_support('html5',['search-form','comment-form','comment-list','gallery','caption','style','script']);
    add_theme_support('automatic-feed-links');
    add_theme_support('responsive-embeds');
    add_theme_support('align-wide');
    add_theme_support('editor-styles');
    add_editor_style('style.css');
    register_nav_menus(['primary'=>__('Primary menu','hwads-base')]);
    if (!isset($GLOBALS['content_width'])) { $GLOBALS['content_width']=1120; }
}
add_action('after_setup_theme','hwads_base_setup');
function hwads_base_styles() {
    wp_enqueue_style('hwads-base',get_stylesheet_uri(),[],wp_get_theme()->get('Version'));
    if (is_singular() && comments_open() && get_option('thread_comments')) { wp_enqueue_script('comment-reply'); }
}
add_action('wp_enqueue_scripts','hwads_base_styles');
