<?php
/**
 * Neora Core — Security & Privacy Tab Template.
 *
 * @var bool                              $requires_otp_setup
 * @var array{at: string, ip: string}     $last_login
 * @var array<int, array<string, mixed>>  $sessions
 * @var array<int, array<string, mixed>>  $passkeys
 * @var array<int, array<string, string>> $devices
 * @var bool                              $show_passkeys
 * @var bool                              $can_add_passkey
 * @var bool                              $show_devices
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_pw_submit_label = $requires_otp_setup ? __( 'Set Initial Password', 'neora-core' ) : __( 'Update Password', 'neora-core' );
$neora_show_passkeys   = isset( $show_passkeys ) ? (bool) $show_passkeys : true;
$neora_can_add_pk      = isset( $can_add_passkey ) ? (bool) $can_add_passkey : true;
$neora_show_devices    = isset( $show_devices ) ? (bool) $show_devices : true;
?>
<div class="neora-account-section-stack">
	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Password Management', 'neora-core' ); ?></h3>
		</div>
		<form class="neora-auth-form" data-neora-password-form="1" data-neora-pw-initialized="<?php echo $requires_otp_setup ? '0' : '1'; ?>" novalidate="novalidate">
			<div class="neora-account-form-grid">
				<?php if ( $requires_otp_setup ) : ?>
					<div class="neora-ui-field neora-account-form-grid__full" data-neora-pw-verify-wrap="1" data-neora-pw-setup-otp="1">
						<label class="neora-ui-label" for="neora-pw-setup-otp"><?php echo esc_html__( 'SMS Verification Code', 'neora-core' ); ?></label>
						<div class="neora-account-actions">
							<input type="text" id="neora-pw-setup-otp" name="otp_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="one-time-code" />
							<?php
							echo UiComponents::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								[
									'type'    => 'button',
									'label'   => __( 'Send Verification Code', 'neora-core' ),
									'variant' => 'glass',
									'size'    => 'sm',
									'attrs'   => [ 'data-neora-pw-send-otp' => '1' ],
								]
							);
							?>
						</div>
						<p class="neora-ui-hint"><?php echo esc_html__( 'Verify ownership of your mobile number before setting an initial password.', 'neora-core' ); ?></p>
					</div>
				<?php else : ?>
					<div class="neora-ui-field neora-account-form-grid__full" data-neora-pw-verify-wrap="1">
						<label class="neora-ui-label" for="neora-curr-pw"><?php echo esc_html__( 'Current Password', 'neora-core' ); ?></label>
						<input type="password" id="neora-curr-pw" name="current_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="current-password" />
					</div>
				<?php endif; ?>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-new-pw"><?php echo esc_html__( 'New Password', 'neora-core' ); ?></label>
					<input type="password" id="neora-new-pw" name="new_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" minlength="8" autocomplete="new-password" />
				</div>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-conf-pw"><?php echo esc_html__( 'Confirm New Password', 'neora-core' ); ?></label>
					<input type="password" id="neora-conf-pw" name="confirm_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" minlength="8" autocomplete="new-password" />
				</div>
			</div>
			<div data-neora-password-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
			<div><?php echo UiComponents::button( [ 'type' => 'submit', 'label' => $neora_pw_submit_label, 'variant' => 'primary' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</form>
	</div>

	<?php if ( $neora_show_passkeys ) : ?>
	<div class="neora-account-subpanel" data-neora-passkeys-panel="1">
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Passkeys (WebAuthn / Biometrics)', 'neora-core' ); ?></h3>
				<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Use Face ID, Touch ID, Windows Hello, or a hardware key for phishing-resistant passwordless sign-in.', 'neora-core' ); ?></p>
			</div>
			<?php if ( $neora_can_add_pk ) : ?>
			<?php echo UiComponents::button( [ 'label' => __( 'Add Passkey', 'neora-core' ), 'variant' => 'primary', 'size' => 'sm', 'attrs' => [ 'data-neora-register-passkey' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
		</div>
		<div data-neora-passkey-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
		<div class="neora-account-list" data-neora-passkey-list="1">
			<?php if ( empty( $passkeys ) ) : ?>
				<p class="neora-account-subpanel__desc" data-neora-passkey-empty="1"><?php echo esc_html__( 'No passkeys registered yet.', 'neora-core' ); ?></p>
			<?php else : ?>
				<?php foreach ( $passkeys as $neora_pk ) : ?>
					<div class="neora-account-list-item" data-neora-passkey-row="<?php echo esc_attr( (string) $neora_pk['id'] ); ?>">
						<div>
							<p class="neora-account-list-item__title"><?php echo esc_html( (string) $neora_pk['label'] ); ?></p>
							<p class="neora-account-list-item__meta neora-ui-ltr"><?php echo esc_html( (string) ( $neora_pk['created_at'] ?? '' ) ); ?></p>
						</div>
						<?php echo UiComponents::button( [ 'label' => __( 'Remove', 'neora-core' ), 'variant' => 'ghost', 'size' => 'sm', 'attrs' => [ 'data-neora-delete-passkey' => (string) $neora_pk['id'] ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	</div>

	<?php endif; ?>

	<div class="neora-account-subpanel" data-neora-sessions-panel="1">
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Active Sessions & Login Security', 'neora-core' ); ?></h3>
				<?php if ( '' !== $last_login['at'] ) : ?>
					<p class="neora-account-subpanel__desc">
						<?php echo esc_html__( 'Last sign-in:', 'neora-core' ); ?>
						<span class="neora-ui-ltr"><?php echo esc_html( $last_login['at'] . ( '' !== $last_login['ip'] ? ' (' . $last_login['ip'] . ')' : '' ) ); ?></span>
					</p>
				<?php else : ?>
					<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Review devices currently signed in to your account.', 'neora-core' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
			if ( count( $sessions ) > 1 ) {
				echo UiComponents::button( [ 'label' => __( 'Sign Out Other Devices', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm', 'attrs' => [ 'data-neora-revoke-session' => '__others__' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
		<?php if ( empty( $sessions ) ) : ?>
			<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'No session metadata available.', 'neora-core' ); ?></p>
		<?php else : ?>
			<div class="neora-account-list" data-neora-session-list="1">
				<?php
				foreach ( $sessions as $neora_session ) :
					$neora_is_current = ! empty( $neora_session['is_current'] );
					?>
					<div class="neora-account-list-item" data-neora-session-row="<?php echo esc_attr( (string) $neora_session['verifier'] ); ?>" data-neora-session-current="<?php echo $neora_is_current ? '1' : '0'; ?>">
						<div>
							<p class="neora-account-list-item__title"><?php echo esc_html( (string) $neora_session['ua'] ); ?></p>
							<p class="neora-account-list-item__meta neora-ui-ltr"><?php echo esc_html( trim( $neora_session['ip'] . ' · ' . $neora_session['login_time'], ' ·' ) ); ?></p>
						</div>
						<?php
						echo $neora_is_current // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							? UiComponents::badge( __( 'Current Device', 'neora-core' ), 'success' )
							: UiComponents::button( [ 'label' => __( 'Revoke', 'neora-core' ), 'variant' => 'ghost', 'size' => 'sm', 'attrs' => [ 'data-neora-revoke-session' => (string) $neora_session['verifier'] ] ] );
						?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( $neora_show_devices ) : ?>
	<div class="neora-account-subpanel" data-neora-devices-panel="1">
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Trusted Devices', 'neora-core' ); ?></h3>
				<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Devices recognized by adaptive risk protection.', 'neora-core' ); ?></p>
			</div>
		</div>
		<div class="neora-account-list" data-neora-device-list="1">
			<?php if ( empty( $devices ) ) : ?>
				<p class="neora-account-subpanel__desc" data-neora-device-empty="1"><?php echo esc_html__( 'No trusted devices recorded yet.', 'neora-core' ); ?></p>
			<?php else : ?>
				<?php foreach ( $devices as $neora_dev ) : ?>
					<div class="neora-account-list-item" data-neora-device-row="<?php echo esc_attr( (string) $neora_dev['id'] ); ?>">
						<div>
							<p class="neora-account-list-item__title"><?php echo esc_html( '' !== $neora_dev['ua'] ? $neora_dev['ua'] : __( 'Browser Device', 'neora-core' ) ); ?></p>
							<p class="neora-account-list-item__meta neora-ui-ltr"><?php echo esc_html( trim( $neora_dev['ip'] . ' · ' . $neora_dev['method'] . ' · ' . $neora_dev['last_seen'], ' ·' ) ); ?></p>
						</div>
						<?php echo UiComponents::button( [ 'label' => __( 'Untrust', 'neora-core' ), 'variant' => 'ghost', 'size' => 'sm', 'attrs' => [ 'data-neora-revoke-device' => (string) $neora_dev['id'] ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	</div>

	<?php endif; ?>

	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Personal Data & Privacy Export', 'neora-core' ); ?></h3>
				<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Download a structured JSON copy of your profile, settings, and activity log.', 'neora-core' ); ?></p>
			</div>
			<?php echo UiComponents::button( [ 'label' => __( 'Export Personal Data', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm', 'attrs' => [ 'data-neora-privacy-export' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<div data-neora-privacy-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
	</div>
</div>
