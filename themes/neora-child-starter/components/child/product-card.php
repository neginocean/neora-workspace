<?php
/**
 * Neora Studio — Dual-Axis Commerce Product Card Component.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id         = (int) ( $neora_args['id'] ?? 0 );
$title              = (string) ( $neora_args['title'] ?? '' );
$href               = (string) ( $neora_args['href'] ?? '#' );
$price_html         = (string) ( $neora_args['price_html'] ?? '' );
$excerpt            = (string) ( $neora_args['excerpt'] ?? '' );
$image_id           = (int) ( $neora_args['image_id'] ?? 0 );
$category           = (string) ( $neora_args['category'] ?? '' );
$archetype          = sanitize_key( (string) ( $neora_args['archetype'] ?? 'digital' ) );
$archetype_label    = (string) ( $neora_args['archetype_label'] ?? '' );
$is_in_stock        = array_key_exists( 'is_in_stock', $neora_args ) ? (bool) $neora_args['is_in_stock'] : true;
$is_on_sale         = ! empty( $neora_args['is_on_sale'] );
$supports_quick_add = ! empty( $neora_args['supports_quick_add'] );
$add_to_cart_url    = (string) ( $neora_args['add_to_cart_url'] ?? $href );
$add_to_cart_text   = (string) ( $neora_args['add_to_cart_text'] ?? __( 'View Details', 'neora-studio' ) );
?>
<article class="ns-product-card ns-product-card--<?php echo esc_attr( $archetype ); ?>" data-neora-product-id="<?php echo esc_attr( (string) $product_id ); ?>">
	<a class="ns-product-card__visual" href="<?php echo esc_url( $href ); ?>">
		<?php if ( '' !== $archetype_label ) : ?>
			<span class="ns-product-card__badge"><?php echo esc_html( $archetype_label ); ?></span>
		<?php endif; ?>

		<?php if ( ! $is_in_stock ) : ?>
			<span class="ns-product-card__flag ns-product-card__flag--muted"><?php esc_html_e( 'Unavailable', 'neora-studio' ); ?></span>
		<?php elseif ( $is_on_sale ) : ?>
			<span class="ns-product-card__flag"><?php esc_html_e( 'Special', 'neora-studio' ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== trim( (string) ( $neora_args['wishlist_html'] ?? '' ) ) ) : ?>
			<div class="ns-product-card__wishlist">
				<?php echo wp_kses_post( (string) $neora_args['wishlist_html'] ); ?>
			</div>
		<?php endif; ?>

		<?php if ( $image_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
			<?php
			echo wp_get_attachment_image(
				$image_id,
				'medium_large',
				false,
				[
					'class'    => 'ns-product-card__img',
					'loading'  => 'lazy',
					'decoding' => 'async',
					'sizes'    => '(max-width: 640px) 100vw, (max-width: 1080px) 50vw, 31vw',
					'alt'      => $title,
				]
			);
			?>
		<?php else : ?>
			<div class="ns-project-monogram ns-product-card__monogram" aria-hidden="true">
				<?php if ( '' !== $category ) : ?>
					<span class="ns-project-monogram__cat"><?php echo esc_html( $category ); ?></span>
				<?php endif; ?>
				<strong class="ns-project-monogram__title"><?php echo esc_html( $title ); ?></strong>
			</div>
		<?php endif; ?>
	</a>

	<div class="ns-product-card__body">
		<?php if ( '' !== $category ) : ?>
			<p class="ns-product-card__cat"><?php echo esc_html( $category ); ?></p>
		<?php endif; ?>

		<h2 class="ns-product-card__title">
			<a href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $title ); ?></a>
		</h2>

		<?php if ( '' !== $excerpt ) : ?>
			<p class="ns-product-card__excerpt"><?php echo esc_html( $excerpt ); ?></p>
		<?php endif; ?>
	</div>

	<footer class="ns-product-card__foot">
		<div class="ns-product-card__price">
			<?php
			if ( '' !== $price_html ) {
				echo wp_kses_post( $price_html );
			} else {
				esc_html_e( 'Custom Scope', 'neora-studio' );
			}
			?>
		</div>

		<?php if ( $supports_quick_add && $product_id > 0 ) : ?>
			<a
				class="ns-button ns-button--dark ns-product-card__cta"
				href="<?php echo esc_url( $add_to_cart_url ); ?>"
				data-neora-add-to-cart="1"
				data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"
				data-product-name="<?php echo esc_attr( $title ); ?>"
				aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product title. */ __( 'Add %s to bag', 'neora-studio' ), $title ) ); ?>"
			>
				<span data-neora-add-label="1"><?php echo esc_html( $add_to_cart_text ); ?></span>
			</a>
		<?php else : ?>
			<a class="ns-button ns-button--ghost ns-product-card__cta" href="<?php echo esc_url( $href ); ?>">
				<span><?php echo esc_html( $add_to_cart_text ); ?></span>
				<span class="ns-dir-arrow" aria-hidden="true">↗</span>
			</a>
		<?php endif; ?>
	</footer>
</article>
