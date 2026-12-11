<?php
/**
 * Neora Theme — Core Account Tab Content Renderer.
 *
 * Child themes may override this file at `components/core/account-tab.php`.
 *
 * @package NeoraTheme\Integration
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_tab_data   = isset( $neora_args['tab_data'] ) && is_array( $neora_args['tab_data'] ) ? $neora_args['tab_data'] : [];
$neora_type       = isset( $neora_tab_data['type'] ) ? (string) $neora_tab_data['type'] : (string) ( $neora_args['active_tab'] ?? 'dashboard' );
$neora_profile    = isset( $neora_args['profile'] ) && is_array( $neora_args['profile'] ) ? $neora_args['profile'] : [];
$neora_custom     = isset( $neora_tab_data['custom_html'] ) ? (string) $neora_tab_data['custom_html'] : '';
?>
<div class="neora-account-panel" data-neora-account-tab="<?php echo esc_attr( $neora_type ); ?>">
	<?php if ( 'custom' === $neora_type && '' !== $neora_custom ) : ?>
		<div class="neora-account-panel__custom">
			<?php echo $neora_custom; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Extension tab HTML provided via neora_account_tabs filter. ?>
		</div>
	<?php elseif ( 'profile' === $neora_type ) : ?>
		<form class="neora-auth-form" data-neora-account-profile-form="1">
			<div class="neora-field">
				<label class="neora-field__label" for="neora-account-display-name"><?php esc_html_e( 'Display name', 'neora-theme' ); ?></label>
				<input id="neora-account-display-name" class="neora-input" type="text" name="display_name" value="<?php echo esc_attr( (string) ( $neora_profile['display_name'] ?? '' ) ); ?>" />
			</div>
			<div class="neora-field">
				<label class="neora-field__label" for="neora-account-email"><?php esc_html_e( 'Email address', 'neora-theme' ); ?></label>
				<input id="neora-account-email" class="neora-input" type="email" name="email" value="<?php echo esc_attr( (string) ( $neora_profile['email'] ?? '' ) ); ?>" />
			</div>
			<button type="submit" class="neora-btn neora-btn--primary neora-btn--md">
				<?php esc_html_e( 'Save profile', 'neora-theme' ); ?>
			</button>
		</form>
	<?php else : ?>
		<div class="neora-account-panel__summary">
			<?php
			if ( ! empty( $neora_tab_data['message'] ) ) {
				echo '<p>' . esc_html( (string) $neora_tab_data['message'] ) . '</p>';
			} elseif ( ! empty( $neora_tab_data['items'] ) && is_array( $neora_tab_data['items'] ) ) {
				echo '<ul class="neora-account-panel__list">';
				foreach ( $neora_tab_data['items'] as $neora_item ) {
					$neora_item_label = is_array( $neora_item ) ? (string) ( $neora_item['label'] ?? '' ) : (string) $neora_item;
					if ( '' !== $neora_item_label ) {
						echo '<li>' . esc_html( $neora_item_label ) . '</li>';
					}
				}
				echo '</ul>';
			} else {
				echo '<p>' . esc_html__( 'Welcome to your account workspace.', 'neora-theme' ) . '</p>';
			}
			?>
		</div>
	<?php endif; ?>
</div>
