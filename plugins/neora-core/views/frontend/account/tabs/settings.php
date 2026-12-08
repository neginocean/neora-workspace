<?php
/**
 * Neora Core — Account Settings Tab Template.
 *
 * @var array<string, string>      $locales
 * @var string                     $selected_locale
 * @var string                     $selected_theme
 * @var bool                       $is_admin
 * @var array<string, mixed>|null  $del_req
 * @var bool                       $pw_initialized
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_themes = [
	'auto'  => __( 'Match Site Theme', 'neora-core' ),
	'light' => __( 'Light Glass', 'neora-core' ),
	'dark'  => __( 'Dark Glass', 'neora-core' ),
];
?>
<div class="neora-account-section-stack">
	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Language & Display Preferences', 'neora-core' ); ?></h3>
		</div>
		<form class="neora-auth-form" data-neora-settings-form="1">
			<div class="neora-account-form-grid">
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-pref-locale"><?php echo esc_html__( 'Language Preference', 'neora-core' ); ?></label>
					<select id="neora-pref-locale" name="locale" class="neora-ui-select">
						<?php foreach ( $locales as $neora_val => $neora_lbl ) : ?>
							<option value="<?php echo esc_attr( $neora_val ); ?>"<?php echo $selected_locale === $neora_val ? ' selected="selected"' : ''; ?>><?php echo esc_html( $neora_lbl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-pref-theme"><?php echo esc_html__( 'Panel Appearance', 'neora-core' ); ?></label>
					<select id="neora-pref-theme" name="theme" class="neora-ui-select">
						<?php foreach ( $neora_themes as $neora_val => $neora_lbl ) : ?>
							<option value="<?php echo esc_attr( $neora_val ); ?>"<?php echo $selected_theme === $neora_val ? ' selected="selected"' : ''; ?>><?php echo esc_html( $neora_lbl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<div data-neora-settings-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
			<div><?php echo UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Settings', 'neora-core' ), 'variant' => 'primary' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</form>
	</div>

	<div class="neora-account-subpanel neora-account-subpanel--danger" data-neora-delete-panel="1">
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Account Deletion', 'neora-core' ); ?></h3>
				<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Submit a personal data erasure request in accordance with site privacy policies.', 'neora-core' ); ?></p>
			</div>
		</div>
		<div data-neora-delete-body="1">
			<?php if ( $is_admin ) : ?>
				<?php echo UiComponents::alert( __( 'Administrator accounts cannot be deleted from the frontend portal.', 'neora-core' ), 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php elseif ( is_array( $del_req ) ) : ?>
				<?php
				echo UiComponents::alert( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					sprintf(
						__( 'An account deletion request submitted on %s is currently pending review.', 'neora-core' ),
						(string) ( $del_req['requested_at'] ?? '' )
					),
					'warning'
				);
				?>
			<?php else : ?>
				<form class="neora-auth-form" data-neora-delete-form="1">
					<div class="neora-account-form-grid">
						<div class="neora-ui-field">
							<label class="neora-ui-label" for="neora-del-confirm"><?php echo esc_html__( 'Type DELETE to confirm', 'neora-core' ); ?></label>
							<input type="text" id="neora-del-confirm" name="confirmation" class="neora-ui-input neora-ui-ltr" dir="ltr" placeholder="DELETE" required="required" />
						</div>
						<div class="neora-ui-field">
							<label class="neora-ui-label" for="neora-del-reason"><?php echo esc_html__( 'Reason (optional)', 'neora-core' ); ?></label>
							<input type="text" id="neora-del-reason" name="reason" class="neora-ui-input" />
						</div>
						<?php if ( $pw_initialized ) : ?>
							<div class="neora-ui-field neora-account-form-grid__full">
								<label class="neora-ui-label" for="neora-del-curr-pw"><?php echo esc_html__( 'Current Password', 'neora-core' ); ?></label>
								<input type="password" id="neora-del-curr-pw" name="current_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="current-password" />
							</div>
						<?php else : ?>
							<div class="neora-ui-field neora-account-form-grid__full">
								<label class="neora-ui-label" for="neora-del-otp"><?php echo esc_html__( 'SMS Verification Code', 'neora-core' ); ?></label>
								<div class="neora-account-actions">
									<input type="text" id="neora-del-otp" name="otp_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="one-time-code" />
									<?php echo UiComponents::button( [ 'type' => 'button', 'label' => __( 'Send Verification Code', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm', 'attrs' => [ 'data-neora-delete-send-otp' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</div>
							</div>
						<?php endif; ?>
					</div>
					<div data-neora-delete-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
					<div><?php echo UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Request Account Deletion', 'neora-core' ), 'variant' => 'danger' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				</form>
			<?php endif; ?>
		</div>
	</div>
</div>
