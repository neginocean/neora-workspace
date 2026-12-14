<?php
/**
 * Neora Studio — Empty Classic Cart State.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_cart_is_empty' );

if ( wc_get_page_id( 'shop' ) > 0 ) :
	?>
	<div class="ns-glass-panel ns-cart-empty">
		<p class="ns-eyebrow"><span class="ns-eyebrow__dot" aria-hidden="true"></span><?php esc_html_e( 'SHOPPING BAG', 'neora-studio' ); ?></p>
		<h2 class="ns-heading"><?php esc_html_e( 'Your bag is currently empty.', 'neora-studio' ); ?></h2>
		<p class="ns-section-heading__copy">
			<?php esc_html_e( 'Browse studio services, UI kits, and digital packages to get started.', 'neora-studio' ); ?>
		</p>
		<p class="return-to-shop">
			<a class="button wc-backward ns-button ns-button--dark" href="<?php echo esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ); ?>">
				<span><?php esc_html_e( 'Explore Store', 'neora-studio' ); ?></span>
				<span class="ns-dir-arrow" aria-hidden="true">↗</span>
			</a>
		</p>
	</div>
<?php endif; ?>
