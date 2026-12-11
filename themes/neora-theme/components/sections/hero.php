<?php
/**
 * Neora Section — Hero Banner.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_eyebrow  = isset( $neora_args['eyebrow'] ) ? (string) $neora_args['eyebrow'] : '';
$neora_title    = isset( $neora_args['title'] ) ? (string) $neora_args['title'] : '';
$neora_subtitle = isset( $neora_args['subtitle'] ) ? (string) $neora_args['subtitle'] : '';
$neora_p_label  = isset( $neora_args['primary_label'] ) ? (string) $neora_args['primary_label'] : '';
$neora_p_href   = isset( $neora_args['primary_href'] ) ? (string) $neora_args['primary_href'] : '';
$neora_s_label  = isset( $neora_args['secondary_label'] ) ? (string) $neora_args['secondary_label'] : '';
$neora_s_href   = isset( $neora_args['secondary_href'] ) ? (string) $neora_args['secondary_href'] : '';
$neora_align    = isset( $neora_args['align'] ) && 'center' === $neora_args['align'] ? 'center' : 'start';
$neora_extra    = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls      = trim( sprintf( 'neora-hero neora-hero--%s %s', $neora_align, $neora_extra ) );
?>
<section class="<?php echo esc_attr( $neora_cls ); ?>">
	<div class="neora-container neora-hero__inner">
		<?php if ( '' !== $neora_eyebrow ) : ?>
			<?php
			neora_theme_render_component(
				'primitives/badge',
				[
					'label'   => $neora_eyebrow,
					'variant' => 'accent',
				],
				true
			);
			?>
		<?php endif; ?>

		<?php if ( '' !== $neora_title ) : ?>
			<?php
			neora_theme_render_component(
				'primitives/heading',
				[
					'text'  => $neora_title,
					'level' => 1,
					'size'  => '3xl',
					'class' => 'neora-hero__title',
				],
				true
			);
			?>
		<?php endif; ?>

		<?php if ( '' !== $neora_subtitle ) : ?>
			<p class="neora-hero__subtitle"><?php echo esc_html( $neora_subtitle ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $neora_p_label || '' !== $neora_s_label ) : ?>
			<div class="neora-hero__actions">
				<?php
				if ( '' !== $neora_p_label ) {
					neora_theme_render_component(
						'primitives/button',
						[
							'label'   => $neora_p_label,
							'href'    => $neora_p_href,
							'variant' => 'primary',
						],
						true
					);
				}
				if ( '' !== $neora_s_label ) {
					neora_theme_render_component(
						'primitives/button',
						[
							'label'   => $neora_s_label,
							'href'    => $neora_s_href,
							'variant' => 'secondary',
						],
						true
					);
				}
				?>
			</div>
		<?php endif; ?>
	</div>
</section>
