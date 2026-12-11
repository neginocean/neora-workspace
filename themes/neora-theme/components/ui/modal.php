<?php
/**
 * Neora UI Component — Accessible Dialog Modal.
 *
 * Loads conditional JS asset src/components/modal.js only when rendered.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_id          = isset( $neora_args['id'] ) ? sanitize_key( (string) $neora_args['id'] ) : 'neora-modal';
$neora_id          = '' !== $neora_id ? $neora_id : 'neora-modal';
$neora_title       = isset( $neora_args['title'] ) ? (string) $neora_args['title'] : '';
$neora_content     = isset( $neora_args['content'] ) ? (string) $neora_args['content'] : '';
$neora_html        = isset( $neora_args['html'] ) ? (string) $neora_args['html'] : '';
$neora_close_label = isset( $neora_args['close_label'] ) ? (string) $neora_args['close_label'] : __( 'Close dialog', 'neora-theme' );
$neora_extra       = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls         = trim( 'neora-modal ' . $neora_extra );
$neora_title_id    = $neora_id . '-title';
?>
<div
	id="<?php echo esc_attr( $neora_id ); ?>"
	class="<?php echo esc_attr( $neora_cls ); ?>"
	role="dialog"
	aria-modal="true"
	aria-labelledby="<?php echo esc_attr( $neora_title_id ); ?>"
	aria-hidden="true"
	data-neora-modal="1"
	hidden
>
	<div class="neora-modal__backdrop" data-neora-modal-close="<?php echo esc_attr( $neora_id ); ?>"></div>
	<div class="neora-modal__panel" role="document">
		<header class="neora-modal__header">
			<h2 id="<?php echo esc_attr( $neora_title_id ); ?>" class="neora-modal__title"><?php echo esc_html( $neora_title ); ?></h2>
			<button
				type="button"
				class="neora-modal__close"
				data-neora-modal-close="<?php echo esc_attr( $neora_id ); ?>"
				aria-label="<?php echo esc_attr( $neora_close_label ); ?>"
			>&times;</button>
		</header>
		<div class="neora-modal__body">
			<?php
			if ( '' !== $neora_html ) {
				echo $neora_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted component slot HTML.
			} elseif ( '' !== $neora_content ) {
				echo '<p>' . esc_html( $neora_content ) . '</p>';
			}
			?>
		</div>
	</div>
</div>
