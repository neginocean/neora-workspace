<?php
/**
 * Neora Theme — 404 Not Found Template.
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
			'title'       => __( 'Page not found', 'neora-theme' ),
			'description' => __( 'The requested page could not be found.', 'neora-theme' ),
		],
		'',
		true
	);
	?>
	<section class="neora-empty-state" aria-label="<?php echo esc_attr__( 'Page not found', 'neora-theme' ); ?>">
		<?php get_search_form(); ?>
		<p class="neora-empty-state__actions">
			<a class="neora-button neora-button--primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php esc_html_e( 'Back to home', 'neora-theme' ); ?>
			</a>
		</p>
	</section>
</main>
<?php
get_footer();
