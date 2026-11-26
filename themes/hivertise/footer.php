<?php if (!defined('ABSPATH')) { exit; } ?>
</main>
<footer class="site-footer">
<div class="site-width footer-inner">
<p>&copy; <?php echo esc_html(wp_date('Y')); ?> <?php echo esc_html(get_bloginfo('name')); ?>. <?php esc_html_e('All rights reserved.', 'hivertise'); ?></p>
<?php if (has_nav_menu('footer')) : ?>
<nav aria-label="<?php esc_attr_e('Footer menu', 'hivertise'); ?>"><?php wp_nav_menu(['theme_location'=>'footer', 'container'=>false, 'fallback_cb'=>false, 'depth'=>1]); ?></nav>
<?php endif; ?>
</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
