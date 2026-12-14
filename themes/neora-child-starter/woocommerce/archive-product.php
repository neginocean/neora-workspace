<?php
/**
 * Neora Studio — WooCommerce Product Archive Override.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header( 'shop' );

$hero_args    = function_exists( 'neora_child_get_archive_hero_args' ) ? neora_child_get_archive_hero_args() : [];
$filter_state = function_exists( 'neora_child_get_catalog_filter_state' ) ? neora_child_get_catalog_filter_state() : [];
?>
<main id="primary" class="ns-shop-archive" tabindex="-1">
	<?php
	if ( function_exists( 'neora_theme_render_component' ) ) {
		echo neora_theme_render_component( 'child/page-hero', $hero_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component escapes its own output.
	}
	?>

	<section class="ns-section ns-catalog-section">
		<div class="ns-container">
			<?php
			/**
			 * Preserve third-party WooCommerce main content hooks (e.g. breadcrumbs/schema)
			 * while preventing duplicate default wrapper markup via WooCommerceCompat filter.
			 */
			do_action( 'woocommerce_before_main_content' );
			?>

			<div class="ns-catalog-notices">
				<?php
				if ( function_exists( 'woocommerce_output_all_notices' ) ) {
					woocommerce_output_all_notices();
				}
				?>
			</div>

			<?php do_action( 'woocommerce_archive_description' ); ?>

			<?php
			if ( function_exists( 'neora_theme_render_component' ) ) {
				echo neora_theme_render_component( 'child/commerce-filter-bar', $filter_state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component escapes its own output.
			}
			?>

			<p class="ns-sr-only" role="status" aria-live="polite" data-neora-catalog-status="1"></p>

			<?php if ( function_exists( 'woocommerce_product_loop' ) && woocommerce_product_loop() ) : ?>
				<ul class="ns-product-grid" data-neora-product-grid="1">
					<?php
					if ( ! function_exists( 'wc_get_loop_prop' ) || wc_get_loop_prop( 'total' ) ) {
						while ( have_posts() ) {
							the_post();
							do_action( 'woocommerce_shop_loop' );
							wc_get_template_part( 'content', 'product' );
						}
					}
					?>
				</ul>

				<?php
				$total_pages = function_exists( 'wc_get_loop_prop' ) ? (int) wc_get_loop_prop( 'total_pages', 1 ) : 1;
				if ( $total_pages > 1 ) :
					$current_page = function_exists( 'wc_get_loop_prop' ) ? max( 1, (int) wc_get_loop_prop( 'current_page', 1 ) ) : 1;
					$is_rtl       = function_exists( 'is_rtl' ) && is_rtl();
					$prev_icon    = $is_rtl ? '→' : '←';
					$next_icon    = $is_rtl ? '←' : '→';
					?>
					<nav class="ns-pagination" aria-label="<?php esc_attr_e( 'Catalog pagination', 'neora-studio' ); ?>">
						<?php
						echo wp_kses_post(
							(string) paginate_links(
								[
									'total'     => $total_pages,
									'current'   => $current_page,
									'prev_text' => $prev_icon . ' ' . __( 'Previous', 'neora-studio' ),
									'next_text' => __( 'Next', 'neora-studio' ) . ' ' . $next_icon,
								]
							)
						);
						?>
					</nav>
				<?php endif; ?>
			<?php else : ?>
				<?php do_action( 'woocommerce_no_products_found' ); ?>
				<div class="ns-glass-panel ns-catalog-empty">
					<p class="ns-eyebrow"><span class="ns-eyebrow__dot" aria-hidden="true"></span><?php esc_html_e( 'STORE', 'neora-studio' ); ?></p>
					<h2 class="ns-heading"><?php esc_html_e( 'No offerings match this filter yet.', 'neora-studio' ); ?></h2>
					<p class="ns-section-heading__copy">
						<?php esc_html_e( 'Reset active category or format filters to view all Neora Studio services and digital kits.', 'neora-studio' ); ?>
					</p>
					<a class="ns-button ns-button--dark" href="<?php echo esc_url( (string) ( $filter_state['shop_url'] ?? home_url( '/shop/' ) ) ); ?>">
						<span><?php esc_html_e( 'View All Offerings', 'neora-studio' ); ?></span>
						<span class="ns-dir-arrow" aria-hidden="true">↗</span>
					</a>
				</div>
			<?php endif; ?>

			<?php do_action( 'woocommerce_after_main_content' ); ?>
		</div>
	</section>

	<?php
	if ( function_exists( 'neora_theme_render_component' ) ) {
		echo neora_theme_render_component( 'child/final-cta', [] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component escapes its own output.
	}
	?>
</main>
<?php
get_footer( 'shop' );
