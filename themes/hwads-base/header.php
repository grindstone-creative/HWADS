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
<a class="skip-link screen-reader-text" href="#main-content"><?php esc_html_e('Skip to content','hwads-base'); ?></a>
<header class="site-header"><div class="header-inner">
<div class="site-branding">
<?php if (has_custom_logo()) { the_custom_logo(); } else { ?>
<a class="site-title" href="<?php echo esc_url(home_url('/')); ?>"><?php bloginfo('name'); ?></a>
<?php } ?>
<?php if (get_bloginfo('description')) { ?><p class="site-description"><?php echo esc_html(get_bloginfo('description')); ?></p><?php } ?>
</div>
<?php if (has_nav_menu('primary')) { ?><nav class="site-navigation" aria-label="<?php esc_attr_e('Primary menu','hwads-base'); ?>"><?php wp_nav_menu(['theme_location'=>'primary','container'=>false,'fallback_cb'=>false,'depth'=>2]); ?></nav><?php } ?>
</div></header>
