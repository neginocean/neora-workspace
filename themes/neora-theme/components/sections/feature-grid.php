<?php
/**
 * Neora Section — Responsive Feature Card Grid.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_title    = isset( $neora_args['title'] ) ? (string) $neora_args['title'] : '';
$neora_subtitle = isset( $neora_args['subtitle'] ) ? (string) $neora_args['subtitle'] : '';
$neora_items    = isset( $neora_args['items'] ) && is_array( $neora_args['items'] ) ? $neora_args['items'] : [];
$neora_columns  = isset( $neora_args['columns'] ) ? max( 1, min( 4, (int) $neora_args['columns'] ) ) : 3;
$neora_extra    = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls      = trim( 'neora-feature-section ' . $neora_extra );
$neora_cards    = [];

foreach ( $neora_items as $neora_item ) {
	if ( is_array( $neora_item ) ) {
		$neora_cards[] = neora_theme_render_component( 'ui/card', $neora_item );
	}
}
?>
<section class="<?php echo esc_attr( $neora_cls ); ?>">
	<div class="neora-container">
		<?php if ( '' !== $neora_title ) : ?>
			<header class="neora-section-header">
				<?php
				neora_theme_render_component(
					'primitives/heading',
					[
						'text'  => $neora_title,
						'level' => 2,
						'size'  => '2xl',
					],
					true
				);
				?>
				<?php if ( '' !== $neora_subtitle ) : ?>
					<p class="neora-section-header__subtitle"><?php echo esc_html( $neora_subtitle ); ?></p>
				<?php endif; ?>
			</header>
		<?php endif; ?>

		<?php
		neora_theme_render_component(
			'layouts/grid',
			[
				'columns' => $neora_columns,
				'items'   => $neora_cards,
			],
			true
		);
		?>
	</div>
</section>
