<?php
/**
 * Neora Core — Mobile Account Topbar Partial.
 *
 * @var string               $tab_title
 * @var array<string, mixed> $profile
 * @var string               $monogram
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
?>
<header class="neora-account-topbar" data-neora-account-topbar="1">
	<button
		type="button"
		class="neora-ui-btn neora-ui-btn--ghost neora-account-topbar__trigger"
		data-neora-drawer-open="neora-account-drawer"
		aria-controls="neora-account-drawer"
		aria-expanded="false"
		aria-label="<?php echo esc_attr__( 'Open navigation menu', 'neora-core' ); ?>"
	>
		<?php echo UiComponents::icon( 'menu' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</button>
	<div class="neora-account-topbar__title-group">
		<span class="neora-account-topbar__eyebrow"><?php echo esc_html__( 'Account', 'neora-core' ); ?></span>
		<span class="neora-account-topbar__title"><?php echo esc_html( $tab_title ); ?></span>
	</div>
	<span class="neora-account-avatar neora-account-avatar--sm" aria-hidden="true" data-neora-avatar-preview="1">
		<?php if ( ! empty( $profile['avatar_url'] ) ) : ?>
			<img src="<?php echo esc_url( (string) $profile['avatar_url'] ); ?>" alt="<?php echo esc_attr( (string) $profile['display_name'] ); ?>" />
		<?php else : ?>
			<span data-neora-account-monogram="1"><?php echo esc_html( $monogram ); ?></span>
		<?php endif; ?>
	</span>
</header>
