<?php if (!defined('ABSPATH')) { exit; } ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#main-content"><?php esc_html_e('Skip to content', 'hivertise'); ?></a>
<header class="site-header">
<div class="header-inner">
<div class="site-branding">
<?php if (has_custom_logo()) { the_custom_logo(); } ?>
<a class="site-title" href="<?php echo esc_url(home_url('/')); ?>"><?php bloginfo('name'); ?></a>
<?php if (get_bloginfo('description')) : ?><p class="site-description"><?php bloginfo('description'); ?></p><?php endif; ?>
</div>
<nav class="primary-navigation" aria-label="<?php esc_attr_e('Primary menu', 'hivertise'); ?>">
<?php wp_nav_menu(['theme_location'=>'primary', 'container'=>false, 'fallback_cb'=>'wp_page_menu', 'depth'=>3]); ?>
</nav>
</div>
</header>
<main id="main-content" class="site-main <?php echo is_page() ? 'site-main-full-width' : 'site-width'; ?>">
