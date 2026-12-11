<?php
/**
 * Neora Layout — Container Wrapper.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_allowed_tags = [ 'div', 'section', 'article', 'aside', 'main' ];
$neora_tag          = isset( $neora_args['tag'] ) && in_array( $neora_args['tag'], $neora_allowed_tags, true )
	? $neora_args['tag']
	: 'div';
$neora_width        = isset( $neora_args['width'] ) ? sanitize_key( (string) $neora_args['width'] ) : 'default';
$neora_extra        = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls          = trim( sprintf( 'neora-container neora-container--%s %s', $neora_width, $neora_extra ) );
$neora_html         = isset( $neora_args['html'] ) ? (string) $neora_args['html'] : '';
$neora_content      = isset( $neora_args['content'] ) ? (string) $neora_args['content'] : '';
?>
<<?php echo esc_attr( $neora_tag ); ?> class="<?php echo esc_attr( $neora_cls ); ?>">
	<?php
	if ( '' !== $neora_html ) {
		echo $neora_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted layout slot HTML.
	} elseif ( '' !== $neora_content ) {
		echo esc_html( $neora_content );
	}
	?>
</<?php echo esc_attr( $neora_tag ); ?>>
