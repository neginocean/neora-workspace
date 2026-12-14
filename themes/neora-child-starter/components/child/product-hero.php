<?php
/**
 * Neora Studio — Dual-Axis Single Product Hero & Purchase Showcase.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id    = (int) ( $neora_args['id'] ?? 0 );
$title         = (string) ( $neora_args['title'] ?? '' );
$short_desc    = (string) ( $neora_args['short_desc'] ?? '' );
$price_html    = (string) ( $neora_args['price_html'] ?? '' );
$product_type  = sanitize_key( (string) ( $neora_args['product_type'] ?? 'simple' ) );
$archetype     = sanitize_key( (string) ( $neora_args['archetype'] ?? 'digital' ) );
$archetype_lbl = (string) ( $neora_args['archetype_label'] ?? '' );
$category_name = (string) ( $neora_args['category_name'] ?? '' );
$shop_url      = (string) ( $neora_args['shop_url'] ?? home_url( '/shop/' ) );
$media_ids     = is_array( $neora_args['media_ids'] ?? null ) ? $neora_args['media_ids'] : [];
$is_in_stock   = array_key_exists( 'is_in_stock', $neora_args ) ? (bool) $neora_args['is_in_stock'] : true;
$is_on_sale    = ! empty( $neora_args['is_on_sale'] );
$specs         = is_array( $neora_args['specs'] ?? null ) ? $neora_args['specs'] : [];
$primary_img   = ! empty( $media_ids[0] ) ? (int) $media_ids[0] : 0;
?>
<header class="ns-product-hero ns-product-hero--<?php echo esc_attr( $archetype ); ?>">
	<div class="ns-hero__grid ns-page-hero__grid" aria-hidden="true"></div>
	<div class="ns-page-hero__glow" aria-hidden="true"></div>

	<div class="ns-container ns-product-hero__inner">
		<div class="ns-product-hero__grid">
			<div class="ns-product-hero__content">
				<a class="ns-back-link" href="<?php echo esc_url( $shop_url ); ?>">
					<span aria-hidden="true">←</span>
					<span><?php esc_html_e( 'All Offerings', 'neora-studio' ); ?></span>
				</a>

				<div class="ns-product-hero__eyebrow-row">
					<?php if ( '' !== $archetype_lbl ) : ?>
						<p class="ns-eyebrow">
							<span class="ns-eyebrow__dot" aria-hidden="true"></span>
							<?php echo esc_html( $archetype_lbl ); ?>
						</p>
					<?php endif; ?>

					<?php if ( ! $is_in_stock ) : ?>
						<span class="ns-product-hero__pill ns-product-hero__pill--muted"><?php esc_html_e( 'Unavailable', 'neora-studio' ); ?></span>
					<?php elseif ( $is_on_sale ) : ?>
						<span class="ns-product-hero__pill"><?php esc_html_e( 'Special Offer', 'neora-studio' ); ?></span>
					<?php endif; ?>
				</div>

				<h1 class="ns-product-hero__title ns-display"><?php echo esc_html( $title ); ?></h1>

				<?php if ( '' !== $price_html ) : ?>
					<div class="ns-product-hero__price" aria-label="<?php esc_attr_e( 'Price', 'neora-studio' ); ?>">
						<?php echo wp_kses_post( $price_html ); ?>
					</div>
				<?php endif; ?>

				<?php if ( '' !== trim( $short_desc ) ) : ?>
					<div class="ns-product-hero__summary">
						<?php echo wp_kses_post( wpautop( $short_desc ) ); ?>
					</div>
				<?php endif; ?>

				<div
					class="ns-product-purchase ns-glass-panel"
					data-neora-product-purchase="1"
					data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"
					data-product-type="<?php echo esc_attr( $product_type ); ?>"
				>
					<?php
					if ( function_exists( 'woocommerce_template_single_add_to_cart' ) ) {
						woocommerce_template_single_add_to_cart();
					}
					?>
					<p class="ns-sr-only" role="status" aria-live="polite" data-neora-product-status="1"></p>
				</div>
			</div>

			<div class="ns-product-hero__media" data-neora-product-gallery="1">
				<div class="ns-product-showcase ns-glass-panel">
					<?php if ( $primary_img > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
						<?php
						echo wp_get_attachment_image(
							$primary_img,
							'large',
							false,
							[
								'class'                 => 'ns-product-showcase__img',
								'loading'               => 'eager',
								'decoding'              => 'async',
								'data-neora-main-image' => '1',
								'sizes'                 => '(max-width: 960px) 100vw, 46vw',
								'alt'                   => $title,
							]
						);
						?>
					<?php else : ?>
						<div class="ns-project-monogram ns-product-showcase__monogram" aria-hidden="true">
							<?php if ( '' !== $category_name ) : ?>
								<span class="ns-project-monogram__cat"><?php echo esc_html( $category_name ); ?></span>
							<?php endif; ?>
							<strong class="ns-project-monogram__title"><?php echo esc_html( $title ); ?></strong>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( count( $media_ids ) > 1 && function_exists( 'wp_get_attachment_image_url' ) ) : ?>
					<div class="ns-product-thumbs" role="group" aria-label="<?php esc_attr_e( 'Product gallery thumbnails', 'neora-studio' ); ?>">
						<?php foreach ( $media_ids as $index => $mid ) : ?>
							<?php
							$thumb_url = (string) wp_get_attachment_image_url( (int) $mid, 'thumbnail' );
							$large_url = (string) wp_get_attachment_image_url( (int) $mid, 'large' );
							$alt_text  = function_exists( 'get_post_meta' ) ? (string) get_post_meta( (int) $mid, '_wp_attachment_image_alt', true ) : '';
							if ( '' === $alt_text ) {
								$alt_text = sprintf(
									/* translators: 1: product title, 2: image index. */
									__( '%1$s preview %2$d', 'neora-studio' ),
									$title,
									$index + 1
								);
							}
							if ( '' === $large_url ) {
								continue;
							}
							?>
							<button
								type="button"
								class="ns-product-thumb<?php echo 0 === $index ? ' is-active' : ''; ?>"
								data-neora-gallery-thumb="1"
								data-large-src="<?php echo esc_url( $large_url ); ?>"
								data-large-alt="<?php echo esc_attr( $alt_text ); ?>"
								aria-pressed="<?php echo 0 === $index ? 'true' : 'false'; ?>"
								aria-label="<?php echo esc_attr( $alt_text ); ?>"
							>
								<img src="<?php echo esc_url( '' !== $thumb_url ? $thumb_url : $large_url ); ?>" alt="" loading="lazy" />
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( ! empty( $specs ) ) : ?>
			<dl class="ns-project-specs ns-product-specs">
				<?php foreach ( $specs as $cell ) : ?>
					<?php if ( empty( $cell['label'] ) || empty( $cell['value'] ) ) : continue; endif; ?>
					<div class="ns-project-specs__cell">
						<dt><?php echo esc_html( (string) $cell['label'] ); ?></dt>
						<dd><?php echo esc_html( (string) $cell['value'] ); ?></dd>
					</div>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>
	</div>
</header>
