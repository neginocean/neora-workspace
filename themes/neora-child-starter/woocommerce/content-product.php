<?php
/**
 * Neora Studio — WooCommerce Product Loop Item Override.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;

if ( ! is_object( $product ) || ! method_exists( $product, 'is_visible' ) || ! $product->is_visible() ) {
	return;
}

$card_args = function_exists( 'neora_child_get_product_card_data' ) ? neora_child_get_product_card_data( $product ) : [];
?>
<li <?php wc_product_class( 'ns-product-grid__item', $product ); ?>>
	<?php
	if ( function_exists( 'neora_theme_render_component' ) ) {
		echo neora_theme_render_component( 'child/product-card', $card_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component escapes its own output.
	}
	?>
</li>
