<?php
if (!defined('ABSPATH')) { exit; }
get_header();
?>
<main id="main-content" class="site-main">
<?php if (is_search()) { ?><h1><?php printf(esc_html__('Search results for: %s','hwads-base'),esc_html(get_search_query())); ?></h1><?php } elseif (is_archive()) { the_archive_title('<h1>','</h1>'); } ?>
<?php if (have_posts()) { while (have_posts()) { the_post(); ?>
<article id="post-<?php the_ID(); ?>" <?php post_class('entry'); ?>>
<header class="entry-header">
<?php if (is_singular()) { the_title('<h1 class="entry-title">','</h1>'); } else { ?>
<h2 class="entry-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
<?php } ?>
<?php if (get_post_type()==='post') { ?><div class="entry-meta"><time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><?php echo esc_html(get_the_date()); ?></time></div><?php } ?>
</header>
<?php if (has_post_thumbnail()) { ?><div class="entry-thumbnail"><?php the_post_thumbnail('large'); ?></div><?php } ?>
<div class="entry-content"><?php if (is_singular()) { the_content();wp_link_pages(['before'=>'<nav aria-label="'.esc_attr__('Page sections','hwads-base').'">','after'=>'</nav>']); } else { the_excerpt(); } ?></div>
</article>
<?php if (is_singular() && (comments_open() || get_comments_number())) { comments_template(); } ?>
<?php } the_posts_pagination(); } else { ?>
<section class="empty-state"><h1><?php esc_html_e('Nothing found','hwads-base'); ?></h1><p><?php esc_html_e('There is no published content here yet.','hwads-base'); ?></p><?php get_search_form(); ?></section>
<?php } ?>
</main>
<?php get_footer(); ?>
