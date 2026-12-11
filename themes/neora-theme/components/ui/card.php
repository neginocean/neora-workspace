<?php
/**
 * Neora UI Component — Card.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_title   = isset( $neora_args['title'] ) ? (string) $neora_args['title'] : '';
$neora_eyebrow = isset( $neora_args['eyebrow'] ) ? (string) $neora_args['eyebrow'] : '';
$neora_desc    = isset( $neora_args['description'] ) ? (string) $neora_args['description'] : '';
$neora_html    = isset( $neora_args['html'] ) ? (string) $neora_args['html'] : '';
$neora_href    = isset( $neora_args['href'] ) ? trim( (string) $neora_args['href'] ) : '';
$neora_cta     = isset( $neora_args['cta_label'] ) ? (string) $neora_args['cta_label'] : '';
$neora_extra   = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls     = trim( 'neora-card ' . $neora_extra );
?>
<article class="<?php echo esc_attr( $neora_cls ); ?>">
	<?php if ( '' !== $neora_eyebrow ) : ?>
		<div class="neora-card__eyebrow">
			<?php
			neora_theme_render_component(
				'primitives/badge',
				[ 'label' => $neora_eyebrow ],
				true
			);
			?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $neora_title ) : ?>
		<h3 class="neora-card__title"><?php echo esc_html( $neora_title ); ?></h3>
	<?php endif; ?>

	<?php if ( '' !== $neora_desc ) : ?>
		<p class="neora-card__body"><?php echo esc_html( $neora_desc ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $neora_html ) : ?>
		<div class="neora-card__slot">
			<?php echo $neora_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted component slot HTML. ?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $neora_href && '' !== $neora_cta ) : ?>
		<div class="neora-card__actions">
			<?php
			neora_theme_render_component(
				'primitives/button',
				[
					'label'   => $neora_cta,
					'href'    => $neora_href,
					'variant' => 'secondary',
					'size'    => 'sm',
				],
				true
			);
			?>
		</div>
	<?php endif; ?>
</article>
