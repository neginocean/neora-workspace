<?php
/**
 * Neora Studio — WooCommerce Single Product Template Override.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header( 'shop' );
?>
<main id="primary" class="ns-single-product" tabindex="-1">
	<?php
	while ( have_posts() ) :
		the_post();
		global $product;

		if ( ! is_object( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( get_the_ID() );
		}
		?>
		<div <?php wc_product_class( 'ns-single-product__article', $product ); ?> id="product-<?php the_ID(); ?>">
			<div class="ns-product-stage">
				<div class="ns-product-topbar">
					<div class="ns-container ns-product-topbar__inner">
						<?php do_action( 'woocommerce_before_main_content' ); ?>

						<div class="ns-single-product__notices">
							<?php
							if ( function_exists( 'woocommerce_output_all_notices' ) ) {
								woocommerce_output_all_notices();
							}
							do_action( 'woocommerce_before_single_product' );
							?>
						</div>
					</div>
				</div>

				<?php if ( post_password_required() ) : ?>
					<section class="ns-section">
						<div class="ns-container">
							<div class="ns-glass-panel ns-product-password">
								<?php echo get_the_password_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress core password form. ?>
							</div>
						</div>
					</section>
			</div>
				<?php else : ?>
					<?php
					$hero_args                      = function_exists( 'neora_child_get_product_hero_data' ) ? neora_child_get_product_hero_data( $product ) : [];
					$tiers                          = function_exists( 'neora_child_get_product_tiers_data' ) ? neora_child_get_product_tiers_data( $product ) : [];
					$deliverables_args              = function_exists( 'neora_child_get_product_deliverables_data' ) ? neora_child_get_product_deliverables_data( $product ) : [];
					$deliverables_args['archetype'] = (string) ( $hero_args['archetype'] ?? 'digital' );
					$related_cards                  = function_exists( 'neora_child_get_related_products_data' ) ? neora_child_get_related_products_data( $product, 3 ) : [];

					if ( function_exists( 'neora_theme_render_component' ) ) {
						echo neora_theme_render_component( 'child/product-hero', $hero_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside component.
					}
					?>
			</div>
					<?php
					if ( function_exists( 'neora_theme_render_component' ) ) {
						echo neora_theme_render_component(
							'child/pricing-tiers',
							[
								'tiers'     => $tiers,
								'archetype' => (string) ( $hero_args['archetype'] ?? 'package' ),
							]
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside component.
						echo neora_theme_render_component( 'child/product-deliverables', $deliverables_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside component.
					}
					?>

					<?php if ( ! empty( $related_cards ) && function_exists( 'neora_theme_render_component' ) ) : ?>
						<section class="ns-section ns-related-products" aria-labelledby="ns-related-products-heading">
							<div class="ns-container">
								<div class="ns-related-products__head">
									<p class="ns-eyebrow"><span class="ns-eyebrow__dot" aria-hidden="true"></span><?php esc_html_e( 'COMPLEMENTARY OFFERINGS', 'neora-studio' ); ?></p>
									<h2 id="ns-related-products-heading" class="ns-heading"><?php esc_html_e( 'Continue exploring the catalog.', 'neora-studio' ); ?></h2>
								</div>
								<ul class="ns-product-grid">
									<?php foreach ( $related_cards as $card ) : ?>
										<li class="ns-product-grid__item">
											<?php echo neora_theme_render_component( 'child/product-card', $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside component. ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						</section>
					<?php endif; ?>

					<?php do_action( 'woocommerce_after_single_product' ); ?>
				<?php endif; ?>

			<?php do_action( 'woocommerce_after_main_content' ); ?>
		</div>
		<?php
	endwhile;

	if ( function_exists( 'neora_theme_render_component' ) ) {
		echo neora_theme_render_component( 'child/final-cta', [] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside component.
	}
	?>
</main>
<?php
get_footer( 'shop' );
