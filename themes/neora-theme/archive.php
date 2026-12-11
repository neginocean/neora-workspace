<?php
/**
 * Neora Theme — Archive & Taxonomy Listing Template.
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
	neora_theme_render_template(
		'template-parts/page-header',
		[
			'title'       => wp_strip_all_tags( (string) get_the_archive_title() ),
			'description' => wp_strip_all_tags( (string) get_the_archive_description() ),
		],
		'',
		true
	);

	if ( have_posts() ) :
		?>
		<div class="neora-grid neora-grid--cols-3 neora-entry-grid">
			<?php
			while ( have_posts() ) :
				the_post();
				neora_theme_render_template( 'template-parts/entry-card', [], '', true );
			endwhile;
			?>
		</div>
		<?php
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
