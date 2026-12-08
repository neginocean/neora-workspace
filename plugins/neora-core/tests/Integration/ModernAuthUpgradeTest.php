<?php
/**
 * Integration tests for Modern Auth Upgrade (Google Sign-In, WebAuthn Passkeys,
 * Email/Passwordless/Password Auth, Recovery, and Risk Step-Up).
 *
 * @package NeoraStudio\NeoraCore\Tests\Integration
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use NeoraStudio\NeoraCore\Core\Migration\MigrationRunner;
use NeoraStudio\NeoraCore\Modules\Auth\AuthSecurityService;
use NeoraStudio\NeoraCore\Modules\Auth\CborDecoder;
use NeoraStudio\NeoraCore\Modules\Auth\AuthModule;
use NeoraStudio\NeoraCore\Modules\Auth\AuthSettings;
use NeoraStudio\NeoraCore\Modules\Auth\GoogleIdTokenVerifier;
use NeoraStudio\NeoraCore\Modules\Auth\GoogleOAuthService;
use NeoraStudio\NeoraCore\Modules\Auth\ModernAuthController;
use NeoraStudio\NeoraCore\Modules\Auth\WebAuthnService;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_REST_Request;

final class ModernAuthUpgradeTest extends TestCase {
	use MockeryPHPUnitIntegration;

	private const TEST_RSA_PRIVATE_PEM = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIIEvgIBADANBgkqhkiG9w0BAQEFAASCBKgwggSkAgEAAoIBAQC9kjyo4G921i/a
5AaGQorq+Bpv1i4GbkuEVIRT0p2twMUQEuXys46D1vtFePqIF+raA7eUV2nAa5AZ
6ZMUIGqmQLqFQLw5Is3HwiNnCwNAafwwe+dDV7HcZSzyZGs1SUgBukn+PsI0ciGa
UmgVa0DnN27KZxozUdmUjL+1LUDwIP5YU5frVURPMH9kAI26shHvbqI1dRToTVhw
5DaLmWR6GWw/Lv0v4oDq2VeUdJG5QDD7d9oZD+4yKeRlTNJpC3thsTVoPxW81B8Q
cXiCkyZ9saakTMn1dsvhbK3eSnNmYn8vObbTwRg89L5K094p1kfRBOEV3s12Li9H
JSFZgN0zAgMBAAECggEAQTCtzYFIs3waftKVb8woS39AUB8+OpXpQDt0OgMemCbH
XayyCNE4fBwM0qo0tWJML+bBVbDtu+8BYffRzUUMh9mQisxlLdzLGRuo4wGFf7wy
rlWdhKn+jwT3/O8NcwidS4LNeTIJxNFOvuwBwQPeEOUeI1prRySphw0Ty/Eg+LI3
2/+Nq83I//0a/eAHDdB6SBkVoK4phUFeG9LkVMtYq8vf/QXIPJSRtGT8gj73HoaZ
5TUh1UGzy4tVwet3rJOCWLrPqeZSe4Z2EN9cAxgDogrRC0XF9JRM/VgGll5bTPwq
2dl34Etvg2fLaAjcjBln4QPAue9qzvVKoM9GP3jI8QKBgQDvWZuifxQBpxDqdbZ3
4tqFDmmB/L/RbDp+ePE/MLoMv26AHpuaGmFYjh+PNYX6YDGAmB5IGbwupzRkzSCQ
HH1ctL/rViE2DNH+X6enQsaS+3st4EZ2++e1ygez1G0CZznQGLo+YzuELVoGziuN
lbK/h0Rey2VpeqRaLRzpwIaE2QKBgQDKwiiWgI9Pm9H87HAJcNfPe3FbxMG7zo2m
iEoFRf+BoZpxWREvpVjUYoLRLs85flGCgse6+gFH05OC63SKoh8Ecdbf/c6JmUG1
jyNLV8/csdYcjTJH/3lfYmMUnUXNGpAn5EaWU/kLuDFOc4h39gscTcErtDyzqZHs
wAvisPH66wKBgDFRhYA2LykoA5RMLQ0G8X/5OERQkDXW1za4NP2QTMXTrDE6HVXj
matlnZskrDarG4gj0BmLM/to+KLMoakQNcSkeedEGBPLEHoZu7H7UG944ijRzbM2
tMgAmRW078FPA9qdPcMdL2ZM8f/0+4RxFCPi+3OM9ZiGbNcn9I013oIBAoGBAMYV
bUWrj1a86idobgQrJAtlk9eNn591KdnaKEaCnh3s3U+DLlEX/nJvU1I9ouGOUN9q
GOrIN9wODXzHvvF5dUgIV145PUAcY5+WmWqP/VikvILkRo0kP1U6b4XCKGE6ZD80
uuk+XH5gknsMT/SygSRDqkaiLPNw5EkhTftH1v/FAoGBAMFHNwyReTvXnS6eSfk6
45HGujQUYZHzGEDX0Kn1buqmHC4AqMCb/GmRekbSQmnczIrGpM8jJeO+NlSjXqTC
DKfg3KfETHKWjBaoCsxhI8sPsPIXHhorzkr+y5XLpX8vUDHYjKDqcnvF+zed9yP+
jeIF5BPb8UzJBZawQCNDu+Xk
-----END PRIVATE KEY-----
PEM;

	private const TEST_EC_PRIVATE_PEM = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQg89CHZVG+aby4c2ww
P1Vx0rfxqnKIneog/oqobpsfBNOhRANCAAQZsu4EUA7FxuQTgqsELiYURzYHYyHj
k5szpJxbdXbeL0QfkVJhSqj4ypp/N0EjdQO6UrZmHx8KrP9Hgs5c4QzF
-----END PRIVATE KEY-----
PEM;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'sanitize_key' )->alias( static fn( string $k ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $k ) ) ?? '' );
		Functions\when( 'sanitize_text_field' )->alias( static fn( string $v ): string => trim( strip_tags( $v ) ) );
		Functions\when( 'wp_hash' )->alias( static fn( string $d ): string => hash( 'sha256', 'neora_salt_' . $d ) );
	}

	protected function tearDown(): void {
		unset( $_SERVER['HTTP_HOST'], $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_CF_VISITOR'], $_SERVER['HTTPS'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_schema_version_bumped_for_webauthn_migration(): void {
		$this->assertSame( '1.1.0', MigrationRunner::CURRENT_SCHEMA_VERSION );
	}

	public function test_google_id_token_verifier_validates_rs256_signature_and_claims(): void {
		if ( ! function_exists( 'openssl_pkey_get_private' ) ) {
			$this->markTestSkipped( 'OpenSSL extension unavailable.' );
		}

		$res = openssl_pkey_get_private( self::TEST_RSA_PRIVATE_PEM );
		$this->assertNotFalse( $res );
		$details = openssl_pkey_get_details( $res );
		$this->assertIsArray( $details );

		$n_b64 = WebAuthnService::base64url_encode( $details['rsa']['n'] );
		$e_b64 = WebAuthnService::base64url_encode( $details['rsa']['e'] );

		Functions\when( 'get_transient' )->alias(
			static function ( string $k ) use ( $n_b64, $e_b64 ): mixed {
				if ( str_starts_with( $k, 'neora_google_jwks' ) ) {
					return [
						[
							'kid' => 'test-kid-1',
							'kty' => 'RSA',
							'n'   => $n_b64,
							'e'   => $e_b64,
						],
					];
				}
				return false;
			}
		);

		$now     = time();
		$header  = WebAuthnService::base64url_encode( (string) json_encode( [ 'alg' => 'RS256', 'kid' => 'test-kid-1' ] ) );
		$payload = WebAuthnService::base64url_encode(
			(string) json_encode(
				[
					'iss'            => 'https://accounts.google.com',
					'aud'            => 'client-123.apps.googleusercontent.com',
					'sub'            => 'google-sub-999',
					'email'          => 'user@example.com',
					'email_verified' => true,
					'name'           => 'Test User',
					'iat'            => $now - 10,
					'exp'            => $now + 3600,
				]
			)
		);
		openssl_sign( $header . '.' . $payload, $sig, $res, OPENSSL_ALGO_SHA256 );
		$jwt = $header . '.' . $payload . '.' . WebAuthnService::base64url_encode( $sig );

		$verifier = new GoogleIdTokenVerifier();
		$claims   = $verifier->verify( $jwt, 'client-123.apps.googleusercontent.com' );

		$this->assertIsArray( $claims );
		$this->assertSame( 'google-sub-999', $claims['sub'] );
		$this->assertSame( 'user@example.com', $claims['email'] );

		$bad_aud = $verifier->verify( $jwt, 'wrong-client.apps.googleusercontent.com' );
		$this->assertInstanceOf( WP_Error::class, $bad_aud );
		$this->assertSame( 'neora_google_invalid_audience', $bad_aud->get_error_code() );
	}

	public function test_google_user_resolution_blocks_conflicting_sub_takeover(): void {
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_user_by' )->justReturn( (object) [ 'ID' => 55, 'user_email' => 'victim@example.com' ] );
		Functions\when( 'get_user_meta' )->justReturn( 'existing-google-sub-111' );

		$security = new AuthSecurityService();
		$result   = $security->resolve_or_create_google_user(
			[
				'sub'            => 'attacker-google-sub-222',
				'email'          => 'victim@example.com',
				'email_verified' => true,
				'name'           => 'Attacker',
				'given_name'     => 'A',
				'family_name'    => 'B',
				'picture'        => '',
			]
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'neora_google_sub_mismatch', $result->get_error_code() );
	}

	public function test_cbor_decoder_and_webauthn_cose_es256_verification(): void {
		if ( ! function_exists( 'openssl_pkey_get_private' ) ) {
			$this->markTestSkipped( 'OpenSSL extension unavailable.' );
		}

		$ec = openssl_pkey_get_private( self::TEST_EC_PRIVATE_PEM );
		$this->assertNotFalse( $ec );
		$details = openssl_pkey_get_details( $ec );
		$this->assertIsArray( $details );
		$x = str_pad( $details['ec']['x'], 32, "\x00", STR_PAD_LEFT );
		$y = str_pad( $details['ec']['y'], 32, "\x00", STR_PAD_LEFT );

		$cbor = "\xA5"
			. "\x01\x02"
			. "\x03\x26"
			. "\x20\x01"
			. "\x21\x58\x20" . $x
			. "\x22\x58\x20" . $y;

		$decoded = CborDecoder::decode( $cbor );
		$this->assertIsArray( $decoded );
		$this->assertSame( 2, $decoded[1] );
		$this->assertSame( -7, $decoded[3] );

		$pem_info = WebAuthnService::cose_key_to_pem( $decoded );
		$this->assertIsArray( $pem_info );
		$this->assertSame( -7, $pem_info['alg'] );

		$msg = 'webauthn-signed-payload';
		openssl_sign( $msg, $der_sig, $ec, OPENSSL_ALGO_SHA256 );
		$this->assertTrue( WebAuthnService::verify_signature( $msg, $der_sig, $pem_info['pem'], -7 ) );
	}

	public function test_password_login_rejects_uninitialized_otp_account(): void {
		Functions\when( 'get_user_by' )->justReturn(
			(object) [
				'ID'         => 88,
				'user_login' => 'neora_abcdef123456',
				'user_email' => 'otpuser@example.com',
				'user_pass'  => 'hashed',
			]
		);
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'wp_check_password' )->justReturn( true );
		Functions\when( 'get_user_meta' )->justReturn( '0' );

		$controller = new ModernAuthController();
		$req        = new WP_REST_Request( [ 'identifier' => 'otpuser@example.com', 'password' => 'MyStrongPass1!' ] );
		$res        = $controller->handle_password_login( $req );

		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'neora_password_not_set', $res->get_error_code() );
	}

	public function test_rest_url_normalization_and_canonical_google_redirect_uri(): void {
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
		$_SERVER['HTTP_HOST']              = 'www.testdomain.ir';

		Functions\when( 'home_url' )->justReturn( 'http://testdomain.ir/' );
		Functions\when( 'site_url' )->justReturn( 'http://testdomain.ir/' );
		Functions\when( 'get_rest_url' )->alias(
			static fn( mixed $blog = null, string $path = '' ): string => 'http://testdomain.ir/wp-json/' . ltrim( $path, '/' )
		);

		$this->assertSame( 'https://www.testdomain.ir', AuthSettings::get_current_site_origin() );
		$this->assertSame(
			'https://www.testdomain.ir/wp-json/neora/v1/auth/methods',
			AuthSettings::normalize_rest_url( 'http://testdomain.ir/wp-json/neora/v1/auth/methods' )
		);
		$this->assertSame(
			'https://www.testdomain.ir/wp-json/neora/v1/auth/google/callback',
			AuthSettings::get_google_redirect_uri()
		);

		// Untrusted external host must never be rewritten onto this site or trusted as HTTP_HOST.
		$_SERVER['HTTP_HOST'] = 'evil.attacker';
		$this->assertSame( 'https://testdomain.ir', AuthSettings::get_current_site_origin() );
		$this->assertSame(
			'https://external.example/webhook',
			AuthSettings::normalize_rest_url( 'https://external.example/webhook' )
		);
	}

	public function test_google_client_secret_encrypted_with_secretbox_and_preserved_on_blank_save(): void {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			$this->markTestSkipped( 'OpenSSL extension unavailable.' );
		}

		Functions\when( 'wp_salt' )->justReturn( 'test-wp-auth-salt-1234567890abcdef' );

		$sanitized = AuthSettings::sanitize_settings(
			[
				'enable_google_signin' => '1',
				'google_client_id'     => 'my-site-client.apps.googleusercontent.com',
				'google_client_secret' => 'GOCSPX-white-label-secret',
				'google_button_label'  => 'Sign in with Google',
			]
		);

		$stored = AuthSettings::encrypt_secrets_before_save( $sanitized );
		$this->assertIsArray( $stored );
		$this->assertStringStartsWith( 'neora_enc_v1:', $stored['google_client_secret'] );
		$this->assertNotSame( 'GOCSPX-white-label-secret', $stored['google_client_secret'] );

		Functions\when( 'get_option' )->justReturn( $stored );
		$this->assertSame( 'GOCSPX-white-label-secret', AuthSettings::get_google_client_secret() );
		$this->assertSame( 'oauth_redirect', AuthSettings::get_effective_google_mode() );

		// Blank secret submission preserves previously encrypted secret; clear flag wipes it.
		$kept = AuthSettings::sanitize_settings(
			[
				'enable_google_signin' => '1',
				'google_client_id'     => 'my-site-client.apps.googleusercontent.com',
				'google_client_secret' => '',
			]
		);
		$this->assertSame( $stored['google_client_secret'], $kept['google_client_secret'] );

		$cleared = AuthSettings::sanitize_settings(
			[
				'enable_google_signin' => '1',
				'clear_google_secret'  => '1',
			]
		);
		$this->assertSame( '', $cleared['google_client_secret'] );
	}

	public function test_google_oauth_pkce_state_nonce_and_polylang_flow(): void {
		if ( ! function_exists( 'openssl_pkey_get_private' ) || ! function_exists( 'openssl_encrypt' ) ) {
			$this->markTestSkipped( 'OpenSSL extension unavailable.' );
		}

		$res     = openssl_pkey_get_private( self::TEST_RSA_PRIVATE_PEM );
		$details = openssl_pkey_get_details( $res );
		$this->assertIsArray( $details );

		Functions\when( 'wp_salt' )->justReturn( 'test-wp-auth-salt-1234567890abcdef' );
		Functions\when( 'home_url' )->justReturn( 'https://merchant.example/' );
		Functions\when( 'rest_url' )->alias(
			static fn( string $path = '' ): string => 'https://merchant.example/wp-json/' . ltrim( $path, '/' )
		);
		Functions\when( 'get_rest_url' )->justReturn( 'https://merchant.example/wp-json/neora/v1/auth/google/callback' );

		$stored_settings = AuthSettings::encrypt_secrets_before_save(
			[
				'enable_google_signin' => true,
				'google_client_id'     => 'merchant-client.apps.googleusercontent.com',
				'google_client_secret' => 'GOCSPX-merchant-secret',
			]
		);
		Functions\when( 'get_option' )->justReturn( $stored_settings );

		$transients = [];
		Functions\when( 'set_transient' )->alias(
			static function ( string $k, mixed $v ) use ( &$transients ): bool {
				$transients[ $k ] = $v;
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias(
			static function ( string $k ) use ( &$transients, $details ): mixed {
				if ( str_starts_with( $k, 'neora_google_jwks' ) ) {
					return [
						[
							'kid' => 'test-kid-1',
							'kty' => 'RSA',
							'n'   => WebAuthnService::base64url_encode( $details['rsa']['n'] ),
							'e'   => WebAuthnService::base64url_encode( $details['rsa']['e'] ),
						],
					];
				}
				return $transients[ $k ] ?? false;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			static function ( string $k ) use ( &$transients ): bool {
				unset( $transients[ $k ] );
				return true;
			}
		);

		$oauth = new GoogleOAuthService();
		$start = $oauth->create_authorization_request( '/account/', 'https://merchant.example/login/', 'fa' );
		$this->assertIsArray( $start );
		$this->assertStringStartsWith( 'https://accounts.google.com/o/oauth2/v2/auth?', $start['auth_url'] );

		$query = [];
		parse_str( (string) parse_url( $start['auth_url'], PHP_URL_QUERY ), $query );
		$this->assertSame( 'S256', $query['code_challenge_method'] );
		$this->assertSame( 'https://merchant.example/wp-json/neora/v1/auth/google/callback', $query['redirect_uri'] );
		$this->assertSame( 'fa', $query['hl'] );

		$state_key   = 'neora_google_state_' . hash( 'sha256', (string) $query['state'] );
		$saved_state = $transients[ $state_key ];

		$now     = time();
		$header  = WebAuthnService::base64url_encode( (string) json_encode( [ 'alg' => 'RS256', 'kid' => 'test-kid-1' ] ) );
		$payload = WebAuthnService::base64url_encode(
			(string) json_encode(
				[
					'iss'            => 'https://accounts.google.com',
					'aud'            => 'merchant-client.apps.googleusercontent.com',
					'sub'            => 'merchant-sub-1',
					'email'          => 'buyer@merchant.example',
					'email_verified' => true,
					'nonce'          => $saved_state['nonce'],
					'jti'            => 'unique-jti-001',
					'iat'            => $now - 5,
					'exp'            => $now + 3600,
				]
			)
		);
		openssl_sign( $header . '.' . $payload, $sig, $res, OPENSSL_ALGO_SHA256 );
		$id_token = $header . '.' . $payload . '.' . WebAuthnService::base64url_encode( $sig );

		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $val, ...$args ) use ( $id_token, $saved_state, $query ): mixed {
				if ( 'neora_auth_google_token_exchange' === $hook ) {
					$verifier = $args[1] ?? '';
					$expected_challenge = WebAuthnService::base64url_encode( hash( 'sha256', (string) $verifier, true ) );
					if ( ! hash_equals( (string) $query['code_challenge'], $expected_challenge ) ) {
						return new WP_Error( 'pkce_mismatch', 'PKCE verifier mismatch' );
					}
					return [ 'id_token' => $id_token ];
				}
				return $val;
			}
		);

		$result = $oauth->handle_callback( (string) $query['state'], 'auth-code-123' );
		$this->assertIsArray( $result );
		$this->assertSame( 'fa', $result['lang'] );
		$this->assertSame( 'buyer@merchant.example', $result['claims']['email'] );
		$this->assertSame( '/account/', $result['redirect_to'] );

		// Replaying the same state must fail because state is single-use.
		$replay = $oauth->handle_callback( (string) $query['state'], 'auth-code-123' );
		$this->assertInstanceOf( WP_Error::class, $replay );
		$this->assertSame( 'neora_google_state_expired', $replay->get_error_code() );
	}

	public function test_google_id_token_jti_replay_and_nonce_mismatch_rejected(): void {
		if ( ! function_exists( 'openssl_pkey_get_private' ) ) {
			$this->markTestSkipped( 'OpenSSL extension unavailable.' );
		}

		$res     = openssl_pkey_get_private( self::TEST_RSA_PRIVATE_PEM );
		$details = openssl_pkey_get_details( $res );
		$this->assertIsArray( $details );

		$transients = [];
		Functions\when( 'set_transient' )->alias(
			static function ( string $k, mixed $v ) use ( &$transients ): bool {
				$transients[ $k ] = $v;
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias(
			static function ( string $k ) use ( &$transients, $details ): mixed {
				if ( str_starts_with( $k, 'neora_google_jwks' ) ) {
					return [
						[
							'kid' => 'test-kid-1',
							'kty' => 'RSA',
							'n'   => WebAuthnService::base64url_encode( $details['rsa']['n'] ),
							'e'   => WebAuthnService::base64url_encode( $details['rsa']['e'] ),
						],
					];
				}
				return $transients[ $k ] ?? false;
			}
		);

		$now     = time();
		$header  = WebAuthnService::base64url_encode( (string) json_encode( [ 'alg' => 'RS256', 'kid' => 'test-kid-1' ] ) );
		$payload = WebAuthnService::base64url_encode(
			(string) json_encode(
				[
					'iss'            => 'https://accounts.google.com',
					'aud'            => 'client-123.apps.googleusercontent.com',
					'sub'            => 'google-sub-replay',
					'email'          => 'user@example.com',
					'email_verified' => true,
					'nonce'          => 'expected-nonce-xyz',
					'jti'            => 'replay-jti-777',
					'iat'            => $now - 5,
					'exp'            => $now + 3600,
				]
			)
		);
		openssl_sign( $header . '.' . $payload, $sig, $res, OPENSSL_ALGO_SHA256 );
		$jwt = $header . '.' . $payload . '.' . WebAuthnService::base64url_encode( $sig );

		$verifier     = new GoogleIdTokenVerifier();
		$wrong_nonce  = $verifier->verify( $jwt, 'client-123.apps.googleusercontent.com', 'wrong-nonce', true );
		$this->assertInstanceOf( WP_Error::class, $wrong_nonce );
		$this->assertSame( 'neora_google_nonce_mismatch', $wrong_nonce->get_error_code() );

		$first = $verifier->verify( $jwt, 'client-123.apps.googleusercontent.com', 'expected-nonce-xyz', true );
		$this->assertIsArray( $first );

		$second = $verifier->verify( $jwt, 'client-123.apps.googleusercontent.com', 'expected-nonce-xyz', true );
		$this->assertInstanceOf( WP_Error::class, $second );
		$this->assertSame( 'neora_google_token_replayed', $second->get_error_code() );
	}

	public function test_shared_frontend_auth_config_exposes_normalized_urls_and_google_mode(): void {
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
		$_SERVER['HTTP_HOST']              = 'app.example.test';

		Functions\when( 'home_url' )->justReturn( 'http://app.example.test/' );
		Functions\when( 'rest_url' )->alias(
			static fn( string $path = '' ): string => 'http://app.example.test/wp-json/' . ltrim( $path, '/' )
		);
		Functions\when( 'get_rest_url' )->alias(
			static fn( mixed $blog = null, string $path = '' ): string => 'http://app.example.test/wp-json/' . ltrim( $path, '/' )
		);
		Functions\when( 'wp_create_nonce' )->justReturn( 'nonce-xyz' );
		Functions\when( 'get_option' )->justReturn(
			[
				'enable_google_signin' => true,
				'google_client_id'     => 'app-client.apps.googleusercontent.com',
				'google_client_secret' => 'plain-secret-for-test',
				'google_button_label'  => 'Continue with Google',
			]
		);

		$cfg = AuthModule::get_shared_frontend_auth_config();
		$this->assertSame( 'oauth_redirect', $cfg['googleAuthMode'] );
		$this->assertSame( 'https://app.example.test/wp-json/neora/v1/auth/google/start', $cfg['googleStartUrl'] );
		$this->assertSame( 'https://app.example.test/wp-json/neora/v1/auth/google/callback', $cfg['googleRedirectUri'] );
		$this->assertSame( 'https://app.example.test/wp-json/neora/v1/auth/email/send-otp', $cfg['emailLoginSendUrl'] );
		$this->assertSame( 'https://app.example.test/wp-json/neora/v1/auth/passkey/login/options', $cfg['passkeyLoginOptsUrl'] );
	}

	public function test_google_id_token_verifier_falls_back_to_v1_x509_certs_when_v3_jwks_fails(): void {
		if ( ! function_exists( 'openssl_pkey_get_private' ) || ! function_exists( 'openssl_csr_new' ) || ! function_exists( 'openssl_csr_sign' ) || ! function_exists( 'openssl_x509_export' ) ) {
			$this->markTestSkipped( 'OpenSSL certificate functions unavailable.' );
		}

		$res = openssl_pkey_get_private( self::TEST_RSA_PRIVATE_PEM );
		$this->assertNotFalse( $res );

		// Build a valid self-signed X.509 certificate for v1/certs response.
		$csr = @openssl_csr_new( [ 'commonName' => 'test-google-cert' ], $res );
		if ( false === $csr ) {
			$this->markTestSkipped( 'OpenSSL CSR creation requires openssl.cnf on this host.' );
		}
		$x509 = openssl_csr_sign( $csr, null, $res, 1 );
		$this->assertNotFalse( $x509 );
		openssl_x509_export( $x509, $cert_pem );

		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\when( 'wp_remote_get' )->alias(
			static function ( string $url ): mixed {
				if ( str_contains( $url, '/v3/certs' ) ) {
					return new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out' );
				}
				return [
					'response' => [ 'code' => 200 ],
					'body'     => (string) json_encode( [ 'v1-kid-1' => $cert_pem ] ),
				];
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->alias( static fn( array $r ): int => (int) ( $r['response']['code'] ?? 200 ) );
		Functions\when( 'wp_remote_retrieve_body' )->alias( static fn( array $r ): string => (string) ( $r['body'] ?? '' ) );

		$now     = time();
		$header  = WebAuthnService::base64url_encode( (string) json_encode( [ 'alg' => 'RS256', 'kid' => 'v1-kid-1' ] ) );
		$payload = WebAuthnService::base64url_encode(
			(string) json_encode(
				[
					'iss'            => 'https://accounts.google.com',
					'aud'            => 'client-123.apps.googleusercontent.com',
					'sub'            => 'google-sub-v1',
					'email'          => 'v1user@example.com',
					'email_verified' => true,
					'iat'            => $now - 5,
					'exp'            => $now + 3600,
				]
			)
		);
		openssl_sign( $header . '.' . $payload, $sig, $res, OPENSSL_ALGO_SHA256 );
		$jwt = $header . '.' . $payload . '.' . WebAuthnService::base64url_encode( $sig );

		$verifier = new GoogleIdTokenVerifier();
		$claims   = $verifier->verify( $jwt, 'client-123.apps.googleusercontent.com' );
		$this->assertIsArray( $claims );
		$this->assertSame( 'v1user@example.com', $claims['email'] );
	}
}
