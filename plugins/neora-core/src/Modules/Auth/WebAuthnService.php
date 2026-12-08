<?php
/**
 * Neora Core — Pure-PHP WebAuthn / FIDO2 Passkey Service.
 *
 * Implements registration (attestation) and authentication (assertion)
 * ceremonies for ES256 (-7), RS256 (-257), and EdDSA (-8) passkeys
 * without external Composer runtime dependencies.
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use Throwable;
use WP_Error;

final class WebAuthnService {

	private const CHALLENGE_PREFIX = 'neora_webauthn_chal_';
	private const CHALLENGE_TTL    = 300;
	private const TABLE_SUFFIX     = 'neora_webauthn_credentials';

	public function get_rp_id(): string {
		$home = function_exists( 'home_url' ) ? (string) home_url( '/' ) : 'https://localhost/';
		$host = parse_url( $home, PHP_URL_HOST );
		$rp   = is_string( $host ) && '' !== trim( $host ) ? strtolower( trim( $host ) ) : 'localhost';

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_webauthn_rp_id', $rp );
			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				return strtolower( trim( $filtered ) );
			}
		}

		return $rp;
	}

	public function get_expected_origin(): string {
		$home   = function_exists( 'home_url' ) ? (string) home_url( '/' ) : 'https://localhost/';
		$parsed = parse_url( $home );
		$scheme = isset( $parsed['scheme'] ) ? strtolower( (string) $parsed['scheme'] ) : 'https';
		$host   = isset( $parsed['host'] ) ? strtolower( (string) $parsed['host'] ) : 'localhost';
		$port   = isset( $parsed['port'] ) ? (int) $parsed['port'] : 0;

		$origin = $scheme . '://' . $host;
		if ( $port > 0 && ! ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) ) {
			$origin .= ':' . $port;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_webauthn_origin', $origin );
			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				return rtrim( trim( $filtered ), '/' );
			}
		}

		return $origin;
	}

	/**
	 * Build WebAuthn PublicKeyCredentialCreationOptions for an authenticated user.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_registration_options( int $user_id ): array|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error( 'neora_webauthn_unauthorized', __( 'Authentication required.', 'neora-core' ), [ 'status' => 401 ] );
		}

		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		if ( ! is_object( $user ) ) {
			return new WP_Error( 'neora_webauthn_user_missing', __( 'User account not found.', 'neora-core' ), [ 'status' => 404 ] );
		}

		$challenge_bytes = random_bytes( 32 );
		$challenge_b64   = self::base64url_encode( $challenge_bytes );
		$challenge_id    = bin2hex( random_bytes( 16 ) );
		$rp_id           = $this->get_rp_id();

		$this->store_challenge(
			$challenge_id,
			[
				'type'      => 'create',
				'challenge' => $challenge_b64,
				'user_id'   => $user_id,
				'rp_id'     => $rp_id,
			]
		);

		$existing = $this->list_credentials( $user_id );
		$exclude  = [];
		foreach ( $existing as $cred ) {
			$exclude[] = [
				'type' => 'public-key',
				'id'   => (string) $cred['credential_id'],
			];
		}

		$site_name    = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Neora';
		$display_name = ! empty( $user->display_name ) ? (string) $user->display_name : (string) ( $user->user_login ?? 'User' );
		$user_name    = ! empty( $user->user_email ) ? (string) $user->user_email : (string) ( $user->user_login ?? ( 'user_' . $user_id ) );
		$settings     = AuthSettings::get_settings();
		$uv           = ! empty( $settings['passkey_require_uv'] ) ? 'required' : 'preferred';

		return [
			'challengeToken' => $challenge_id,
			'publicKey'      => [
				'rp'                     => [
					'name' => '' !== trim( $site_name ) ? $site_name : 'Neora',
					'id'   => $rp_id,
				],
				'user'                   => [
					'id'          => self::base64url_encode( hash( 'sha256', 'neora_uid_' . $user_id, true ) ),
					'name'        => $user_name,
					'displayName' => $display_name,
				],
				'challenge'              => $challenge_b64,
				'pubKeyCredParams'       => [
					[ 'type' => 'public-key', 'alg' => -7 ],
					[ 'type' => 'public-key', 'alg' => -257 ],
					[ 'type' => 'public-key', 'alg' => -8 ],
				],
				'timeout'                => 120000,
				'attestation'            => 'none',
				'excludeCredentials'     => $exclude,
				'authenticatorSelection' => [
					'residentKey'      => 'preferred',
					'userVerification' => $uv,
				],
			],
		];
	}

	/**
	 * Verify WebAuthn registration response and persist the public key credential.
	 *
	 * @param array<string, mixed> $credential
	 * @return array<string, mixed>|WP_Error
	 */
	public function verify_registration( int $user_id, string $challenge_token, array $credential, string $label = '' ): array|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error( 'neora_webauthn_unauthorized', __( 'Authentication required.', 'neora-core' ), [ 'status' => 401 ] );
		}

		$state = $this->consume_challenge( $challenge_token, 'create', $user_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$response = isset( $credential['response'] ) && is_array( $credential['response'] ) ? $credential['response'] : [];
		$cd_raw   = self::base64url_decode( (string) ( $response['clientDataJSON'] ?? '' ) );
		$att_raw  = self::base64url_decode( (string) ( $response['attestationObject'] ?? '' ) );

		if ( null === $cd_raw || null === $att_raw ) {
			return new WP_Error( 'neora_webauthn_malformed', __( 'Malformed passkey registration payload.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$cd_check = $this->validate_client_data( $cd_raw, 'webauthn.create', (string) $state['challenge'] );
		if ( is_wp_error( $cd_check ) ) {
			return $cd_check;
		}

		try {
			$att = CborDecoder::decode( $att_raw );
		} catch ( Throwable $e ) {
			return new WP_Error( 'neora_webauthn_cbor_invalid', __( 'Invalid passkey attestation data.', 'neora-core' ), [ 'status' => 400 ] );
		}

		if ( ! is_array( $att ) || empty( $att['authData'] ) || ! is_string( $att['authData'] ) ) {
			return new WP_Error( 'neora_webauthn_authdata_missing', __( 'Missing authenticator data in passkey attestation.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$parsed = $this->parse_authenticator_data( $att['authData'], true );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		if ( ! hash_equals( hash( 'sha256', (string) $state['rp_id'], true ), $parsed['rp_id_hash'] ) ) {
			return new WP_Error( 'neora_webauthn_rpid_mismatch', __( 'Passkey relying party mismatch.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$settings = AuthSettings::get_settings();
		if ( 0 === ( $parsed['flags'] & 0x01 ) ) {
			return new WP_Error( 'neora_webauthn_up_missing', __( 'User presence verification failed.', 'neora-core' ), [ 'status' => 400 ] );
		}
		if ( ! empty( $settings['passkey_require_uv'] ) && 0 === ( $parsed['flags'] & 0x04 ) ) {
			return new WP_Error( 'neora_webauthn_uv_required', __( 'Biometric or PIN verification is required.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$cred_id_bin = (string) $parsed['credential_id'];
		$cred_id_b64 = self::base64url_encode( $cred_id_bin );
		$cose_key    = $parsed['cose_key'];
		$pem_info    = self::cose_key_to_pem( $cose_key );
		if ( is_wp_error( $pem_info ) ) {
			return $pem_info;
		}

		$transports = [];
		if ( isset( $response['transports'] ) && is_array( $response['transports'] ) ) {
			foreach ( $response['transports'] as $tr ) {
				if ( is_string( $tr ) && '' !== trim( $tr ) ) {
					$transports[] = preg_replace( '/[^a-z0-9_-]/i', '', $tr ) ?? '';
				}
			}
		}

		$clean_label = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $label ) : trim( strip_tags( $label ) );
		if ( '' === $clean_label ) {
			$clean_label = __( 'Passkey', 'neora-core' );
		}
		$clean_label = mb_substr( $clean_label, 0, 120 );

		$saved_id = $this->save_credential(
			[
				'user_id'            => $user_id,
				'credential_id'      => $cred_id_b64,
				'credential_id_hash' => hash( 'sha256', $cred_id_b64 ),
				'public_key_pem'     => $pem_info['pem'],
				'cose_alg'           => $pem_info['alg'],
				'sign_count'         => (int) $parsed['sign_count'],
				'aaguid'             => (string) $parsed['aaguid'],
				'transports'         => implode( ',', array_filter( $transports ) ),
				'label'              => $clean_label,
			]
		);

		if ( is_wp_error( $saved_id ) ) {
			return $saved_id;
		}

		return [
			'id'            => $saved_id,
			'credential_id' => $cred_id_b64,
			'label'         => $clean_label,
			'cose_alg'      => $pem_info['alg'],
			'created_at'    => gmdate( 'Y-m-d H:i:s' ),
		];
	}

	/**
	 * Build WebAuthn PublicKeyCredentialRequestOptions for login (discoverable or identifier-scoped).
	 *
	 * @return array<string, mixed>
	 */
	public function create_assertion_options( int $user_id = 0 ): array {
		$challenge_b64 = self::base64url_encode( random_bytes( 32 ) );
		$challenge_id  = bin2hex( random_bytes( 16 ) );
		$rp_id         = $this->get_rp_id();

		$this->store_challenge(
			$challenge_id,
			[
				'type'      => 'get',
				'challenge' => $challenge_b64,
				'user_id'   => $user_id,
				'rp_id'     => $rp_id,
			]
		);

		$allow = [];
		if ( $user_id > 0 ) {
			foreach ( $this->list_credentials( $user_id ) as $cred ) {
				$entry = [
					'type' => 'public-key',
					'id'   => (string) $cred['credential_id'],
				];
				if ( ! empty( $cred['transports'] ) ) {
					$entry['transports'] = array_values( array_filter( explode( ',', (string) $cred['transports'] ) ) );
				}
				$allow[] = $entry;
			}
		}

		$settings = AuthSettings::get_settings();
		$uv       = ! empty( $settings['passkey_require_uv'] ) ? 'required' : 'preferred';

		return [
			'challengeToken' => $challenge_id,
			'publicKey'      => [
				'challenge'        => $challenge_b64,
				'timeout'          => 120000,
				'rpId'             => $rp_id,
				'allowCredentials' => $allow,
				'userVerification' => $uv,
			],
		];
	}

	/**
	 * Verify WebAuthn assertion response and return authenticated user_id + credential row.
	 *
	 * @param array<string, mixed> $credential
	 * @return array{user_id: int, credential_row_id: int}|WP_Error
	 */
	public function verify_assertion( string $challenge_token, array $credential ): array|WP_Error {
		$state = $this->consume_challenge( $challenge_token, 'get' );
		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$raw_id   = trim( (string) ( $credential['id'] ?? ( $credential['rawId'] ?? '' ) ) );
		$response = isset( $credential['response'] ) && is_array( $credential['response'] ) ? $credential['response'] : [];
		$cd_raw   = self::base64url_decode( (string) ( $response['clientDataJSON'] ?? '' ) );
		$ad_raw   = self::base64url_decode( (string) ( $response['authenticatorData'] ?? '' ) );
		$sig_raw  = self::base64url_decode( (string) ( $response['signature'] ?? '' ) );

		if ( '' === $raw_id || null === $cd_raw || null === $ad_raw || null === $sig_raw ) {
			return new WP_Error( 'neora_webauthn_malformed', __( 'Malformed passkey login payload.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$cd_check = $this->validate_client_data( $cd_raw, 'webauthn.get', (string) $state['challenge'] );
		if ( is_wp_error( $cd_check ) ) {
			return $cd_check;
		}

		$parsed = $this->parse_authenticator_data( $ad_raw, false );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		if ( ! hash_equals( hash( 'sha256', (string) $state['rp_id'], true ), $parsed['rp_id_hash'] ) ) {
			return new WP_Error( 'neora_webauthn_rpid_mismatch', __( 'Passkey relying party mismatch.', 'neora-core' ), [ 'status' => 401 ] );
		}

		$settings = AuthSettings::get_settings();
		if ( 0 === ( $parsed['flags'] & 0x01 ) ) {
			return new WP_Error( 'neora_webauthn_up_missing', __( 'User presence verification failed.', 'neora-core' ), [ 'status' => 401 ] );
		}
		if ( ! empty( $settings['passkey_require_uv'] ) && 0 === ( $parsed['flags'] & 0x04 ) ) {
			return new WP_Error( 'neora_webauthn_uv_required', __( 'Biometric or PIN verification is required.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$stored = $this->find_credential_by_id( $raw_id );
		if ( null === $stored ) {
			return new WP_Error( 'neora_webauthn_unknown_credential', __( 'Passkey is not recognized.', 'neora-core' ), [ 'status' => 401 ] );
		}

		$cred_user_id = (int) $stored['user_id'];
		if ( ! empty( $state['user_id'] ) && (int) $state['user_id'] !== $cred_user_id ) {
			return new WP_Error( 'neora_webauthn_user_mismatch', __( 'Passkey does not belong to this account.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$signed_data = $ad_raw . hash( 'sha256', $cd_raw, true );
		$alg         = (int) $stored['cose_alg'];
		$pem         = (string) $stored['public_key_pem'];

		if ( ! self::verify_signature( $signed_data, $sig_raw, $pem, $alg ) ) {
			return new WP_Error( 'neora_webauthn_invalid_signature', __( 'Passkey signature verification failed.', 'neora-core' ), [ 'status' => 401 ] );
		}

		$stored_count = (int) $stored['sign_count'];
		$new_count    = (int) $parsed['sign_count'];
		if ( $stored_count > 0 && $new_count <= $stored_count ) {
			return new WP_Error( 'neora_webauthn_replay_detected', __( 'Passkey counter anomaly detected. Please sign in with another method.', 'neora-core' ), [ 'status' => 403 ] );
		}

		$this->touch_credential( (int) $stored['id'], $new_count );

		return [
			'user_id'           => $cred_user_id,
			'credential_row_id' => (int) $stored['id'],
		];
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function list_credentials( int $user_id ): array {
		global $wpdb;
		if ( $user_id <= 0 || ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return [];
		}

		$table = $wpdb->prefix . self::TABLE_SUFFIX;
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, credential_id, cose_alg, sign_count, transports, label, created_at, last_used_at FROM {$table} WHERE user_id = %d ORDER BY id DESC",
				$user_id
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return [];
		}

		$out = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = [
				'id'            => (int) ( $row['id'] ?? 0 ),
				'credential_id' => (string) ( $row['credential_id'] ?? '' ),
				'cose_alg'      => (int) ( $row['cose_alg'] ?? -7 ),
				'transports'    => (string) ( $row['transports'] ?? '' ),
				'label'         => (string) ( $row['label'] ?? __( 'Passkey', 'neora-core' ) ),
				'created_at'    => (string) ( $row['created_at'] ?? '' ),
				'last_used_at'  => (string) ( $row['last_used_at'] ?? '' ),
			];
		}

		return $out;
	}

	public function delete_credential( int $user_id, int $row_id ): bool|WP_Error {
		global $wpdb;
		if ( $user_id <= 0 || $row_id <= 0 || ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'delete' ) ) {
			return new WP_Error( 'neora_webauthn_delete_failed', __( 'Unable to remove passkey.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$table   = $wpdb->prefix . self::TABLE_SUFFIX;
		$deleted = $wpdb->delete(
			$table,
			[
				'id'      => $row_id,
				'user_id' => $user_id,
			],
			[ '%d', '%d' ]
		);

		if ( ! $deleted ) {
			return new WP_Error( 'neora_webauthn_not_found', __( 'Passkey not found.', 'neora-core' ), [ 'status' => 404 ] );
		}

		return true;
	}

	/**
	 * Parse binary WebAuthn authenticatorData (with optional attestedCredentialData).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function parse_authenticator_data( string $auth_data, bool $require_attested ): array|WP_Error {
		if ( strlen( $auth_data ) < 37 ) {
			return new WP_Error( 'neora_webauthn_authdata_short', __( 'Authenticator data is truncated.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$rp_id_hash = substr( $auth_data, 0, 32 );
		$flags      = ord( $auth_data[32] );
		$count_unp  = unpack( 'N', substr( $auth_data, 33, 4 ) );
		$sign_count = (int) ( $count_unp[1] ?? 0 );

		$result = [
			'rp_id_hash' => $rp_id_hash,
			'flags'      => $flags,
			'sign_count' => $sign_count,
		];

		if ( ! $require_attested ) {
			return $result;
		}

		if ( 0 === ( $flags & 0x40 ) || strlen( $auth_data ) < 55 ) {
			return new WP_Error( 'neora_webauthn_attested_missing', __( 'Attested credential data is missing.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$aaguid_bin = substr( $auth_data, 37, 16 );
		$aaguid_hex = bin2hex( $aaguid_bin );
		$aaguid     = sprintf(
			'%s-%s-%s-%s-%s',
			substr( $aaguid_hex, 0, 8 ),
			substr( $aaguid_hex, 8, 4 ),
			substr( $aaguid_hex, 12, 4 ),
			substr( $aaguid_hex, 16, 4 ),
			substr( $aaguid_hex, 20, 12 )
		);

		$len_unp = unpack( 'n', substr( $auth_data, 53, 2 ) );
		$cred_id_len = (int) ( $len_unp[1] ?? 0 );
		if ( $cred_id_len <= 0 || $cred_id_len > 1024 || strlen( $auth_data ) <= ( 55 + $cred_id_len ) ) {
			return new WP_Error( 'neora_webauthn_cred_len_invalid', __( 'Invalid credential ID length.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$credential_id = substr( $auth_data, 55, $cred_id_len );
		$cose_bytes    = substr( $auth_data, 55 + $cred_id_len );

		try {
			$cose_key = CborDecoder::decode( $cose_bytes );
		} catch ( Throwable $e ) {
			return new WP_Error( 'neora_webauthn_cose_invalid', __( 'Invalid COSE public key payload.', 'neora-core' ), [ 'status' => 400 ] );
		}

		if ( ! is_array( $cose_key ) ) {
			return new WP_Error( 'neora_webauthn_cose_invalid', __( 'COSE public key must be a map.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$result['aaguid']        = $aaguid;
		$result['credential_id'] = $credential_id;
		$result['cose_key']      = $cose_key;

		return $result;
	}

	/**
	 * Convert a decoded COSE key map into a PEM public key + algorithm identifier.
	 *
	 * @param array<int|string, mixed> $cose
	 * @return array{pem: string, alg: int}|WP_Error
	 */
	public static function cose_key_to_pem( array $cose ): array|WP_Error {
		$kty = (int) ( $cose[1] ?? 0 );
		$alg = (int) ( $cose[3] ?? 0 );

		// EC2 P-256 (ES256, alg = -7).
		if ( 2 === $kty && -7 === $alg ) {
			$crv = (int) ( $cose[-1] ?? 0 );
			$x   = $cose[-2] ?? '';
			$y   = $cose[-3] ?? '';
			if ( 1 !== $crv || ! is_string( $x ) || ! is_string( $y ) || 32 !== strlen( $x ) || 32 !== strlen( $y ) ) {
				return new WP_Error( 'neora_webauthn_ec_invalid', __( 'Unsupported EC curve or coordinates.', 'neora-core' ), [ 'status' => 400 ] );
			}

			// OID 1.2.840.10045.2.1 (id-ecPublicKey) + OID 1.2.840.10045.3.1.7 (prime256v1).
			$alg_id   = hex2bin( '301306072a8648ce3d020106082a8648ce3d030107' );
			$point    = "\x04" . $x . $y;
			$bit_str  = "\x03" . GoogleIdTokenVerifier::asn1_length( strlen( $point ) + 1 ) . "\x00" . $point;
			$spki_der = GoogleIdTokenVerifier::asn1_sequence( $alg_id . $bit_str );

			return [
				'pem' => "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $spki_der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n",
				'alg' => -7,
			];
		}

		// RSA (RS256, alg = -257).
		if ( 3 === $kty && -257 === $alg ) {
			$n = $cose[-1] ?? '';
			$e = $cose[-2] ?? '';
			if ( ! is_string( $n ) || ! is_string( $e ) || '' === $n || '' === $e ) {
				return new WP_Error( 'neora_webauthn_rsa_invalid', __( 'Invalid RSA COSE key parameters.', 'neora-core' ), [ 'status' => 400 ] );
			}

			$pem = GoogleIdTokenVerifier::rsa_jwk_to_pem(
				self::base64url_encode( $n ),
				self::base64url_encode( $e )
			);

			return [
				'pem' => $pem,
				'alg' => -257,
			];
		}

		// OKP Ed25519 (EdDSA, alg = -8).
		if ( 1 === $kty && -8 === $alg ) {
			$crv = (int) ( $cose[-1] ?? 0 );
			$x   = $cose[-2] ?? '';
			if ( 6 !== $crv || ! is_string( $x ) || 32 !== strlen( $x ) || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
				return new WP_Error( 'neora_webauthn_eddsa_unsupported', __( 'Ed25519 passkeys require libsodium.', 'neora-core' ), [ 'status' => 400 ] );
			}

			return [
				'pem' => 'ED25519:' . base64_encode( $x ),
				'alg' => -8,
			];
		}

		return new WP_Error( 'neora_webauthn_alg_unsupported', __( 'Unsupported passkey cryptographic algorithm.', 'neora-core' ), [ 'status' => 400 ] );
	}

	public static function verify_signature( string $data, string $signature, string $pem, int $alg ): bool {
		if ( -8 === $alg && str_starts_with( $pem, 'ED25519:' ) ) {
			if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
				return false;
			}
			$pub = base64_decode( substr( $pem, 8 ), true );
			return is_string( $pub ) && 32 === strlen( $pub ) && 64 === strlen( $signature )
				&& sodium_crypto_sign_verify_detached( $signature, $data, $pub );
		}

		if ( ! function_exists( 'openssl_verify' ) || ! function_exists( 'openssl_pkey_get_public' ) ) {
			return false;
		}

		$key = openssl_pkey_get_public( $pem );
		if ( false === $key ) {
			return false;
		}

		// WebAuthn ES256 signatures may arrive in IEEE P1363 (64 bytes r||s) or DER.
		$sig_for_openssl = $signature;
		if ( -7 === $alg && 64 === strlen( $signature ) ) {
			$r               = substr( $signature, 0, 32 );
			$s               = substr( $signature, 32, 32 );
			$sig_for_openssl = GoogleIdTokenVerifier::asn1_sequence(
				GoogleIdTokenVerifier::asn1_integer( $r ) . GoogleIdTokenVerifier::asn1_integer( $s )
			);
		}

		return 1 === openssl_verify( $data, $sig_for_openssl, $key, OPENSSL_ALGO_SHA256 );
	}

	private function validate_client_data( string $cd_raw, string $expected_type, string $expected_challenge ): true|WP_Error {
		$cd = json_decode( $cd_raw, true );
		if ( ! is_array( $cd ) ) {
			return new WP_Error( 'neora_webauthn_cd_invalid', __( 'Invalid clientDataJSON.', 'neora-core' ), [ 'status' => 400 ] );
		}

		if ( ( $cd['type'] ?? '' ) !== $expected_type ) {
			return new WP_Error( 'neora_webauthn_type_mismatch', __( 'Unexpected passkey ceremony type.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$challenge = isset( $cd['challenge'] ) && is_string( $cd['challenge'] ) ? $cd['challenge'] : '';
		if ( '' === $challenge || ! hash_equals( $expected_challenge, $challenge ) ) {
			return new WP_Error( 'neora_webauthn_challenge_mismatch', __( 'Passkey challenge mismatch or expired.', 'neora-core' ), [ 'status' => 401 ] );
		}

		$origin          = isset( $cd['origin'] ) && is_string( $cd['origin'] ) ? rtrim( strtolower( trim( $cd['origin'] ) ), '/' ) : '';
		$expected_origin = strtolower( $this->get_expected_origin() );
		if ( '' === $origin || ! hash_equals( $expected_origin, $origin ) ) {
			return new WP_Error( 'neora_webauthn_origin_mismatch', __( 'Passkey origin mismatch.', 'neora-core' ), [ 'status' => 403 ] );
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function store_challenge( string $challenge_id, array $payload ): void {
		if ( function_exists( 'set_transient' ) ) {
			$payload['created_at'] = time();
			set_transient( self::CHALLENGE_PREFIX . $challenge_id, $payload, self::CHALLENGE_TTL );
		}
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	private function consume_challenge( string $challenge_id, string $expected_type, int $expected_user_id = 0 ): array|WP_Error {
		$clean = preg_replace( '/[^a-f0-9]/i', '', trim( $challenge_id ) ) ?? '';
		if ( '' === $clean || ! function_exists( 'get_transient' ) ) {
			return new WP_Error( 'neora_webauthn_challenge_missing', __( 'Passkey challenge expired or missing.', 'neora-core' ), [ 'status' => 400 ] );
		}

		$key   = self::CHALLENGE_PREFIX . $clean;
		$state = get_transient( $key );
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $key );
		}

		if ( ! is_array( $state ) || ( $state['type'] ?? '' ) !== $expected_type || empty( $state['challenge'] ) ) {
			return new WP_Error( 'neora_webauthn_challenge_expired', __( 'Passkey challenge has expired. Please try again.', 'neora-core' ), [ 'status' => 400 ] );
		}

		if ( $expected_user_id > 0 && (int) ( $state['user_id'] ?? 0 ) !== $expected_user_id ) {
			return new WP_Error( 'neora_webauthn_challenge_user', __( 'Passkey challenge belongs to another session.', 'neora-core' ), [ 'status' => 403 ] );
		}

		return $state;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function save_credential( array $row ): int|WP_Error {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'insert' ) ) {
			return new WP_Error( 'neora_webauthn_db_unavailable', __( 'Passkey storage is unavailable.', 'neora-core' ), [ 'status' => 500 ] );
		}

		$table    = $wpdb->prefix . self::TABLE_SUFFIX;
		$inserted = $wpdb->insert(
			$table,
			[
				'user_id'            => (int) $row['user_id'],
				'credential_id'      => (string) $row['credential_id'],
				'credential_id_hash' => (string) $row['credential_id_hash'],
				'public_key_pem'     => (string) $row['public_key_pem'],
				'cose_alg'           => (int) $row['cose_alg'],
				'sign_count'         => (int) $row['sign_count'],
				'aaguid'             => (string) $row['aaguid'],
				'transports'         => (string) $row['transports'],
				'label'              => (string) $row['label'],
				'created_at'         => gmdate( 'Y-m-d H:i:s' ),
				'last_used_at'       => null,
			],
			[ '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' ]
		);

		if ( ! $inserted ) {
			return new WP_Error( 'neora_webauthn_save_failed', __( 'Unable to store passkey credential.', 'neora-core' ), [ 'status' => 500 ] );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function find_credential_by_id( string $credential_id_b64 ): ?array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return null;
		}

		$table = $wpdb->prefix . self::TABLE_SUFFIX;
		$hash  = hash( 'sha256', $credential_id_b64 );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, user_id, credential_id, public_key_pem, cose_alg, sign_count FROM {$table} WHERE credential_id_hash = %s LIMIT 1",
				$hash
			),
			ARRAY_A
		);

		return is_array( $row ) && ! empty( $row['id'] ) ? $row : null;
	}

	private function touch_credential( int $row_id, int $new_sign_count ): void {
		global $wpdb;
		if ( $row_id > 0 && isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'update' ) ) {
			$wpdb->update(
				$wpdb->prefix . self::TABLE_SUFFIX,
				[
					'sign_count'   => $new_sign_count,
					'last_used_at' => gmdate( 'Y-m-d H:i:s' ),
				],
				[ 'id' => $row_id ],
				[ '%d', '%s' ],
				[ '%d' ]
			);
		}
	}

	public static function base64url_encode( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	public static function base64url_decode( string $input ): ?string {
		return GoogleIdTokenVerifier::base64url_decode( $input );
	}
}
