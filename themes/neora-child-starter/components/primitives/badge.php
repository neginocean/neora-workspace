<?php
/**
 * Neora Child Starter — Overridden Badge Primitive.
 *
 * Automatically takes precedence over themes/neora-theme/components/primitives/badge.php
 * whenever this child theme is active.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_label   = isset( $neora_args['label'] ) ? (string) $neora_args['label'] : '';
$neora_variant = isset( $neora_args['variant'] ) ? sanitize_key( (string) $neora_args['variant'] ) : 'neutral';
$neora_extra   = class_exists( '\\NeoraTheme\\Components\\ComponentRegistry' )
	? \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' )
	: '';
$neora_classes = trim( sprintf( 'neora-badge neora-badge--child neora-badge--%s %s', $neora_variant, $neora_extra ) );
?>
<span class="<?php echo esc_attr( $neora_classes ); ?>" data-neora-child-badge="1"><?php echo esc_html( $neora_label ); ?></span>
