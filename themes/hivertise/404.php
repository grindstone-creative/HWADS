<?php if (!defined('ABSPATH')) { exit; } get_header(); ?>
<h1><?php esc_html_e('Page not found', 'hivertise'); ?></h1>
<p><?php esc_html_e('This page may have moved. Search below or return to the homepage.', 'hivertise'); ?></p>
<?php get_search_form(); ?>
<p><a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Back to home', 'hivertise'); ?></a></p>
<?php get_footer(); ?>
