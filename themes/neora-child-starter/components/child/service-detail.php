<?php
/**
 * Neora Studio — detailed service discipline block.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$section_id = sanitize_key( (string) ( $neora_args['id'] ?? 'service-discipline' ) );
$number     = (string) ( $neora_args['number'] ?? '01' );
$eyebrow    = (string) ( $neora_args['eyebrow'] ?? '' );
$title      = (string) ( $neora_args['title'] ?? '' );
$summary    = (string) ( $neora_args['summary'] ?? '' );
$items      = is_array( $neora_args['items'] ?? null ) ? $neora_args['items'] : [];
?>
<section id="<?php echo esc_attr( $section_id ); ?>" class="ns-service-detail ns-section">
	<div class="ns-container ns-service-detail__grid">
		<div class="ns-service-detail__aside">
			<span class="ns-service-detail__num"><?php echo esc_html( $number ); ?></span>
			<?php if ( '' !== $eyebrow ) : ?>
				<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php echo esc_html( $eyebrow ); ?></p>
			<?php endif; ?>
			<h2 class="ns-heading"><?php echo wp_kses( $title, [ 'em' => [], 'br' => [] ] ); ?></h2>
			<?php if ( '' !== $summary ) : ?>
				<p class="ns-service-detail__summary"><?php echo esc_html( $summary ); ?></p>
			<?php endif; ?>
		</div>

		<div class="ns-service-detail__list">
			<?php foreach ( $items as $index => $item ) : ?>
				<?php
				if ( ! is_array( $item ) ) {
					continue;
				}
				$item_title = (string) ( $item['title'] ?? '' );
				$item_copy  = (string) ( $item['copy'] ?? '' );
				$item_tags  = is_array( $item['deliverables'] ?? null ) ? $item['deliverables'] : [];
				?>
				<article class="ns-service-item">
					<div class="ns-service-item__head">
						<span class="ns-service-item__idx"><?php echo esc_html( sprintf( '%02d', $index + 1 ) ); ?></span>
						<h3><?php echo esc_html( $item_title ); ?></h3>
					</div>
					<?php if ( '' !== $item_copy ) : ?>
						<p><?php echo esc_html( $item_copy ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $item_tags ) ) : ?>
						<ul class="ns-tag-list">
							<?php foreach ( $item_tags as $tag ) : ?>
								<li><?php echo esc_html( (string) $tag ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>
	</div>
</section>
