<?php
if (!defined('ABSPATH')) { exit; }
get_header();
if (is_home() && !is_front_page()) { echo '<h1 class="archive-title">' . esc_html(single_post_title('', false)) . '</h1>'; }
if (is_archive()) { the_archive_title('<h1 class="archive-title">', '</h1>'); the_archive_description('<div class="archive-description">', '</div>'); }
if (is_search()) { echo '<h1>' . esc_html(sprintf(__('Search results for: %s', 'hivertise'), get_search_query())) . '</h1>'; }
if (have_posts()) :
    while (have_posts()) : the_post(); ?>
    <article id="post-<?php the_ID(); ?>" <?php post_class('entry'); ?>>
    <header class="entry-header"><h2 class="entry-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
    <?php if (get_post_type()==='post') : ?><p class="entry-meta"><?php echo esc_html(get_the_date()); ?> · <?php the_author_posts_link(); ?></p><?php endif; ?></header>
    <?php if (has_post_thumbnail()) : ?><a href="<?php the_permalink(); ?>" aria-label="<?php echo esc_attr(get_the_title()); ?>"><?php the_post_thumbnail('large'); ?></a><?php endif; ?>
    <div class="entry-summary"><?php if (post_password_required()) { the_content(); } else { the_excerpt(); } ?></div>
    <a href="<?php the_permalink(); ?>"><?php esc_html_e('Read more', 'hivertise'); ?><span class="screen-reader-text">: <?php the_title(); ?></span></a>
    </article>
    <?php endwhile;
    the_posts_pagination();
else : ?>
<h1><?php esc_html_e('Nothing found', 'hivertise'); ?></h1>
<p><?php esc_html_e('Try searching for what you need.', 'hivertise'); ?></p>
<?php get_search_form(); endif;
get_footer();
