<?php
/**
 * Neora UI Component — Accessible Tabs.
 *
 * Loads conditional JS asset src/components/tabs.js only when rendered.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_id    = isset( $neora_args['id'] ) ? sanitize_key( (string) $neora_args['id'] ) : 'neora-tabs';
$neora_id    = '' !== $neora_id ? $neora_id : 'neora-tabs';
$neora_label = isset( $neora_args['label'] ) ? (string) $neora_args['label'] : __( 'Content sections', 'neora-theme' );
$neora_items = isset( $neora_args['items'] ) && is_array( $neora_args['items'] ) ? array_values( $neora_args['items'] ) : [];
$neora_extra = \NeoraTheme\Components\ComponentRegistry::sanitize_class_list( $neora_args['class'] ?? '' );
$neora_cls   = trim( 'neora-tabs ' . $neora_extra );
?>
<div id="<?php echo esc_attr( $neora_id ); ?>" class="<?php echo esc_attr( $neora_cls ); ?>" data-neora-tabs="1">
	<div class="neora-tabs__list" role="tablist" aria-label="<?php echo esc_attr( $neora_label ); ?>">
		<?php foreach ( $neora_items as $neora_idx => $neora_item ) : ?>
			<?php
			if ( ! is_array( $neora_item ) ) {
				continue;
			}
			$neora_tab_id    = $neora_id . '-tab-' . $neora_idx;
			$neora_panel_id  = $neora_id . '-panel-' . $neora_idx;
			$neora_tab_title = isset( $neora_item['title'] ) ? (string) $neora_item['title'] : '';
			$neora_selected  = 0 === $neora_idx;
			?>
			<button
				id="<?php echo esc_attr( $neora_tab_id ); ?>"
				type="button"
				role="tab"
				class="neora-tabs__tab"
				aria-selected="<?php echo $neora_selected ? 'true' : 'false'; ?>"
				aria-controls="<?php echo esc_attr( $neora_panel_id ); ?>"
				tabindex="<?php echo $neora_selected ? '0' : '-1'; ?>"
				data-neora-tab-trigger="<?php echo (int) $neora_idx; ?>"
			><?php echo esc_html( $neora_tab_title ); ?></button>
		<?php endforeach; ?>
	</div>

	<?php foreach ( $neora_items as $neora_idx => $neora_item ) : ?>
		<?php
		if ( ! is_array( $neora_item ) ) {
			continue;
		}
		$neora_tab_id   = $neora_id . '-tab-' . $neora_idx;
		$neora_panel_id = $neora_id . '-panel-' . $neora_idx;
		$neora_selected = 0 === $neora_idx;
		$neora_html     = isset( $neora_item['html'] ) ? (string) $neora_item['html'] : '';
		$neora_content  = isset( $neora_item['content'] ) ? (string) $neora_item['content'] : '';
		?>
		<div
			id="<?php echo esc_attr( $neora_panel_id ); ?>"
			role="tabpanel"
			class="neora-tabs__panel"
			aria-labelledby="<?php echo esc_attr( $neora_tab_id ); ?>"
			data-neora-tab-panel="<?php echo (int) $neora_idx; ?>"<?php echo $neora_selected ? '' : ' hidden'; ?>
		>
			<?php
			if ( '' !== $neora_html ) {
				echo $neora_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted tab panel HTML.
			} elseif ( '' !== $neora_content ) {
				echo '<p>' . esc_html( $neora_content ) . '</p>';
			}
			?>
		</div>
	<?php endforeach; ?>
</div>
