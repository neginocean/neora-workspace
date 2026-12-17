<?php
/**
 * Neora Studio — Editorial Single Product Hero & Gallery Component.
 *
 * Follows the Neora desktop/mobile wireframes while preserving native
 * WooCommerce add-to-cart, variation forms, Store API, and RTL/LTR tokens.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id       = (int) ( $neora_args['id'] ?? 0 );
$title            = (string) ( $neora_args['title'] ?? '' );
$short_desc       = (string) ( $neora_args['short_desc'] ?? '' );
$price_html       = (string) ( $neora_args['price_html'] ?? '' );
$product_type     = (string) ( $neora_args['product_type'] ?? 'simple' );
$archetype        = sanitize_key( (string) ( $neora_args['archetype'] ?? 'digital' ) );
$arch_label       = (string) ( $neora_args['archetype_label'] ?? '' );
$category_name    = (string) ( $neora_args['category_name'] ?? '' );
$category_url     = (string) ( $neora_args['category_url'] ?? '#' );
$shop_url         = (string) ( $neora_args['shop_url'] ?? '#' );
$media_ids        = is_array( $neora_args['media_ids'] ?? null ) ? $neora_args['media_ids'] : [];
$is_in_stock      = array_key_exists( 'is_in_stock', $neora_args ) ? (bool) $neora_args['is_in_stock'] : true;
$is_on_sale       = ! empty( $neora_args['is_on_sale'] );
$discount_percent = (int) ( $neora_args['discount_percent'] ?? 0 );
$highlights       = is_array( $neora_args['highlights'] ?? null ) ? $neora_args['highlights'] : [];
$wishlist_html    = (string) ( $neora_args['wishlist_html'] ?? '' );
$rating_avg       = (float) ( $neora_args['rating_avg'] ?? 0.0 );
$review_count     = (int) ( $neora_args['review_count'] ?? 0 );
$ratings_enabled  = ! empty( $neora_args['ratings_enabled'] );
$primary_img      = ! empty( $media_ids ) ? (int) $media_ids[0] : (int) ( $neora_args['image_id'] ?? 0 );

$media_items = [];
if ( function_exists( 'wp_get_attachment_image_url' ) ) {
	foreach ( $media_ids as $index => $mid ) {
		$mid_int   = (int) $mid;
		$thumb_url = (string) wp_get_attachment_image_url( $mid_int, 'thumbnail' );
		$large_url = (string) wp_get_attachment_image_url( $mid_int, 'large' );
		$full_url  = (string) wp_get_attachment_image_url( $mid_int, 'full' );
		if ( '' === $large_url && '' === $full_url ) {
			continue;
		}
		$alt_text = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $mid_int, '_wp_attachment_image_alt', true ) : '';
		if ( '' === $alt_text ) {
			$alt_text = sprintf(
				/* translators: 1: product title, 2: image index. */
				__( '%1$s preview %2$d', 'neora-studio' ),
				$title,
				$index + 1
			);
		}
		$media_items[] = [
			'id'        => $mid_int,
			'thumb_url' => '' !== $thumb_url ? $thumb_url : $large_url,
			'large_url' => '' !== $large_url ? $large_url : $full_url,
			'full_url'  => '' !== $full_url ? $full_url : $large_url,
			'alt'       => $alt_text,
		];
	}
}

$render_highlight_icon = static function ( string $icon ): string {
	return match ( $icon ) {
		'download' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
		'shield'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>',
		'lock'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
		default    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
	};
};
?>
<header class="ns-product-hero ns-product-hero--<?php echo esc_attr( $archetype ); ?>">
	<div class="ns-container ns-product-hero__inner">
		<div class="ns-product-hero__grid">
			<div
				class="ns-product-hero__media<?php echo count( $media_items ) > 1 ? ' has-gallery-rail' : ''; ?>"
				data-neora-product-gallery="1"
			>
				<?php if ( count( $media_items ) > 1 ) : ?>
					<div class="ns-product-rail" data-neora-gallery-rail="1">
						<button
							type="button"
							class="ns-product-rail__nav ns-product-rail__nav--prev"
							data-neora-rail-prev="1"
							aria-label="<?php esc_attr_e( 'Previous gallery thumbnails', 'neora-studio' ); ?>"
						>
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"/></svg>
						</button>
						<div class="ns-product-thumbs" role="group" aria-label="<?php esc_attr_e( 'Product gallery thumbnails', 'neora-studio' ); ?>" data-neora-rail-track="1">
							<?php foreach ( $media_items as $index => $item ) : ?>
								<button
									type="button"
									class="ns-product-thumb<?php echo 0 === $index ? ' is-active' : ''; ?>"
									data-neora-gallery-thumb="1"
									data-thumb-index="<?php echo esc_attr( (string) $index ); ?>"
									data-large-src="<?php echo esc_url( $item['large_url'] ); ?>"
									data-full-src="<?php echo esc_url( $item['full_url'] ); ?>"
									data-large-alt="<?php echo esc_attr( $item['alt'] ); ?>"
									aria-pressed="<?php echo 0 === $index ? 'true' : 'false'; ?>"
									aria-label="<?php echo esc_attr( $item['alt'] ); ?>"
								>
									<img src="<?php echo esc_url( $item['thumb_url'] ); ?>" alt="" loading="lazy" decoding="async" />
								</button>
							<?php endforeach; ?>
						</div>
						<button
							type="button"
							class="ns-product-rail__nav ns-product-rail__nav--next"
							data-neora-rail-next="1"
							aria-label="<?php esc_attr_e( 'Next gallery thumbnails', 'neora-studio' ); ?>"
						>
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
						</button>
					</div>
				<?php endif; ?>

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
								'fetchpriority'         => 'high',
								'decoding'              => 'async',
								'data-neora-main-image' => '1',
								'sizes'                 => '(max-width: 960px) 100vw, 42vw',
								'alt'                   => $title,
							]
						);
						?>
						<button
							type="button"
							class="ns-product-showcase__expand"
							data-neora-lightbox-open="1"
							aria-label="<?php esc_attr_e( 'Expand product preview', 'neora-studio' ); ?>"
						>
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
						</button>
					<?php else : ?>
						<div class="ns-project-monogram ns-product-showcase__monogram" aria-hidden="true">
							<?php if ( '' !== $category_name ) : ?>
								<span class="ns-project-monogram__cat"><?php echo esc_html( $category_name ); ?></span>
							<?php endif; ?>
							<strong class="ns-project-monogram__title"><?php echo esc_html( $title ); ?></strong>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( ! empty( $media_items ) ) : ?>
					<div
						class="ns-product-lightbox"
						data-neora-lightbox="1"
						role="dialog"
						aria-modal="true"
						aria-label="<?php echo esc_attr( $title ); ?>"
						hidden
					>
						<div class="ns-product-lightbox__backdrop" data-neora-lightbox-close="1"></div>
						<div class="ns-product-lightbox__dialog">
							<button
								type="button"
								class="ns-product-lightbox__close"
								data-neora-lightbox-close="1"
								aria-label="<?php esc_attr_e( 'Close product preview', 'neora-studio' ); ?>"
							>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
							</button>
							<div class="ns-product-lightbox__frame">
								<img src="<?php echo esc_url( $media_items[0]['full_url'] ); ?>" alt="<?php echo esc_attr( $media_items[0]['alt'] ); ?>" data-neora-lightbox-img="1" />
							</div>
							<?php if ( count( $media_items ) > 1 ) : ?>
								<div class="ns-product-lightbox__controls">
									<button
										type="button"
										class="ns-product-lightbox__nav"
										data-neora-lightbox-prev="1"
										aria-label="<?php esc_attr_e( 'Previous image', 'neora-studio' ); ?>"
									>
										<span class="ns-dir-arrow" aria-hidden="true">←</span>
									</button>
									<span class="ns-product-lightbox__counter" data-neora-lightbox-counter="1">1 / <?php echo esc_html( (string) count( $media_items ) ); ?></span>
									<button
										type="button"
										class="ns-product-lightbox__nav"
										data-neora-lightbox-next="1"
										aria-label="<?php esc_attr_e( 'Next image', 'neora-studio' ); ?>"
									>
										<span class="ns-dir-arrow" aria-hidden="true">→</span>
									</button>
								</div>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<div class="ns-product-hero__content">
				<div class="ns-product-hero__eyebrow-row">
					<?php if ( '' !== $category_name ) : ?>
						<a class="ns-product-hero__category" href="<?php echo esc_url( $category_url ); ?>">
							<?php echo esc_html( $category_name ); ?>
						</a>
					<?php endif; ?>
					<?php if ( '' !== $arch_label ) : ?>
						<p class="ns-eyebrow">
							<span class="ns-eyebrow__dot" aria-hidden="true"></span>
							<?php echo esc_html( $arch_label ); ?>
						</p>
					<?php endif; ?>
					<?php if ( ! $is_in_stock ) : ?>
						<span class="ns-product-hero__pill ns-product-hero__pill--muted"><?php esc_html_e( 'Unavailable', 'neora-studio' ); ?></span>
					<?php elseif ( $is_on_sale ) : ?>
						<span class="ns-product-hero__pill"><?php esc_html_e( 'Special Offer', 'neora-studio' ); ?></span>
					<?php endif; ?>
				</div>

				<div class="ns-product-hero__heading-group">
					<h1 class="ns-product-hero__title ns-display"><?php echo esc_html( $title ); ?></h1>
					<a class="ns-back-link ns-product-hero__back" href="<?php echo esc_url( $shop_url ); ?>">
						<span class="ns-dir-arrow" aria-hidden="true">←</span>
						<span><?php esc_html_e( 'All Offerings', 'neora-studio' ); ?></span>
					</a>
				</div>

				<?php if ( $ratings_enabled && $review_count > 0 ) : ?>
					<a class="ns-product-hero__rating" href="#ns-product-reviews" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: average rating, 2: review count. */ __( 'Rated %1$.1f out of 5 based on %2$d reviews', 'neora-studio' ), $rating_avg, $review_count ) ); ?>">
						<span class="ns-rating-stars" aria-hidden="true">
							<?php
							$filled = (int) round( $rating_avg );
							for ( $star = 1; $star <= 5; $star++ ) :
								?>
								<span class="ns-rating-star<?php echo $star <= $filled ? ' is-filled' : ''; ?>">★</span>
							<?php endfor; ?>
						</span>
						<span class="ns-product-hero__rating-meta">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: rating average, 2: review count. */
									__( '%1$.1f (%2$d)', 'neora-studio' ),
									$rating_avg,
									$review_count
								)
							);
							?>
						</span>
					</a>
				<?php endif; ?>

				<?php if ( '' !== trim( $short_desc ) ) : ?>
					<div class="ns-product-hero__summary">
						<?php echo wp_kses_post( wpautop( $short_desc ) ); ?>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $price_html ) : ?>
					<div class="ns-product-hero__price-row">
						<?php if ( $is_on_sale && $discount_percent > 0 ) : ?>
							<span class="ns-product-hero__discount">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: percentage discount. */
										__( '-%d%%', 'neora-studio' ),
										$discount_percent
									)
								);
								?>
							</span>
						<?php endif; ?>
						<div class="ns-product-hero__price" aria-label="<?php esc_attr_e( 'Price', 'neora-studio' ); ?>">
							<?php echo wp_kses_post( $price_html ); ?>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $highlights ) ) : ?>
					<ul class="ns-product-highlights">
						<?php foreach ( $highlights as $item ) : ?>
							<li class="ns-product-highlights__item">
								<span class="ns-product-highlights__icon" aria-hidden="true">
									<?php echo $render_highlight_icon( (string) ( $item['icon'] ?? 'package' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon markup. ?>
								</span>
								<span><?php echo esc_html( (string) $item['label'] ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<div
					class="ns-product-purchase ns-glass-panel"
					data-neora-product-purchase="1"
					data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"
					data-product-type="<?php echo esc_attr( $product_type ); ?>"
				>
					<div class="ns-product-purchase__form-row">
						<?php
						if ( function_exists( 'woocommerce_template_single_add_to_cart' ) ) {
							woocommerce_template_single_add_to_cart();
						}
						?>
						<?php if ( '' !== trim( $wishlist_html ) ) : ?>
							<div class="ns-product-purchase__wishlist">
								<?php echo wp_kses_post( $wishlist_html ); ?>
							</div>
						<?php endif; ?>
					</div>
					<p class="ns-sr-only" role="status" aria-live="polite" data-neora-product-status="1"></p>
				</div>
			</div>
		</div>
	</div>
</header>
