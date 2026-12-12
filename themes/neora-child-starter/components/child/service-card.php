<?php
/**
 * Neora Studio — Service Card Component.
 *
 * Displays real CoverImageHelper imagery (respecting cover/contain fit),
 * title, concise description, deliverable highlights, optional price/code,
 * and direct detail navigation.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$number    = (string) ( $neora_args['number'] ?? '01' );
$title     = (string) ( $neora_args['title'] ?? '' );
$copy      = (string) ( $neora_args['copy'] ?? '' );
$category  = (string) ( $neora_args['category'] ?? '' );
$code      = (string) ( $neora_args['code'] ?? '' );
$price     = (string) ( $neora_args['price'] ?? '' );
$href      = (string) ( $neora_args['href'] ?? '' );
$cta_label = (string) ( $neora_args['cta_label'] ?? __( 'Explore service', 'neora-studio' ) );
$cover_id  = (int) ( $neora_args['cover_id'] ?? 0 );
$image_url = (string) ( $neora_args['image_url'] ?? '' );
$cover_fit = sanitize_key( (string) ( $neora_args['cover_fit'] ?? 'auto' ) );
if ( ! in_array( $cover_fit, [ 'auto', 'cover', 'contain' ], true ) ) {
	$cover_fit = 'auto';
}
$items     = is_array( $neora_args['items'] ?? null ) ? $neora_args['items'] : [];
$has_media = $cover_id > 0 || '' !== $image_url;
$is_linked = '' !== $href;

$card_classes = [ 'ns-service' ];
if ( $has_media ) {
	$card_classes[] = 'ns-service--has-media';
}
if ( $is_linked ) {
	$card_classes[] = 'ns-service--linked';
}

$tag_open  = $is_linked ? '<a class="' . esc_attr( implode( ' ', $card_classes ) ) . '" href="' . esc_url( $href ) . '">' : '<article class="' . esc_attr( implode( ' ', $card_classes ) ) . '">';
$tag_close = $is_linked ? '</a>' : '</article>';
?>
<?php echo $tag_open; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above. ?>
	<?php if ( $has_media ) : ?>
		<div class="ns-service__media ns-media-fit ns-media-fit--<?php echo esc_attr( $cover_fit ); ?>">
			<?php if ( $cover_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
				<?php
				echo wp_get_attachment_image(
					$cover_id,
					'medium_large',
					false,
					[
						'class'    => 'ns-service__img',
						'loading'  => 'lazy',
						'decoding' => 'async',
						'sizes'    => '(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw',
						'alt'      => '' !== $title ? $title : __( 'Service cover', 'neora-studio' ),
					]
				);
				?>
			<?php elseif ( '' !== $image_url ) : ?>
				<img class="ns-service__img" src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" decoding="async" />
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="ns-service__body">
		<div class="ns-service__top">
			<span class="ns-service__meta">
				<span class="ns-service__num"><?php echo esc_html( $number ); ?></span>
				<?php if ( '' !== $category ) : ?>
					<span class="ns-service__cat"><?php echo esc_html( $category ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $code ) : ?>
					<span class="ns-service__code"><?php echo esc_html( $code ); ?></span>
				<?php endif; ?>
			</span>
			<span class="ns-service__arrow" aria-hidden="true">↗</span>
		</div>

		<h3><?php echo esc_html( $title ); ?></h3>

		<?php if ( '' !== $copy ) : ?>
			<p class="ns-service__copy"><?php echo esc_html( $copy ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $items ) ) : ?>
			<ul class="ns-service__list">
				<?php foreach ( $items as $item ) : ?>
					<li><?php echo esc_html( (string) $item ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( '' !== $price || $is_linked ) : ?>
			<div class="ns-service__foot">
				<?php if ( '' !== $price ) : ?>
					<span class="ns-service__price"><?php echo esc_html( $price ); ?></span>
				<?php endif; ?>
				<?php if ( $is_linked ) : ?>
					<span class="ns-service__cta"><?php echo esc_html( $cta_label ); ?> <span aria-hidden="true">↗</span></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
<?php echo $tag_close; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static tag name. ?>
