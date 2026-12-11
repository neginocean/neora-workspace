<?php
/**
 * Neora Theme — Singular Post Template.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="neora-main neora-container neora-container--narrow" tabindex="-1">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'neora-entry neora-entry--single' ); ?>>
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
			<div class="neora-entry__content">
				<?php
				the_content();
				wp_link_pages();
				?>
			</div>
		</article>
		<?php
		the_post_navigation(
			[
				'prev_text' => esc_html__( 'Previous article', 'neora-theme' ),
				'next_text' => esc_html__( 'Next article', 'neora-theme' ),
			]
		);
	endwhile;
	?>
</main>
<?php
get_footer();
