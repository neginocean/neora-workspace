<?php
/**
 * Neora Core — White-Label Google OAuth 2.0 Authorization Code + PKCE Service.
 *
 * Uses each site's own Google OAuth Client ID and encrypted Client Secret
 * with CSPRNG state, PKCE (S256), OIDC nonce verification, and Polylang
 * language preservation.
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use WP_Error;

final class GoogleOAuthService {

	public const AUTH_ENDPOINT  = 'https://accounts.google.com/o/oauth2/v2/auth';
	public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	private const STATE_PREFIX  = 'neora_google_state_';
	private const STATE_TTL     = 600;

	private GoogleIdTokenVerifier $verifier;

	public function __construct( ?GoogleIdTokenVerifier $verifier = null ) {
		$this->verifier = $verifier ?? new GoogleIdTokenVerifier();
	}

	/**
	 * Build a single-use Google OAuth 2.0 PKCE authorization URL.
	 *
	 * @return array{auth_url: string, state: string}|WP_Error
	 */
	public function create_authorization_request(
		string $redirect_to = '',
		string $return_url = '',
		string $lang = ''
	): array|WP_Error {
		if ( ! AuthSettings::is_google_enabled() || ! AuthSettings::has_google_client_secret() ) {
			return new WP_Error(
				'neora_google_oauth_not_configured',
				__( 'Google OAuth redirect sign-in requires both Client ID and Client Secret.', 'neora-core' ),
				[ 'status' => 503 ]
			);
		}

		$client_id     = AuthSettings::get_google_client_id();
		$redirect_uri  = AuthSettings::get_google_redirect_uri();
		$state         = bin2hex( random_bytes( 24 ) );
		$nonce         = bin2hex( random_bytes( 24 ) );
		$code_verifier = WebAuthnService::base64url_encode( random_bytes( 48 ) );
		$challenge     = WebAuthnService::base64url_encode( hash( 'sha256', $code_verifier, true ) );

		$default_home = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		$safe_redir   = AuthModule::sanitize_redirect_url( $redirect_to, $default_home );
		$safe_return  = AuthModule::sanitize_redirect_url( $return_url, $default_home );
		$clean_lang   = preg_replace( '/[^a-z0-9_-]/i', '', trim( $lang ) ) ?? '';

		if ( function_exists( 'set_transient' ) ) {
			set_transient(
				self::STATE_PREFIX . hash( 'sha256', $state ),
				[
					'code_verifier' => $code_verifier,
					'nonce'         => $nonce,
					'redirect_to'   => $safe_redir,
					'return_url'    => $safe_return,
					'lang'          => $clean_lang,
					'ip_hash'       => hash( 'sha256', AuthModule::resolve_client_ip() ),
					'created_at'    => time(),
				],
				self::STATE_TTL
			);
		}

		$params = [
			'client_id'             => $client_id,
			'redirect_uri'          => $redirect_uri,
			'response_type'         => 'code',
			'scope'                 => 'openid email profile',
			'state'                 => $state,
			'nonce'                 => $nonce,
			'code_challenge'        => $challenge,
			'code_challenge_method' => 'S256',
			'prompt'                => 'select_account',
		];

		if ( '' !== $clean_lang ) {
			$params['hl'] = substr( $clean_lang, 0, 5 );
		}

		return [
			'auth_url' => self::AUTH_ENDPOINT . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ),
			'state'    => $state,
		];
	}

	/**
	 * Consume single-use state, exchange authorization code + PKCE verifier,
	 * and verify the returned OIDC ID token.
	 *
	 * @return array{claims: array<string, mixed>, redirect_to: string, return_url: string, lang: string}|WP_Error
	 */
	public function handle_callback( string $raw_state, string $raw_code ): array|WP_Error {
		$state = preg_replace( '/[^a-f0-9]/i', '', trim( $raw_state ) ) ?? '';
		$code  = trim( $raw_code );

		if ( '' === $state || ! function_exists( 'get_transient' ) ) {
			return new WP_Error(
				'neora_google_state_missing',
				__( 'Invalid or missing sign-in state.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$key          = self::STATE_PREFIX . hash( 'sha256', $state );
		$stored_state = get_transient( $key );
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $key );
		}

		if ( ! is_array( $stored_state ) || empty( $stored_state['code_verifier'] ) || empty( $stored_state['nonce'] ) ) {
			return new WP_Error(
				'neora_google_state_expired',
				__( 'Your Google sign-in session expired. Please try again.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$return_url = (string) ( $stored_state['return_url'] ?? '' );

		if ( '' === $code ) {
			return new WP_Error(
				'neora_google_code_missing',
				__( 'Google authorization code is missing.', 'neora-core' ),
				[ 'status' => 400, 'return_url' => $return_url ]
			);
		}

		$client_id     = AuthSettings::get_google_client_id();
		$client_secret = AuthSettings::get_google_client_secret();
		if ( '' === $client_id || '' === $client_secret ) {
			return new WP_Error(
				'neora_google_oauth_not_configured',
				__( 'Google OAuth credentials are incomplete.', 'neora-core' ),
				[ 'status' => 503, 'return_url' => $return_url ]
			);
		}

		$token_data = $this->exchange_code(
			$code,
			(string) $stored_state['code_verifier'],
			$client_id,
			$client_secret,
			AuthSettings::get_google_redirect_uri()
		);

		if ( is_wp_error( $token_data ) ) {
			$err_data               = is_array( $token_data->get_error_data() ) ? $token_data->get_error_data() : [];
			$err_data['return_url'] = $return_url;
			return new WP_Error( $token_data->get_error_code(), $token_data->get_error_message(), $err_data );
		}

		$id_token = isset( $token_data['id_token'] ) && is_string( $token_data['id_token'] ) ? trim( $token_data['id_token'] ) : '';
		if ( '' === $id_token ) {
			return new WP_Error(
				'neora_google_id_token_missing',
				__( 'Google did not return an identity token.', 'neora-core' ),
				[ 'status' => 502, 'return_url' => $return_url ]
			);
		}

		$claims = $this->verifier->verify( $id_token, $client_id, (string) $stored_state['nonce'], true );
		if ( is_wp_error( $claims ) ) {
			$err_data               = is_array( $claims->get_error_data() ) ? $claims->get_error_data() : [];
			$err_data['return_url'] = $return_url;
			return new WP_Error( $claims->get_error_code(), $claims->get_error_message(), $err_data );
		}

		return [
			'claims'      => $claims,
			'redirect_to' => (string) ( $stored_state['redirect_to'] ?? '' ),
			'return_url'  => (string) ( $stored_state['return_url'] ?? '' ),
			'lang'        => (string) ( $stored_state['lang'] ?? '' ),
		];
	}

	/**
	 * Peek return_url safely from a state token without deleting it (used when Google returns ?error=...).
	 */
	public function consume_return_url_on_error( string $raw_state ): string {
		$fallback = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		$state    = preg_replace( '/[^a-f0-9]/i', '', trim( $raw_state ) ) ?? '';
		if ( '' === $state || ! function_exists( 'get_transient' ) ) {
			return $fallback;
		}

		$key    = self::STATE_PREFIX . hash( 'sha256', $state );
		$stored = get_transient( $key );
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $key );
		}

		if ( is_array( $stored ) && ! empty( $stored['return_url'] ) && is_string( $stored['return_url'] ) ) {
			return AuthModule::sanitize_redirect_url( $stored['return_url'], $fallback );
		}

		return $fallback;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	private function exchange_code(
		string $code,
		string $code_verifier,
		string $client_id,
		string $client_secret,
		string $redirect_uri
	): array|WP_Error {
		$filtered = function_exists( 'apply_filters' )
			? apply_filters( 'neora_auth_google_token_exchange', null, $code, $code_verifier, $redirect_uri )
			: null;
		if ( is_array( $filtered ) || is_wp_error( $filtered ) ) {
			return $filtered;
		}

		if ( ! function_exists( 'wp_remote_post' ) ) {
			return new WP_Error( 'neora_google_http_unavailable', __( 'HTTP client unavailable.', 'neora-core' ), [ 'status' => 500 ] );
		}

		$http_args = [
			'timeout'     => 15,
			'httpversion' => '1.1',
			'headers'     => [ 'Content-Type' => 'application/x-www-form-urlencoded' ],
			'body'        => [
				'code'          => $code,
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'redirect_uri'  => $redirect_uri,
				'grant_type'    => 'authorization_code',
				'code_verifier' => $code_verifier,
			],
		];
		if ( function_exists( 'apply_filters' ) ) {
			$filtered_args = apply_filters( 'neora_auth_google_http_args', $http_args, self::TOKEN_ENDPOINT );
			if ( is_array( $filtered_args ) ) {
				$http_args = $filtered_args;
			}
		}

		$response = wp_remote_post( self::TOKEN_ENDPOINT, $http_args );

		if ( is_wp_error( $response ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( '[Neora Core Google] Token exchange failed: ' . $response->get_error_message() );
			}
			return new WP_Error( 'neora_google_token_http_error', __( 'Unable to communicate with Google authentication servers from this website.', 'neora-core' ), [ 'status' => 502 ] );
		}

		$status = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 200;
		$body   = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $response ) : '';
		$data   = json_decode( $body, true );

		if ( 200 !== $status || ! is_array( $data ) || empty( $data['id_token'] ) ) {
			return new WP_Error( 'neora_google_token_exchange_failed', __( 'Google rejected the authorization code.', 'neora-core' ), [ 'status' => 401 ] );
		}

		return $data;
	}
}
