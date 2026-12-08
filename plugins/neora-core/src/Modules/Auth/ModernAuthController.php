<?php
/**
 * Neora Core — Modern Authentication REST Controller.
 *
 * Registers Email OTP / Magic Link, Optional Password Login, Google Sign-In,
 * WebAuthn Passkeys, Account Recovery, Risk Step-Up, and Trusted Device APIs
 * while keeping AuthModule::register_rest_routes() strictly backward-compatible.
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Modules\Account\AccountService;
use NeoraStudio\NeoraCore\Modules\Multilingual\PolylangModule;
use NeoraStudio\NeoraCore\Services\Sms\OtpManager;
use NeoraStudio\NeoraCore\Services\Sms\SmsManager;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_Session_Tokens;

final class ModernAuthController {

	private AuthSecurityService $security;
	private GoogleIdTokenVerifier $google;
	private GoogleOAuthService $google_oauth;
	private WebAuthnService $webauthn;
	private ?OtpManager $otp_manager;

	public function __construct(
		?AuthSecurityService $security = null,
		?GoogleIdTokenVerifier $google = null,
		?WebAuthnService $webauthn = null,
		?OtpManager $otp_manager = null,
		?GoogleOAuthService $google_oauth = null
	) {
		$this->otp_manager  = $otp_manager;
		$this->security     = $security ?? new AuthSecurityService( $this->otp_manager );
		$this->google       = $google ?? new GoogleIdTokenVerifier();
		$this->google_oauth = $google_oauth ?? new GoogleOAuthService( $this->google );
		$this->webauthn     = $webauthn ?? new WebAuthnService();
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

	public function register_rest_routes(): void {
		$ns = AuthModule::REST_NAMESPACE;

		register_rest_route( $ns, '/auth/methods', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'handle_get_methods' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/email/send-otp', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_email_send_otp' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/email/verify-otp', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_email_verify_otp' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/password/login', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_password_login' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/google', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_google_signin' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/google/start', [
			'methods'             => 'GET, POST',
			'callback'            => [ $this, 'handle_google_start' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/google/callback', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'handle_google_callback' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/passkey/login/options', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_passkey_login_options' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/passkey/login/verify', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_passkey_login_verify' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/passkey/register/options', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_passkey_register_options' ],
			'permission_callback' => [ $this, 'check_authenticated' ],
		] );

		register_rest_route( $ns, '/auth/passkey/register/verify', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_passkey_register_verify' ],
			'permission_callback' => [ $this, 'check_authenticated' ],
		] );

		register_rest_route( $ns, '/auth/passkeys', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'handle_list_passkeys' ],
			'permission_callback' => [ $this, 'check_authenticated' ],
		] );

		register_rest_route( $ns, '/auth/passkeys/(?P<id>\d+)', [
			'methods'             => 'DELETE',
			'callback'            => [ $this, 'handle_delete_passkey' ],
			'permission_callback' => [ $this, 'check_authenticated' ],
		] );

		register_rest_route( $ns, '/auth/recovery/request', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_recovery_request' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/recovery/confirm', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_recovery_confirm' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/step-up/verify', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_step_up_verify' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/auth/devices', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'handle_get_devices' ],
			'permission_callback' => [ $this, 'check_authenticated' ],
		] );

		register_rest_route( $ns, '/auth/devices/revoke', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'handle_revoke_device' ],
			'permission_callback' => [ $this, 'check_authenticated' ],
		] );
	}

	public function check_authenticated(): bool {
		return function_exists( 'is_user_logged_in' )
			&& is_user_logged_in()
			&& function_exists( 'get_current_user_id' )
			&& get_current_user_id() > 0;
	}

	public function handle_get_methods(): WP_REST_Response {
		$settings       = AuthSettings::get_settings();
		$google_enabled = AuthSettings::is_google_enabled();
		$start_url      = '';
		if ( $google_enabled && AuthSettings::has_google_client_secret() ) {
			$raw_start = function_exists( 'rest_url' )
				? (string) rest_url( AuthModule::REST_NAMESPACE . '/auth/google/start' )
				: AuthSettings::get_current_site_origin() . '/wp-json/' . AuthModule::REST_NAMESPACE . '/auth/google/start';
			$start_url = AuthSettings::normalize_rest_url( $raw_start );
		}

		return new WP_REST_Response(
			[
				'mobile_otp'          => ! empty( $settings['enable_mobile_otp'] ),
				'email_auth'          => ! empty( $settings['enable_email_auth'] ),
				'passwordless_email'  => ! empty( $settings['enable_passwordless_email'] ),
				'password_login'      => ! empty( $settings['enable_password_login'] ),
				'passkeys'            => ! empty( $settings['enable_passkeys'] ),
				'google_signin'       => $google_enabled,
				'google_client_id'    => $google_enabled ? AuthSettings::get_google_client_id() : '',
				'google_auth_mode'    => $google_enabled ? AuthSettings::get_effective_google_mode() : 'gis_popup',
				'google_button_label' => (string) ( $settings['google_button_label'] ?? __( 'Continue with Google', 'neora-core' ) ),
				'google_start_url'    => $start_url,
				'google_redirect_uri' => AuthSettings::get_google_redirect_uri(),
			],
			200
		);
	}

	public function handle_email_send_otp( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['enable_email_auth'] ) || empty( $settings['enable_passwordless_email'] ) ) {
			return new WP_Error( 'neora_auth_method_disabled', __( 'Passwordless email sign-in is disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$email = (string) $request->get_param( 'email' );
		$res   = $this->security->send_email_otp( $email, 'login' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response(
			[
				'success'          => true,
				'message'          => __( 'A 6-digit verification code and sign-in link have been sent to your email.', 'neora-core' ),
				'cooldown_seconds' => (int) $res['cooldown_seconds'],
				'expires_in'       => (int) $res['expires_in'],
			],
			200
		);
	}

	public function handle_email_verify_otp( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['enable_email_auth'] ) || empty( $settings['enable_passwordless_email'] ) ) {
			return new WP_Error( 'neora_auth_method_disabled', __( 'Passwordless email sign-in is disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$magic = trim( (string) $request->get_param( 'magic_token' ) );
		if ( '' !== $magic ) {
			$email = $this->security->consume_magic_token( $magic );
			if ( is_wp_error( $email ) ) {
				return $email;
			}
		} else {
			$email    = strtolower( trim( (string) $request->get_param( 'email' ) ) );
			$code     = (string) $request->get_param( 'code' );
			$verified = $this->security->verify_email_otp( $email, $code, 'login' );
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}
		}

		$resolved = $this->security->resolve_or_create_email_user( $email );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		return $this->finalize_with_risk_check(
			(int) $resolved['user_id'],
			'' !== $magic ? 'magic_link' : 'email_otp',
			$request,
			! empty( $resolved['is_new_user'] ),
			$email
		);
	}

	public function handle_password_login( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['enable_password_login'] ) ) {
			return new WP_Error( 'neora_auth_method_disabled', __( 'Password sign-in is currently disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$identifier = trim( (string) $request->get_param( 'identifier' ) );
		$password   = (string) $request->get_param( 'password' );
		$ip         = AuthModule::resolve_client_ip();

		if ( '' === $identifier || '' === $password ) {
			return new WP_Error( 'neora_auth_missing_credentials', __( 'Please enter your email or mobile number and password.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$ip_check = $this->security->check_rate_limit( 'login_fail_ip', $ip, 15 );
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}
		$id_check = $this->security->check_rate_limit( 'login_fail', $identifier, 7 );
		if ( is_wp_error( $id_check ) ) {
			return $id_check;
		}

		$user = $this->security->find_user_by_identifier( $identifier );
		$hash = is_object( $user ) && isset( $user->user_pass ) ? (string) $user->user_pass : '';

		// Constant-time fallback dummy verification when user is missing to resist timing enumeration.
		$valid = false;
		if ( is_object( $user ) && ! empty( $user->ID ) && '' !== $hash && function_exists( 'wp_check_password' ) ) {
			$valid = wp_check_password( $password, $hash, (int) $user->ID );
		} elseif ( function_exists( 'wp_hash_password' ) ) {
			wp_check_password( $password, '$P$B000000000000000000000000000000' );
		}

		if ( ! $valid || ! is_object( $user ) ) {
			$this->security->increment_rate_limit( 'login_fail_ip', $ip );
			$this->security->increment_rate_limit( 'login_fail', $identifier );
			return new WP_Error( 'neora_auth_invalid_credentials', __( 'Invalid credentials. Please check your details and try again.', 'neora-core' ), [ 'status' => 401 ] );
		}

		$user_id     = (int) $user->ID;
		$initialized = function_exists( 'get_user_meta' ) ? (string) get_user_meta( $user_id, AccountService::META_PASSWORD_INITIALIZED, true ) : '';
		if ( '0' === $initialized ) {
			return new WP_Error(
				'neora_password_not_set',
				__( 'This account has not created a password yet. Sign in with a one-time code or set a password via account recovery.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$this->security->clear_rate_limit( 'login_fail', $identifier );

		return $this->finalize_with_risk_check( $user_id, 'password', $request, false, $identifier );
	}

	public function handle_google_signin( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! AuthSettings::is_google_enabled() ) {
			return new WP_Error( 'neora_google_disabled', __( 'Google Sign-In is not enabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$ip       = AuthModule::resolve_client_ip();
		$ip_check = $this->security->check_rate_limit( 'google_ip', $ip, 20 );
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}
		$this->security->increment_rate_limit( 'google_ip', $ip );

		$credential = trim( (string) $request->get_param( 'credential' ) );
		if ( '' === $credential ) {
			return new WP_Error( 'neora_google_missing_token', __( 'Google sign-in credential is required.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$nonce  = trim( (string) $request->get_param( 'nonce' ) );
		$claims = $this->google->verify( $credential, AuthSettings::get_google_client_id(), $nonce, true );
		if ( is_wp_error( $claims ) ) {
			return $claims;
		}

		$resolved = $this->security->resolve_or_create_google_user( $claims );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		return $this->finalize_with_risk_check(
			(int) $resolved['user_id'],
			'google',
			$request,
			! empty( $resolved['is_new_user'] ),
			(string) $claims['email']
		);
	}

	/**
	 * Initiate white-label OAuth 2.0 Authorization Code + PKCE flow for Google Sign-In.
	 */
	public function handle_google_start( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! AuthSettings::is_google_enabled() ) {
			return new WP_Error( 'neora_google_disabled', __( 'Google Sign-In is not enabled.', 'neora-core' ), [ 'status' => 403 ] );
		}
		if ( ! AuthSettings::has_google_client_secret() ) {
			return new WP_Error(
				'neora_google_oauth_not_configured',
				__( 'Google OAuth Client Secret is not configured for server redirect flow.', 'neora-core' ),
				[ 'status' => 503 ]
			);
		}

		$ip       = AuthModule::resolve_client_ip();
		$ip_check = $this->security->check_rate_limit( 'google_start_ip', $ip, 30 );
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}
		$this->security->increment_rate_limit( 'google_start_ip', $ip );

		$redirect_to = trim( (string) $request->get_param( 'redirect_to' ) );
		$return_url  = trim( (string) $request->get_param( 'return_url' ) );
		if ( '' === $return_url && method_exists( $request, 'get_header' ) ) {
			$return_url = trim( (string) $request->get_header( 'referer' ) );
		}

		$lang = trim( (string) $request->get_param( 'lang' ) );
		if ( '' === $lang && class_exists( PolylangModule::class ) && PolylangModule::is_polylang_active() ) {
			$lang = PolylangModule::current_language( 'slug' );
		}

		$started = $this->google_oauth->create_authorization_request( $redirect_to, $return_url, $lang );
		if ( is_wp_error( $started ) ) {
			return $started;
		}

		$wants_json = 'POST' === strtoupper( (string) $request->get_method() )
			|| 'json' === strtolower( trim( (string) $request->get_param( 'response' ) ) );

		if ( $wants_json ) {
			return new WP_REST_Response(
				[
					'success'  => true,
					'auth_url' => $started['auth_url'],
				],
				200
			);
		}

		return $this->build_oauth_redirect_response( $started['auth_url'] );
	}

	/**
	 * Handle OAuth 2.0 callback from Google, verify PKCE + state + OIDC nonce + risk signals,
	 * establish WordPress session cookies, and redirect back to the site.
	 */
	public function handle_google_callback( WP_REST_Request $request ): WP_REST_Response {
		$default_home = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		$raw_state    = (string) $request->get_param( 'state' );
		$raw_error    = (string) $request->get_param( 'error' );

		$ip       = AuthModule::resolve_client_ip();
		$ip_check = $this->security->check_rate_limit( 'google_cb_ip', $ip, 30 );
		if ( is_wp_error( $ip_check ) ) {
			$fallback = $this->google_oauth->consume_return_url_on_error( $raw_state );
			return $this->build_oauth_redirect_response( $this->append_query_arg_safe( $fallback, 'neora_auth_error', 'rate_limited' ) );
		}
		$this->security->increment_rate_limit( 'google_cb_ip', $ip );

		if ( '' !== trim( $raw_error ) ) {
			$return_url = $this->google_oauth->consume_return_url_on_error( $raw_state );
			$err_slug   = 'access_denied' === strtolower( trim( $raw_error ) ) ? 'google_cancelled' : 'google_failed';
			return $this->build_oauth_redirect_response( $this->append_query_arg_safe( $return_url, 'neora_auth_error', $err_slug ) );
		}

		if ( ! AuthSettings::is_google_enabled() || ! AuthSettings::has_google_client_secret() ) {
			$fallback = $this->google_oauth->consume_return_url_on_error( $raw_state );
			return $this->build_oauth_redirect_response( $this->append_query_arg_safe( $fallback, 'neora_auth_error', 'google_disabled' ) );
		}

		$oauth_res = $this->google_oauth->handle_callback( $raw_state, (string) $request->get_param( 'code' ) );
		if ( is_wp_error( $oauth_res ) ) {
			$err_data   = is_array( $oauth_res->get_error_data() ) ? $oauth_res->get_error_data() : [];
			$return_url = AuthModule::sanitize_redirect_url( (string) ( $err_data['return_url'] ?? '' ), $default_home );
			$err_slug   = 'neora_google_state_expired' === $oauth_res->get_error_code() ? 'google_expired' : 'google_failed';
			return $this->build_oauth_redirect_response( $this->append_query_arg_safe( $return_url, 'neora_auth_error', $err_slug ) );
		}

		$return_url = AuthModule::sanitize_redirect_url( (string) ( $oauth_res['return_url'] ?? '' ), $default_home );
		$resolved   = $this->security->resolve_or_create_google_user( $oauth_res['claims'] );
		if ( is_wp_error( $resolved ) ) {
			$slug_map = [
				'neora_auth_role_not_allowed'      => 'google_role_blocked',
				'neora_google_sub_mismatch'        => 'google_sub_mismatch',
				'neora_auth_registration_disabled' => 'registration_disabled',
			];
			$err_slug = $slug_map[ $resolved->get_error_code() ] ?? 'google_failed';
			return $this->build_oauth_redirect_response( $this->append_query_arg_safe( $return_url, 'neora_auth_error', $err_slug ) );
		}

		$user_id     = (int) $resolved['user_id'];
		$is_new_user = ! empty( $resolved['is_new_user'] );

		if ( ! $is_new_user ) {
			$risk = $this->security->assess_login_risk( $user_id, 'google', (string) $oauth_res['claims']['email'] );
			if ( ! empty( $risk['requires_step_up'] ) ) {
				$challenge = $this->security->issue_step_up_challenge( $user_id, 'google' );
				if ( is_wp_error( $challenge ) ) {
					return $this->build_oauth_redirect_response( $this->append_query_arg_safe( $return_url, 'neora_auth_error', 'stepup_unavailable' ) );
				}
				return $this->build_oauth_redirect_response(
					$this->append_query_arg_safe( $return_url, 'neora_stepup', (string) $challenge['challenge_token'] )
				);
			}
		}

		$this->security->establish_user_session( $user_id, 'google', $is_new_user );

		$target_redirect = (string) ( $oauth_res['redirect_to'] ?? '' );
		$lang            = (string) ( $oauth_res['lang'] ?? '' );
		if ( '' !== $lang && function_exists( 'pll_home_url' ) ) {
			$lang_home = (string) pll_home_url( $lang );
			if ( '' !== $lang_home && ( '' === $target_redirect || rtrim( $target_redirect, '/' ) === rtrim( $default_home, '/' ) ) ) {
				$target_redirect = $lang_home;
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_login_redirect', '' !== $target_redirect ? $target_redirect : $default_home, $user_id, $request );
			if ( is_string( $filtered ) && '' !== $filtered ) {
				$target_redirect = $filtered;
			}
		}

		$safe_final = AuthModule::sanitize_redirect_url( $target_redirect, $default_home );
		return $this->build_oauth_redirect_response( $safe_final );
	}

	private function build_oauth_redirect_response( string $location ): WP_REST_Response {
		$resp = new WP_REST_Response( null, 302 );
		$resp->header( 'Location', $location );
		$resp->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$resp->header( 'Pragma', 'no-cache' );
		return $resp;
	}

	private function append_query_arg_safe( string $url, string $key, string $value ): string {
		if ( function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( $key, rawurlencode( $value ), $url );
		}
		$sep = str_contains( $url, '?' ) ? '&' : '?';
		return $url . $sep . rawurlencode( $key ) . '=' . rawurlencode( $value );
	}

	public function handle_passkey_login_options( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['enable_passkeys'] ) ) {
			return new WP_Error( 'neora_passkeys_disabled', __( 'Passkeys are disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$identifier = trim( (string) $request->get_param( 'identifier' ) );
		$user_id    = 0;
		if ( '' !== $identifier ) {
			$u = $this->security->find_user_by_identifier( $identifier );
			if ( is_object( $u ) && ! empty( $u->ID ) ) {
				$user_id = (int) $u->ID;
			}
		}

		return new WP_REST_Response( $this->webauthn->create_assertion_options( $user_id ), 200 );
	}

	public function handle_passkey_login_verify( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['enable_passkeys'] ) ) {
			return new WP_Error( 'neora_passkeys_disabled', __( 'Passkeys are disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$challenge_token = (string) $request->get_param( 'challengeToken' );
		$credential      = $request->get_param( 'credential' );
		if ( ! is_array( $credential ) ) {
			return new WP_Error( 'neora_webauthn_invalid', __( 'Invalid passkey assertion payload.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$verified = $this->webauthn->verify_assertion( $challenge_token, $credential );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		return $this->security->complete_user_login( (int) $verified['user_id'], 'passkey', $request );
	}

	public function handle_passkey_register_options(): WP_REST_Response|WP_Error {
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['enable_passkeys'] ) ) {
			return new WP_Error( 'neora_passkeys_disabled', __( 'Passkeys are disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$opts = $this->webauthn->create_registration_options( (int) get_current_user_id() );
		return is_wp_error( $opts ) ? $opts : new WP_REST_Response( $opts, 200 );
	}

	public function handle_passkey_register_verify( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = AuthSettings::get_settings();
		if ( empty( $settings['enable_passkeys'] ) ) {
			return new WP_Error( 'neora_passkeys_disabled', __( 'Passkeys are disabled.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$challenge_token = (string) $request->get_param( 'challengeToken' );
		$credential      = $request->get_param( 'credential' );
		$label           = (string) $request->get_param( 'label' );

		if ( ! is_array( $credential ) ) {
			return new WP_Error( 'neora_webauthn_invalid', __( 'Invalid passkey credential payload.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$saved = $this->webauthn->verify_registration( (int) get_current_user_id(), $challenge_token, $credential, $label );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return new WP_REST_Response( [ 'success' => true, 'passkey' => $saved ], 200 );
	}

	public function handle_list_passkeys(): WP_REST_Response {
		return new WP_REST_Response(
			[
				'passkeys' => $this->webauthn->list_credentials( (int) get_current_user_id() ),
			],
			200
		);
	}

	public function handle_delete_passkey( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$row_id = (int) $request->get_param( 'id' );
		$res    = $this->webauthn->delete_credential( (int) get_current_user_id(), $row_id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	public function handle_recovery_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$identifier = trim( (string) $request->get_param( 'identifier' ) );
		$ip         = AuthModule::resolve_client_ip();

		$rl = $this->security->check_rate_limit( 'recovery_ip', $ip, 10 );
		if ( is_wp_error( $rl ) ) {
			return $rl;
		}
		$this->security->increment_rate_limit( 'recovery_ip', $ip );

		$user = $this->security->find_user_by_identifier( $identifier );
		if ( is_object( $user ) && ! empty( $user->ID ) ) {
			$user_id = (int) $user->ID;
			if ( str_contains( $identifier, '@' ) && ! empty( $user->user_email ) ) {
				$this->security->send_email_otp( (string) $user->user_email, 'recovery' );
			} else {
				$mobile = PhoneNumber::normalize_e164( $identifier );
				if ( null !== $mobile ) {
					$this->get_otp_manager()->request_otp( $mobile, 'recovery_' . $user_id );
				}
			}
		}

		// Always return an opaque 200 response to prevent user enumeration.
		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'If an account matches that contact, a recovery verification code has been sent.', 'neora-core' ),
			],
			200
		);
	}

	public function handle_recovery_confirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$identifier   = trim( (string) $request->get_param( 'identifier' ) );
		$code         = (string) $request->get_param( 'code' );
		$new_password = (string) $request->get_param( 'new_password' );

		if ( mb_strlen( $new_password ) < 8 || mb_strlen( $new_password ) > 128 ) {
			return new WP_Error( 'neora_password_weak', __( 'New password must be between 8 and 128 characters.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$ip = AuthModule::resolve_client_ip();
		$rl = $this->security->check_rate_limit( 'recovery_confirm_ip', $ip, 10 );
		if ( is_wp_error( $rl ) ) {
			return $rl;
		}

		$user = $this->security->find_user_by_identifier( $identifier );
		if ( ! is_object( $user ) || empty( $user->ID ) ) {
			$this->security->increment_rate_limit( 'recovery_confirm_ip', $ip );
			return new WP_Error( 'neora_recovery_failed', __( 'Invalid recovery details or verification code.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$user_id = (int) $user->ID;
		if ( str_contains( $identifier, '@' ) ) {
			$verified = $this->security->verify_email_otp( $identifier, $code, 'recovery' );
		} else {
			$mobile   = PhoneNumber::normalize_e164( $identifier );
			$verified = null !== $mobile
				? $this->get_otp_manager()->verify_otp( $mobile, $code, 'recovery_' . $user_id )
				: new WP_Error( 'neora_otp_invalid_mobile', __( 'Invalid mobile number.', 'neora-core' ) );
		}

		if ( is_wp_error( $verified ) ) {
			$this->security->increment_rate_limit( 'recovery_confirm_ip', $ip );
			return new WP_Error( $verified->get_error_code(), $verified->get_error_message(), [ 'status' => 400 ] );
		}

		if ( function_exists( 'wp_set_password' ) ) {
			wp_set_password( $new_password, $user_id );
		}
		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, AccountService::META_PASSWORD_INITIALIZED, '1' );
		}
		if ( class_exists( WP_Session_Tokens::class ) ) {
			WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		}

		return $this->security->complete_user_login( $user_id, 'recovery', $request );
	}

	public function handle_step_up_verify( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$challenge_token = (string) $request->get_param( 'challenge_token' );
		$code            = (string) $request->get_param( 'code' );

		$res = $this->security->verify_step_up_challenge( $challenge_token, $code );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return $this->security->complete_user_login( (int) $res['user_id'], (string) $res['method'], $request );
	}

	public function handle_get_devices(): WP_REST_Response {
		$user_id = (int) get_current_user_id();
		return new WP_REST_Response(
			[
				'devices'            => $this->security->get_trusted_devices( $user_id ),
				'current_device_id'  => substr( $this->security->get_device_fingerprint(), 0, 16 ),
			],
			200
		);
	}

	public function handle_revoke_device( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user_id   = (int) get_current_user_id();
		$device_id = trim( (string) $request->get_param( 'device_id' ) );
		if ( '' === $device_id || ! $this->security->revoke_trusted_device( $user_id, $device_id ) ) {
			return new WP_Error( 'neora_device_not_found', __( 'Trusted device not found.', 'neora-core' ), [ 'status' => 404 ] );
		}

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	private function finalize_with_risk_check(
		int $user_id,
		string $method,
		WP_REST_Request $request,
		bool $is_new_user,
		string $identifier
	): WP_REST_Response|WP_Error {
		if ( ! $is_new_user ) {
			$risk = $this->security->assess_login_risk( $user_id, $method, $identifier );
			if ( ! empty( $risk['requires_step_up'] ) ) {
				$challenge = $this->security->issue_step_up_challenge( $user_id, $method );
				if ( is_wp_error( $challenge ) ) {
					return $challenge;
				}
				return new WP_REST_Response( $challenge, 200 );
			}
		}

		return $this->security->complete_user_login( $user_id, $method, $request, $is_new_user );
	}
}
