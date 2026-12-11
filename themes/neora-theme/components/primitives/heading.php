<?php
/**
 * Neora Primitive — Semantic Heading.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_text  = isset( $neora_args['text'] ) ? (string) $neora_args['text'] : '';
$neora_level = isset( $neora_args['level'] ) ? (int) $neora_args['level'] : 2;
$neora_level = max( 1, min( 6, $neora_level ) );
$neora_size  = isset( $neora_args['size'] ) ? sanitize_key( (string) $neora_args['size'] ) : 'lg';
$neora_id    = isset( $neora_args['id'] ) ? trim( (string) $neora_args['id'] ) : '';
$neora_extra = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls   = trim( sprintf( 'neora-heading neora-heading--%s %s', $neora_size, $neora_extra ) );
?>
<h<?php echo (int) $neora_level; ?><?php echo '' !== $neora_id ? ' id="' . esc_attr( $neora_id ) . '"' : ''; ?> class="<?php echo esc_attr( $neora_cls ); ?>"><?php echo esc_html( $neora_text ); ?></h<?php echo (int) $neora_level; ?>>
