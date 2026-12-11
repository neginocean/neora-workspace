<?php
/**
 * Template Name: Neora Landing Composition
 *
 * Hybrid landing page composing WordPress content with declarative
 * sections driven through PageComposer and child-theme filters.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="neora-main neora-landing-main" tabindex="-1">
	<?php
	neora_theme_render_sections( [], 'landing-before', true );

	if ( have_posts() ) :
		while ( have_posts() ) :
			the_post();
			?>
			<div class="neora-container neora-landing-content">
				<?php the_content(); ?>
			</div>
			<?php
		endwhile;
	endif;

	neora_theme_render_sections( [], 'landing-after', true );
	?>
</main>
<?php
get_footer();
