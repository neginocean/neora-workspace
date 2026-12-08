<?php
/**
 * Neora Core — SMS & Authentication Settings Tab.
 *
 * @package NeoraStudio\NeoraCore\Admin\Settings
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Admin\Settings;

use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use NeoraStudio\NeoraCore\Services\Sms\Providers\MelipayamakProvider;
use NeoraStudio\NeoraCore\Services\Sms\Providers\TwilioProvider;
use NeoraStudio\NeoraCore\Services\Sms\Providers\WebhookProvider;
use NeoraStudio\NeoraCore\Services\Sms\SmsManager;
use NeoraStudio\NeoraCore\Services\Sms\SmsQueue;
use NeoraStudio\NeoraCore\Services\Sms\SmsSettings;

final class SmsSettingsTab implements SettingsTabInterface {

	public const OPTION_KEY   = SmsSettings::OPTION_KEY;
	public const OPTION_GROUP = 'neora_core_settings_group';
	public const PAGE_SLUG    = 'neora-core-settings';

	public function get_slug(): string {
		return 'sms';
	}

	public function get_title(): string {
		return __( 'SMS & Authentication', 'neora-core' );
	}

	public function get_description(): string {
		return __( 'Primary & fallback SMS routing, gateway credentials, test delivery, and async queue.', 'neora-core' );
	}

	public function register(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_KEY,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => SmsSettings::get_default_settings(),
			]
		);

		$sms_manager      = self::resolve_sms_manager();
		$provider_options = $sms_manager->get_provider_options();
		$intl_options     = [ '' => __( 'Disabled (Primary provider only)', 'neora-core' ) ]
			+ $sms_manager->get_provider_options( true );

		add_settings_section(
			'neora_sms_gateway_section',
			__( 'SMS Routing & Gateway Providers', 'neora-core' ),
			[ $this, 'render_routing_description' ],
			self::PAGE_SLUG
		);

		add_settings_field(
			'sandbox_mode',
			__( 'Sandbox Mode (Local Test)', 'neora-core' ),
			[ $this, 'render_sandbox_field' ],
			self::PAGE_SLUG,
			'neora_sms_gateway_section'
		);

		add_settings_field(
			'default_provider',
			__( 'Primary SMS Provider', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_sms_gateway_section',
			[
				'key'         => 'default_provider',
				'options'     => $provider_options,
				'description' => __( 'Primary gateway used for domestic and default SMS delivery.', 'neora-core' ),
			]
		);

		add_settings_field(
			'international_provider',
			__( 'International Fallback Provider', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_sms_gateway_section',
			[
				'key'         => 'international_provider',
				'options'     => $intl_options,
				'description' => __( 'Automatically used for non-Iranian E.164 numbers when the primary provider only supports Iran.', 'neora-core' ),
			]
		);

		add_settings_field(
			'async_queue_enabled',
			__( 'Async Queue & Retries', 'neora-core' ),
			[ $this, 'render_checkbox_field' ],
			self::PAGE_SLUG,
			'neora_sms_gateway_section',
			[
				'key'   => 'async_queue_enabled',
				'label' => __( 'Enable background queue and exponential-backoff retries for transactional SMS', 'neora-core' ),
			]
		);

		add_settings_section(
			'neora_sms_domestic_section',
			__( 'Melipayamak Credentials (Iran)', 'neora-core' ),
			[ $this, 'render_domestic_description' ],
			self::PAGE_SLUG
		);

		add_settings_field(
			'username',
			__( 'Melipayamak Username', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_domestic_section',
			[
				'key'         => 'username',
				'type'        => 'text',
				'placeholder' => '0912xxxxxxx',
				'description' => __( 'Your Melipayamak panel username.', 'neora-core' ),
			]
		);

		add_settings_field(
			'password',
			__( 'Melipayamak Password / API Key', 'neora-core' ),
			[ $this, 'render_password_field' ],
			self::PAGE_SLUG,
			'neora_sms_domestic_section',
			[
				'description' => __( 'Leave blank to keep the existing password unchanged.', 'neora-core' ),
			]
		);

		add_settings_field(
			'sender_number',
			__( 'Sender Number', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_domestic_section',
			[
				'key'         => 'sender_number',
				'type'        => 'text',
				'placeholder' => '5000xxx',
				'description' => __( 'Dedicated SMS line number used for standard (non-pattern) SMS.', 'neora-core' ),
			]
		);

		add_settings_field(
			'pattern_code',
			__( 'OTP Pattern Code (BodyId)', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_domestic_section',
			[
				'key'         => 'pattern_code',
				'type'        => 'text',
				'placeholder' => '123456',
				'description' => __( 'Service pattern code (BodyId) approved in Melipayamak for fast OTP delivery.', 'neora-core' ),
			]
		);

		add_settings_section(
			'neora_sms_international_section',
			__( 'International SMS Providers (Twilio & Webhook)', 'neora-core' ),
			[ $this, 'render_international_description' ],
			self::PAGE_SLUG
		);

		add_settings_field(
			'twilio_account_sid',
			__( 'Twilio Account SID', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_international_section',
			[
				'key'         => 'twilio_account_sid',
				'placeholder' => 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
			]
		);

		add_settings_field(
			'twilio_auth_token',
			__( 'Twilio Auth Token', 'neora-core' ),
			[ $this, 'render_secret_field' ],
			self::PAGE_SLUG,
			'neora_sms_international_section',
			[
				'key'         => 'twilio_auth_token',
				'constant'    => 'NEORA_TWILIO_AUTH_TOKEN',
				'description' => __( 'Leave blank to keep the existing token unchanged.', 'neora-core' ),
			]
		);

		add_settings_field(
			'twilio_from',
			__( 'Twilio From Number / Messaging Service SID', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_international_section',
			[
				'key'         => 'twilio_from',
				'placeholder' => '+15005550006',
			]
		);

		add_settings_field(
			'twilio_otp_template',
			__( 'Twilio OTP Message Template', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_international_section',
			[
				'key'         => 'twilio_otp_template',
				'placeholder' => 'Your verification code is: {code}',
				'description' => __( 'Use {code} as placeholder for the OTP code.', 'neora-core' ),
			]
		);

		add_settings_field(
			'webhook_url',
			__( 'Webhook Endpoint URL', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_international_section',
			[
				'key'         => 'webhook_url',
				'type'        => 'url',
				'placeholder' => 'https://sms-gateway.example.com/send',
			]
		);

		add_settings_field(
			'webhook_secret',
			__( 'Webhook Bearer Token', 'neora-core' ),
			[ $this, 'render_secret_field' ],
			self::PAGE_SLUG,
			'neora_sms_international_section',
			[
				'key'         => 'webhook_secret',
				'constant'    => 'NEORA_WEBHOOK_SECRET',
				'description' => __( 'Optional Bearer token sent in the Authorization header.', 'neora-core' ),
			]
		);

		add_settings_field(
			'webhook_otp_template',
			__( 'Webhook OTP Fallback Template', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_sms_international_section',
			[
				'key'         => 'webhook_otp_template',
				'placeholder' => 'Your verification code is: {code}',
			]
		);
	}

	public function render( string $active_tab ): void {
		$settings        = SmsSettings::get_settings();
		$sms_manager     = self::resolve_sms_manager();
		$providers       = $sms_manager->get_provider_options();
		$primary_key     = (string) ( $settings['default_provider'] ?? 'melipayamak' );
		$fallback_key    = (string) ( $settings['international_provider'] ?? '' );
		$primary_label   = $providers[ $primary_key ] ?? $primary_key;
		$fallback_label  = '' !== $fallback_key ? ( $providers[ $fallback_key ] ?? $fallback_key ) : __( 'None (Primary only)', 'neora-core' );
		$is_sandbox      = ! empty( $settings['sandbox_mode'] );
		$decrypt_error   = SmsSettings::has_secret_decrypt_error();
		$default_country = PhoneNumber::get_default_country();
		$calling_codes   = PhoneNumber::get_country_calling_codes();
		$queue_stats     = self::resolve_sms_queue()->get_stats();
		$queue_nonce     = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'neora_sms_queue_action' ) : '';
		?>
		<div class="neora-card neora-gateway-status">
			<div class="neora-card__header">
				<div>
					<h2 class="neora-card__title"><?php esc_html_e( 'Gateway Readiness', 'neora-core' ); ?></h2>
				</div>
				<span class="neora-badge <?php echo $is_sandbox ? 'neora-badge--warning' : 'neora-badge--success'; ?>">
					<?php echo $is_sandbox ? esc_html__( 'Sandbox (Debug Log)', 'neora-core' ) : esc_html__( 'Live Delivery', 'neora-core' ); ?>
				</span>
			</div>
			<div class="neora-gateway-status__items">
				<div class="neora-gateway-status__item">
					<span class="neora-stat__label"><?php esc_html_e( 'Primary SMS Provider', 'neora-core' ); ?></span>
					<strong class="neora-gateway-status__value"><?php echo esc_html( $primary_label ); ?></strong>
				</div>
				<div class="neora-gateway-status__item">
					<span class="neora-stat__label"><?php esc_html_e( 'International Fallback Provider', 'neora-core' ); ?></span>
					<strong class="neora-gateway-status__value"><?php echo esc_html( $fallback_label ); ?></strong>
				</div>
				<div class="neora-gateway-status__item">
					<span class="neora-stat__label"><?php esc_html_e( 'Secret Storage', 'neora-core' ); ?></span>
					<span class="neora-badge <?php echo $decrypt_error ? 'neora-badge--danger' : 'neora-badge--success'; ?>">
						<?php echo $decrypt_error ? esc_html__( 'Decryption Attention Required', 'neora-core' ) : esc_html__( 'Encrypted / Healthy', 'neora-core' ); ?>
					</span>
				</div>
			</div>
		</div>

		<div class="neora-card">
			<form method="post" action="options.php" novalidate="novalidate">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				?>
				<p class="submit">
					<button type="submit" class="neora-btn neora-btn--primary">
						<?php esc_html_e( 'Save Settings', 'neora-core' ); ?>
					</button>
				</p>
			</form>
		</div>

		<div class="neora-card">
			<div class="neora-card__header">
				<div>
					<h2 class="neora-card__title"><?php esc_html_e( 'Test SMS Delivery', 'neora-core' ); ?></h2>
					<p class="neora-card__desc">
						<?php esc_html_e( 'Send a sample OTP pattern (12345) to verify your routing, E.164 formatting, or Sandbox log.', 'neora-core' ); ?>
					</p>
				</div>
			</div>
			<div class="neora-test-sms-row">
				<select
					id="neora-test-sms-country"
					aria-label="<?php esc_attr_e( 'Country Code', 'neora-core' ); ?>"
				>
					<?php foreach ( $calling_codes as $iso => $dial ) : ?>
						<option value="<?php echo esc_attr( $iso ); ?>" <?php selected( $default_country, $iso ); ?>>
							<?php echo esc_html( sprintf( '%s (+%s)', $iso, $dial ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<input
					type="text"
					id="neora-test-sms-phone"
					class="regular-text"
					dir="ltr"
					placeholder="09123456789 / +447911123456"
					aria-label="<?php esc_attr_e( 'Test Mobile Number', 'neora-core' ); ?>"
				/>
				<button type="button" id="neora-send-test-sms" class="neora-btn neora-btn--secondary">
					<?php esc_html_e( 'Send Test SMS', 'neora-core' ); ?>
				</button>
			</div>
			<div id="neora-test-sms-feedback" class="neora-inline-feedback" role="status" aria-live="polite"></div>
		</div>

		<div
			id="neora-sms-queue-card"
			class="neora-card"
			data-nonce="<?php echo esc_attr( $queue_nonce ); ?>"
		>
			<div class="neora-card__header">
				<div>
					<h2 class="neora-card__title"><?php esc_html_e( 'SMS Queue & Retries', 'neora-core' ); ?></h2>
					<p class="neora-card__desc">
						<?php esc_html_e( 'Monitor queued transactional SMS jobs and manually trigger due deliveries.', 'neora-core' ); ?>
					</p>
				</div>
			</div>
			<p class="description">
				<?php esc_html_e( 'Pending:', 'neora-core' ); ?>
				<strong id="neora-queue-pending"><?php echo esc_html( (string) $queue_stats['pending'] ); ?></strong>
				&nbsp;|&nbsp;
				<?php esc_html_e( 'Completed:', 'neora-core' ); ?>
				<strong id="neora-queue-completed"><?php echo esc_html( (string) $queue_stats['completed'] ); ?></strong>
				&nbsp;|&nbsp;
				<?php esc_html_e( 'Failed:', 'neora-core' ); ?>
				<strong id="neora-queue-failed"><?php echo esc_html( (string) $queue_stats['failed'] ); ?></strong>
			</p>
			<div class="neora-test-sms-row">
				<button
					type="button"
					class="neora-btn neora-btn--secondary"
					data-queue-action="process_due"
				>
					<?php esc_html_e( 'Process Due Jobs', 'neora-core' ); ?>
				</button>
				<button
					type="button"
					class="neora-btn neora-btn--secondary"
					data-queue-action="clear_completed"
				>
					<?php esc_html_e( 'Clear Finished Jobs', 'neora-core' ); ?>
				</button>
			</div>
			<div id="neora-sms-queue-feedback" class="neora-inline-feedback" role="status" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * @param mixed $input Raw form input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( mixed $input ): array {
		return self::resolve_sms_settings()->sanitize_settings( $input );
	}

	public function encrypt_secrets_before_save( mixed $value, mixed $old_value = null ): mixed {
		return self::resolve_sms_settings()->encrypt_secrets_before_save( $value, $old_value );
	}

	public function render_secretbox_notice(): void {
		if ( ! function_exists( 'get_current_screen' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! str_contains( (string) $screen->id, self::PAGE_SLUG ) ) {
			return;
		}

		if ( ! SmsSettings::has_secret_decrypt_error() ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'One or more stored SMS gateway secrets could not be decrypted (for example, OpenSSL is unavailable or site salts changed). Re-enter affected credentials or define them in wp-config.php.', 'neora-core' );
		echo '</p></div>';
	}

	public function handle_ajax_test_sms(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[ 'message' => __( 'You do not have permission to perform this action.', 'neora-core' ) ],
				403
			);
		}

		check_ajax_referer( 'neora_test_sms', 'nonce' );

		$raw_mobile = isset( $_POST['mobile'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['mobile'] ) ) : '';
		$country    = isset( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_POST['country'] ) ) ) : '';
		$country    = 1 === preg_match( '/^[A-Z]{2}$/D', $country ) ? $country : null;
		$mobile     = PhoneNumber::normalize_e164( $raw_mobile, $country );

		if ( null === $mobile ) {
			wp_send_json_error(
				[ 'message' => __( 'The provided mobile number is invalid.', 'neora-core' ) ],
				400
			);
		}

		$result = self::resolve_sms_manager()->send_pattern(
			$mobile,
			[ '12345' ],
			null,
			$country,
			null,
			[
				'source' => 'admin_test',
				'is_otp' => true,
			]
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 400 );
		}

		$settings = SmsSettings::get_settings();
		$message  = ! empty( $settings['sandbox_mode'] )
			? __( 'Sandbox test logged to wp-content/debug.log successfully.', 'neora-core' )
			: __( 'Test SMS dispatched via active SMS gateway successfully.', 'neora-core' );

		wp_send_json_success( [ 'message' => $message ] );
	}

	public function handle_ajax_queue_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[ 'message' => __( 'You do not have permission to perform this action.', 'neora-core' ) ],
				403
			);
		}

		check_ajax_referer( 'neora_sms_queue_action', 'nonce' );

		$action = isset( $_POST['queue_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['queue_action'] ) ) : '';
		$queue  = self::resolve_sms_queue();

		if ( 'process_due' === $action ) {
			$count   = $queue->process_due_jobs();
			$message = sprintf(
				/* translators: %d: Number of queued SMS jobs processed. */
				__( 'Processed %d due SMS queue job(s).', 'neora-core' ),
				$count
			);
		} elseif ( 'clear_completed' === $action ) {
			$count   = $queue->clear_completed( true );
			$message = sprintf(
				/* translators: %d: Number of finished SMS jobs cleared. */
				__( 'Cleared %d finished SMS queue job(s).', 'neora-core' ),
				$count
			);
		} else {
			wp_send_json_error( [ 'message' => __( 'Invalid SMS queue action.', 'neora-core' ) ], 400 );
			return;
		}

		wp_send_json_success(
			[
				'message' => $message,
				'stats'   => $queue->get_stats(),
			]
		);
	}

	public function render_routing_description(): void {
		echo '<p>' . esc_html__( 'Configure your primary SMS provider, international fallback routing, and async delivery options. When Sandbox Mode is enabled, SMS messages are logged to wp-content/debug.log instead of sending over the network.', 'neora-core' ) . '</p>';
	}

	public function render_domestic_description(): void {
		echo '<p>' . esc_html__( 'Configure your domestic Melipayamak account details used when Melipayamak is active.', 'neora-core' ) . '</p>';
	}

	public function render_international_description(): void {
		echo '<p>' . esc_html__( 'Configure international SMS gateways for E.164 numbers outside Iran.', 'neora-core' ) . '</p>';
	}

	/**
	 * @param array{key?: string, options?: array<string, string>, description?: string} $args
	 */
	public function render_select_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$options     = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : [];
		$description = $args['description'] ?? '';
		$settings    = SmsSettings::get_settings();
		$current     = (string) ( $settings[ $key ] ?? '' );
		$id          = 'neora_sms_' . $key;
		?>
		<select
			id="<?php echo esc_attr( $id ); ?>"
			name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
		>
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
	 * @param array<string, string> $args
	 */
	public function render_checkbox_field( array $args ): void {
		$key      = $args['key'] ?? '';
		$label    = $args['label'] ?? '';
		$settings = SmsSettings::get_settings();
		$checked  = ! empty( $settings[ $key ] );
		$id       = 'neora_sms_' . $key;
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

	public function render_sandbox_field(): void {
		$settings = SmsSettings::get_settings();
		$checked  = ! empty( $settings['sandbox_mode'] );
		?>
		<label for="neora_sms_sandbox_mode">
			<input
				type="checkbox"
				id="neora_sms_sandbox_mode"
				name="<?php echo esc_attr( self::OPTION_KEY . '[sandbox_mode]' ); ?>"
				value="1"
				<?php checked( $checked, true ); ?>
			/>
			<?php esc_html_e( 'Enable Sandbox Mode (log OTP to debug.log instead of sending real SMS)', 'neora-core' ); ?>
		</label>
		<?php
	}

	/**
	 * @param array<string, string> $args
	 */
	public function render_text_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$type        = $args['type'] ?? 'text';
		$placeholder = $args['placeholder'] ?? '';
		$description = $args['description'] ?? '';
		$settings    = SmsSettings::get_settings();
		$value       = (string) ( $settings[ $key ] ?? '' );
		?>
		<input
			type="<?php echo esc_attr( $type ); ?>"
			id="<?php echo esc_attr( 'neora_sms_' . $key ); ?>"
			name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
			class="regular-text"
			dir="ltr"
		/>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array<string, string> $args
	 */
	public function render_password_field( array $args ): void {
		if ( SmsSettings::is_password_defined_in_config() ) :
			?>
			<input
				type="password"
				id="neora_sms_password"
				value=""
				placeholder="••••••••••••••••"
				class="regular-text"
				disabled="disabled"
				dir="ltr"
			/>
			<p class="description">
				<?php esc_html_e( 'Managed via NEORA_SMS_PASSWORD constant in wp-config.php.', 'neora-core' ); ?>
			</p>
			<?php
			return;
		endif;

		$description  = $args['description'] ?? '';
		$settings     = SmsSettings::get_settings();
		$has_password = '' !== (string) ( $settings['password'] ?? '' );
		$placeholder  = $has_password
			? __( '•••••••• (Saved — enter new value to change)', 'neora-core' )
			: __( 'Enter password or API key', 'neora-core' );
		?>
		<input
			type="password"
			id="neora_sms_password"
			name="<?php echo esc_attr( self::OPTION_KEY . '[password]' ); ?>"
			value=""
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
			class="regular-text"
			autocomplete="new-password"
			dir="ltr"
		/>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array<string, string> $args
	 */
	public function render_secret_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$const_name  = $args['constant'] ?? '';
		$description = $args['description'] ?? '';
		$id          = 'neora_sms_' . $key;

		if ( '' !== $const_name && SmsSettings::is_secret_defined_in_config( $const_name ) ) :
			?>
			<input type="password" id="<?php echo esc_attr( $id ); ?>" value="" placeholder="••••••••••••••••" class="regular-text" disabled="disabled" dir="ltr" />
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: PHP constant name defined in wp-config.php. */
						__( 'Managed via %s constant in wp-config.php.', 'neora-core' ),
						$const_name
					)
				);
				?>
			</p>
			<?php
			return;
		endif;

		$settings    = SmsSettings::get_settings();
		$has_secret  = '' !== (string) ( $settings[ $key ] ?? '' );
		$placeholder = $has_secret
			? __( '•••••••• (Saved — enter new value to change)', 'neora-core' )
			: __( 'Enter secret or API token', 'neora-core' );
		?>
		<input
			type="password"
			id="<?php echo esc_attr( $id ); ?>"
			name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
			value=""
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
			class="regular-text"
			autocomplete="new-password"
			dir="ltr"
		/>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	public static function resolve_sms_settings(): SmsSettings {
		$app = Bootstrap::app();
		if ( $app && $app->container()->has( 'neora.sms_settings' ) ) {
			/** @var SmsSettings $service */
			$service = $app->container()->get( 'neora.sms_settings' );
			return $service;
		}

		return new SmsSettings();
	}

	public static function resolve_sms_manager(): SmsManager {
		$app = Bootstrap::app();
		if ( $app && $app->container()->has( 'neora.sms_manager' ) ) {
			/** @var SmsManager $manager */
			$manager = $app->container()->get( 'neora.sms_manager' );
			return $manager;
		}

		return new SmsManager(
			[
				new MelipayamakProvider(),
				new TwilioProvider(),
				new WebhookProvider(),
			]
		);
	}

	public static function resolve_sms_queue(): SmsQueue {
		$app = Bootstrap::app();
		if ( $app && $app->container()->has( 'neora.sms_queue' ) ) {
			/** @var SmsQueue $queue */
			$queue = $app->container()->get( 'neora.sms_queue' );
			return $queue;
		}

		return new SmsQueue( self::resolve_sms_manager() );
	}
}
