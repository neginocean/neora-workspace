<?php
/**
 * Neora Child Starter — Custom Client CTA Banner Component.
 *
 * Consumes parent --neora-* tokens exclusively without hardcoded brand colors.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_eyebrow = isset( $neora_args['eyebrow'] ) ? (string) $neora_args['eyebrow'] : '';
$neora_title   = isset( $neora_args['title'] ) ? (string) $neora_args['title'] : '';
$neora_summary = isset( $neora_args['summary'] ) ? (string) $neora_args['summary'] : '';
$neora_cta     = isset( $neora_args['cta'] ) ? (string) $neora_args['cta'] : '';
$neora_href    = isset( $neora_args['href'] ) ? (string) $neora_args['href'] : '#';
$neora_extra   = class_exists( '\\NeoraTheme\\Components\\ComponentRegistry' )
	? \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' )
	: '';
$neora_cls     = trim( 'neora-card neora-child-cta ' . $neora_extra );
?>
<section class="<?php echo esc_attr( $neora_cls ); ?>">
	<div class="neora-child-cta__copy">
		<?php
		if ( '' !== $neora_eyebrow && function_exists( 'neora_theme_render_component' ) ) {
			neora_theme_render_component(
				'primitives/badge',
				[
					'label'   => $neora_eyebrow,
					'variant' => 'accent',
				],
				true
			);
		}
		?>
		<?php if ( '' !== $neora_title ) : ?>
			<h2 class="neora-heading neora-heading--2xl"><?php echo esc_html( $neora_title ); ?></h2>
		<?php endif; ?>
		<?php if ( '' !== $neora_summary ) : ?>
			<p class="neora-card__body"><?php echo esc_html( $neora_summary ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $neora_cta && function_exists( 'neora_theme_render_component' ) ) : ?>
		<div class="neora-child-cta__action">
			<?php
			neora_theme_render_component(
				'primitives/button',
				[
					'label'   => $neora_cta,
					'href'    => $neora_href,
					'variant' => 'primary',
				],
				true
			);
			?>
		</div>
	<?php endif; ?>
</section>
