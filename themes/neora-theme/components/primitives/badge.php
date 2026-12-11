<?php
/**
 * Neora Primitive — Status / Category Badge.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_label   = isset( $neora_args['label'] ) ? (string) $neora_args['label'] : '';
$neora_variant = isset( $neora_args['variant'] ) ? sanitize_key( (string) $neora_args['variant'] ) : 'neutral';
$neora_extra   = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_classes = trim( sprintf( 'neora-badge neora-badge--%s %s', $neora_variant, $neora_extra ) );
?>
<span class="<?php echo esc_attr( $neora_classes ); ?>"><?php echo esc_html( $neora_label ); ?></span>
