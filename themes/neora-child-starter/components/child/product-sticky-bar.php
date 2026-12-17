<?php
/**
 * Neora Studio — Mobile Sticky Purchase Bar Component.
 *
 * Mirrors the primary WooCommerce add-to-cart / variation form state on mobile
 * viewports (<= 960px) and renders the wishlist slot only if a real provider exists.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id    = (int) ( $neora_args['id'] ?? 0 );
$title         = (string) ( $neora_args['title'] ?? '' );
$price_html    = (string) ( $neora_args['price_html'] ?? '' );
$product_type  = (string) ( $neora_args['product_type'] ?? 'simple' );
$is_in_stock   = array_key_exists( 'is_in_stock', $neora_args ) ? (bool) $neora_args['is_in_stock'] : true;
$cta_label     = (string) ( $neora_args['cta_label'] ?? __( 'Add to Bag', 'neora-studio' ) );
$wishlist_html = (string) ( $neora_args['wishlist_html'] ?? '' );

if ( $product_id <= 0 ) {
	return;
}
?>
<div
	class="ns-product-sticky-bar"
	data-neora-sticky-bar="1"
	data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"
	data-product-type="<?php echo esc_attr( $product_type ); ?>"
>
	<div class="ns-container ns-product-sticky-bar__inner">
		<div class="ns-product-sticky-bar__meta">
			<span class="ns-product-sticky-bar__title"><?php echo esc_html( $title ); ?></span>
			<?php if ( '' !== $price_html ) : ?>
				<span class="ns-product-sticky-bar__price" data-neora-sticky-price="1"><?php echo wp_kses_post( $price_html ); ?></span>
			<?php endif; ?>
		</div>
		<div class="ns-product-sticky-bar__actions">
			<?php if ( '' !== trim( $wishlist_html ) ) : ?>
				<div class="ns-product-sticky-bar__wishlist">
					<?php echo wp_kses_post( $wishlist_html ); ?>
				</div>
			<?php endif; ?>
			<button
				type="button"
				class="ns-product-sticky-bar__cta"
				data-neora-sticky-cta="1"
				<?php echo $is_in_stock ? '' : 'disabled'; ?>
			>
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
				<span data-neora-sticky-cta-label="1"><?php echo esc_html( $cta_label ); ?></span>
			</button>
		</div>
	</div>
</div>
