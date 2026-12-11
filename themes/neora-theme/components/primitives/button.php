<?php
/**
 * Neora Primitive — Button / Action Link.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_label   = isset( $neora_args['label'] ) ? (string) $neora_args['label'] : '';
$neora_href    = isset( $neora_args['href'] ) ? trim( (string) $neora_args['href'] ) : '';
$neora_type    = isset( $neora_args['type'] ) ? (string) $neora_args['type'] : 'button';
$neora_variant = isset( $neora_args['variant'] ) ? sanitize_key( (string) $neora_args['variant'] ) : 'primary';
$neora_size    = isset( $neora_args['size'] ) ? sanitize_key( (string) $neora_args['size'] ) : 'md';
$neora_extra   = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_classes = trim( sprintf( 'neora-btn neora-btn--%s neora-btn--%s %s', $neora_variant, $neora_size, $neora_extra ) );
$neora_attrs   = isset( $neora_args['attrs'] ) && is_array( $neora_args['attrs'] ) ? $neora_args['attrs'] : [];
$neora_attr_s  = '';

foreach ( $neora_attrs as $neora_k => $neora_v ) {
	if ( ! is_string( $neora_k ) || '' === $neora_k ) {
		continue;
	}
	$neora_attr_k = preg_replace( '/[^a-zA-Z0-9_\-:]/', '', $neora_k ) ?? '';
	if ( '' !== $neora_attr_k ) {
		$neora_attr_s .= ' ' . $neora_attr_k . '="' . esc_attr( (string) $neora_v ) . '"';
	}
}

if ( '' !== $neora_href ) :
	$neora_target = isset( $neora_args['target'] ) ? trim( (string) $neora_args['target'] ) : '';
	$neora_rel    = isset( $neora_args['rel'] ) ? trim( (string) $neora_args['rel'] ) : ( '_blank' === $neora_target ? 'noopener noreferrer' : '' );
	?>
	<a
		class="<?php echo esc_attr( $neora_classes ); ?>"
		href="<?php echo esc_url( $neora_href ); ?>"<?php echo '' !== $neora_target ? ' target="' . esc_attr( $neora_target ) . '"' : ''; ?><?php echo '' !== $neora_rel ? ' rel="' . esc_attr( $neora_rel ) . '"' : ''; ?><?php echo $neora_attr_s; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above. ?>
	><?php echo esc_html( $neora_label ); ?></a>
	<?php
else :
	$neora_btn_type = in_array( $neora_type, [ 'button', 'submit', 'reset' ], true ) ? $neora_type : 'button';
	?>
	<button
		type="<?php echo esc_attr( $neora_btn_type ); ?>"
		class="<?php echo esc_attr( $neora_classes ); ?>"<?php echo $neora_attr_s; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above. ?>
	><?php echo esc_html( $neora_label ); ?></button>
	<?php
endif;
