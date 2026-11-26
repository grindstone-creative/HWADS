<?php
/** Template Name: HWADS Canvas (no header or footer) */
if (!defined('ABSPATH')) { exit; }
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class('hwads-canvas'); ?>>
<?php wp_body_open(); ?>
<main id="main-content" class="canvas-content">
<?php while (have_posts()) { the_post(); ?><div <?php post_class('entry-content'); ?>><?php the_content();wp_link_pages(); ?></div><?php } ?>
</main>
<?php wp_footer(); ?>
</body></html>
