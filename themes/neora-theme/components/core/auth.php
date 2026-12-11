<?php
/**
 * Neora Theme — Core Authentication Surface Template.
 *
 * Child themes may override this file at `components/core/auth.php`.
 *
 * @package NeoraTheme\Integration
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_mode      = isset( $neora_args['mode'] ) ? (string) $neora_args['mode'] : 'card';
$neora_modal_id  = isset( $neora_args['modal_id'] ) ? sanitize_key( (string) $neora_args['modal_id'] ) : 'neora-auth-modal';
$neora_modal_id  = '' !== $neora_modal_id ? $neora_modal_id : 'neora-auth-modal';
$neora_dir       = isset( $neora_args['direction'] ) && 'rtl' === $neora_args['direction'] ? 'rtl' : 'ltr';
$neora_logged_in = ! empty( $neora_args['logged_in'] );
$neora_title     = isset( $neora_args['title'] ) && '' !== $neora_args['title'] ? (string) $neora_args['title'] : __( 'Sign in', 'neora-theme' );
$neora_subtitle  = isset( $neora_args['subtitle'] ) ? (string) $neora_args['subtitle'] : '';
$neora_trigger   = isset( $neora_args['trigger_label'] ) && '' !== $neora_args['trigger_label'] ? (string) $neora_args['trigger_label'] : __( 'Sign in', 'neora-theme' );
$neora_redirect  = isset( $neora_args['redirect_url'] ) ? (string) $neora_args['redirect_url'] : '';
$neora_brand     = isset( $neora_args['brand'] ) && is_array( $neora_args['brand'] ) ? $neora_args['brand'] : [];
$neora_user      = isset( $neora_args['user'] ) && is_array( $neora_args['user'] ) ? $neora_args['user'] : [];
$neora_methods   = isset( $neora_args['methods'] ) && is_array( $neora_args['methods'] ) ? $neora_args['methods'] : [];
$neora_phone     = isset( $neora_args['phone'] ) && is_array( $neora_args['phone'] ) ? $neora_args['phone'] : [];

ob_start();
?>
<div
	class="neora-card neora-auth-card"
	dir="<?php echo esc_attr( $neora_dir ); ?>"
	data-neora-auth-surface="1"
	data-neora-redirect="<?php echo esc_url( $neora_redirect ); ?>"
>
	<header class="neora-auth-card__header">
		<?php if ( ! empty( $neora_brand['name'] ) ) : ?>
			<div class="neora-auth-card__brand"><?php echo esc_html( (string) $neora_brand['name'] ); ?></div>
		<?php endif; ?>
		<h2 class="neora-card__title neora-auth-card__title"><?php echo esc_html( $neora_title ); ?></h2>
		<?php if ( '' !== $neora_subtitle ) : ?>
			<p class="neora-card__body neora-auth-card__subtitle"><?php echo esc_html( $neora_subtitle ); ?></p>
		<?php endif; ?>
	</header>

	<?php if ( $neora_logged_in ) : ?>
		<div class="neora-auth-card__signed-in" data-neora-auth-state="signed-in">
			<p class="neora-auth-card__welcome">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: user display name. */
						__( 'Signed in as %s', 'neora-theme' ),
						(string) ( $neora_user['display_name'] ?? '' )
					)
				);
				?>
			</p>
			<div class="neora-auth-card__actions">
				<?php if ( ! empty( $neora_user['account_url'] ) ) : ?>
					<?php
					neora_theme_render_component(
						'primitives/button',
						[
							'label'   => __( 'My Account', 'neora-theme' ),
							'href'    => (string) $neora_user['account_url'],
							'variant' => 'primary',
						],
						true
					);
					?>
				<?php endif; ?>
				<?php if ( ! empty( $neora_user['logout_url'] ) ) : ?>
					<?php
					neora_theme_render_component(
						'primitives/button',
						[
							'label'   => __( 'Log out', 'neora-theme' ),
							'href'    => (string) $neora_user['logout_url'],
							'variant' => 'secondary',
						],
						true
					);
					?>
				<?php endif; ?>
			</div>
		</div>
	<?php else : ?>
		<div class="neora-auth-card__status" role="status" aria-live="polite" data-neora-auth-status="1" hidden></div>

		<div class="neora-auth-card__methods">
			<?php if ( ! empty( $neora_methods['mobile_otp'] ) || empty( $neora_methods['password_login'] ) ) : ?>
				<form class="neora-auth-form" data-neora-auth-form="otp-request">
					<div class="neora-field">
						<label class="neora-field__label" for="<?php echo esc_attr( $neora_modal_id . '-mobile' ); ?>">
							<?php esc_html_e( 'Mobile number', 'neora-theme' ); ?>
						</label>
						<input
							id="<?php echo esc_attr( $neora_modal_id . '-mobile' ); ?>"
							class="neora-input"
							type="tel"
							name="mobile"
							autocomplete="tel"
							data-neora-country="<?php echo esc_attr( (string) ( $neora_phone['default_country'] ?? 'IR' ) ); ?>"
							required
						/>
					</div>
					<button type="submit" class="neora-btn neora-btn--primary neora-btn--md">
						<?php esc_html_e( 'Send verification code', 'neora-theme' ); ?>
					</button>
				</form>

				<form class="neora-auth-form" data-neora-auth-form="otp-verify" hidden>
					<div class="neora-otp-group" data-neora-otp-group="1">
						<?php for ( $neora_i = 0; $neora_i < 6; $neora_i++ ) : ?>
							<input
								type="text"
								inputmode="numeric"
								maxlength="1"
								class="neora-input neora-otp-digit"
								data-neora-otp-digit="<?php echo (int) $neora_i; ?>"
								aria-label="<?php echo esc_attr( sprintf( __( 'Digit %d', 'neora-theme' ), $neora_i + 1 ) ); ?>"
							/>
						<?php endfor; ?>
						<input type="hidden" name="otp_code" data-neora-otp-value="1" value="" />
					</div>
					<button type="submit" class="neora-btn neora-btn--primary neora-btn--md">
						<?php esc_html_e( 'Verify & Sign in', 'neora-theme' ); ?>
					</button>
				</form>
			<?php endif; ?>

			<?php if ( ! empty( $neora_methods['password_login'] ) ) : ?>
				<form class="neora-auth-form" data-neora-auth-form="password">
					<div class="neora-field">
						<label class="neora-field__label" for="<?php echo esc_attr( $neora_modal_id . '-identifier' ); ?>">
							<?php esc_html_e( 'Username or email', 'neora-theme' ); ?>
						</label>
						<input id="<?php echo esc_attr( $neora_modal_id . '-identifier' ); ?>" class="neora-input" type="text" name="identifier" autocomplete="username" required />
					</div>
					<div class="neora-field">
						<label class="neora-field__label" for="<?php echo esc_attr( $neora_modal_id . '-password' ); ?>">
							<?php esc_html_e( 'Password', 'neora-theme' ); ?>
						</label>
						<input id="<?php echo esc_attr( $neora_modal_id . '-password' ); ?>" class="neora-input" type="password" name="password" autocomplete="current-password" required />
					</div>
					<button type="submit" class="neora-btn neora-btn--secondary neora-btn--md">
						<?php esc_html_e( 'Sign in with password', 'neora-theme' ); ?>
					</button>
				</form>
			<?php endif; ?>

			<?php if ( ! empty( $neora_methods['google'] ) ) : ?>
				<button type="button" class="neora-btn neora-btn--secondary neora-btn--md" data-neora-google-auth="1">
					<?php echo esc_html( ! empty( $neora_methods['google_label'] ) ? (string) $neora_methods['google_label'] : __( 'Continue with Google', 'neora-theme' ) ); ?>
				</button>
			<?php endif; ?>

			<?php if ( ! empty( $neora_methods['passkeys'] ) ) : ?>
				<button type="button" class="neora-btn neora-btn--secondary neora-btn--md" data-neora-passkey-auth="1">
					<?php esc_html_e( 'Sign in with Passkey', 'neora-theme' ); ?>
				</button>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
<?php
$neora_card_html = (string) ob_get_clean();

if ( 'modal' === $neora_mode && ! $neora_logged_in ) {
	neora_theme_render_component(
		'primitives/button',
		[
			'label'   => $neora_trigger,
			'variant' => (string) ( $neora_args['trigger_variant'] ?? 'primary' ),
			'attrs'   => [ 'data-neora-modal-open' => $neora_modal_id ],
		],
		true
	);
	neora_theme_render_component(
		'ui/modal',
		[
			'id'    => $neora_modal_id,
			'title' => $neora_title,
			'html'  => $neora_card_html,
		],
		true
	);
} else {
	echo $neora_card_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped card buffer above.
}
