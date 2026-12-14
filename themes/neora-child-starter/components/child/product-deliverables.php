<?php
/**
 * Neora Studio — Product Specifications, Included Downloads & Scope Deliverables.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$description_html = (string) ( $neora_args['description_html'] ?? '' );
$attributes       = is_array( $neora_args['attributes'] ?? null ) ? $neora_args['attributes'] : [];
$downloads        = is_array( $neora_args['downloads'] ?? null ) ? $neora_args['downloads'] : [];
$deliverables     = is_array( $neora_args['deliverables'] ?? null ) ? $neora_args['deliverables'] : [];
$archetype        = sanitize_key( (string) ( $neora_args['archetype'] ?? 'digital' ) );

if ( '' === trim( $description_html ) && empty( $attributes ) && empty( $downloads ) && empty( $deliverables ) ) {
	return;
}
?>
<section class="ns-section ns-product-details" aria-labelledby="ns-product-details-heading">
	<div class="ns-container ns-service-detail__grid">
		<div class="ns-service-detail__aside">
			<p class="ns-eyebrow"><span class="ns-eyebrow__dot" aria-hidden="true"></span><?php esc_html_e( 'SPECIFICATIONS & SCOPE', 'neora-studio' ); ?></p>
			<h2 id="ns-product-details-heading" class="ns-heading">
				<?php
				echo esc_html(
					'service' === $archetype
						? __( 'What is included in this engagement.', 'neora-studio' )
						: __( 'Architecture, files & technical details.', 'neora-studio' )
				);
				?>
			</h2>

			<?php if ( ! empty( $attributes ) ) : ?>
				<dl class="ns-product-attr-list">
					<?php foreach ( $attributes as $attr ) : ?>
						<div class="ns-product-attr-list__row">
							<dt><?php echo esc_html( (string) ( $attr['label'] ?? '' ) ); ?></dt>
							<dd><?php echo esc_html( (string) ( $attr['value'] ?? '' ) ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		</div>

		<div class="ns-product-details__content">
			<?php if ( ! empty( $downloads ) ) : ?>
				<div class="ns-service-item ns-product-manifest">
					<div class="ns-service-item__head">
						<span class="ns-service-item__idx"><?php esc_html_e( 'FILES', 'neora-studio' ); ?></span>
						<h3><?php esc_html_e( 'Included Download Package', 'neora-studio' ); ?></h3>
					</div>
					<ul class="ns-tag-list">
						<?php foreach ( $downloads as $file ) : ?>
							<li>
								<?php
								$label = (string) ( $file['name'] ?? '' );
								$ext   = (string) ( $file['ext'] ?? '' );
								echo esc_html( '' !== $ext ? "{$label} ({$ext})" : $label );
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $deliverables ) ) : ?>
				<div class="ns-service-detail__list">
					<?php foreach ( $deliverables as $idx => $item ) : ?>
						<article class="ns-service-item">
							<div class="ns-service-item__head">
								<span class="ns-service-item__idx"><?php echo esc_html( sprintf( '%02d', $idx + 1 ) ); ?></span>
								<h3><?php echo esc_html( (string) ( $item['title'] ?? '' ) ); ?></h3>
							</div>
							<?php if ( ! empty( $item['copy'] ) ) : ?>
								<p><?php echo esc_html( (string) $item['copy'] ); ?></p>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( '' !== trim( $description_html ) ) : ?>
				<div class="ns-editorial-body ns-product-editorial">
					<?php echo wp_kses_post( $description_html ); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
