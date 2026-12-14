<?php
/**
 * Neora Studio — Page Template Router.
 *
 * Applies Neora Studio editorial hero & commerce container strictly on
 * WooCommerce Cart / Checkout pages while delegating all non-commerce pages
 * directly to the parent theme template unchanged.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_child_is_cart_or_checkout_request' ) || ! neora_child_is_cart_or_checkout_request() ) {
	$parent_page = ( defined( 'NEORA_THEME_DIR' ) ? NEORA_THEME_DIR : get_template_directory() ) . '/page.php';
	if ( is_readable( $parent_page ) ) {
		include $parent_page;
	}
	return;
}

get_header();

$hero_args = function_exists( 'neora_child_get_commerce_page_hero_args' ) ? neora_child_get_commerce_page_hero_args() : [];
?>
<main id="primary" class="ns-commerce-page" tabindex="-1">
	<?php
	if ( function_exists( 'neora_theme_render_component' ) ) {
		echo neora_theme_render_component( 'child/page-hero', $hero_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside component.
	}
	?>

	<section class="ns-section ns-commerce-band">
		<div class="ns-container ns-commerce-shell" data-neora-commerce-shell="1">
			<?php
			while ( have_posts() ) :
				the_post();
				the_content();
			endwhile;
			?>
		</div>
	</section>
</main>
<?php
get_footer();
