<?php
/**
 * Integration tests for AuthModule REST endpoints and user provisioning.
 *
 * @package NeoraStudio\NeoraCore\Tests\Integration
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey\Actions;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Modules\Auth\AuthModule;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class AuthModuleTest extends TestCase {
	use MockeryPHPUnitIntegration;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Functions\stubTranslationFunctions();
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);

		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
	}

	protected function tearDown(): void {
		unset( $_SERVER['REMOTE_ADDR'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_auth_module_is_registered_in_bootstrap_and_registers_rest_routes(): void {
		$app = Bootstrap::create_application();
		$this->assertTrue( $app->get_module_manager()->has( AuthModule::KEY ) );

		Functions\expect( 'register_rest_route' )
			->times( 7 )
			->andReturn( true );

		$module = new AuthModule();
		$module->register_rest_routes();
	}

	public function test_handle_request_otp_returns_200_on_success(): void {
		Functions\when( 'get_option' )->justReturn(
			[
				'sandbox_mode' => true,
				'pattern_code' => '11111',
			]
		);
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'wp_rand' )->justReturn( 12345 );
		Functions\when( 'set_transient' )->justReturn( true );

		$app = Bootstrap::create_application();
		/** @var AuthModule $module */
		$module = $app->get_module_manager()->get( AuthModule::KEY );

		$request  = new WP_REST_Request( [ 'mobile' => '۰۹۱۲۳۴۵۶۷۸۹' ] );
		$response = $module->handle_request_otp( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertSame( 120, $data['cooldown_seconds'] );
		$this->assertSame( 300, $data['expires_in'] );
	}

	public function test_handle_request_otp_returns_429_error_during_cooldown(): void {
		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => 'existing_hash',
				'attempts'     => 0,
				'requested_at' => time() - 10,
			]
		);

		$module   = new AuthModule();
		$request  = new WP_REST_Request( [ 'mobile' => '09123456789' ] );
		$response = $module->handle_request_otp( $request );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'neora_otp_cooldown', $response->get_error_code() );
		$error_data = $response->get_error_data();
		$this->assertSame( 429, $error_data['status'] );
	}

	public function test_handle_request_otp_enforces_ip_rate_limit(): void {
		$_SERVER['REMOTE_ADDR'] = '198.51.100.25';

		Functions\when( 'get_transient' )->justReturn(
			[
				'count'        => 10,
				'window_start' => time() - 30,
			]
		);

		$module   = new AuthModule();
		$request  = new WP_REST_Request( [ 'mobile' => '09123456789' ] );
		$response = $module->handle_request_otp( $request );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'neora_auth_rate_limited', $response->get_error_code() );
		$error_data = $response->get_error_data();
		$this->assertSame( 429, $error_data['status'] );
	}

	public function test_handle_verify_otp_provisions_new_user_without_exposing_mobile_in_login(): void {
		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => hash( 'sha256', 'neora_salt_login|+989123456789|67890' ),
				'attempts'     => 0,
				'requested_at' => time() - 15,
			]
		);
		Functions\expect( 'delete_transient' )->once()->andReturn( true );

		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_user_by' )->justReturn( false );
		Functions\when( 'wp_generate_password' )->justReturn( 'RandomStrongPass!234' );
		Functions\expect( 'wp_insert_user' )
			->once()
			->with(
				Mockery::on(
					static function ( array $userdata ): bool {
						return str_starts_with( $userdata['user_login'], 'neora_' )
							&& '+989123456789' !== $userdata['user_login']
							&& 'subscriber' === $userdata['role'];
					}
				)
			)
			->andReturn( 42 );
		Functions\expect( 'update_user_meta' )
			->once()
			->with( 42, AuthModule::META_MOBILE, '+989123456789' )
			->andReturn( true );

		Functions\expect( 'wp_set_current_user' )->once()->with( 42 );
		Functions\expect( 'wp_set_auth_cookie' )->once()->with( 42, true );
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'fresh-rest-nonce' );

		$module  = new AuthModule();
		$request = new WP_REST_Request(
			[
				'mobile' => '09123456789',
				'code'   => '۶۷۸۹۰',
			]
		);

		$response = $module->handle_verify_otp( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertSame( 42, $data['user_id'] );
		$this->assertTrue( $data['is_new_user'] );
		$this->assertSame( 'fresh-rest-nonce', $data['rest_nonce'] );
	}

	public function test_handle_verify_otp_logs_in_existing_user_found_by_mobile_meta(): void {
		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => hash( 'sha256', 'neora_salt_login|+989123456789|11223' ),
				'attempts'     => 0,
				'requested_at' => time() - 10,
			]
		);
		Functions\when( 'get_user_meta' )->justReturn( '+989123456789' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'         => 77,
				'user_login' => 'neora_u77',
				'roles'      => [ 'subscriber' ],
			]
		);
		Functions\expect( 'delete_transient' )->once()->andReturn( true );

		Functions\when( 'get_users' )->justReturn( [ 77 ] );
		Functions\expect( 'wp_insert_user' )->never();
		Functions\expect( 'wp_set_current_user' )->once()->with( 77 );
		Functions\expect( 'wp_set_auth_cookie' )->once()->with( 77, true );
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'rest-nonce-77' );

		$module  = new AuthModule();
		$request = new WP_REST_Request(
			[
				'mobile' => '09123456789',
				'code'   => '11223',
			]
		);

		$response = $module->handle_verify_otp( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 77, $data['user_id'] );
		$this->assertFalse( $data['is_new_user'] );
	}

	public function test_handle_request_otp_hides_internal_gateway_errors_from_public_response(): void {
		Functions\when( 'get_option' )->justReturn(
			[
				'sandbox_mode' => false,
				'username'     => 'user',
				'password'     => 'pass',
				'pattern_code' => '11111',
			]
		);
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'wp_rand' )->justReturn( 12345 );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_remote_post' )->justReturn( [ 'response' => [ 'code' => 200 ] ] );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn(
			json_encode(
				[
					'Value'     => '2',
					'RetStatus' => 0,
				]
			)
		);

		Actions\expectDone( 'neora_auth_otp_send_failed' )->once();

		$module   = new AuthModule();
		$request  = new WP_REST_Request( [ 'mobile' => '09123456789' ] );
		$response = $module->handle_request_otp( $request );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'neora_otp_delivery_failed', $response->get_error_code() );
		$this->assertSame( 502, $response->get_error_data()['status'] );
		$this->assertStringNotContainsString( 'credit', strtolower( $response->get_error_message() ) );
	}

	public function test_handle_verify_otp_matches_external_user_filter_and_fires_wp_login(): void {
		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => hash( 'sha256', 'neora_salt_login|+989123456789|55443' ),
				'attempts'     => 0,
				'requested_at' => time() - 10,
			]
		);
		Functions\expect( 'delete_transient' )->once()->andReturn( true );

		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_user_by' )->justReturn( false );
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value, mixed ...$args ): mixed {
				if ( 'neora_auth_find_user_id' === $hook ) {
					return 88;
				}
				return $value;
			}
		);
		Functions\expect( 'update_user_meta' )
			->once()
			->with( 88, AuthModule::META_MOBILE, '+989123456789' )
			->andReturn( true );
		Functions\expect( 'wp_insert_user' )->never();
		Functions\expect( 'wp_set_current_user' )->once()->with( 88 );
		Functions\expect( 'wp_set_auth_cookie' )->once()->with( 88, true );

		$wp_user = (object) [
			'ID'         => 88,
			'user_login' => 'neora_existing88',
			'roles'      => [ 'subscriber' ],
		];
		Functions\when( 'get_userdata' )->justReturn( $wp_user );
		Actions\expectDone( 'wp_login' )->once()->with( 'neora_existing88', $wp_user );

		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'rest-nonce-88' );

		$module  = new AuthModule();
		$request = new WP_REST_Request(
			[
				'mobile' => '09123456789',
				'code'   => '55443',
			]
		);

		$response = $module->handle_verify_otp( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 88, $response->get_data()['user_id'] );
		$this->assertFalse( $response->get_data()['is_new_user'] );
	}

	public function test_handle_verify_otp_blocks_privileged_role_login(): void {
		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => hash( 'sha256', 'neora_salt_login|+989123456789|99887' ),
				'attempts'     => 0,
				'requested_at' => time() - 10,
			]
		);
		Functions\when( 'get_user_meta' )->justReturn( '+989123456789' );
		Functions\expect( 'delete_transient' )->once()->andReturn( true );
		Functions\when( 'get_users' )->justReturn( [ 1 ] );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'         => 1,
				'user_login' => 'admin',
				'roles'      => [ 'administrator' ],
			]
		);
		Functions\expect( 'wp_set_auth_cookie' )->never();

		$module  = new AuthModule();
		$request = new WP_REST_Request(
			[
				'mobile' => '09123456789',
				'code'   => '99887',
			]
		);

		$response = $module->handle_verify_otp( $request );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'neora_auth_role_not_allowed', $response->get_error_code() );
		$this->assertSame( 403, $response->get_error_data()['status'] );
	}

	public function test_handle_verify_otp_enforces_ip_rate_limit(): void {
		$_SERVER['REMOTE_ADDR'] = '198.51.100.44';

		Functions\when( 'get_transient' )->justReturn(
			[
				'count'        => 15,
				'window_start' => time() - 20,
			]
		);

		$module  = new AuthModule();
		$request = new WP_REST_Request(
			[
				'mobile' => '09123456789',
				'code'   => '12345',
			]
		);

		$response = $module->handle_verify_otp( $request );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'neora_auth_rate_limited', $response->get_error_code() );
		$this->assertSame( 429, $response->get_error_data()['status'] );
	}

	public function test_handle_request_otp_supports_international_country_and_countries_endpoint(): void {
		Functions\when( 'get_option' )->justReturn( [ 'sandbox_mode' => true ] );
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->justReturn( true );

		$module   = new AuthModule();
		$response = $module->handle_request_otp(
			new WP_REST_Request(
				[
					'mobile'  => '07911123456',
					'country' => 'GB',
				]
			)
		);

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '+447911123456', $response->get_data()['mobile_e164'] );

		$countries = $module->handle_get_countries();
		$this->assertSame( 200, $countries->get_status() );
		$this->assertSame( 'IR', $countries->get_data()['default_country'] );
		$this->assertNotEmpty( $countries->get_data()['countries'] );
	}

	public function test_is_user_allowed_otp_login_fails_closed_when_userdata_or_roles_missing(): void {
		Functions\when( 'get_userdata' )->justReturn( false );
		$this->assertFalse( AuthModule::is_user_allowed_otp_login( 55 ) );

		Functions\when( 'get_userdata' )->justReturn( (object) [ 'ID' => 55 ] );
		$this->assertFalse( AuthModule::is_user_allowed_otp_login( 55 ) );
	}

	public function test_handle_verify_otp_syncs_logged_in_cookie_before_creating_rest_nonce(): void {
		if ( ! defined( 'LOGGED_IN_COOKIE' ) ) {
			define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_test' );
		}

		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => hash( 'sha256', 'neora_salt_login|+989123456789|22334' ),
				'attempts'     => 0,
				'requested_at' => time() - 10,
			]
		);
		Functions\expect( 'delete_transient' )->once()->andReturn( true );
		Functions\when( 'get_users' )->justReturn( [ 77 ] );
		Functions\when( 'get_user_meta' )->justReturn( '+989123456789' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'         => 77,
				'user_login' => 'neora_u77',
				'roles'      => [ 'subscriber' ],
			]
		);
		$captured_sync = null;
		Actions\expectAdded( 'set_logged_in_cookie' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$captured_sync ): void {
					$captured_sync = $callback;
				}
			);
		Functions\when( 'wp_set_current_user' )->justReturn( null );
		Functions\when( 'wp_set_auth_cookie' )->alias(
			static function () use ( &$captured_sync ): void {
				if ( is_callable( $captured_sync ) ) {
					$captured_sync( 'user77|exp|fresh_token|hmac' );
				}
			}
		);
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'wp_create_nonce' )->alias(
			static fn(): string => 'rest_nonce:' . ( $_COOKIE[ LOGGED_IN_COOKIE ] ?? '' )
		);

		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$response = ( new AuthModule() )->handle_verify_otp(
			new WP_REST_Request(
				[
					'mobile' => '09123456789',
					'code'   => '22334',
				]
			)
		);
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 'rest_nonce:user77|exp|fresh_token|hmac', $response->get_data()['rest_nonce'] );
	}

	public function test_handle_get_me_requires_auth_and_returns_profile_payload(): void {
		$module    = new AuthModule();
		$logged_in = false;
		$user_id   = 0;

		Functions\when( 'is_user_logged_in' )->alias(
			static function () use ( &$logged_in ): bool {
				return $logged_in;
			}
		);
		Functions\when( 'get_current_user_id' )->alias(
			static function () use ( &$user_id ): int {
				return $user_id;
			}
		);

		$unauth = $module->handle_get_me();
		$this->assertInstanceOf( WP_Error::class, $unauth );
		$this->assertSame( 'neora_auth_unauthenticated', $unauth->get_error_code() );
		$this->assertSame( 401, $unauth->get_error_data()['status'] );

		$logged_in = true;
		$user_id   = 77;
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'           => 77,
				'display_name' => 'Negin',
				'user_email'   => 'negin@example.test',
				'roles'        => [ 'customer' ],
			]
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ): string {
				return match ( $key ) {
					AuthModule::META_MOBILE => '+989123456789',
					'first_name'            => 'Negin',
					'last_name'             => 'Ocean',
					default                 => '',
				};
			}
		);
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'get_avatar_url' )->justReturn( 'https://neorastudio.ir/avatar.jpg' );
		Functions\when( 'wp_logout_url' )->justReturn( 'https://neorastudio.ir/wp-login.php?action=logout' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'me-rest-nonce' );

		$response = $module->handle_get_me();
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 77, $data['user_id'] );
		$this->assertSame( 'Negin', $data['display_name'] );
		$this->assertSame( 'Negin', $data['first_name'] );
		$this->assertSame( 'Ocean', $data['last_name'] );
		$this->assertSame( '+989123456789', $data['mobile_e164'] );
		$this->assertTrue( $data['mobile_verified'] );
		$this->assertSame( [ 'customer' ], $data['roles'] );
		$this->assertSame( 'me-rest-nonce', $data['rest_nonce'] );
	}

	public function test_handle_logout_logs_out_and_returns_fresh_nonce(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 77 );
		Functions\expect( 'wp_logout' )->once();
		Functions\expect( 'wp_set_current_user' )->once()->with( 0 );
		Actions\expectDone( 'neora_auth_user_logged_out' )->once()->with( 77 );
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'guest-rest-nonce' );

		$response = ( new AuthModule() )->handle_logout( new WP_REST_Request() );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertSame( 'guest-rest-nonce', $data['rest_nonce'] );
	}

	public function test_change_mobile_send_checks_uniqueness_and_scopes_otp_to_user(): void {
		$module      = new AuthModule();
		$taken_users = [];

		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 77 );
		Functions\when( 'get_user_meta' )->justReturn( '+989120000001' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'    => 77,
				'roles' => [ 'subscriber' ],
			]
		);
		Functions\when( 'get_users' )->alias(
			static function () use ( &$taken_users ): array {
				return $taken_users;
			}
		);

		$same = $module->handle_change_mobile_send( new WP_REST_Request( [ 'mobile' => '09120000001' ] ) );
		$this->assertInstanceOf( WP_Error::class, $same );
		$this->assertSame( 'neora_auth_same_mobile', $same->get_error_code() );
		$this->assertSame( 400, $same->get_error_data()['status'] );

		$taken_users = [ 99 ];
		$taken       = $module->handle_change_mobile_send( new WP_REST_Request( [ 'mobile' => '09129998877' ] ) );
		$this->assertInstanceOf( WP_Error::class, $taken );
		$this->assertSame( 'neora_auth_mobile_in_use', $taken->get_error_code() );
		$this->assertSame( 409, $taken->get_error_data()['status'] );

		$taken_users   = [];
		$captured_keys = [];
		Functions\when( 'get_option' )->justReturn( [ 'sandbox_mode' => true ] );
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'wp_rand' )->justReturn( 54321 );
		Functions\when( 'set_transient' )->alias(
			static function ( string $key ) use ( &$captured_keys ): bool {
				$captured_keys[] = $key;
				return true;
			}
		);

		$ok = $module->handle_change_mobile_send( new WP_REST_Request( [ 'mobile' => '09129998877' ] ) );
		$this->assertInstanceOf( WP_REST_Response::class, $ok );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertContains( 'neora_otp_' . md5( 'change_mobile_77|+989129998877' ), $captured_keys );
		$this->assertSame( '+989129998877', $ok->get_data()['mobile_e164'] );
		$this->assertSame( 120, $ok->get_data()['cooldown_seconds'] );
	}

	public function test_change_mobile_verify_updates_meta_and_prevents_cross_user_replay(): void {
		$module          = new AuthModule();
		$current_user_id = 88;

		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->alias(
			static function () use ( &$current_user_id ): int {
				return $current_user_id;
			}
		);
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'    => 88,
				'roles' => [ 'subscriber' ],
			]
		);

		// Scoped transient belongs to user 77, so user 88 verifying the same code fails with expired/invalid.
		$user77_key = 'neora_otp_' . md5( 'change_mobile_77|+989129998877' );
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( $user77_key ): mixed {
				if ( $key === $user77_key ) {
					return [
						'code_hash'    => hash( 'sha256', 'neora_salt_change_mobile_77|+989129998877|54321' ),
						'attempts'     => 0,
						'requested_at' => time() - 10,
					];
				}
				return false;
			}
		);

		$cross_user = $module->handle_change_mobile_verify(
			new WP_REST_Request(
				[
					'mobile' => '09129998877',
					'code'   => '54321',
				]
			)
		);
		$this->assertInstanceOf( WP_Error::class, $cross_user );
		$this->assertSame( 'neora_otp_expired', $cross_user->get_error_code() );

		// Now verify as user 77 cleanly.
		$current_user_id = 77;
		Functions\expect( 'delete_transient' )->once()->with( $user77_key )->andReturn( true );
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_user_meta' )->justReturn( '+989120000001' );
		Functions\expect( 'update_user_meta' )
			->once()
			->with( 77, AuthModule::META_MOBILE, '+989129998877' )
			->andReturn( true );
		Actions\expectDone( 'neora_auth_mobile_changed' )
			->once()
			->with( 77, '+989129998877', '+989120000001' );

		$ok = $module->handle_change_mobile_verify(
			new WP_REST_Request(
				[
					'mobile' => '09129998877',
					'code'   => '54321',
				]
			)
		);
		$this->assertInstanceOf( WP_REST_Response::class, $ok );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( '+989129998877', $ok->get_data()['mobile_e164'] );
	}

	public function test_handle_request_otp_forwards_429_when_recipient_quota_exceeded(): void {
		$hourly_key = 'neora_otp_qh_' . md5( 'login|+989123456789' );
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\when( 'get_transient' )->alias(
			static fn( string $key ): mixed => $key === $hourly_key
				? [
					'count'        => 5,
					'window_start' => time() - 120,
				]
				: false
		);

		$module   = new AuthModule();
		$response = $module->handle_request_otp( new WP_REST_Request( [ 'mobile' => '09123456789' ] ) );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'neora_otp_rate_limited', $response->get_error_code() );
		$this->assertSame( 429, $response->get_error_data()['status'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_change_mobile_delegates_atomic_lock_and_step_up_guard(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 77 );
		Functions\when( 'get_user_meta' )->justReturn( '+989120000001' );

		// Privileged account attempting send without current_password fails with 403 step-up error.
		$user_role_admin = true;
		Functions\when( 'user_can' )->alias(
			static function ( int $uid, string $cap ) use ( &$user_role_admin ): bool {
				return $user_role_admin && 77 === $uid && 'manage_options' === $cap;
			}
		);

		$module  = new AuthModule();
		$blocked = $module->handle_change_mobile_send( new WP_REST_Request( [ 'mobile' => '09129998877' ] ) );
		$this->assertInstanceOf( WP_Error::class, $blocked );
		$this->assertSame( 'neora_step_up_required', $blocked->get_error_code() );
		$this->assertSame( 403, $blocked->get_error_data()['status'] );

		// Standard subscriber hits atomic lock contention on verify and receives auth_compat 503 error.
		$user_role_admin = false;
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'    => 77,
				'roles' => [ 'subscriber' ],
			]
		);
		$challenge_key = 'neora_otp_' . md5( 'change_mobile_77|+989129998877' );
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( $challenge_key ): mixed {
				if ( $key === $challenge_key ) {
					return [
						'code_hash'    => hash( 'sha256', 'neora_salt_change_mobile_77|+989129998877|54321' ),
						'attempts'     => 0,
						'requested_at' => time() - 10,
					];
				}
				return false;
			}
		);
		Functions\when( 'delete_transient' )->justReturn( true );
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn( (string) ( time() + 30 ) );
		Functions\when( 'add_option' )->alias(
			static fn( string $key ): bool => ! str_starts_with( $key, 'neora_lock_otp_user_' )
		);
		Functions\when( 'delete_option' )->justReturn( true );

		$busy = $module->handle_change_mobile_verify(
			new WP_REST_Request(
				[
					'mobile' => '09129998877',
					'code'   => '54321',
				]
			)
		);
		$this->assertInstanceOf( WP_Error::class, $busy );
		$this->assertSame( 'neora_auth_busy', $busy->get_error_code() );
		$this->assertSame( 503, $busy->get_error_data()['status'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_handle_verify_otp_defers_mobile_sync_and_blocks_mixed_roles_and_stale_external_hijack(): void {
		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => hash( 'sha256', 'neora_salt_login|+989123456789|55443' ),
				'attempts'     => 0,
				'requested_at' => time() - 10,
			]
		);
		Functions\when( 'delete_transient' )->justReturn( true );
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_user_by' )->justReturn( false );

		// 1. Mixed-role user or user holding manage_neora_tickets cap is blocked and NEVER has meta overwritten.
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_auth_find_user_id' === $hook ) {
					return 91;
				}
				return $value;
			}
		);
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'         => 91,
				'user_login' => 'staff91',
				'roles'      => [ 'subscriber', 'support_agent' ],
			]
		);
		Functions\expect( 'update_user_meta' )->never();

		$module      = new AuthModule();
		$mixed_block = $module->handle_verify_otp(
			new WP_REST_Request(
				[
					'mobile' => '09123456789',
					'code'   => '55443',
				]
			)
		);
		$this->assertInstanceOf( WP_Error::class, $mixed_block );
		$this->assertSame( 'neora_auth_role_not_allowed', $mixed_block->get_error_code() );
		$this->assertSame( 403, $mixed_block->get_error_data()['status'] );

		// Subscriber role holding dedicated manage_neora_tickets capability is also denied.
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'         => 91,
				'user_login' => 'staff91',
				'roles'      => [ 'subscriber' ],
			]
		);
		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 91 === $uid && 'manage_neora_tickets' === $cap
		);
		$this->assertFalse( AuthModule::is_user_allowed_otp_login( 91 ) );

		// 2. External filter match for subscriber already holding a DIFFERENT verified _neora_mobile is rejected.
		Functions\when( 'get_user_meta' )->justReturn( '+989120000001' );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_auth_find_user_id' === $hook ) {
					return 77;
				}
				if ( 'neora_auth_allow_registration' === $hook ) {
					return false;
				}
				return $value;
			}
		);
		$stale_reject = $module->handle_verify_otp(
			new WP_REST_Request(
				[
					'mobile' => '09123456789',
					'code'   => '55443',
				]
			)
		);
		$this->assertInstanceOf( WP_Error::class, $stale_reject );
		$this->assertSame( 'neora_auth_registration_disabled', $stale_reject->get_error_code() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_redirect_urls_are_validated_against_open_redirects_and_registration_can_be_disabled(): void {
		Functions\stubEscapeFunctions();
		Functions\when( 'sanitize_html_class' )->alias(
			static fn( string $cls ): string => preg_replace( '/[^A-Za-z0-9_-]/', '', $cls ) ?? ''
		);
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );

		$this->assertSame( '', AuthModule::sanitize_redirect_url( 'https://evil.example/phish', '' ) );
		$this->assertSame( '', AuthModule::sanitize_redirect_url( '//evil.example/phish', '' ) );
		$this->assertSame( '', AuthModule::sanitize_redirect_url( '/\\evil.example/phish', '' ) );
		$this->assertSame( '', AuthModule::sanitize_redirect_url( 'javascript:alert(1)', '' ) );
		$this->assertSame( '/account/', AuthModule::sanitize_redirect_url( '/account/', '' ) );
		$this->assertSame( 'https://neorastudio.ir/account/', AuthModule::sanitize_redirect_url( 'https://neorastudio.ir/account/', '' ) );

		// Malicious redirect attribute in [neora_auth] is stripped from rendered markup.
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );
		Functions\when( 'rest_url' )->justReturn( 'https://neorastudio.ir/wp-json/' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'nonce-b1' );

		$module = new AuthModule();
		$html   = $module->render_auth_surface(
			[
				'mode'     => 'card',
				'redirect' => 'https://evil.example/phish',
			]
		);
		$this->assertStringNotContainsString( 'data-neora-redirect', $html );

		// Filter-injected off-site neora_auth_login_redirect falls back safely to home_url().
		Functions\when( 'get_transient' )->justReturn(
			[
				'code_hash'    => hash( 'sha256', 'neora_salt_login|+989123456789|11223' ),
				'attempts'     => 0,
				'requested_at' => time() - 10,
			]
		);
		Functions\when( 'delete_transient' )->justReturn( true );
		Functions\when( 'get_users' )->justReturn( [ 77 ] );
		Functions\when( 'get_user_meta' )->justReturn( '+989123456789' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'         => 77,
				'user_login' => 'neora_u77',
				'roles'      => [ 'subscriber' ],
			]
		);
		Functions\when( 'wp_set_current_user' )->justReturn( null );
		Functions\when( 'wp_set_auth_cookie' )->justReturn( null );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_auth_login_redirect' === $hook ) {
					return 'https://evil.example/steal';
				}
				return $value;
			}
		);

		$ok = $module->handle_verify_otp(
			new WP_REST_Request(
				[
					'mobile' => '09123456789',
					'code'   => '11223',
				]
			)
		);
		$this->assertInstanceOf( WP_REST_Response::class, $ok );
		$this->assertSame( 'https://neorastudio.ir/', $ok->get_data()['redirect_url'] );

		// Registration disabled via neora_auth_allow_registration blocks new user creation cleanly.
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_user_by' )->justReturn( false );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_auth_allow_registration' === $hook ) {
					return false;
				}
				return $value;
			}
		);
		$reg_blocked = $module->handle_verify_otp(
			new WP_REST_Request(
				[
					'mobile' => '09123456789',
					'code'   => '11223',
				]
			)
		);
		$this->assertInstanceOf( WP_Error::class, $reg_blocked );
		$this->assertSame( 'neora_auth_registration_disabled', $reg_blocked->get_error_code() );
		$this->assertSame( 403, $reg_blocked->get_error_data()['status'] );
	}

	public function test_ipv6_rate_limit_keys_normalize_to_64_subnet(): void {
		$this->assertSame(
			AuthModule::normalize_rate_limit_ip( '2001:db8:abcd:12::1' ),
			AuthModule::normalize_rate_limit_ip( '2001:db8:abcd:12:ffff:ffff:ffff:9999' )
		);

		$store = [];
		Functions\when( 'get_option' )->justReturn(
			[
				'sandbox_mode' => true,
				'pattern_code' => '11111',
			]
		);
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( &$store ): mixed {
				return $store[ $key ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			static function ( string $key, mixed $val ) use ( &$store ): bool {
				$store[ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_auth_ip_rate_limit_max' === $hook ) {
					return 1;
				}
				return $value;
			}
		);

		$module                 = new AuthModule();
		$_SERVER['REMOTE_ADDR'] = '2001:db8:abcd:0012::1';
		$first                  = $module->handle_request_otp( new WP_REST_Request( [ 'mobile' => '09123456789' ] ) );
		$this->assertInstanceOf( WP_REST_Response::class, $first );

		// Rotating the host suffix inside the same IPv6 /64 hits the shared rate limit.
		$_SERVER['REMOTE_ADDR'] = '2001:db8:abcd:0012::dead:beef';
		$second                 = $module->handle_request_otp( new WP_REST_Request( [ 'mobile' => '09129998877' ] ) );
		$this->assertInstanceOf( WP_Error::class, $second );
		$this->assertSame( 'neora_auth_rate_limited', $second->get_error_code() );
		$this->assertSame( 429, $second->get_error_data()['status'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_trusted_proxy_ip_resolution_ignores_spoofed_headers_and_scrubs_me_payload(): void {
		try {
			// 1. Without configured trusted proxies, spoofed XFF / CF headers are completely ignored.
			$_SERVER['REMOTE_ADDR']           = '198.51.100.77';
			$_SERVER['HTTP_X_FORWARDED_FOR']  = '203.0.113.10';
			$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.20';

			$this->assertSame( '198.51.100.77', AuthModule::resolve_client_ip() );

			// 2. When REMOTE_ADDR matches a trusted CIDR proxy, right-to-left hop walk stops at first non-proxy peer.
			Functions\when( 'apply_filters' )->alias(
				static function ( string $hook, mixed $value ): mixed {
					if ( 'neora_auth_trusted_proxies' === $hook ) {
						return [ '10.0.0.0/8', '172.16.0.10' ];
					}
					if ( 'neora_auth_trusted_proxy_headers' === $hook ) {
						return [ 'HTTP_X_FORWARDED_FOR' ];
					}
					return $value;
				}
			);

			$_SERVER['REMOTE_ADDR']          = '10.12.34.56';
			$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.99, 203.0.113.45:8443, 172.16.0.10';
			$this->assertSame( '203.0.113.45', AuthModule::resolve_client_ip() );

			// Malformed hop aborts proxy header parsing safely and falls back to REMOTE_ADDR.
			$_SERVER['HTTP_X_FORWARDED_FOR'] = 'not-an-ip, 172.16.0.10';
			$this->assertSame( '10.12.34.56', AuthModule::resolve_client_ip() );
		} finally {
			unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_REAL_IP'] );
		}

		// 3. handle_get_me() rejects mismatched user object ID and strips sensitive keys from filtered payload.
		$module = new AuthModule();
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 77 );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID' => 999,
			]
		);

		$mismatch = $module->handle_get_me();
		$this->assertInstanceOf( WP_Error::class, $mismatch );
		$this->assertSame( 'neora_auth_user_not_found', $mismatch->get_error_code() );
		$this->assertSame( 404, $mismatch->get_error_data()['status'] );

		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'           => 77,
				'display_name' => 'Negin',
				'user_email'   => 'negin@example.test',
				'roles'        => [ 'customer' ],
			]
		);
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'get_avatar_url' )->justReturn( 'https://neorastudio.ir/avatar.jpg' );
		Functions\when( 'wp_logout_url' )->justReturn( 'https://neorastudio.ir/wp-login.php?action=logout' );
		Functions\when( 'wp_create_nonce' )->justReturn( 'me-nonce-b2' );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_auth_me_payload' === $hook && is_array( $value ) ) {
					$value['user_pass']           = '$P$BLeaked';
					$value['user_activation_key'] = 'secret-act-key';
					$value['session_tokens']      = [ 'tok' => [] ];
					$value['code_hash']           = 'otp-hash';
				}
				return $value;
			}
		);

		$me = $module->handle_get_me();
		$this->assertInstanceOf( WP_REST_Response::class, $me );
		$data = $me->get_data();
		$this->assertArrayNotHasKey( 'user_pass', $data );
		$this->assertArrayNotHasKey( 'user_activation_key', $data );
		$this->assertArrayNotHasKey( 'session_tokens', $data );
		$this->assertArrayNotHasKey( 'code_hash', $data );
	}
}