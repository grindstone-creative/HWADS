<?php
if (!defined('ABSPATH') || post_password_required()) { return; }
?>
<section class="comments-area" aria-label="<?php esc_attr_e('Comments', 'hivertise'); ?>">
<?php if (have_comments()) : ?>
<h2><?php esc_html_e('Comments', 'hivertise'); ?></h2>
<ol class="comment-list"><?php wp_list_comments(['style'=>'ol', 'short_ping'=>true, 'avatar_size'=>48]); ?></ol>
<?php the_comments_pagination(); endif;
if (!comments_open() && get_comments_number()) { echo '<p>'.esc_html__('Comments are closed.', 'hivertise').'</p>'; }
comment_form(); ?>
</section>
