<?php
/**
 * Neora Core — Central Auth Security, Device Trust, Risk Engine, and Session Service.
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Modules\Account\AccountService;
use NeoraStudio\NeoraCore\Services\Sms\OtpManager;
use NeoraStudio\NeoraCore\Services\Sms\SmsManager;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class AuthSecurityService {

	public const META_GOOGLE_SUB      = '_neora_google_sub';
	public const META_TRUSTED_DEVICES = '_neora_trusted_devices';
	public const META_RISK_EVENTS     = '_neora_risk_events';

	private const EMAIL_OTP_PREFIX     = 'neora_email_otp_';
	private const EMAIL_CD_PREFIX      = 'neora_email_cd_';
	private const MAGIC_LINK_PREFIX    = 'neora_magic_link_';
	private const STEPUP_PREFIX        = 'neora_auth_stepup_';
	private const RATE_PREFIX          = 'neora_auth_rl_';
	private const MAX_TRUSTED_DEVICES  = 12;
	private const MAX_RISK_EVENTS      = 20;
	private const OTP_TTL              = 600;
	private const COOLDOWN_SECONDS     = 60;
	private const MAX_VERIFY_ATTEMPTS  = 5;
	private const IP_RATE_WINDOW       = 600;

	private ?OtpManager $otp_manager;
	private ?AccountService $accounts;

	public function __construct( ?OtpManager $otp_manager = null, ?AccountService $accounts = null ) {
		$this->otp_manager = $otp_manager;
		$this->accounts    = $accounts;
	}

	private function get_otp_manager(): OtpManager {
		if ( null === $this->otp_manager ) {
			$app = Bootstrap::app();
			if ( $app && $app->container()->has( 'neora.otp' ) ) {
				/** @var OtpManager $otp */
				$otp               = $app->container()->get( 'neora.otp' );
				$this->otp_manager = $otp;
			} else {
				$this->otp_manager = new OtpManager( new SmsManager() );
			}
		}
		return $this->otp_manager;
	}

	private function get_accounts(): AccountService {
		if ( null === $this->accounts ) {
			$this->accounts = new AccountService( $this->otp_manager );
		}
		return $this->accounts;
	}

	/**
	 * Complete a WordPress login, bind REST nonce to the newly created session cookie,
	 * record trusted device metadata, and return a standardized auth response.
	 */
	/**
	 * Establish WordPress session cookies, fire login hooks, and record trusted device.
	 */
	public function establish_user_session(
		int $user_id,
		string $auth_method,
		bool $is_new_user = false,
		string $mobile_e164 = ''
	): void {
		$cookie_sync = null;
		if ( defined( 'LOGGED_IN_COOKIE' ) && function_exists( 'add_action' ) ) {
			$cookie_name = (string) constant( 'LOGGED_IN_COOKIE' );
			$cookie_sync = static function ( mixed $logged_in_cookie ) use ( $cookie_name ): void {
				if ( is_string( $logged_in_cookie ) && '' !== $logged_in_cookie ) {
					$_COOKIE[ $cookie_name ] = $logged_in_cookie;
				}
			};
			add_action( 'set_logged_in_cookie', $cookie_sync, 10, 1 );
		}

		if ( function_exists( 'wp_set_current_user' ) ) {
			wp_set_current_user( $user_id );
		}
		if ( function_exists( 'wp_set_auth_cookie' ) ) {
			wp_set_auth_cookie( $user_id, true );
		}

		if ( null !== $cookie_sync && function_exists( 'remove_action' ) ) {
			remove_action( 'set_logged_in_cookie', $cookie_sync, 10 );
		}

		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
		if ( is_object( $user ) && isset( $user->user_login ) && function_exists( 'do_action' ) ) {
			do_action( 'wp_login', (string) $user->user_login, $user );
		}

		if ( '' === $mobile_e164 && function_exists( 'get_user_meta' ) ) {
			$mobile_e164 = (string) get_user_meta( $user_id, AuthModule::META_MOBILE, true );
		}

		$this->record_trusted_device( $user_id, $auth_method );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_auth_user_logged_in', $user_id, $mobile_e164, $is_new_user );
		}
	}

	/**
	 * Complete a WordPress login, bind REST nonce to the newly created session cookie,
	 * record trusted device metadata, and return a standardized auth response.
	 */
	public function complete_user_login(
		int $user_id,
		string $auth_method,
		?WP_REST_Request $request = null,
		bool $is_new_user = false,
		string $mobile_e164 = ''
	): WP_REST_Response {
		$this->establish_user_session( $user_id, $auth_method, $is_new_user, $mobile_e164 );

		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
		if ( '' === $mobile_e164 && function_exists( 'get_user_meta' ) ) {
			$mobile_e164 = (string) get_user_meta( $user_id, AuthModule::META_MOBILE, true );
		}

		$default_redirect = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		$raw_redirect     = function_exists( 'apply_filters' )
			? apply_filters( 'neora_auth_login_redirect', $default_redirect, $user_id, $request )
			: $default_redirect;
		$redirect_url     = AuthModule::sanitize_redirect_url( is_string( $raw_redirect ) ? $raw_redirect : '', $default_redirect );
		$rest_nonce       = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '';

		return new WP_REST_Response(
			[
				'success'      => true,
				'message'      => __( 'Logged in successfully.', 'neora-core' ),
				'user_id'      => $user_id,
				'auth_method'  => $auth_method,
				'mobile_e164'  => $mobile_e164,
				'email'        => is_object( $user ) && isset( $user->user_email ) ? (string) $user->user_email : '',
				'is_new_user'  => $is_new_user,
				'redirect_url' => $redirect_url,
				'rest_nonce'   => $rest_nonce,
			],
			200
		);
	}

	/**
	 * Evaluate adaptive risk signals before issuing a session cookie.
	 *
	 * @return array{score: int, level: string, reasons: list<string>, requires_step_up: bool}
	 */
	public function assess_login_risk( int $user_id, string $method, string $identifier = '' ): array {
		$settings = AuthSettings::get_settings();
		$score    = 0;
		$reasons  = [];

		// Hardware/biometric passkeys are already MFA/phishing-resistant.
		if ( 'passkey' === $method ) {
			return [
				'score'            => 0,
				'level'            => 'low',
				'reasons'          => [],
				'requires_step_up' => false,
			];
		}

		$devices     = $this->get_trusted_devices( $user_id );
		$fingerprint = $this->get_device_fingerprint();
		$known_fp    = false;

		foreach ( $devices as $device ) {
			if ( hash_equals( (string) ( $device['fingerprint'] ?? '' ), $fingerprint ) ) {
				$known_fp = true;
				break;
			}
		}

		if ( ! empty( $devices ) && ! $known_fp ) {
			$score    += 35;
			$reasons[] = 'unrecognized_device';
		}

		$ip        = AuthModule::resolve_client_ip();
		$last_info = $this->get_accounts()->get_last_login( $user_id );
		if ( '' !== $last_info['ip'] && '' !== $ip && $this->subnet_prefix( $last_info['ip'] ) !== $this->subnet_prefix( $ip ) ) {
			$score    += 25;
			$reasons[] = 'subnet_change';
		}

		$fail_count = $this->get_rate_count( 'login_fail', '' !== $identifier ? $identifier : (string) $user_id );
		if ( $fail_count >= 3 ) {
			$score    += 35;
			$reasons[] = 'recent_failed_attempts';
		}

		if ( 'password' === $method && ! AuthModule::is_user_allowed_otp_login( $user_id ) && ! $known_fp && ! empty( $devices ) ) {
			$score    += 25;
			$reasons[] = 'privileged_new_device';
		}

		$threshold = function_exists( 'apply_filters' )
			? (int) apply_filters( 'neora_auth_risk_stepup_threshold', 60, $user_id, $method )
			: 60;

		$level = $score >= $threshold ? 'high' : ( $score >= 30 ? 'medium' : 'low' );

		$requires_step_up = ! empty( $settings['enable_risk_stepup'] )
			&& $score >= $threshold
			&& null !== $this->resolve_step_up_channel( $user_id, $method );

		if ( $score > 0 ) {
			$this->record_risk_event( $user_id, $method, $score, $reasons );
		}

		return [
			'score'            => $score,
			'level'            => $level,
			'reasons'          => $reasons,
			'requires_step_up' => $requires_step_up,
		];
	}

	/**
	 * Issue a secondary-channel verification challenge when risk threshold is met.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function issue_step_up_challenge( int $user_id, string $primary_method ): array|WP_Error {
		$target = $this->resolve_step_up_channel( $user_id, $primary_method );
		if ( null === $target ) {
			return new WP_Error(
				'neora_step_up_unavailable',
				__( 'Additional verification is required, but no secondary verification channel is configured.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$token = bin2hex( random_bytes( 20 ) );
		$code  = (string) random_int( 100000, 999999 );

		if ( 'sms' === $target['channel'] ) {
			$res = $this->get_otp_manager()->request_otp(
				(string) $target['value'],
				'stepup_' . $user_id,
				PhoneNumber::detect_country( (string) $target['value'] ) ?? PhoneNumber::get_default_country()
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		} else {
			$sent = $this->dispatch_email_code(
				(string) $target['value'],
				$code,
				__( 'Verify your sign-in attempt', 'neora-core' )
			);
			if ( is_wp_error( $sent ) ) {
				return $sent;
			}
		}

		if ( function_exists( 'set_transient' ) ) {
			set_transient(
				self::STEPUP_PREFIX . $token,
				[
					'user_id'   => $user_id,
					'method'    => $primary_method,
					'channel'   => $target['channel'],
					'target'    => $target['value'],
					'code_hash' => 'email' === $target['channel'] ? $this->hash_scoped( 'stepup', $token, $code ) : '',
					'attempts'  => 0,
					'issued_at' => time(),
				],
				300
			);
		}

		return [
			'requires_step_up' => true,
			'challenge_token'  => $token,
			'channel'          => $target['channel'],
			'masked_target'    => $target['masked'],
			'message'          => __( 'Unusual sign-in detected. Please enter the verification code sent to your secondary contact.', 'neora-core' ),
		];
	}

	/**
	 * Verify a risk step-up challenge and return user_id + original auth method.
	 *
	 * @return array{user_id: int, method: string}|WP_Error
	 */
	public function verify_step_up_challenge( string $challenge_token, string $raw_code ): array|WP_Error {
		$token = preg_replace( '/[^a-f0-9]/i', '', trim( $challenge_token ) ) ?? '';
		if ( '' === $token || ! function_exists( 'get_transient' ) ) {
			return new WP_Error( 'neora_stepup_invalid', __( 'Verification challenge is invalid or expired.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$key    = self::STEPUP_PREFIX . $token;
		$record = get_transient( $key );
		if ( ! is_array( $record ) || empty( $record['user_id'] ) ) {
			return new WP_Error( 'neora_stepup_expired', __( 'Verification challenge has expired. Please sign in again.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$user_id = (int) $record['user_id'];
		$channel = (string) ( $record['channel'] ?? 'email' );
		$code    = preg_replace( '/\D+/', '', OtpManager::normalize_digits( $raw_code ) ) ?? '';

		if ( 'sms' === $channel ) {
			$res = $this->get_otp_manager()->verify_otp(
				(string) $record['target'],
				$code,
				'stepup_' . $user_id,
				PhoneNumber::detect_country( (string) $record['target'] ) ?? PhoneNumber::get_default_country()
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		} else {
			$attempts = (int) ( $record['attempts'] ?? 0 );
			if ( $attempts >= self::MAX_VERIFY_ATTEMPTS ) {
				delete_transient( $key );
				return new WP_Error( 'neora_stepup_locked', __( 'Too many failed verification attempts.', 'neora-core' ), [ 'status' => 429 ] );
			}

			$expected = $this->hash_scoped( 'stepup', $token, $code );
			if ( '' === $code || ! hash_equals( (string) ( $record['code_hash'] ?? '' ), $expected ) ) {
				$record['attempts'] = $attempts + 1;
				set_transient( $key, $record, 300 );
				return new WP_Error( 'neora_stepup_mismatch', __( 'The verification code is incorrect.', 'neora-core' ), [ 'status' => 400 ] );
			}
		}

		delete_transient( $key );

		return [
			'user_id' => $user_id,
			'method'  => (string) ( $record['method'] ?? 'step_up' ),
		];
	}

	/**
	 * Send a 6-digit passwordless email OTP (+ optional signed magic link) for login/recovery.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_email_otp( string $raw_email, string $purpose = 'login' ): array|WP_Error {
		$email = strtolower( trim( $raw_email ) );
		if ( '' === $email || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return new WP_Error( 'neora_email_invalid', __( 'Please enter a valid email address.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$ip = AuthModule::resolve_client_ip();
		$rl = $this->check_rate_limit( 'email_send_ip', $ip, 10 );
		if ( is_wp_error( $rl ) ) {
			return $rl;
		}
		$rl_email = $this->check_rate_limit( 'email_send_addr', $email, 6 );
		if ( is_wp_error( $rl_email ) ) {
			return $rl_email;
		}

		$cd_key = self::EMAIL_CD_PREFIX . md5( $purpose . '|' . $email );
		if ( function_exists( 'get_transient' ) ) {
			$cd = get_transient( $cd_key );
			if ( is_numeric( $cd ) && (int) $cd > time() ) {
				$wait = (int) $cd - time();
				return new WP_Error(
					'neora_email_cooldown',
					sprintf( __( 'Please wait %d seconds before requesting a new code.', 'neora-core' ), $wait ),
					[ 'status' => 429, 'retry_after' => $wait ]
				);
			}
		}

		$code        = (string) random_int( 100000, 999999 );
		$magic_token = 'login' === $purpose ? bin2hex( random_bytes( 24 ) ) : '';
		$record      = [
			'email'      => $email,
			'purpose'    => $purpose,
			'code_hash'  => $this->hash_scoped( 'email_' . $purpose, $email, $code ),
			'attempts'   => 0,
			'issued_at'  => time(),
		];

		$subject = 'recovery' === $purpose
			? __( 'Account recovery verification code', 'neora-core' )
			: __( 'Your sign-in verification code', 'neora-core' );

		$magic_url = '';
		if ( '' !== $magic_token && function_exists( 'add_query_arg' ) && function_exists( 'home_url' ) ) {
			$magic_url = add_query_arg(
				[
					'neora_magic' => $magic_token,
				],
				home_url( '/' )
			);
			set_transient(
				self::MAGIC_LINK_PREFIX . hash( 'sha256', $magic_token ),
				[
					'email'     => $email,
					'issued_at' => time(),
				],
				self::OTP_TTL
			);
		}

		$sent = $this->dispatch_email_code( $email, $code, $subject, $magic_url );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::EMAIL_OTP_PREFIX . md5( $purpose . '|' . $email ), $record, self::OTP_TTL );
			set_transient( $cd_key, time() + self::COOLDOWN_SECONDS, self::COOLDOWN_SECONDS );
		}

		$this->increment_rate_limit( 'email_send_ip', $ip );
		$this->increment_rate_limit( 'email_send_addr', $email );

		return [
			'cooldown_seconds' => self::COOLDOWN_SECONDS,
			'expires_in'       => self::OTP_TTL,
		];
	}

	/**
	 * Verify a 6-digit email OTP.
	 */
	public function verify_email_otp( string $raw_email, string $raw_code, string $purpose = 'login' ): true|WP_Error {
		$email = strtolower( trim( $raw_email ) );
		$code  = preg_replace( '/\D+/', '', OtpManager::normalize_digits( $raw_code ) ) ?? '';

		if ( '' === $email || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return new WP_Error( 'neora_email_invalid', __( 'Please enter a valid email address.', 'neora-core' ), [ 'status' => 400 ] );
		}
		if ( 6 !== strlen( $code ) ) {
			return new WP_Error( 'neora_email_code_invalid', __( 'Please enter the 6-digit verification code.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$ip = AuthModule::resolve_client_ip();
		$rl = $this->check_rate_limit( 'email_verify_ip', $ip, 15 );
		if ( is_wp_error( $rl ) ) {
			return $rl;
		}

		$key    = self::EMAIL_OTP_PREFIX . md5( $purpose . '|' . $email );
		$record = function_exists( 'get_transient' ) ? get_transient( $key ) : false;
		if ( ! is_array( $record ) || empty( $record['code_hash'] ) ) {
			return new WP_Error( 'neora_email_otp_expired', __( 'Verification code has expired or does not exist.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$attempts = (int) ( $record['attempts'] ?? 0 );
		if ( $attempts >= self::MAX_VERIFY_ATTEMPTS ) {
			delete_transient( $key );
			return new WP_Error( 'neora_email_otp_max_attempts', __( 'Too many failed attempts. Please request a new code.', 'neora-core' ), [ 'status' => 429 ] );
		}

		$expected = $this->hash_scoped( 'email_' . $purpose, $email, $code );
		if ( ! hash_equals( (string) $record['code_hash'], $expected ) ) {
			$this->increment_rate_limit( 'email_verify_ip', $ip );
			$record['attempts'] = $attempts + 1;
			if ( $record['attempts'] >= self::MAX_VERIFY_ATTEMPTS ) {
				delete_transient( $key );
				return new WP_Error( 'neora_email_otp_max_attempts', __( 'Too many failed attempts. Please request a new code.', 'neora-core' ), [ 'status' => 429 ] );
			}
			set_transient( $key, $record, self::OTP_TTL );
			return new WP_Error( 'neora_email_otp_mismatch', __( 'The verification code entered is incorrect.', 'neora-core' ), [ 'status' => 400 ] );
		}

		delete_transient( $key );
		return true;
	}

	/**
	 * Consume a single-use passwordless magic link token.
	 */
	public function consume_magic_token( string $raw_token ): string|WP_Error {
		$token = preg_replace( '/[^a-f0-9]/i', '', trim( $raw_token ) ) ?? '';
		if ( strlen( $token ) < 32 || ! function_exists( 'get_transient' ) ) {
			return new WP_Error( 'neora_magic_invalid', __( 'Invalid or expired sign-in link.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$key    = self::MAGIC_LINK_PREFIX . hash( 'sha256', $token );
		$record = get_transient( $key );
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $key );
		}

		if ( ! is_array( $record ) || empty( $record['email'] ) ) {
			return new WP_Error( 'neora_magic_expired', __( 'This sign-in link has expired or already been used.', 'neora-core' ), [ 'status' => 400 ] );
		}

		return strtolower( trim( (string) $record['email'] ) );
	}

	/**
	 * Safely resolve or provision a user for a verified Google OIDC identity.
	 *
	 * @param array{sub: string, email: string, email_verified: bool, name: string, given_name: string, family_name: string, picture: string} $claims
	 * @return array{user_id: int, is_new_user: bool}|WP_Error
	 */
	public function resolve_or_create_google_user( array $claims ): array|WP_Error {
		$sub   = (string) $claims['sub'];
		$email = strtolower( trim( (string) $claims['email'] ) );

		// 1. Primary lookup: bound Google subject ID.
		$existing_id = $this->find_user_id_by_meta( self::META_GOOGLE_SUB, $sub );
		if ( $existing_id > 0 ) {
			if ( ! $this->is_google_allowed_for_user( $existing_id ) ) {
				return new WP_Error( 'neora_auth_role_not_allowed', __( 'Google Sign-In is not permitted for this account role.', 'neora-core' ), [ 'status' => 403 ] );
			}
			return [ 'user_id' => $existing_id, 'is_new_user' => false ];
		}

		// 2. Secondary lookup: verified email match (preventing account takeover via conflicting sub).
		$user = function_exists( 'get_user_by' ) ? get_user_by( 'email', $email ) : false;
		if ( is_object( $user ) && ! empty( $user->ID ) ) {
			$user_id    = (int) $user->ID;
			$bound_sub  = function_exists( 'get_user_meta' ) ? trim( (string) get_user_meta( $user_id, self::META_GOOGLE_SUB, true ) ) : '';
			if ( '' !== $bound_sub && ! hash_equals( $bound_sub, $sub ) ) {
				return new WP_Error( 'neora_google_sub_mismatch', __( 'This email is already linked to a different Google account.', 'neora-core' ), [ 'status' => 403 ] );
			}

			if ( ! $this->is_google_allowed_for_user( $user_id ) ) {
				return new WP_Error( 'neora_auth_role_not_allowed', __( 'Google Sign-In is not permitted for this account role.', 'neora-core' ), [ 'status' => 403 ] );
			}

			if ( function_exists( 'update_user_meta' ) ) {
				update_user_meta( $user_id, self::META_GOOGLE_SUB, $sub );
			}

			return [ 'user_id' => $user_id, 'is_new_user' => false ];
		}

		// 3. Provision new subscriber when registration is enabled.
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['allow_registration'] ) ) {
			return new WP_Error( 'neora_auth_registration_disabled', __( 'New account registration is currently disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$opaque_login = 'neora_' . bin2hex( random_bytes( 6 ) );
		$display_name = '' !== $claims['name'] ? $claims['name'] : strstr( $email, '@', true );

		$user_id = wp_insert_user(
			[
				'user_login'    => $opaque_login,
				'user_nicename' => $opaque_login,
				'user_email'    => $email,
				'display_name'  => is_string( $display_name ) && '' !== $display_name ? $display_name : $opaque_login,
				'first_name'    => $claims['given_name'],
				'last_name'     => $claims['family_name'],
				'user_pass'     => wp_generate_password( 24, true ),
				'role'          => 'subscriber',
			]
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$created_id = (int) $user_id;
		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $created_id, self::META_GOOGLE_SUB, $sub );
			update_user_meta( $created_id, AccountService::META_PASSWORD_INITIALIZED, '0' );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_auth_user_registered', $created_id, '' );
		}

		return [ 'user_id' => $created_id, 'is_new_user' => true ];
	}

	/**
	 * Safely resolve or provision a user for a verified email OTP / magic link.
	 *
	 * @return array{user_id: int, is_new_user: bool}|WP_Error
	 */
	public function resolve_or_create_email_user( string $email ): array|WP_Error {
		$clean = strtolower( trim( $email ) );
		$user  = function_exists( 'get_user_by' ) ? get_user_by( 'email', $clean ) : false;

		if ( is_object( $user ) && ! empty( $user->ID ) ) {
			$user_id = (int) $user->ID;
			if ( ! AuthModule::is_user_allowed_otp_login( $user_id ) ) {
				return new WP_Error( 'neora_auth_role_not_allowed', __( 'Passwordless email login is not permitted for this account role.', 'neora-core' ), [ 'status' => 403 ] );
			}
			return [ 'user_id' => $user_id, 'is_new_user' => false ];
		}

		$settings = AuthSettings::get_settings();
		if ( empty( $settings['allow_registration'] ) ) {
			return new WP_Error( 'neora_auth_registration_disabled', __( 'New account registration is currently disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$opaque_login = 'neora_' . bin2hex( random_bytes( 6 ) );
		$local_part   = strstr( $clean, '@', true );

		$user_id = wp_insert_user(
			[
				'user_login'    => $opaque_login,
				'user_nicename' => $opaque_login,
				'user_email'    => $clean,
				'display_name'  => is_string( $local_part ) && '' !== $local_part ? $local_part : $opaque_login,
				'user_pass'     => wp_generate_password( 24, true ),
				'role'          => 'subscriber',
			]
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$created_id = (int) $user_id;
		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $created_id, AccountService::META_PASSWORD_INITIALIZED, '0' );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_auth_user_registered', $created_id, '' );
		}

		return [ 'user_id' => $created_id, 'is_new_user' => true ];
	}

	/**
	 * Locate an existing user by verified email OR normalized E.164 mobile.
	 */
	public function find_user_by_identifier( string $identifier ): ?object {
		$trimmed = trim( $identifier );
		if ( '' === $trimmed ) {
			return null;
		}

		if ( str_contains( $trimmed, '@' ) && false !== filter_var( $trimmed, FILTER_VALIDATE_EMAIL ) ) {
			$u = function_exists( 'get_user_by' ) ? get_user_by( 'email', strtolower( $trimmed ) ) : false;
			return is_object( $u ) && ! empty( $u->ID ) ? $u : null;
		}

		$mobile = PhoneNumber::normalize_e164( $trimmed );
		if ( null !== $mobile ) {
			$uid = $this->find_user_id_by_meta( AuthModule::META_MOBILE, $mobile );
			if ( $uid > 0 && function_exists( 'get_userdata' ) ) {
				$u = get_userdata( $uid );
				return is_object( $u ) ? $u : null;
			}
		}

		return null;
	}

	public function record_trusted_device( int $user_id, string $method ): void {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return;
		}

		$devices     = $this->get_trusted_devices( $user_id );
		$fingerprint = $this->get_device_fingerprint();
		$ip          = AuthModule::resolve_client_ip();
		$ua          = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] )
			? mb_substr( trim( $_SERVER['HTTP_USER_AGENT'] ), 0, 140 )
			: __( 'Unknown Browser', 'neora-core' );

		$updated = [];
		$found   = false;
		$now     = gmdate( 'Y-m-d H:i:s' );

		foreach ( $devices as $device ) {
			if ( hash_equals( (string) $device['fingerprint'], $fingerprint ) ) {
				$device['last_seen'] = $now;
				$device['ip']        = $ip;
				$device['method']    = $method;
				$device['ua']        = $ua;
				$found               = true;
			}
			$updated[] = $device;
		}

		if ( ! $found ) {
			array_unshift(
				$updated,
				[
					'id'          => substr( $fingerprint, 0, 16 ),
					'fingerprint' => $fingerprint,
					'ua'          => $ua,
					'ip'          => $ip,
					'method'      => $method,
					'first_seen'  => $now,
					'last_seen'   => $now,
				]
			);

			if ( count( $devices ) > 0 ) {
				$this->get_accounts()->add_notification(
					$user_id,
					__( 'New device sign-in', 'neora-core' ),
					sprintf( __( 'Your account was signed in from a new device (%s).', 'neora-core' ), '' !== $ip ? $ip : $ua ),
					'security'
				);
			}
		}

		update_user_meta( $user_id, self::META_TRUSTED_DEVICES, array_slice( $updated, 0, self::MAX_TRUSTED_DEVICES ) );
	}

	/**
	 * @return list<array<string, string>>
	 */
	public function get_trusted_devices( int $user_id ): array {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return [];
		}

		$raw = get_user_meta( $user_id, self::META_TRUSTED_DEVICES, true );
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$out = [];
		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) || empty( $item['id'] ) || empty( $item['fingerprint'] ) ) {
				continue;
			}
			$out[] = [
				'id'          => (string) $item['id'],
				'fingerprint' => (string) $item['fingerprint'],
				'ua'          => (string) ( $item['ua'] ?? '' ),
				'ip'          => (string) ( $item['ip'] ?? '' ),
				'method'      => (string) ( $item['method'] ?? '' ),
				'first_seen'  => (string) ( $item['first_seen'] ?? '' ),
				'last_seen'   => (string) ( $item['last_seen'] ?? '' ),
			];
		}

		return $out;
	}

	public function revoke_trusted_device( int $user_id, string $device_id ): bool {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return false;
		}

		$devices = $this->get_trusted_devices( $user_id );
		$kept    = [];
		$removed = false;

		foreach ( $devices as $d ) {
			if ( hash_equals( $d['id'], $device_id ) ) {
				$removed = true;
				continue;
			}
			$kept[] = $d;
		}

		if ( $removed ) {
			update_user_meta( $user_id, self::META_TRUSTED_DEVICES, $kept );
		}

		return $removed;
	}

	public function get_device_fingerprint(): string {
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ? trim( $_SERVER['HTTP_USER_AGENT'] ) : '';
		$prefix = $this->subnet_prefix( AuthModule::resolve_client_ip() );
		$salt   = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : 'neora_fp_salt';

		return hash_hmac( 'sha256', strtolower( $ua ) . '|' . $prefix, $salt );
	}

	public function check_rate_limit( string $scope, string $subject, int $max ): true|WP_Error {
		if ( '' === $subject || $max <= 0 || ! function_exists( 'get_transient' ) ) {
			return true;
		}

		$key = $this->rate_key( $scope, $subject );
		$rec = get_transient( $key );
		$now = time();

		if ( is_array( $rec ) && isset( $rec['count'], $rec['window_start'] ) && ( $now - (int) $rec['window_start'] ) < self::IP_RATE_WINDOW && (int) $rec['count'] >= $max ) {
			$retry_after = max( 1, self::IP_RATE_WINDOW - ( $now - (int) $rec['window_start'] ) );
			return new WP_Error(
				'neora_auth_rate_limited',
				__( 'Too many attempts. Please wait a few minutes and try again.', 'neora-core' ),
				[ 'status' => 429, 'retry_after' => $retry_after ]
			);
		}

		return true;
	}

	public function increment_rate_limit( string $scope, string $subject ): void {
		if ( '' === $subject || ! function_exists( 'get_transient' ) || ! function_exists( 'set_transient' ) ) {
			return;
		}

		$key = $this->rate_key( $scope, $subject );
		$rec = get_transient( $key );
		$now = time();

		if ( ! is_array( $rec ) || ! isset( $rec['count'], $rec['window_start'] ) || ( $now - (int) $rec['window_start'] ) >= self::IP_RATE_WINDOW ) {
			set_transient( $key, [ 'count' => 1, 'window_start' => $now ], self::IP_RATE_WINDOW );
			return;
		}

		$ttl          = max( 1, self::IP_RATE_WINDOW - ( $now - (int) $rec['window_start'] ) );
		$rec['count'] = (int) $rec['count'] + 1;
		set_transient( $key, $rec, $ttl );
	}

	public function clear_rate_limit( string $scope, string $subject ): void {
		if ( '' !== $subject && function_exists( 'delete_transient' ) ) {
			delete_transient( $this->rate_key( $scope, $subject ) );
		}
	}

	private function get_rate_count( string $scope, string $subject ): int {
		if ( '' === $subject || ! function_exists( 'get_transient' ) ) {
			return 0;
		}
		$rec = get_transient( $this->rate_key( $scope, $subject ) );
		if ( is_array( $rec ) && isset( $rec['count'], $rec['window_start'] ) && ( time() - (int) $rec['window_start'] ) < self::IP_RATE_WINDOW ) {
			return (int) $rec['count'];
		}
		return 0;
	}

	private function rate_key( string $scope, string $subject ): string {
		$bucket = str_contains( $scope, 'ip' ) ? AuthModule::normalize_rate_limit_ip( $subject ) : strtolower( trim( $subject ) );
		return self::RATE_PREFIX . $scope . '_' . md5( $bucket );
	}

	/**
	 * @return array{channel: string, value: string, masked: string}|null
	 */
	private function resolve_step_up_channel( int $user_id, string $primary_method ): ?array {
		$user   = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		$email  = is_object( $user ) && ! empty( $user->user_email ) ? trim( (string) $user->user_email ) : '';
		$mobile = function_exists( 'get_user_meta' ) ? trim( (string) get_user_meta( $user_id, AuthModule::META_MOBILE, true ) ) : '';

		if ( in_array( $primary_method, [ 'mobile_otp', 'password', 'google' ], true ) && '' !== $email && false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return [
				'channel' => 'email',
				'value'   => $email,
				'masked'  => self::mask_email( $email ),
			];
		}

		if ( '' !== $mobile && PhoneNumber::is_valid_e164( $mobile ) ) {
			return [
				'channel' => 'sms',
				'value'   => $mobile,
				'masked'  => PhoneNumber::mask( $mobile ),
			];
		}

		if ( '' !== $email && false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return [
				'channel' => 'email',
				'value'   => $email,
				'masked'  => self::mask_email( $email ),
			];
		}

		return null;
	}

	private function dispatch_email_code( string $email, string $code, string $subject_suffix, string $magic_url = '' ): true|WP_Error {
		$site_name = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name' ) ) : 'Neora';
		if ( '' === $site_name ) {
			$site_name = 'Neora';
		}

		$subject = sprintf( '[%s] %s', $site_name, $subject_suffix );
		$body    = sprintf(
			/* translators: 1: 6-digit code, 2: expiry minutes */
			__( "Your verification code is: %1\$s\n\nThis code expires in %2\$d minutes.", 'neora-core' ),
			$code,
			(int) ceil( self::OTP_TTL / 60 )
		);

		if ( '' !== $magic_url ) {
			$body .= "\n\n" . __( 'Or open this one-time sign-in link:', 'neora-core' ) . "\n" . $magic_url;
		}

		if ( function_exists( 'wp_mail' ) ) {
			$ok = wp_mail( $email, $subject, $body );
			if ( false === $ok ) {
				return new WP_Error( 'neora_email_send_failed', __( 'Unable to send verification email right now.', 'neora-core' ), [ 'status' => 502 ] );
			}
		}

		return true;
	}

	private function is_google_allowed_for_user( int $user_id ): bool {
		$settings = AuthSettings::get_settings();
		$allowed  = ! empty( $settings['google_allow_privileged'] )
			? ( $user_id > 0 )
			: AuthModule::is_user_allowed_otp_login( $user_id );
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'neora_auth_can_user_login_with_google', $allowed, $user_id );
		}
		return $allowed;
	}

	private function find_user_id_by_meta( string $meta_key, string $meta_value ): int {
		if ( '' === $meta_value || ! function_exists( 'get_users' ) ) {
			return 0;
		}

		$users = get_users(
			[
				'meta_key'   => $meta_key,
				'meta_value' => $meta_value,
				'number'     => 1,
				'fields'     => 'ID',
			]
		);

		if ( is_array( $users ) && ! empty( $users ) ) {
			$first = $users[0];
			return is_object( $first ) ? (int) $first->ID : (int) $first;
		}

		return 0;
	}

	/**
	 * @param list<string> $reasons
	 */
	private function record_risk_event( int $user_id, string $method, int $score, array $reasons ): void {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return;
		}

		$events = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_RISK_EVENTS, true ) : [];
		if ( ! is_array( $events ) ) {
			$events = [];
		}

		array_unshift(
			$events,
			[
				'method'  => $method,
				'score'   => $score,
				'reasons' => $reasons,
				'ip'      => AuthModule::resolve_client_ip(),
				'at'      => gmdate( 'Y-m-d H:i:s' ),
			]
		);

		update_user_meta( $user_id, self::META_RISK_EVENTS, array_slice( $events, 0, self::MAX_RISK_EVENTS ) );
	}

	private function subnet_prefix( string $ip ): string {
		$clean = trim( $ip );
		if ( '' === $clean ) {
			return '';
		}
		if ( str_contains( $clean, ':' ) ) {
			return AuthModule::normalize_rate_limit_ip( $clean );
		}
		$parts = explode( '.', $clean );
		return 4 === count( $parts ) ? ( $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.0/24' ) : $clean;
	}

	private function hash_scoped( string $scope, string $subject, string $secret ): string {
		$payload = $scope . '|' . strtolower( trim( $subject ) ) . '|' . $secret;
		return function_exists( 'wp_hash' ) ? wp_hash( $payload ) : hash( 'sha256', $payload );
	}

	private function sanitize_redirect( string $candidate, string $fallback ): string {
		$trimmed = trim( $candidate );
		if ( '' === $trimmed ) {
			return $fallback;
		}
		if ( function_exists( 'wp_validate_redirect' ) ) {
			$validated = wp_validate_redirect( $trimmed, $fallback );
			return is_string( $validated ) && '' !== $validated ? $validated : $fallback;
		}
		return str_starts_with( $trimmed, '/' ) ? $trimmed : $fallback;
	}

	public static function mask_email( string $email ): string {
		$parts = explode( '@', $email, 2 );
		if ( 2 !== count( $parts ) ) {
			return '***';
		}
		$local  = $parts[0];
		$domain = $parts[1];
		$shown  = mb_substr( $local, 0, min( 2, mb_strlen( $local ) ) );
		return $shown . '***@' . $domain;
	}
}
