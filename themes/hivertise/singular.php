<?php
if (!defined('ABSPATH')) { exit; }
get_header();
while (have_posts()) : the_post(); ?>
<article id="post-<?php the_ID(); ?>" <?php post_class('entry entry-single'); ?>>
<header class="entry-header">
<h1 class="entry-title"><?php the_title(); ?></h1>
<?php if (get_post_type()==='post') : ?><p class="entry-meta"><?php echo esc_html(get_the_date()); ?> · <?php the_author_posts_link(); ?></p><?php endif; ?>
</header>
<?php if (has_post_thumbnail()) { the_post_thumbnail('large', ['class'=>'featured-image']); } ?>
<div class="entry-content">
<?php the_content(); wp_link_pages(['before'=>'<nav class="page-links" aria-label="'.esc_attr__('Page sections', 'hivertise').'">', 'after'=>'</nav>']); ?>
</div>
<?php if (get_post_type()==='post' && !post_password_required()) : ?><footer class="entry-footer"><?php the_category(', '); the_tags('<p>', ', ', '</p>'); ?></footer><?php endif; ?>
<?php edit_post_link(__('Edit', 'hivertise')); ?>
</article>
<?php
if (get_post_type()==='post') { the_post_navigation(); }
if (comments_open() || get_comments_number()) { comments_template(); }
endwhile;
get_footer();
