<?php
/**
 * Neora Core — Authentication & White-Label Google Configuration Service.
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use NeoraStudio\NeoraCore\Support\SecretBox;

final class AuthSettings {

	public const OPTION_KEY = 'neora_auth_settings';

	public const SECRET_CONSTANTS = [
		'google_client_secret' => 'NEORA_GOOGLE_CLIENT_SECRET',
	];

	public const VALID_GOOGLE_MODES = [ 'auto', 'oauth_redirect', 'gis_popup' ];

	/**
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return [
			'enable_mobile_otp'         => true,
			'enable_email_auth'         => true,
			'enable_password_login'     => true,
			'enable_passwordless_email' => true,
			'enable_passkeys'           => true,
			'enable_google_signin'      => false,
			'google_client_id'          => '',
			'google_client_secret'      => '',
			'google_auth_mode'          => 'auto',
			'google_button_label'       => __( 'Continue with Google', 'neora-core' ),
			'google_allow_privileged'   => false,
			'enable_risk_stepup'        => true,
			'allow_registration'        => true,
			'passkey_require_uv'        => false,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$saved = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}

		$merged = array_merge( self::get_default_settings(), $saved );

		if ( self::is_secret_defined_in_config( 'NEORA_GOOGLE_CLIENT_ID' ) ) {
			$merged['google_client_id'] = trim( (string) constant( 'NEORA_GOOGLE_CLIENT_ID' ) );
		}

		foreach ( self::SECRET_CONSTANTS as $key => $const_name ) {
			if ( self::is_secret_defined_in_config( $const_name ) ) {
				$merged[ $key ] = trim( (string) constant( $const_name ) );
			} elseif ( '' !== (string) ( $merged[ $key ] ?? '' ) ) {
				$decrypted      = SecretBox::decrypt( (string) $merged[ $key ] );
				$merged[ $key ] = '' !== $decrypted || null === SecretBox::get_last_error() ? $decrypted : '';
			}
		}

		if ( ! in_array( (string) ( $merged['google_auth_mode'] ?? 'auto' ), self::VALID_GOOGLE_MODES, true ) ) {
			$merged['google_auth_mode'] = 'auto';
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_settings', $merged );
			if ( is_array( $filtered ) ) {
				$merged = array_merge( $merged, $filtered );
			}
		}

		return $merged;
	}

	public static function is_secret_defined_in_config( string $constant_name ): bool {
		return defined( $constant_name )
			&& is_string( constant( $constant_name ) )
			&& '' !== trim( (string) constant( $constant_name ) );
	}

	public static function get_google_client_id(): string {
		$settings = self::get_settings();
		return trim( (string) ( $settings['google_client_id'] ?? '' ) );
	}

	public static function get_google_client_secret(): string {
		$settings = self::get_settings();
		return trim( (string) ( $settings['google_client_secret'] ?? '' ) );
	}

	public static function has_google_client_secret(): bool {
		return '' !== self::get_google_client_secret();
	}

	public static function is_google_enabled(): bool {
		$settings = self::get_settings();
		return ! empty( $settings['enable_google_signin'] ) && '' !== self::get_google_client_id();
	}

	/**
	 * Resolve effective Google sign-in mode ('oauth_redirect' or 'gis_popup').
	 */
	public static function get_effective_google_mode(): string {
		$settings = self::get_settings();
		$mode     = (string) ( $settings['google_auth_mode'] ?? 'auto' );

		if ( 'oauth_redirect' === $mode && self::has_google_client_secret() ) {
			return 'oauth_redirect';
		}
		if ( 'gis_popup' === $mode ) {
			return 'gis_popup';
		}
		// 'auto' prefers OAuth 2.0 PKCE redirect whenever client_secret is configured (immune to COOP/FedCM/WebView blocks).
		return self::has_google_client_secret() ? 'oauth_redirect' : 'gis_popup';
	}

	/**
	 * Determine canonical public scheme ('https' or 'http') respecting TLS reverse proxies.
	 */
	public static function is_https_request(): bool {
		if ( function_exists( 'is_ssl' ) && is_ssl() ) {
			return true;
		}
		$xfp = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
		if ( is_string( $xfp ) ) {
			$first = strtolower( trim( explode( ',', $xfp )[0] ) );
			if ( 'https' === $first ) {
				return true;
			}
		}
		$xfs = $_SERVER['HTTP_X_FORWARDED_SSL'] ?? '';
		if ( is_string( $xfs ) && 'on' === strtolower( trim( $xfs ) ) ) {
			return true;
		}
		$cf_visitor = $_SERVER['HTTP_CF_VISITOR'] ?? '';
		if ( is_string( $cf_visitor ) && str_contains( strtolower( $cf_visitor ), '"https"' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Return canonical origin (scheme + host + optional port) for the current site/request.
	 */
	public static function get_current_site_origin(): string {
		$home   = function_exists( 'home_url' ) ? (string) home_url( '/' ) : 'https://localhost/';
		$parsed = parse_url( $home );
		$scheme = isset( $parsed['scheme'] ) ? strtolower( (string) $parsed['scheme'] ) : 'https';
		$host   = isset( $parsed['host'] ) ? strtolower( (string) $parsed['host'] ) : 'localhost';
		$port   = isset( $parsed['port'] ) ? (int) $parsed['port'] : 0;

		if ( self::is_https_request() ) {
			$scheme = 'https';
		}

		// Align host with HTTP_HOST when HTTP_HOST matches an allowed site/Polylang host (e.g. www vs apex or HTTPS test domain).
		$raw_http_host = $_SERVER['HTTP_HOST'] ?? '';
		if ( is_string( $raw_http_host ) && '' !== trim( $raw_http_host ) ) {
			$req_parsed = parse_url( $scheme . '://' . trim( $raw_http_host ) );
			$req_host   = isset( $req_parsed['host'] ) ? strtolower( trim( (string) $req_parsed['host'] ) ) : '';
			$req_port   = isset( $req_parsed['port'] ) ? (int) $req_parsed['port'] : 0;
			if ( '' !== $req_host && self::is_allowed_site_host( $req_host, $host ) ) {
				$host = $req_host;
				$port = $req_port;
			}
		}

		$origin = $scheme . '://' . $host;
		if ( $port > 0 && ! ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) ) {
			$origin .= ':' . $port;
		}

		return $origin;
	}

	/**
	 * Normalize a WordPress REST URL so its scheme and host match the active HTTPS/proxy origin,
	 * eliminating cross-origin CORS and mixed-content errors on HTTPS test domains and Polylang setups.
	 */
	public static function normalize_rest_url( string $url ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return '';
		}

		$parsed = parse_url( $trimmed );
		if ( ! is_array( $parsed ) ) {
			return $trimmed;
		}

		$path   = (string) ( $parsed['path'] ?? '/' );
		$query  = isset( $parsed['query'] ) && '' !== (string) $parsed['query'] ? '?' . (string) $parsed['query'] : '';
		$origin = self::get_current_site_origin();

		// Only rewrite host/scheme when the target host is recognized as this site (or relative).
		$url_host = isset( $parsed['host'] ) ? strtolower( trim( (string) $parsed['host'] ) ) : '';
		$cur_host = (string) ( parse_url( $origin, PHP_URL_HOST ) ?? '' );
		if ( '' === $url_host || self::is_allowed_site_host( $url_host, $cur_host ) ) {
			return rtrim( $origin, '/' ) . $path . $query;
		}

		if ( self::is_https_request() && 'http' === strtolower( (string) ( $parsed['scheme'] ?? '' ) ) ) {
			return 'https://' . $url_host . ( isset( $parsed['port'] ) ? ':' . (int) $parsed['port'] : '' ) . $path . $query;
		}

		return $trimmed;
	}

	/**
	 * Canonical non-localized Google OAuth 2.0 callback URL for this site.
	 * Deterministic across Polylang languages so site owners only register ONE redirect URI.
	 */
	public static function get_google_redirect_uri(): string {
		$route = AuthModule::REST_NAMESPACE . '/auth/google/callback';
		if ( function_exists( 'get_rest_url' ) ) {
			$raw = (string) get_rest_url( null, $route );
		} elseif ( function_exists( 'rest_url' ) ) {
			$raw = (string) rest_url( $route );
		} else {
			$raw = self::get_current_site_origin() . '/wp-json/' . $route;
		}

		$normalized = self::normalize_rest_url( $raw );
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_google_redirect_uri', $normalized );
			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				return trim( $filtered );
			}
		}

		return $normalized;
	}

	public static function is_allowed_site_host( string $candidate_host, string $primary_host ): bool {
		$clean_cand = strtolower( trim( $candidate_host ) );
		$clean_prim = strtolower( trim( $primary_host ) );
		if ( '' === $clean_cand ) {
			return false;
		}
		if ( $clean_cand === $clean_prim ) {
			return true;
		}
		// Allow www <-> apex pair of the same domain.
		$strip_www = static fn( string $h ): string => str_starts_with( $h, 'www.' ) ? substr( $h, 4 ) : $h;
		if ( '' !== $clean_prim && $strip_www( $clean_cand ) === $strip_www( $clean_prim ) ) {
			return true;
		}

		$allowed = [];
		if ( function_exists( 'home_url' ) ) {
			$h = parse_url( (string) home_url( '/' ), PHP_URL_HOST );
			if ( is_string( $h ) && '' !== $h ) {
				$allowed[] = strtolower( trim( $h ) );
			}
		}
		if ( function_exists( 'site_url' ) ) {
			$s = parse_url( (string) site_url( '/' ), PHP_URL_HOST );
			if ( is_string( $s ) && '' !== $s ) {
				$allowed[] = strtolower( trim( $s ) );
			}
		}
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
			$langs = pll_languages_list( [ 'fields' => 'slug' ] );
			if ( is_array( $langs ) ) {
				foreach ( $langs as $slug ) {
					if ( is_string( $slug ) && '' !== $slug ) {
						$lh = parse_url( (string) pll_home_url( $slug ), PHP_URL_HOST );
						if ( is_string( $lh ) && '' !== $lh ) {
							$allowed[] = strtolower( trim( $lh ) );
						}
					}
				}
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_allowed_hosts', $allowed );
			if ( is_array( $filtered ) ) {
				foreach ( $filtered as $fh ) {
					if ( is_string( $fh ) && '' !== trim( $fh ) ) {
						$allowed[] = strtolower( trim( $fh ) );
					}
				}
			}
		}

		foreach ( array_unique( $allowed ) as $host ) {
			if ( $clean_cand === $host || $strip_www( $clean_cand ) === $strip_www( $host ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param mixed $input Raw settings payload.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( mixed $input ): array {
		$raw      = is_array( $input ) ? $input : [];
		$defaults = self::get_default_settings();
		$existing = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
		if ( ! is_array( $existing ) ) {
			$existing = [];
		}

		$bool_keys = [
			'enable_mobile_otp',
			'enable_email_auth',
			'enable_password_login',
			'enable_passwordless_email',
			'enable_passkeys',
			'enable_google_signin',
			'google_allow_privileged',
			'enable_risk_stepup',
			'allow_registration',
			'passkey_require_uv',
		];

		$clean = $defaults;
		foreach ( $bool_keys as $key ) {
			$clean[ $key ] = ! empty( $raw[ $key ] );
		}

		$client_id = isset( $raw['google_client_id'] ) && is_scalar( $raw['google_client_id'] )
			? trim( (string) $raw['google_client_id'] )
			: '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			$client_id = sanitize_text_field( $client_id );
		}
		$clean['google_client_id'] = $client_id;

		$mode = isset( $raw['google_auth_mode'] ) && is_string( $raw['google_auth_mode'] )
			? trim( $raw['google_auth_mode'] )
			: 'auto';
		$clean['google_auth_mode'] = in_array( $mode, self::VALID_GOOGLE_MODES, true ) ? $mode : 'auto';

		$label = isset( $raw['google_button_label'] ) && is_scalar( $raw['google_button_label'] )
			? trim( (string) $raw['google_button_label'] )
			: '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			$label = sanitize_text_field( $label );
		}
		$clean['google_button_label'] = '' !== $label ? $label : $defaults['google_button_label'];

		if ( ! empty( $raw['clear_google_secret'] ) ) {
			$clean['google_client_secret'] = '';
		} elseif ( isset( $raw['google_client_secret'] ) && is_string( $raw['google_client_secret'] ) && '' !== trim( $raw['google_client_secret'] ) ) {
			$clean['google_client_secret'] = trim( $raw['google_client_secret'] );
		} else {
			$clean['google_client_secret'] = isset( $existing['google_client_secret'] ) && is_string( $existing['google_client_secret'] )
				? $existing['google_client_secret']
				: '';
		}

		return $clean;
	}

	/**
	 * Encrypt plaintext secrets before persisting to wp_options (matching SmsSettings).
	 */
	public static function encrypt_secrets_before_save( mixed $value, mixed $old_value = null ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( self::SECRET_CONSTANTS as $secret_key => $const_name ) {
			if ( self::is_secret_defined_in_config( $const_name ) ) {
				$value[ $secret_key ] = '';
				continue;
			}
			if ( empty( $value[ $secret_key ] ) || ! is_string( $value[ $secret_key ] ) ) {
				continue;
			}
			// Already encrypted with SecretBox prefix? Keep untouched.
			if ( str_starts_with( $value[ $secret_key ], 'neora_enc_v1:' ) ) {
				continue;
			}
			$encrypted = SecretBox::encrypt( $value[ $secret_key ] );
			if ( '' === $encrypted && null !== SecretBox::get_last_error() ) {
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error(
						self::OPTION_KEY,
						'neora_auth_secretbox_failed',
						__( 'Could not encrypt Google Client Secret because OpenSSL is unavailable. Define NEORA_GOOGLE_CLIENT_SECRET in wp-config.php.', 'neora-core' ),
						'error'
					);
				}
				$value[ $secret_key ] = ( is_array( $old_value ) && isset( $old_value[ $secret_key ] ) && is_string( $old_value[ $secret_key ] ) )
					? $old_value[ $secret_key ]
					: '';
				continue;
			}
			$value[ $secret_key ] = $encrypted;
		}

		return $value;
	}
}
