<?php
/**
 * Neora Core — Account Sidebar User Summary Partial.
 *
 * @var array<string, mixed> $profile
 * @var string               $monogram
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_mobile_display = '' !== (string) ( $profile['mobile_local'] ?? '' )
	? (string) $profile['mobile_local']
	: (string) ( $profile['mobile_e164'] ?? '' );
$neora_email          = (string) ( $profile['user_email'] ?? '' );
$neora_show_email     = '' !== $neora_email && '' === $neora_mobile_display;
?>
<div class="neora-account-user">
	<span class="neora-account-avatar" aria-hidden="true" data-neora-avatar-preview="1">
		<?php if ( ! empty( $profile['avatar_url'] ) ) : ?>
			<img src="<?php echo esc_url( (string) $profile['avatar_url'] ); ?>" alt="<?php echo esc_attr( (string) $profile['display_name'] ); ?>" />
		<?php else : ?>
			<span data-neora-account-monogram="1"><?php echo esc_html( $monogram ); ?></span>
		<?php endif; ?>
	</span>
	<div class="neora-account-user__meta">
		<p class="neora-account-user__name" data-neora-account-display-name="1"><?php echo esc_html( (string) $profile['display_name'] ); ?></p>
		<span class="neora-account-user__mobile neora-ui-ltr" data-neora-account-mobile="1"<?php echo '' === $neora_mobile_display ? ' hidden="hidden"' : ''; ?>><?php echo esc_html( $neora_mobile_display ); ?></span>
		<p class="neora-account-user__email neora-ui-ltr" data-neora-account-email="1"<?php echo $neora_show_email ? '' : ' hidden="hidden"'; ?>><?php echo esc_html( $neora_email ); ?></p>
	</div>
</div>
