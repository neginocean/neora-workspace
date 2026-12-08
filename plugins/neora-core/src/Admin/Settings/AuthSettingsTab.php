<?php
/**
 * Neora Core — Modern Authentication & White-Label Google Setup Settings Tab.
 *
 * @package NeoraStudio\NeoraCore\Admin\Settings
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Admin\Settings;

use NeoraStudio\NeoraCore\Modules\Auth\AuthSettings;
use NeoraStudio\NeoraCore\Support\SecretBox;

final class AuthSettingsTab implements SettingsTabInterface {

	public const OPTION_KEY   = AuthSettings::OPTION_KEY;
	public const OPTION_GROUP = 'neora_core_auth_settings_group';
	public const PAGE_SLUG    = 'neora-core-settings-auth';

	public function get_slug(): string {
		return 'auth';
	}

	public function get_title(): string {
		return __( 'Authentication', 'neora-core' );
	}

	public function get_description(): string {
		return __( 'Configure Email, Mobile OTP, Passkeys (WebAuthn), white-label Google Sign-In, passwordless login, and risk-based step-up.', 'neora-core' );
	}

	public function register(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_KEY,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => AuthSettings::get_default_settings(),
			]
		);

		add_settings_section(
			'neora_auth_methods_section',
			__( 'Sign-In Methods & Security', 'neora-core' ),
			[ $this, 'render_section_description' ],
			self::PAGE_SLUG
		);

		$checkboxes = [
			'enable_mobile_otp'         => [ __( 'Mobile OTP Login', 'neora-core' ), __( 'Allow users to sign in or register using mobile SMS OTP.', 'neora-core' ) ],
			'enable_email_auth'         => [ __( 'Email Authentication', 'neora-core' ), __( 'Allow users to choose Email as their primary identifier.', 'neora-core' ) ],
			'enable_passwordless_email' => [ __( 'Passwordless Email Code & Magic Link', 'neora-core' ), __( 'Allow one-time 6-digit email verification codes and signed login links.', 'neora-core' ) ],
			'enable_password_login'     => [ __( 'Optional Password Login', 'neora-core' ), __( 'Allow users who set a password to sign in with email or mobile + password.', 'neora-core' ) ],
			'enable_passkeys'           => [ __( 'Passkeys (WebAuthn / FIDO2)', 'neora-core' ), __( 'Enable phishing-resistant biometric and hardware passkey sign-in.', 'neora-core' ) ],
			'passkey_require_uv'        => [ __( 'Require User Verification for Passkeys', 'neora-core' ), __( 'Require device PIN or biometric verification during passkey ceremonies.', 'neora-core' ) ],
			'enable_risk_stepup'        => [ __( 'Risk-Based Additional Verification', 'neora-core' ), __( 'Prompt for secondary channel verification on unrecognized devices or suspicious activity.', 'neora-core' ) ],
			'allow_registration'        => [ __( 'Allow Self-Registration', 'neora-core' ), __( 'Automatically create subscriber accounts for new verified identifiers.', 'neora-core' ) ],
		];

		foreach ( $checkboxes as $key => $meta ) {
			add_settings_field(
				$key,
				$meta[0],
				[ $this, 'render_checkbox_field' ],
				self::PAGE_SLUG,
				'neora_auth_methods_section',
				[
					'key'   => $key,
					'label' => $meta[1],
				]
			);
		}

		add_settings_section(
			'neora_auth_google_section',
			__( 'White-Label Google Sign-In (Your Own Brand & Credentials)', 'neora-core' ),
			[ $this, 'render_google_section_description' ],
			self::PAGE_SLUG
		);

		add_settings_field(
			'enable_google_signin',
			__( 'Enable Google Sign-In', 'neora-core' ),
			[ $this, 'render_checkbox_field' ],
			self::PAGE_SLUG,
			'neora_auth_google_section',
			[
				'key'   => 'enable_google_signin',
				'label' => __( 'Display Google Sign-In on your login and registration forms.', 'neora-core' ),
			]
		);

		add_settings_field(
			'google_auth_mode',
			__( 'Authentication Flow Mode', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_auth_google_section',
			[
				'key'         => 'google_auth_mode',
				'options'     => [
					'auto'           => __( 'Auto (OAuth 2.0 PKCE Redirect when Secret is set, else Popup)', 'neora-core' ),
					'oauth_redirect' => __( 'OAuth 2.0 Redirect + PKCE (Recommended for HTTPS, WebViews & Ad-blockers)', 'neora-core' ),
					'gis_popup'      => __( 'Google Identity Services Button / One-Tap (Client ID only)', 'neora-core' ),
				],
				'description' => __( 'OAuth 2.0 Redirect + PKCE works reliably across reverse proxies, Polylang languages, strict browsers, and mobile WebViews without CORS/COOP conflicts.', 'neora-core' ),
			]
		);

		add_settings_field(
			'google_client_id',
			__( 'Google OAuth Client ID', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_auth_google_section',
			[
				'key'         => 'google_client_id',
				'placeholder' => '1234567890-abc.apps.googleusercontent.com',
				'description' => __( 'From your own Google Cloud Console OAuth 2.0 Client (or define NEORA_GOOGLE_CLIENT_ID in wp-config.php).', 'neora-core' ),
			]
		);

		add_settings_field(
			'google_client_secret',
			__( 'Google OAuth Client Secret', 'neora-core' ),
			[ $this, 'render_secret_field' ],
			self::PAGE_SLUG,
			'neora_auth_google_section',
			[
				'description' => __( 'Required for OAuth 2.0 PKCE redirect mode. Stored encrypted at rest (or define NEORA_GOOGLE_CLIENT_SECRET in wp-config.php). Leave blank to keep existing.', 'neora-core' ),
			]
		);

		add_settings_field(
			'google_button_label',
			__( 'Sign-In Button Label', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_auth_google_section',
			[
				'key'         => 'google_button_label',
				'placeholder' => __( 'Continue with Google', 'neora-core' ),
				'description' => __( 'Customizable white-label button text (also translatable via Polylang Strings).', 'neora-core' ),
			]
		);

		add_settings_field(
			'google_allow_privileged',
			__( 'Privileged Account Policy', 'neora-core' ),
			[ $this, 'render_checkbox_field' ],
			self::PAGE_SLUG,
			'neora_auth_google_section',
			[
				'key'   => 'google_allow_privileged',
				'label' => __( 'Allow administrators/managers to sign in with Google (disabled by default for security).', 'neora-core' ),
			]
		);
	}

	public function render( string $active_tab ): void {
		$origin       = AuthSettings::get_current_site_origin();
		$redirect_uri = AuthSettings::get_google_redirect_uri();
		$is_https     = str_starts_with( $origin, 'https://' );
		$has_openssl  = function_exists( 'openssl_verify' );
		$client_id    = AuthSettings::get_google_client_id();
		$has_secret   = AuthSettings::has_google_client_secret();
		?>
		<div class="neora-card" style="margin-bottom: 16px;">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Google Cloud Console Setup (White-Label Site Configuration)', 'neora-core' ); ?></h3>
			<p class="description">
				<?php esc_html_e( 'Create an OAuth 2.0 Web Application credential in your own Google Cloud Project so visitors see your own brand name and logo on the Google consent screen. Copy these exact URLs for this site:', 'neora-core' ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Authorized JavaScript Origin', 'neora-core' ); ?></th>
					<td>
						<input type="text" readonly="readonly" class="large-text code" dir="ltr" value="<?php echo esc_attr( $origin ); ?>" onclick="this.select();" />
						<p class="description"><?php esc_html_e( 'Required if using Google Identity Services (Popup / One-Tap).', 'neora-core' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Authorized Redirect URI', 'neora-core' ); ?></th>
					<td>
						<input type="text" readonly="readonly" class="large-text code" dir="ltr" value="<?php echo esc_attr( $redirect_uri ); ?>" onclick="this.select();" />
						<p class="description"><?php esc_html_e( 'Required for OAuth 2.0 Redirect + PKCE mode (works across all Polylang languages with a single URI).', 'neora-core' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Environment Readiness', 'neora-core' ); ?></th>
					<td>
						<span class="neora-badge"><?php echo $is_https ? esc_html__( 'HTTPS Active', 'neora-core' ) : esc_html__( 'HTTP (Use HTTPS in production)', 'neora-core' ); ?></span>
						&nbsp;
						<span class="neora-badge"><?php echo $has_openssl ? esc_html__( 'OpenSSL RS256 Ready', 'neora-core' ) : esc_html__( 'OpenSSL Missing', 'neora-core' ); ?></span>
						&nbsp;
						<span class="neora-badge"><?php echo '' !== $client_id ? esc_html__( 'Client ID Set', 'neora-core' ) : esc_html__( 'Client ID Missing', 'neora-core' ); ?></span>
						&nbsp;
						<span class="neora-badge"><?php echo $has_secret ? esc_html__( 'Client Secret Encrypted/Set', 'neora-core' ) : esc_html__( 'Client Secret Not Set (Popup mode only)', 'neora-core' ); ?></span>
					</td>
				</tr>
			</table>
		</div>
		<div class="neora-card">
			<form method="post" action="options.php" novalidate="novalidate">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				?>
				<p class="submit">
					<button type="submit" class="neora-btn neora-btn--primary">
						<?php esc_html_e( 'Save Authentication Settings', 'neora-core' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( mixed $input ): array {
		return AuthSettings::sanitize_settings( $input );
	}

	public function encrypt_secrets_before_save( mixed $value, mixed $old_value = null ): mixed {
		return AuthSettings::encrypt_secrets_before_save( $value, $old_value );
	}

	public function render_section_description(): void {
		echo '<p>' . esc_html__( 'Control available authentication channels, Passkeys, and adaptive step-up security.', 'neora-core' ) . '</p>';
	}

	public function render_google_section_description(): void {
		echo '<p>' . esc_html__( 'Each independent installation uses its own Google OAuth credentials so your site name and domain appear on Google Sign-In.', 'neora-core' ) . '</p>';
	}

	/**
	 * @param array<string, string> $args Field arguments.
	 */
	public function render_checkbox_field( array $args ): void {
		$key      = $args['key'] ?? '';
		$label    = $args['label'] ?? '';
		$settings = AuthSettings::get_settings();
		$checked  = ! empty( $settings[ $key ] );
		$id       = 'neora_auth_' . $key;
		?>
		<label for="<?php echo esc_attr( $id ); ?>">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
				value="1"
				<?php checked( $checked, true ); ?>
			/>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	/**
	 * @param array{key?: string, options?: array<string, string>, description?: string} $args
	 */
	public function render_select_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$options     = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : [];
		$description = $args['description'] ?? '';
		$settings    = AuthSettings::get_settings();
		$current     = (string) ( $settings[ $key ] ?? '' );
		$id          = 'neora_auth_' . $key;
		?>
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>">
			<?php foreach ( $options as $opt_value => $opt_label ) : ?>
				<option value="<?php echo esc_attr( (string) $opt_value ); ?>" <?php selected( $current, (string) $opt_value ); ?>>
					<?php echo esc_html( (string) $opt_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array<string, string> $args Field arguments.
	 */
	public function render_text_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$placeholder = $args['placeholder'] ?? '';
		$description = $args['description'] ?? '';
		$settings    = AuthSettings::get_settings();
		$value       = (string) ( $settings[ $key ] ?? '' );
		$locked      = 'google_client_id' === $key && AuthSettings::is_secret_defined_in_config( 'NEORA_GOOGLE_CLIENT_ID' );
		?>
		<input
			type="text"
			id="<?php echo esc_attr( 'neora_auth_' . $key ); ?>"
			name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
			class="regular-text"
			dir="<?php echo 'google_client_id' === $key ? 'ltr' : 'auto'; ?>"
			<?php echo $locked ? 'readonly="readonly"' : ''; ?>
		/>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array<string, string> $args Field arguments.
	 */
	public function render_secret_field( array $args ): void {
		$description = $args['description'] ?? '';
		$in_config   = AuthSettings::is_secret_defined_in_config( 'NEORA_GOOGLE_CLIENT_SECRET' );
		$has_secret  = AuthSettings::has_google_client_secret();
		if ( $in_config ) :
			?>
			<input type="password" id="neora_auth_google_client_secret" value="" placeholder="••••••••••••••••" class="regular-text" disabled="disabled" dir="ltr" />
			<p class="description"><?php esc_html_e( 'Defined via NEORA_GOOGLE_CLIENT_SECRET in wp-config.php.', 'neora-core' ); ?></p>
			<?php
			return;
		endif;
		?>
		<input
			type="password"
			id="neora_auth_google_client_secret"
			name="<?php echo esc_attr( self::OPTION_KEY . '[google_client_secret]' ); ?>"
			value=""
			placeholder="<?php echo $has_secret ? '•••••••••••••••• (' . esc_attr__( 'Saved', 'neora-core' ) . ')' : 'GOCSPX-...'; ?>"
			class="regular-text"
			autocomplete="new-password"
			dir="ltr"
		/>
		<?php if ( $has_secret ) : ?>
			<label style="display:block;margin-top:6px;">
				<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY . '[clear_google_secret]' ); ?>" value="1" />
				<?php esc_html_e( 'Clear saved client secret', 'neora-core' ); ?>
			</label>
		<?php endif; ?>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}
}
