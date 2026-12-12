<?php
/**
 * Neora Studio — Insights editorial article card.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$title       = (string) ( $neora_args['title'] ?? '' );
$excerpt     = (string) ( $neora_args['excerpt'] ?? '' );
$category    = (string) ( $neora_args['category'] ?? __( 'Journal', 'neora-studio' ) );
$date        = (string) ( $neora_args['date'] ?? '' );
$read_time   = (int) ( $neora_args['read_time'] ?? 0 );
$href        = (string) ( $neora_args['href'] ?? '#' );
$image_url   = (string) ( $neora_args['image_url'] ?? '' );
$image_id    = (int) ( $neora_args['image_id'] ?? 0 );
$image_alt   = (string) ( $neora_args['image_alt'] ?? $title );
?>
<article class="ns-article-card">
	<a class="ns-article-card__link" href="<?php echo esc_url( $href ); ?>">
		<?php if ( $image_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
			<div class="ns-article-card__media">
				<?php
				echo wp_get_attachment_image(
					$image_id,
					'medium_large',
					false,
					[
						'loading'  => 'lazy',
						'decoding' => 'async',
						'sizes'    => '(max-width: 720px) 100vw, (max-width: 1080px) 50vw, 33vw',
						'alt'      => $image_alt,
					]
				);
				?>
			</div>
		<?php elseif ( '' !== $image_url ) : ?>
			<div class="ns-article-card__media">
				<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $image_alt ); ?>" loading="lazy" decoding="async" />
			</div>
		<?php endif; ?>

		<div class="ns-article-card__meta">
			<span class="ns-article-card__cat"><?php echo esc_html( $category ); ?></span>
			<?php if ( '' !== $date ) : ?>
				<span class="ns-article-card__date"><?php echo esc_html( $date ); ?></span>
			<?php endif; ?>
		</div>

		<h2 class="ns-article-card__title"><?php echo esc_html( $title ); ?></h2>

		<?php if ( '' !== $excerpt ) : ?>
			<p class="ns-article-card__excerpt"><?php echo esc_html( $excerpt ); ?></p>
		<?php endif; ?>

		<div class="ns-article-card__foot">
			<span>
				<?php
				if ( $read_time > 0 ) {
					echo esc_html(
						sprintf(
							/* translators: %d: reading time in minutes. */
							_n( '%d min read', '%d min read', $read_time, 'neora-studio' ),
							$read_time
						)
					);
				} else {
					esc_html_e( 'Read article', 'neora-studio' );
				}
				?>
			</span>
			<span class="ns-article-card__arrow" aria-hidden="true">↗</span>
		</div>
	</a>
</article>
