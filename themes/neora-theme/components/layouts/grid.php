<?php
/**
 * Neora Layout — Responsive CSS Grid.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_columns = isset( $neora_args['columns'] ) ? max( 1, min( 4, (int) $neora_args['columns'] ) ) : 3;
$neora_gap     = isset( $neora_args['gap'] ) ? sanitize_key( (string) $neora_args['gap'] ) : 'md';
$neora_items   = isset( $neora_args['items'] ) && is_array( $neora_args['items'] ) ? $neora_args['items'] : [];
$neora_html    = isset( $neora_args['html'] ) ? (string) $neora_args['html'] : '';
$neora_extra   = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls     = trim( sprintf( 'neora-grid neora-grid--cols-%d neora-grid--gap-%s %s', $neora_columns, $neora_gap, $neora_extra ) );
?>
<div class="<?php echo esc_attr( $neora_cls ); ?>">
	<?php
	if ( '' !== $neora_html ) {
		echo $neora_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted grid slot HTML.
	} else {
		foreach ( $neora_items as $neora_item_html ) {
			echo $neora_item_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered item HTML.
		}
	}
	?>
</div>
