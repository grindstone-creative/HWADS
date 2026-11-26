<?php
/** Official WordPress tokenizer for HTML rewrite tests; not a substitute parser. */
$root=getenv('WORDPRESS_TEST_ROOT')?:'/private/tmp/hwads-wordpress-test/wordpress';
require_once $root.'/wp-includes/class-wp-token-map.php';
foreach(['class-wp-html-span.php','class-wp-html-attribute-token.php','class-wp-html-text-replacement.php','html5-named-character-references.php','class-wp-html-decoder.php','class-wp-html-tag-processor.php'] as $file)require_once $root.'/wp-includes/html-api/'.$file;
if(!class_exists('WpOrg\\Requests\\Autoload'))eval('namespace WpOrg\\Requests; class Autoload {}');
require_once $root.'/wp-includes/class-wp-http.php';
if(!function_exists('wp_kses_post')){function wp_kses_post($text){return $text;}}
if(!function_exists('wp_strip_all_tags')){function wp_strip_all_tags($text){return strip_tags($text);}}
if(!function_exists('_doing_it_wrong')){function _doing_it_wrong(...$args){throw new Exception('WP tokenizer misuse');}}
if(!function_exists('esc_url')){function esc_url($text,...$args){return htmlspecialchars($text,ENT_QUOTES);}}
if(!function_exists('wp_kses_uri_attributes')){function wp_kses_uri_attributes(){return ['href','src'];}}
