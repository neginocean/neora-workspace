<?php
/**
 * Neora Studio — Single Article Template.
 *
 * Reusable editorial reading layout for Insights & WordPress posts.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_insights_url = neora_child_get_page_url_by_template( 'page-templates/template-neora-insights.php', '/insights/' );
if ( get_option( 'page_for_posts' ) ) {
	$ns_insights_url = (string) get_permalink( (int) get_option( 'page_for_posts' ) );
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-article" tabindex="-1">
	<?php
	while ( have_posts() ) :
		the_post();
		$ns_pid   = (int) get_the_ID();
		$ns_cats  = get_the_category( $ns_pid );
		$ns_cname = ( is_array( $ns_cats ) && ! empty( $ns_cats[0]->name ) ) ? (string) $ns_cats[0]->name : __( 'Insights', 'neora-studio' );
		$ns_meta  = sprintf(
			'%s · %d %s',
			(string) get_the_date(),
			neora_child_estimate_reading_time( $ns_pid ),
			__( 'min read', 'neora-studio' )
		);

		echo neora_theme_render_component(
			'child/page-hero',
			[
				'eyebrow'    => strtoupper( $ns_cname ),
				'title'      => esc_html( (string) get_the_title() ),
				'copy'       => has_excerpt() ? (string) get_the_excerpt() : '',
				'back_label' => __( 'All Insights', 'neora-studio' ),
				'back_href'  => $ns_insights_url,
				'meta_label' => $ns_meta,
			]
		);
		?>

		<article id="post-<?php the_ID(); ?>" <?php post_class( 'ns-section ns-article-wrap' ); ?>>
			<div class="ns-container ns-article-container">
				<?php if ( has_post_thumbnail() ) : ?>
					<figure class="ns-article-cover">
						<?php the_post_thumbnail( 'large', [ 'class' => 'ns-article-cover__img' ] ); ?>
					</figure>
				<?php endif; ?>

				<div class="ns-article-prose ns-editorial-body">
					<?php
					the_content();
					wp_link_pages(
						[
							'before' => '<nav class="ns-page-links" aria-label="' . esc_attr__( 'Article pages', 'neora-studio' ) . '">',
							'after'  => '</nav>',
						]
					);
					?>
				</div>

				<footer class="ns-article-footer">
					<div class="ns-article-author">
						<span class="ns-contact-info__label"><?php esc_html_e( 'WRITTEN BY', 'neora-studio' ); ?></span>
						<strong><?php echo esc_html( (string) get_the_author() ); ?></strong>
					</div>
					<?php
					$ns_tags = get_the_tags();
					if ( is_array( $ns_tags ) && ! empty( $ns_tags ) ) :
						?>
						<ul class="ns-tag-list">
							<?php foreach ( $ns_tags as $ns_tag ) : ?>
								<li><a href="<?php echo esc_url( (string) get_tag_link( (int) $ns_tag->term_id ) ); ?>"><?php echo esc_html( (string) $ns_tag->name ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</footer>

				<nav class="ns-article-nav" aria-label="<?php esc_attr_e( 'Adjacent articles', 'neora-studio' ); ?>">
					<div class="ns-article-nav__prev"><?php previous_post_link( '%link', '← %title' ); ?></div>
					<div class="ns-article-nav__next"><?php next_post_link( '%link', '%title →' ); ?></div>
				</nav>

				<?php if ( comments_open() || get_comments_number() ) : ?>
					<div class="ns-article-comments">
						<?php comments_template(); ?>
					</div>
				<?php endif; ?>
			</div>
		</article>
	<?php endwhile; ?>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
get_footer();
