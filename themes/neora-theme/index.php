<?php
/**
 * Neora Theme — Main Fallback & Archive Template.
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
	if ( have_posts() ) :
		while ( have_posts() ) :
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'neora-entry' ); ?>>
				<header class="neora-entry__header">
					<?php
					if ( is_singular() ) :
						the_title( '<h1 class="neora-entry__title">', '</h1>' );
					else :
						the_title(
							sprintf(
								'<h2 class="neora-entry__title"><a href="%s" rel="bookmark">',
								esc_url( (string) get_permalink() )
							),
							'</a></h2>'
						);
					endif;
					?>
				</header>
				<div class="neora-entry__content">
					<?php
					if ( is_singular() ) :
						the_content();
					else :
						the_excerpt();
					endif;
					?>
				</div>
			</article>
			<?php
		endwhile;

		the_posts_pagination(
			[
				'prev_text' => esc_html__( 'Previous', 'neora-theme' ),
				'next_text' => esc_html__( 'Next', 'neora-theme' ),
			]
		);
	else :
		neora_theme_render_template( 'template-parts/content-none', [], '', true );
	endif;
	?>
</main>
<?php
get_footer();
