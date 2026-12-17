<?php
/**
 * Neora Studio — Wide Editorial Product Introduction & Independent Benefit Cards.
 *
 * Renders strictly real product copy, secondary media, and deliverables/benefits.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$eyebrow    = (string) ( $neora_args['eyebrow'] ?? '' );
$title      = (string) ( $neora_args['title'] ?? '' );
$copy       = (string) ( $neora_args['copy'] ?? '' );
$visual_id  = (int) ( $neora_args['visual_id'] ?? 0 );
$demo_url   = (string) ( $neora_args['demo_url'] ?? '' );
$demo_label = (string) ( $neora_args['demo_label'] ?? '' );
$benefits   = is_array( $neora_args['benefits'] ?? null ) ? $neora_args['benefits'] : [];
$archetype  = sanitize_key( (string) ( $neora_args['archetype'] ?? 'digital' ) );

if ( '' === trim( $copy ) && empty( $benefits ) && '' === trim( $demo_url ) ) {
	return;
}

$render_benefit_icon = static function ( string $icon ): string {
	return match ( $icon ) {
		'cloud'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>',
		'monitor' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>',
		default   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
	};
};
?>
<section class="ns-section ns-product-intro ns-product-intro--<?php echo esc_attr( $archetype ); ?>" aria-labelledby="ns-product-intro-heading">
	<div class="ns-container">
		<div class="ns-product-intro__frame ns-glass-panel">
			<div class="ns-product-intro__visual">
				<?php if ( $visual_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
					<?php
					echo wp_get_attachment_image(
						$visual_id,
						'large',
						false,
						[
							'class'    => 'ns-product-intro__img',
							'loading'  => 'lazy',
							'decoding' => 'async',
							'sizes'    => '(max-width: 960px) 100vw, 46vw',
							'alt'      => $title,
						]
					);
					?>
				<?php else : ?>
					<div class="ns-project-monogram ns-product-intro__monogram" aria-hidden="true">
						<?php if ( '' !== $eyebrow ) : ?>
							<span class="ns-project-monogram__cat"><?php echo esc_html( $eyebrow ); ?></span>
						<?php endif; ?>
						<strong class="ns-project-monogram__title"><?php echo esc_html( $title ); ?></strong>
					</div>
				<?php endif; ?>
				<?php if ( '' !== trim( $demo_url ) ) : ?>
					<a class="ns-product-intro__demo-pill" href="<?php echo esc_url( $demo_url ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="ns-product-intro__demo-icon" aria-hidden="true">▶</span>
						<span><?php echo esc_html( '' !== trim( $demo_label ) ? $demo_label : __( 'Interactive Preview', 'neora-studio' ) ); ?></span>
					</a>
				<?php endif; ?>
			</div>

			<div class="ns-product-intro__body">
				<?php if ( '' !== $eyebrow ) : ?>
					<p class="ns-eyebrow">
						<span class="ns-eyebrow__dot" aria-hidden="true"></span>
						<?php echo esc_html( $eyebrow ); ?>
					</p>
				<?php endif; ?>
				<?php if ( '' !== $title ) : ?>
					<h2 id="ns-product-intro-heading" class="ns-heading ns-product-intro__title"><?php echo esc_html( $title ); ?></h2>
				<?php endif; ?>
				<?php if ( '' !== trim( $copy ) ) : ?>
					<p class="ns-product-intro__copy"><?php echo esc_html( $copy ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $benefits ) ) : ?>
					<div class="ns-product-intro__benefits">
						<?php foreach ( $benefits as $benefit ) : ?>
							<article class="ns-intro-benefit">
								<span class="ns-intro-benefit__icon" aria-hidden="true">
									<?php echo $render_benefit_icon( (string) ( $benefit['icon'] ?? 'layers' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
								</span>
								<h3 class="ns-intro-benefit__title"><?php echo esc_html( (string) ( $benefit['title'] ?? '' ) ); ?></h3>
								<?php if ( ! empty( $benefit['copy'] ) ) : ?>
									<p class="ns-intro-benefit__copy"><?php echo esc_html( (string) $benefit['copy'] ); ?></p>
								<?php endif; ?>
							</article>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
</section>
