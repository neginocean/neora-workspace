<?php
/**
 * Neora Core — Pure-PHP Google OIDC ID Token Verifier (RS256 + JWKS + Nonce + Replay Protection).
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use WP_Error;

final class GoogleIdTokenVerifier {

	public const JWKS_URL          = 'https://www.googleapis.com/oauth2/v3/certs';
	public const JWKS_TRANSIENT    = 'neora_google_jwks_cache';
	public const JWKS_REFRESH_LOCK = 'neora_google_jwks_refresh_cd';
	private const JTI_PREFIX       = 'neora_google_jti_';
	private const JWKS_TTL         = 21600; // 6 hours.
	private const CLOCK_SKEW       = 60;

	/**
	 * Verify a Google Sign-In JWT credential and return validated OIDC claims.
	 *
	 * @return array{sub: string, email: string, email_verified: bool, name: string, given_name: string, family_name: string, picture: string}|WP_Error
	 */
	public function verify(
		string $id_token,
		string $expected_client_id,
		?string $expected_nonce = null,
		bool $enforce_replay_cache = true
	): array|WP_Error {
		$client_id = trim( $expected_client_id );
		if ( '' === $client_id ) {
			return new WP_Error(
				'neora_google_not_configured',
				__( 'Google Sign-In is not configured for this site.', 'neora-core' ),
				[ 'status' => 503 ]
			);
		}

		$raw_token = trim( $id_token );
		$parts     = explode( '.', $raw_token );
		if ( 3 !== count( $parts ) ) {
			return new WP_Error(
				'neora_google_malformed_token',
				__( 'Invalid Google sign-in token.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		[ $header_b64, $payload_b64, $sig_b64 ] = $parts;
		$header_raw  = self::base64url_decode( $header_b64 );
		$payload_raw = self::base64url_decode( $payload_b64 );
		$signature   = self::base64url_decode( $sig_b64 );

		if ( null === $header_raw || null === $payload_raw || null === $signature ) {
			return new WP_Error(
				'neora_google_malformed_token',
				__( 'Invalid Google sign-in token encoding.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$header  = json_decode( $header_raw, true );
		$payload = json_decode( $payload_raw, true );

		if ( ! is_array( $header ) || ! is_array( $payload ) ) {
			return new WP_Error(
				'neora_google_malformed_token',
				__( 'Invalid Google sign-in token payload.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( 'RS256' !== ( $header['alg'] ?? '' ) || empty( $header['kid'] ) || ! is_string( $header['kid'] ) ) {
			return new WP_Error(
				'neora_google_unsupported_alg',
				__( 'Unsupported Google token signature algorithm.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$kid = trim( $header['kid'] );
		$pem = $this->resolve_pem_for_kid( $kid );
		if ( is_wp_error( $pem ) ) {
			return $pem;
		}

		if ( ! function_exists( 'openssl_verify' ) || ! function_exists( 'openssl_pkey_get_public' ) ) {
			return new WP_Error(
				'neora_google_openssl_missing',
				__( 'OpenSSL extension is required to verify Google Sign-In tokens.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		$pub_key = openssl_pkey_get_public( $pem );
		if ( false === $pub_key ) {
			return new WP_Error(
				'neora_google_key_error',
				__( 'Unable to parse Google verification key.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		$verified = openssl_verify( $header_b64 . '.' . $payload_b64, $signature, $pub_key, OPENSSL_ALGO_SHA256 );
		if ( 1 !== $verified ) {
			return new WP_Error(
				'neora_google_invalid_signature',
				__( 'Google sign-in signature verification failed.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$now = time();
		$exp = isset( $payload['exp'] ) && is_numeric( $payload['exp'] ) ? (int) $payload['exp'] : 0;
		$iat = isset( $payload['iat'] ) && is_numeric( $payload['iat'] ) ? (int) $payload['iat'] : 0;

		if ( $exp <= ( $now - 30 ) ) {
			return new WP_Error(
				'neora_google_token_expired',
				__( 'Google sign-in session has expired. Please try again.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		if ( $iat <= 0 || $iat > ( $now + self::CLOCK_SKEW ) ) {
			return new WP_Error(
				'neora_google_token_iat',
				__( 'Google sign-in token timestamp is invalid.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$iss = isset( $payload['iss'] ) && is_string( $payload['iss'] ) ? trim( $payload['iss'] ) : '';
		if ( ! in_array( $iss, [ 'https://accounts.google.com', 'accounts.google.com' ], true ) ) {
			return new WP_Error(
				'neora_google_invalid_issuer',
				__( 'Invalid Google token issuer.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$aud = isset( $payload['aud'] ) && is_string( $payload['aud'] ) ? trim( $payload['aud'] ) : '';
		if ( ! hash_equals( $client_id, $aud ) ) {
			return new WP_Error(
				'neora_google_invalid_audience',
				__( 'Google token audience mismatch.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		if ( isset( $payload['azp'] ) && is_string( $payload['azp'] ) && '' !== trim( $payload['azp'] ) ) {
			if ( ! hash_equals( $client_id, trim( $payload['azp'] ) ) ) {
				return new WP_Error(
					'neora_google_invalid_azp',
					__( 'Google token authorized party mismatch.', 'neora-core' ),
					[ 'status' => 401 ]
				);
			}
		}

		if ( null !== $expected_nonce && '' !== $expected_nonce ) {
			$token_nonce = isset( $payload['nonce'] ) && is_string( $payload['nonce'] ) ? trim( $payload['nonce'] ) : '';
			if ( '' === $token_nonce || ! hash_equals( $expected_nonce, $token_nonce ) ) {
				return new WP_Error(
					'neora_google_nonce_mismatch',
					__( 'Google authentication nonce verification failed.', 'neora-core' ),
					[ 'status' => 401 ]
				);
			}
		}

		$sub            = isset( $payload['sub'] ) && is_string( $payload['sub'] ) ? trim( $payload['sub'] ) : '';
		$email          = isset( $payload['email'] ) && is_string( $payload['email'] ) ? strtolower( trim( $payload['email'] ) ) : '';
		$email_verified = ! empty( $payload['email_verified'] ) && ( true === $payload['email_verified'] || 'true' === $payload['email_verified'] );

		if ( '' === $sub || '' === $email || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) || ! $email_verified ) {
			return new WP_Error(
				'neora_google_unverified_email',
				__( 'A verified Google email address is required.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( $enforce_replay_cache && function_exists( 'get_transient' ) && function_exists( 'set_transient' ) ) {
			$jti     = isset( $payload['jti'] ) && is_string( $payload['jti'] ) && '' !== trim( $payload['jti'] )
				? trim( $payload['jti'] )
				: hash( 'sha256', $raw_token );
			$jti_key = self::JTI_PREFIX . hash( 'sha256', $jti );
			if ( get_transient( $jti_key ) ) {
				return new WP_Error(
					'neora_google_token_replayed',
					__( 'This Google sign-in token has already been used. Please sign in again.', 'neora-core' ),
					[ 'status' => 401 ]
				);
			}
			$ttl = max( 60, min( 3600, $exp - $now + 30 ) );
			set_transient( $jti_key, '1', $ttl );
		}

		return [
			'sub'            => $sub,
			'email'          => $email,
			'email_verified' => true,
			'name'           => isset( $payload['name'] ) && is_string( $payload['name'] ) ? trim( $payload['name'] ) : '',
			'given_name'     => isset( $payload['given_name'] ) && is_string( $payload['given_name'] ) ? trim( $payload['given_name'] ) : '',
			'family_name'    => isset( $payload['family_name'] ) && is_string( $payload['family_name'] ) ? trim( $payload['family_name'] ) : '',
			'picture'        => isset( $payload['picture'] ) && is_string( $payload['picture'] ) ? trim( $payload['picture'] ) : '',
		];
	}

	private function resolve_pem_for_kid( string $kid ): string|WP_Error {
		$keys = $this->get_jwks( false );
		if ( is_wp_error( $keys ) ) {
			return $keys;
		}

		$match = $this->find_key_in_jwks( $keys, $kid );
		if ( null === $match ) {
			$can_refresh = ! function_exists( 'get_transient' ) || ! get_transient( self::JWKS_REFRESH_LOCK );
			if ( $can_refresh ) {
				if ( function_exists( 'set_transient' ) ) {
					set_transient( self::JWKS_REFRESH_LOCK, '1', 60 );
				}
				$keys = $this->get_jwks( true );
				if ( is_wp_error( $keys ) ) {
					return $keys;
				}
				$match = $this->find_key_in_jwks( $keys, $kid );
			}
		}

		if ( null === $match ) {
			return new WP_Error(
				'neora_google_unknown_kid',
				__( 'Google signing key could not be matched.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		if ( ! empty( $match['pem'] ) ) {
			return $match['pem'];
		}

		return self::rsa_jwk_to_pem( $match['n'], $match['e'] );
	}

	/**
	 * @param array<int, array<string, mixed>> $keys
	 * @return array{n: string, e: string, pem?: string}|null
	 */
	private function find_key_in_jwks( array $keys, string $kid ): ?array {
		foreach ( $keys as $key ) {
			if ( ! is_array( $key ) || ( $key['kid'] ?? '' ) !== $kid ) {
				continue;
			}
			if ( ! empty( $key['pem'] ) && is_string( $key['pem'] ) ) {
				return [
					'n'   => '',
					'e'   => '',
					'pem' => $key['pem'],
				];
			}
			if (
				( $key['kty'] ?? 'RSA' ) === 'RSA'
				&& ! empty( $key['n'] )
				&& ! empty( $key['e'] )
				&& is_string( $key['n'] )
				&& is_string( $key['e'] )
			) {
				return [
					'n' => $key['n'],
					'e' => $key['e'],
				];
			}
		}

		return null;
	}

	/**
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function get_jwks( bool $force_refresh ): array|WP_Error {
		if ( ! $force_refresh && function_exists( 'get_transient' ) ) {
			$cached = get_transient( self::JWKS_TRANSIENT );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				return $cached;
			}
		}

		$filtered = function_exists( 'apply_filters' ) ? apply_filters( 'neora_auth_google_jwks', null ) : null;
		if ( is_array( $filtered ) && ! empty( $filtered ) ) {
			return $filtered;
		}

		if ( ! function_exists( 'wp_remote_get' ) ) {
			return new WP_Error(
				'neora_google_http_unavailable',
				__( 'HTTP client unavailable for Google verification.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		$http_args = [
			'timeout'     => 15,
			'httpversion' => '1.1',
			'headers'     => [ 'Accept' => 'application/json' ],
		];
		if ( function_exists( 'apply_filters' ) ) {
			$filtered_args = apply_filters( 'neora_auth_google_http_args', $http_args, self::JWKS_URL );
			if ( is_array( $filtered_args ) ) {
				$http_args = $filtered_args;
			}
		}

		$last_reason = '';
		$keys        = null;

		$response = wp_remote_get( self::JWKS_URL, $http_args );
		if ( is_wp_error( $response ) ) {
			$last_reason = $response->get_error_message();
		} else {
			$status = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 200;
			$body   = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $response ) : '';
			$data   = json_decode( $body, true );
			if ( 200 === $status && is_array( $data ) && ! empty( $data['keys'] ) && is_array( $data['keys'] ) ) {
				$keys = $data['keys'];
			} else {
				$last_reason = 'JWKS HTTP ' . $status;
			}
		}

		// Fallback to Google's v1 X.509 PEM certificates endpoint if v3 JWKS is unreachable or throttled.
		if ( null === $keys ) {
			$v1_args = $http_args;
			if ( function_exists( 'apply_filters' ) ) {
				$filtered_v1 = apply_filters( 'neora_auth_google_http_args', $v1_args, self::CERTS_V1_URL );
				if ( is_array( $filtered_v1 ) ) {
					$v1_args = $filtered_v1;
				}
			}
			$v1_res = wp_remote_get( self::CERTS_V1_URL, $v1_args );
			if ( is_wp_error( $v1_res ) ) {
				$last_reason .= ( '' !== $last_reason ? '; ' : '' ) . 'v1: ' . $v1_res->get_error_message();
			} else {
				$v1_status = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $v1_res ) : 200;
				$v1_body   = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $v1_res ) : '';
				$v1_data   = json_decode( $v1_body, true );
				if ( 200 === $v1_status && is_array( $v1_data ) ) {
					$parsed_v1 = [];
					foreach ( $v1_data as $kid_key => $pem_cert ) {
						if ( is_string( $kid_key ) && '' !== $kid_key && is_string( $pem_cert ) && str_contains( $pem_cert, 'BEGIN CERTIFICATE' ) ) {
							$parsed_v1[] = [
								'kid' => $kid_key,
								'kty' => 'RSA',
								'pem' => $pem_cert,
							];
						}
					}
					if ( ! empty( $parsed_v1 ) ) {
						$keys = $parsed_v1;
					}
				} else {
					$last_reason .= ( '' !== $last_reason ? '; ' : '' ) . 'v1 HTTP ' . $v1_status;
				}
			}
		}

		if ( null === $keys ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( '[Neora Core Google] Key fetch failed: ' . $last_reason );
			}
			$err_data = [ 'status' => 502 ];
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && '' !== $last_reason ) {
				$err_data['reason'] = $last_reason;
			}
			return new WP_Error(
				'neora_google_jwks_fetch_failed',
				__( 'Unable to reach Google authentication servers from this website. Check server outbound HTTPS/DNS/proxy settings.', 'neora-core' ),
				$err_data
			);
		}

		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::JWKS_TRANSIENT, $keys, self::JWKS_TTL );
		}

		return $keys;
	}

	public static function rsa_jwk_to_pem( string $modulus_b64, string $exponent_b64 ): string {
		$modulus  = self::base64url_decode( $modulus_b64 ) ?? '';
		$exponent = self::base64url_decode( $exponent_b64 ) ?? '';

		$mod_int = self::asn1_integer( $modulus );
		$exp_int = self::asn1_integer( $exponent );
		$rsa_seq = self::asn1_sequence( $mod_int . $exp_int );

		// AlgorithmIdentifier for rsaEncryption (1.2.840.113549.1.1.1) + NULL.
		$alg_id   = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
		$bit_str  = "\x03" . self::asn1_length( strlen( $rsa_seq ) + 1 ) . "\x00" . $rsa_seq;
		$spki_der = self::asn1_sequence( $alg_id . $bit_str );

		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $spki_der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	public static function asn1_integer( string $bytes ): string {
		$trimmed = ltrim( $bytes, "\x00" );
		if ( '' === $trimmed ) {
			$trimmed = "\x00";
		} elseif ( ord( $trimmed[0] ) > 0x7F ) {
			$trimmed = "\x00" . $trimmed;
		}
		return "\x02" . self::asn1_length( strlen( $trimmed ) ) . $trimmed;
	}

	public static function asn1_sequence( string $inner ): string {
		return "\x30" . self::asn1_length( strlen( $inner ) ) . $inner;
	}

	public static function asn1_length( int $len ): string {
		if ( $len < 0x80 ) {
			return chr( $len );
		}
		$hex = dechex( $len );
		if ( 1 === ( strlen( $hex ) % 2 ) ) {
			$hex = '0' . $hex;
		}
		$raw = hex2bin( $hex );
		if ( false === $raw ) {
			return chr( 0 );
		}
		return chr( 0x80 | strlen( $raw ) ) . $raw;
	}

	public static function base64url_decode( string $input ): ?string {
		$clean = strtr( $input, '-_', '+/' );
		$pad   = strlen( $clean ) % 4;
		if ( $pad > 0 ) {
			$clean .= str_repeat( '=', 4 - $pad );
		}
		$decoded = base64_decode( $clean, true );
		return false === $decoded ? null : $decoded;
	}
}
