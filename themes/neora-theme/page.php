<?php
/**
 * Neora Theme — Standard WordPress Page Composition Template.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="neora-main neora-container" tabindex="-1">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'neora-page' ); ?>>
			<?php
			neora_theme_render_template(
				'template-parts/page-header',
				[
					'title' => (string) get_the_title(),
				],
				'',
				true
			);
			?>
			<div class="neora-page__content">
				<?php
				the_content();
				wp_link_pages(
					[
						'before' => '<nav class="neora-page-links" aria-label="' . esc_attr__( 'Page sections', 'neora-theme' ) . '">',
						'after'  => '</nav>',
					]
				);
				?>
			</div>
		</article>
		<?php
		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_after_page_content', get_the_ID() );
		}
	endwhile;
	?>
</main>
<?php
get_footer();
