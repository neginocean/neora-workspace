<?php
/**
 * Neora Core — My Profile Tab Template.
 *
 * @var array<string, mixed> $profile
 * @var bool                 $has_custom_avatar
 * @var string               $monogram
 * @var bool                 $pw_initialized
 * @var bool                 $requires_mobile_step_up
 * @var string               $default_country
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_email_badge_cls   = ! empty( $profile['email_verified'] ) ? 'neora-ui-badge neora-ui-badge--success' : 'neora-ui-badge neora-ui-badge--neutral';
$neora_email_badge_label = ! empty( $profile['email_verified'] ) ? __( 'Email Verified', 'neora-core' ) : __( 'No Email Added', 'neora-core' );
$neora_pending_email_val = (string) ( $profile['pending_email'] ?? '' );
$neora_mobile_value      = '' !== (string) ( $profile['mobile_local'] ?? '' )
	? (string) $profile['mobile_local']
	: (string) ( $profile['mobile_e164'] ?? '' );
$neora_remove_attrs      = [
	'data-neora-avatar-remove' => '1',
	'data-neora-monogram'      => $monogram,
];
if ( ! $has_custom_avatar ) {
	$neora_remove_attrs['hidden'] = 'hidden';
}
?>
<div class="neora-account-section-stack">
	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Profile Picture & Verification', 'neora-core' ); ?></h3>
				<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Upload a JPG, PNG, or WebP avatar up to 2 MB.', 'neora-core' ); ?></p>
			</div>
			<div class="neora-account-actions" data-neora-verification-badges="1">
				<?php
				echo ! empty( $profile['mobile_verified'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					? UiComponents::badge( __( 'Mobile Verified', 'neora-core' ), 'success' )
					: UiComponents::badge( __( 'Mobile Unverified', 'neora-core' ), 'warning' );
				?>
				<span class="<?php echo esc_attr( $neora_email_badge_cls ); ?>" data-neora-email-badge="1"><?php echo esc_html( $neora_email_badge_label ); ?></span>
				<span class="neora-ui-badge neora-ui-badge--warning" data-neora-pending-email-badge="1"<?php echo '' === $neora_pending_email_val ? ' hidden="hidden"' : ''; ?>><?php echo esc_html__( 'Email Verification Pending', 'neora-core' ); ?></span>
			</div>
		</div>
		<form class="neora-auth-form" data-neora-avatar-form="1" enctype="multipart/form-data">
			<div class="neora-account-avatar-row">
				<span class="neora-account-avatar neora-account-avatar--lg" data-neora-avatar-preview="1">
					<?php if ( ! empty( $profile['avatar_url'] ) ) : ?>
						<img src="<?php echo esc_url( (string) $profile['avatar_url'] ); ?>" alt="<?php echo esc_attr( (string) $profile['display_name'] ); ?>" />
					<?php else : ?>
						<span data-neora-account-monogram="1"><?php echo esc_html( $monogram ); ?></span>
					<?php endif; ?>
				</span>
				<div class="neora-account-avatar-controls">
					<?php
					echo UiComponents::file_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						[
							'id'           => 'neora-avatar-input',
							'name'         => 'avatar',
							'button_label' => __( 'Choose Image', 'neora-core' ),
							'placeholder'  => __( 'JPG, PNG, or WebP (max 2 MB)', 'neora-core' ),
							'accept'       => 'image/jpeg,image/png,image/webp',
							'attrs'        => [ 'data-neora-avatar-input' => '1' ],
						]
					);
					echo UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Upload Picture', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo UiComponents::button( [ 'type' => 'button', 'label' => __( 'Remove Picture', 'neora-core' ), 'variant' => 'ghost', 'size' => 'sm', 'attrs' => $neora_remove_attrs ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</div>
			</div>
			<div data-neora-avatar-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
		</form>
	</div>

	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Personal Information', 'neora-core' ); ?></h3>
		</div>
		<form class="neora-auth-form" data-neora-profile-form="1" data-neora-initial-email="<?php echo esc_attr( (string) $profile['user_email'] ); ?>" novalidate="novalidate">
			<div class="neora-account-form-grid">
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-acc-first-name"><?php echo esc_html__( 'First Name', 'neora-core' ); ?></label>
					<input type="text" id="neora-acc-first-name" name="first_name" class="neora-ui-input" value="<?php echo esc_attr( (string) $profile['first_name'] ); ?>" />
				</div>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-acc-last-name"><?php echo esc_html__( 'Last Name', 'neora-core' ); ?></label>
					<input type="text" id="neora-acc-last-name" name="last_name" class="neora-ui-input" value="<?php echo esc_attr( (string) $profile['last_name'] ); ?>" />
				</div>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-acc-display-name"><?php echo esc_html__( 'Display Name', 'neora-core' ); ?></label>
					<input type="text" id="neora-acc-display-name" name="display_name" class="neora-ui-input" value="<?php echo esc_attr( (string) $profile['display_name'] ); ?>" />
				</div>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-acc-email"><?php echo esc_html__( 'Email Address', 'neora-core' ); ?></label>
					<input type="email" id="neora-acc-email" name="user_email" class="neora-ui-input neora-ui-ltr" dir="ltr" value="<?php echo esc_attr( (string) $profile['user_email'] ); ?>" />
				</div>
				<?php if ( $pw_initialized ) : ?>
					<div class="neora-ui-field neora-account-form-grid__full" data-neora-email-step-up="1" hidden="hidden">
						<label class="neora-ui-label" for="neora-email-curr-pw"><?php echo esc_html__( 'Current Password', 'neora-core' ); ?></label>
						<input type="password" id="neora-email-curr-pw" name="current_password" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="current-password" />
						<p class="neora-ui-hint"><?php echo esc_html__( 'Required to confirm your identity when changing your email address.', 'neora-core' ); ?></p>
					</div>
				<?php else : ?>
					<div class="neora-ui-field neora-account-form-grid__full" data-neora-email-step-up="1" hidden="hidden">
						<label class="neora-ui-label" for="neora-email-stepup-otp"><?php echo esc_html__( 'Mobile Verification Code', 'neora-core' ); ?></label>
						<div class="neora-account-actions">
							<input type="text" id="neora-email-stepup-otp" name="otp_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="one-time-code" />
							<?php
							echo UiComponents::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								[
									'type'    => 'button',
									'label'   => __( 'Send SMS Code', 'neora-core' ),
									'variant' => 'glass',
									'size'    => 'sm',
									'attrs'   => [ 'data-neora-email-send-otp' => '1' ],
								]
							);
							?>
						</div>
						<p class="neora-ui-hint"><?php echo esc_html__( 'Verify with an SMS code before adding or changing your email address.', 'neora-core' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
			<div data-neora-profile-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
			<div><?php echo UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Profile', 'neora-core' ), 'variant' => 'primary' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</form>
	</div>

	<div class="neora-account-subpanel" data-neora-pending-email-box="1"<?php echo '' === $neora_pending_email_val ? ' hidden="hidden"' : ''; ?>>
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Pending Email Verification', 'neora-core' ); ?></h3>
				<p class="neora-account-subpanel__desc">
					<?php echo esc_html__( 'Enter the 6-digit verification code sent to:', 'neora-core' ); ?>
					<strong class="neora-ui-ltr" data-neora-pending-email-label="1"><?php echo esc_html( $neora_pending_email_val ); ?></strong>
				</p>
			</div>
		</div>
		<div class="neora-auth-form">
			<div class="neora-ui-field">
				<label class="neora-ui-label" for="neora-pending-email-code"><?php echo esc_html__( 'Email Verification Code', 'neora-core' ); ?></label>
				<input type="text" id="neora-pending-email-code" name="email_verification_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="one-time-code" />
			</div>
			<div data-neora-email-confirm-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
			<div class="neora-account-actions">
				<?php
				echo UiComponents::button( [ 'type' => 'button', 'label' => __( 'Verify & Update Email', 'neora-core' ), 'variant' => 'primary', 'attrs' => [ 'data-neora-email-confirm' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo UiComponents::button( [ 'type' => 'button', 'label' => __( 'Cancel Change', 'neora-core' ), 'variant' => 'ghost', 'size' => 'sm', 'attrs' => [ 'data-neora-email-cancel' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
	</div>

	<div class="neora-account-subpanel" data-neora-mobile-change="1">
		<div class="neora-account-subpanel__head">
			<div>
				<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Change Verified Mobile Number', 'neora-core' ); ?></h3>
				<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Verify ownership of your new number with a one-time SMS code.', 'neora-core' ); ?></p>
			</div>
			<span class="neora-ui-ltr neora-ui-badge neora-ui-badge--neutral" data-neora-account-mobile="1"<?php echo '' === $neora_mobile_value ? ' hidden="hidden"' : ''; ?>><?php echo esc_html( $neora_mobile_value ); ?></span>
		</div>
		<div class="neora-auth-form">
			<?php if ( $requires_mobile_step_up ) : ?>
				<div class="neora-ui-field" data-neora-mobile-step-up="1">
					<label class="neora-ui-label" for="neora-mobile-curr-pw"><?php echo esc_html__( 'Current Password', 'neora-core' ); ?></label>
					<input type="password" id="neora-mobile-curr-pw" name="current_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="current-password" />
					<p class="neora-ui-hint"><?php echo esc_html__( 'Enter your current password to confirm this change.', 'neora-core' ); ?></p>
				</div>
			<?php endif; ?>
			<?php
			echo UiComponents::phone_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				[
					'id'           => 'neora-new-mobile',
					'mobile_name'  => 'new_mobile',
					'country_name' => 'new_country',
					'label'        => __( 'New Mobile Number', 'neora-core' ),
					'country'      => (string) ( ! empty( $profile['mobile_country'] ) ? $profile['mobile_country'] : $default_country ),
				]
			);
			?>
			<div><?php echo UiComponents::button( [ 'type' => 'button', 'label' => __( 'Send Verification Code', 'neora-core' ), 'variant' => 'glass', 'attrs' => [ 'data-neora-mobile-send' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<div class="neora-auth-form" data-neora-mobile-otp-step="1" hidden="hidden">
				<?php echo UiComponents::otp_field( [ 'id' => 'neora-mobile-otp', 'name' => 'new_mobile_otp' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div><?php echo UiComponents::button( [ 'type' => 'button', 'label' => __( 'Verify & Update Mobile', 'neora-core' ), 'variant' => 'primary', 'attrs' => [ 'data-neora-mobile-verify' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
			<div data-neora-mobile-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
		</div>
	</div>
</div>
