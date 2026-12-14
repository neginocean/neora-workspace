<?php
/**
 * Integration tests for Glassmorphism SMS Auth UI & Complete User Account System.
 *
 * @package NeoraStudio\NeoraCore\Tests\Integration
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Modules\Account\AccountService;
use NeoraStudio\NeoraCore\Modules\Account\CommerceAccountService;
use NeoraStudio\NeoraCore\Modules\Account\SupportTicketService;
use NeoraStudio\NeoraCore\Modules\Account\UserPanelModule;
use NeoraStudio\NeoraCore\Modules\Auth\AuthModule;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'NEORA_CORE_VERSION' ) ) {
	define( 'NEORA_CORE_VERSION', '0.1.0' );
}
if ( ! defined( 'NEORA_CORE_URL' ) ) {
	define( 'NEORA_CORE_URL', 'https://example.test/wp-content/plugins/neora-core/' );
}

final class Phase2AuthAndAccountTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'sanitize_html_class' )->alias(
			static fn( string $cls ): string => preg_replace( '/[^A-Za-z0-9_-]/', '', $cls ) ?? ''
		);
		Functions\when( 'sanitize_text_field' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		Functions\when( 'sanitize_email' )->alias(
			static fn( string $email ): string => trim( $email )
		);
		Functions\when( 'rest_url' )->alias(
			static fn( string $path = '' ): string => 'https://example.test/wp-json/' . ltrim( $path, '/' )
		);
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'wp_create_nonce' )->justReturn( 'nonce-phase2' );
		Functions\when( 'error_log' )->justReturn( true );
	}

	protected function tearDown(): void {
		$_GET = [];
		$prop = new \ReflectionProperty( Bootstrap::class, 'app' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_user_panel_module_is_registered_and_registers_account_rest_routes(): void {
		$app = Bootstrap::create_application();
		$this->assertTrue( $app->module_manager()->has( UserPanelModule::KEY ) );

		/** @var UserPanelModule $module */
		$module = $app->module_manager()->get( UserPanelModule::KEY );
		$this->assertSame( 'neora/account', $module->get_key() );
		$this->assertTrue( $module->is_default_enabled() );
		$this->assertFalse( $module->is_core() );
		$this->assertFalse( $module->has_rewrite_rules() );
		$this->assertSame( [], $module->get_missing_dependencies() );

		Functions\expect( 'register_rest_route' )->times( 28 )->andReturn( true );
		$module->register_rest_routes();
	}

	public function test_account_rest_permission_rejects_guests_and_allows_authenticated_users(): void {
		$module = new UserPanelModule();

		Functions\when( 'is_user_logged_in' )->justReturn( false );
		$guest_res = $module->check_logged_in_permission();
		$this->assertInstanceOf( WP_Error::class, $guest_res );
		$this->assertSame( 'neora_account_unauthorized', $guest_res->get_error_code() );

		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$this->assertTrue( $module->check_logged_in_permission() );
	}

	public function test_handle_get_profile_returns_sanitized_user_and_mobile(): void {
		Functions\when( 'get_current_user_id' )->justReturn( 17 );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'           => 17,
				'user_login'   => 'neora_abc123',
				'display_name' => 'Sara Ahmadi',
				'first_name'   => 'Sara',
				'last_name'    => 'Ahmadi',
				'user_email'   => 'sara@example.test',
				'roles'        => [ 'subscriber' ],
			]
		);
		Functions\when( 'get_user_meta' )->alias(
			static fn( int $uid, string $key ): string => AuthModule::META_MOBILE === $key ? '+989123456789' : ''
		);

		$module   = new UserPanelModule();
		$response = $module->handle_get_profile();

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertSame( 'Sara Ahmadi', $data['profile']['display_name'] );
		$this->assertSame( '+989123456789', $data['profile']['mobile_e164'] );
		$this->assertSame( '09123456789', $data['profile']['mobile_local'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_handle_update_profile_validates_email_conflict_and_updates_user(): void {
		$stored_meta = [
			AccountService::META_MOBILE_E164          => '+989120001122',
			AccountService::META_PASSWORD_INITIALIZED => '1',
		];
		$sent_mail   = [];

		Functions\when( 'get_current_user_id' )->justReturn( 22 );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'           => 22,
				'user_login'   => 'neora_user22',
				'display_name' => 'Old Name',
				'first_name'   => 'Old',
				'last_name'    => 'Name',
				'user_email'   => 'old@example.test',
				'user_pass'    => '$P$BValidUser22Hash',
				'roles'        => [ 'subscriber' ],
			]
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$stored_meta ): mixed {
				return $stored_meta[ $key ] ?? '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			static function ( int $uid, string $key, mixed $val ) use ( &$stored_meta ): bool {
				$stored_meta[ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$stored_meta ): bool {
				unset( $stored_meta[ $key ] );
				return true;
			}
		);
		Functions\when( 'is_email' )->alias(
			static fn( string $email ): bool => false !== filter_var( $email, FILTER_VALIDATE_EMAIL )
		);
		Functions\when( 'wp_rand' )->justReturn( 654321 );
		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
		Functions\when( 'wp_mail' )->alias(
			static function ( string $to, string $subject, string $body ) use ( &$sent_mail ): bool {
				$sent_mail = [ 'to' => $to, 'subject' => $subject, 'body' => $body ];
				return true;
			}
		);

		$module = new UserPanelModule();

		$bad_email = $module->handle_update_profile(
			new WP_REST_Request( [ 'user_email' => 'not-an-email' ] )
		);
		$this->assertInstanceOf( WP_Error::class, $bad_email );
		$this->assertSame( 'neora_account_invalid_email', $bad_email->get_error_code() );

		Functions\when( 'email_exists' )->justReturn( 99 );
		$conflict = $module->handle_update_profile(
			new WP_REST_Request( [ 'user_email' => 'taken@example.test' ] )
		);
		$this->assertInstanceOf( WP_Error::class, $conflict );
		$this->assertSame( 'neora_account_email_exists', $conflict->get_error_code() );

		Functions\when( 'email_exists' )->justReturn( 22 );
		Functions\when( 'wp_check_password' )->alias(
			static fn( string $pw, string $hash ): bool => 'RightPass!22' === $pw && '$P$BValidUser22Hash' === $hash
		);

		// Missing or wrong current_password cannot initiate an email change.
		$no_stepup = $module->handle_update_profile(
			new WP_REST_Request( [ 'user_email' => 'negin@example.test' ] )
		);
		$this->assertInstanceOf( WP_Error::class, $no_stepup );
		$this->assertSame( 'neora_step_up_required', $no_stepup->get_error_code() );
		$this->assertSame( 403, $no_stepup->get_error_data()['status'] );

		$bad_pw = $module->handle_update_profile(
			new WP_REST_Request(
				[
					'user_email'       => 'negin@example.test',
					'current_password' => 'WrongPass!',
				]
			)
		);
		$this->assertInstanceOf( WP_Error::class, $bad_pw );
		$this->assertSame( 'neora_password_incorrect', $bad_pw->get_error_code() );
		$this->assertSame( 403, $bad_pw->get_error_data()['status'] );

		// Valid step-up saves profile names WITHOUT immediately overwriting user_email, and sends verification code.
		Functions\expect( 'wp_update_user' )->once()->with(
			\Mockery::on(
				static fn( array $args ): bool => 22 === $args['ID']
					&& 'Negin' === $args['first_name']
					&& 'Rezaei' === $args['last_name']
					&& 'Negin Rezaei' === $args['display_name']
					&& ! array_key_exists( 'user_email', $args )
			)
		)->andReturn( 22 );
		Actions\expectDone( 'neora_account_profile_updated' )->once()->with( 22, \Mockery::type( 'array' ) );

		$ok = $module->handle_update_profile(
			new WP_REST_Request(
				[
					'first_name'       => '<b>Negin</b>',
					'last_name'        => 'Rezaei',
					'display_name'     => '',
					'user_email'       => 'negin@example.test',
					'current_password' => 'RightPass!22',
				]
			)
		);
		$this->assertInstanceOf( WP_REST_Response::class, $ok );
		$this->assertSame( 200, $ok->get_status() );
		$data = $ok->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertTrue( $data['email_pending'] );
		$this->assertSame( 'negin@example.test', $data['pending_email'] );
		$this->assertSame( 'Negin Rezaei', $data['profile']['display_name'] );
		$this->assertSame( 'old@example.test', $data['profile']['user_email'] );
		$this->assertSame( 'negin@example.test', $sent_mail['to'] ?? '' );
		$this->assertStringContainsString( '654321', $sent_mail['body'] ?? '' );
		$this->assertNotSame( '654321', $stored_meta[ AccountService::META_PENDING_EMAIL ]['code_hash'] ?? '' );

		// Confirming with the 6-digit code verifies ownership and commits `user_email` ('confirm_pending_email_flow_verified').
		Functions\expect( 'wp_update_user' )->once()->with(
			[
				'ID'         => 22,
				'user_email' => 'negin@example.test',
			]
		)->andReturn( 22 );
		$confirmed = $module->handle_email_confirm( new WP_REST_Request( [ 'code' => '۶۵۴۳۲۱' ] ) );
		$this->assertInstanceOf( WP_REST_Response::class, $confirmed );
		$this->assertSame( 200, $confirmed->get_status() );
		$this->assertSame( 'negin@example.test', $confirmed->get_data()['user_email'] );
		$this->assertArrayNotHasKey( AccountService::META_PENDING_EMAIL, $stored_meta );
	}

	public function test_mobile_change_otp_send_rejects_duplicate_and_validates_format(): void {
		$service = new AccountService();

		Functions\when( 'get_user_meta' )->justReturn( '+989121112233' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'    => 10,
				'roles' => [ 'subscriber' ],
			]
		);

		$invalid = $service->send_mobile_change_otp( 10, '123', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $invalid );
		$this->assertSame( 'neora_mobile_invalid', $invalid->get_error_code() );

		$same = $service->send_mobile_change_otp( 10, '09121112233', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $same );
		$this->assertSame( 'neora_mobile_unchanged', $same->get_error_code() );

		Functions\when( 'get_users' )->justReturn( [ 99 ] );
		$taken = $service->send_mobile_change_otp( 10, '09129998877', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $taken );
		$this->assertSame( 'neora_mobile_in_use', $taken->get_error_code() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_security_password_change_and_personal_data_export(): void {
		$service = new AccountService();
		$user    = (object) [
			'ID'         => 15,
			'user_login' => 'neora_15',
			'user_email' => 'member15@example.test',
			'user_pass'  => 'hashed-old',
		];

		$short = $service->change_password( 15, $user, 'oldpass1', '1234', '1234' );
		$this->assertInstanceOf( WP_Error::class, $short );
		$this->assertSame( 'neora_password_too_short', $short->get_error_code() );

		$mismatch = $service->change_password( 15, $user, 'oldpass1', 'StrongPass123!', 'OtherPass123!' );
		$this->assertInstanceOf( WP_Error::class, $mismatch );
		$this->assertSame( 'neora_password_mismatch', $mismatch->get_error_code() );

		Functions\when( 'wp_check_password' )->justReturn( true );
		Functions\expect( 'wp_set_password' )->once()->with( 'StrongPass123!', 15 );
		Functions\when( 'wp_set_auth_cookie' )->justReturn( true );
		Functions\when( 'get_user_meta' )->justReturn( [] );
		Functions\when( 'update_user_meta' )->justReturn( true );

		$changed = $service->change_password( 15, $user, 'oldpass1', 'StrongPass123!', 'StrongPass123!' );
		$this->assertTrue( $changed );

		$exported = $service->export_personal_data( 15, $user );
		$this->assertArrayHasKey( 'export_payload', $exported );
		$this->assertSame( 'member15@example.test', $exported['export_payload']['profile']['user_email'] );
	}

	public function test_conditional_sections_hide_unavailable_commerce_addresses_and_services_by_default(): void {
		$module = new UserPanelModule();
		Functions\when( 'get_user_meta' )->justReturn( [] );

		$corporate_tabs = $module->get_tabs( 5 );
		$this->assertArrayHasKey( 'dashboard', $corporate_tabs );
		$this->assertArrayHasKey( 'profile', $corporate_tabs );
		$this->assertArrayHasKey( 'security', $corporate_tabs );
		$this->assertArrayHasKey( 'notifications', $corporate_tabs );
		$this->assertArrayHasKey( 'support', $corporate_tabs );
		$this->assertArrayHasKey( 'settings', $corporate_tabs );
		$this->assertArrayNotHasKey( 'orders', $corporate_tabs );
		$this->assertArrayNotHasKey( 'addresses', $corporate_tabs );
		$this->assertArrayNotHasKey( 'services', $corporate_tabs );

		Filters\expectApplied( 'neora_account_addresses_enabled' )->once()->andReturn( true );
		Filters\expectApplied( 'neora_account_services_enabled' )->once()->andReturn( true );

		$lms_tabs = $module->get_tabs( 5 );
		$this->assertArrayHasKey( 'addresses', $lms_tabs );
		$this->assertArrayHasKey( 'services', $lms_tabs );
	}

	public function test_address_crud_validates_type_and_persists_user_meta(): void {
		$commerce = new CommerceAccountService();

		$bad = $commerce->save_address( 12, 'warehouse', [] );
		$this->assertInstanceOf( WP_Error::class, $bad );
		$this->assertSame( 'neora_address_type_invalid', $bad->get_error_code() );

		$stored = [];
		Functions\when( 'update_user_meta' )->alias(
			static function ( int $uid, string $key, mixed $val ) use ( &$stored ): bool {
				$stored[ $uid . ':' . $key ] = $val;
				return true;
			}
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$stored ): mixed {
				return $stored[ $uid . ':' . $key ] ?? '';
			}
		);

		$saved = $commerce->save_address(
			12,
			'billing',
			[
				'first_name' => '<b>Sara</b>',
				'city'       => 'Tehran',
				'address_1'  => 'Valiasr St',
				'postcode'   => '1967744111',
				'email'      => 'sara@example.test',
			]
		);

		$this->assertIsArray( $saved );
		$this->assertSame( 'Sara', $saved['first_name'] );
		$this->assertSame( 'Tehran', $saved['city'] );
		$all = $commerce->get_addresses( 12 );
		$this->assertSame( '1967744111', $all['billing']['postcode'] );
	}

	public function test_notifications_mark_read_and_communication_preferences(): void {
		$store = [
			'30:' . AccountService::META_NOTIFICATIONS => [
				[ 'id' => 'n1', 'title' => 'Alert 1', 'message' => 'M1', 'category' => 'security', 'read' => false, 'created_at' => '2026-01-01 10:00' ],
				[ 'id' => 'n2', 'title' => 'Alert 2', 'message' => 'M2', 'category' => 'system', 'read' => false, 'created_at' => '2026-01-01 11:00' ],
			],
		];

		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$store ): mixed {
				return $store[ $uid . ':' . $key ] ?? [];
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			static function ( int $uid, string $key, mixed $val ) use ( &$store ): bool {
				$store[ $uid . ':' . $key ] = $val;
				return true;
			}
		);

		$service = new AccountService();
		$this->assertSame( 2, $service->get_unread_notifications_count( 30 ) );
		$this->assertSame( 1, $service->mark_notifications_read( 30, 'n1' ) );
		$this->assertSame( 1, $service->get_unread_notifications_count( 30 ) );
		$this->assertSame( 0, $service->mark_notifications_read( 30, '' ) );
		$this->assertSame( 0, $service->get_unread_notifications_count( 30 ) );

		$prefs = $service->save_notification_preferences(
			30,
			[
				'sms_security'  => true,
				'sms_orders'    => false,
				'email_updates' => true,
				'email_digest'  => true,
			]
		);
		$this->assertTrue( $prefs['sms_security'] );
		$this->assertFalse( $prefs['sms_orders'] );
		$this->assertTrue( $prefs['email_digest'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_support_ticket_crud_and_strict_ownership_checks(): void {
		Functions\when( 'sanitize_textarea_field' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		$tickets = new SupportTicketService();

		$empty = $tickets->create_ticket( 8, '', '' );
		$this->assertInstanceOf( WP_Error::class, $empty );
		$this->assertSame( 'neora_ticket_fields_required', $empty->get_error_code() );

		$post_obj = (object) [
			'ID'           => 501,
			'post_type'    => SupportTicketService::POST_TYPE,
			'post_author'  => 8,
			'post_title'   => 'Invoice question',
			'post_content' => 'Need PDF copy',
			'post_date'    => '2026-02-01 12:00:00',
		];

		Functions\when( 'wp_insert_post' )->justReturn( 501 );
		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\when( 'get_post_meta' )->justReturn( '' );
		Functions\when( 'get_post' )->justReturn( $post_obj );
		Functions\when( 'get_userdata' )->justReturn( (object) [ 'ID' => 8, 'display_name' => 'Reza' ] );
		Functions\when( 'get_comments' )->justReturn( [] );

		$created = $tickets->create_ticket( 8, 'Invoice question', 'Need PDF copy', 'billing', 'high' );
		$this->assertIsArray( $created );
		$this->assertSame( 501, $created['id'] );

		// Another non-admin user must be denied access.
		Functions\when( 'user_can' )->justReturn( false );
		$forbidden = $tickets->get_ticket_detail( 99, 501 );
		$this->assertInstanceOf( WP_Error::class, $forbidden );
		$this->assertSame( 'neora_ticket_forbidden', $forbidden->get_error_code() );

		// Owner can reply and close ticket.
		Functions\when( 'wp_insert_comment' )->justReturn( 77 );
		$replied = $tickets->add_reply( 8, 501, 'Thanks, attached details.' );
		$this->assertIsArray( $replied );

		$closed = $tickets->update_status( 8, 501, 'closed' );
		$this->assertIsArray( $closed );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_account_settings_and_deletion_protection_for_admins(): void {
		$service = new AccountService();
		$user    = (object) [
			'ID'         => 11,
			'user_email' => 'user11@example.test',
		];

		Functions\when( 'update_user_meta' )->justReturn( true );
		Functions\when( 'get_user_meta' )->justReturn( [] );

		$saved = $service->save_account_settings( 11, 'fa_IR', 'dark' );
		$this->assertSame( 'fa_IR', $saved['locale'] );
		$this->assertSame( 'dark', $saved['theme'] );

		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 1 === $uid && 'manage_options' === $cap
		);

		$admin_blocked = $service->request_account_deletion( 1, $user, 'DELETE' );
		$this->assertInstanceOf( WP_Error::class, $admin_blocked );
		$this->assertSame( 'neora_delete_admin_blocked', $admin_blocked->get_error_code() );

		$bad_confirm = $service->request_account_deletion( 11, $user, 'yes' );
		$this->assertInstanceOf( WP_Error::class, $bad_confirm );
		$this->assertSame( 'neora_delete_confirmation_invalid', $bad_confirm->get_error_code() );

		Actions\expectDone( 'neora_account_deletion_requested' )->once()->with( 11, \Mockery::type( 'array' ) );
		$member_ok = $service->request_account_deletion( 11, $user, 'DELETE', 'No longer needed' );
		$this->assertIsArray( $member_ok );
		$this->assertSame( 'pending', $member_ok['request']['status'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_auth_surface_renders_glass_otp_steps_and_modal_mode_and_enqueues_assets(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'is_rtl' )->justReturn( true );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );

		$card_html = neora_render_auth_form(
			[
				'mode'     => 'card',
				'redirect' => 'https://example.test/account/',
			]
		);

		$this->assertStringContainsString( 'dir="rtl"', $card_html );
		$this->assertStringContainsString( 'data-neora-surface="auth"', $card_html );
		$this->assertStringContainsString( 'data-neora-auth="1"', $card_html );
		$this->assertStringContainsString( 'data-neora-auth-step="phone"', $card_html );
		$this->assertStringContainsString( 'data-neora-auth-step="otp"', $card_html );
		$this->assertStringContainsString( 'class="neora-ui-phone-group" dir="ltr"', $card_html );
		$this->assertSame( 5, substr_count( $card_html, 'class="neora-ui-otp-digit"' ) );

		$modal_html = neora_render_auth_modal(
			[
				'id'            => 'header-login',
				'trigger_label' => 'Login via SMS',
			]
		);
		$this->assertStringContainsString( 'data-neora-modal-open="#header-login"', $modal_html );
		$this->assertStringContainsString( 'id="header-login"', $modal_html );
		$this->assertStringContainsString( 'class="neora-ui-modal"', $modal_html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_user_panel_renders_rtl_shell_core_sections_and_supports_extensible_tabs(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'is_rtl' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 7 );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'           => 7,
				'user_login'   => 'neora_user7',
				'display_name' => 'Ali Karimi',
				'first_name'   => 'Ali',
				'last_name'    => 'Karimi',
				'user_email'   => 'ali@example.test',
				'roles'        => [ 'subscriber' ],
			]
		);
		Functions\when( 'get_user_meta' )->alias(
			static fn( int $uid, string $key ): mixed => AuthModule::META_MOBILE === $key ? '+989123456789' : ''
		);
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/account/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( $val )
		);
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/wp-login.php?action=logout' );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );

		Filters\expectApplied( 'neora_account_tabs' )
			->once()
			->andReturnUsing(
				static function ( array $tabs ): array {
					$tabs['projects'] = [
						'label'   => 'Projects',
						'badge'   => '3',
						'content' => '<p class="custom-projects">Custom tab body</p>',
					];
					return $tabs;
				}
			);

		$_GET['neora_tab'] = 'projects';
		$html = neora_render_account_panel();

		$this->assertStringContainsString( 'dir="rtl"', $html );
		$this->assertStringContainsString( 'data-neora-surface="account"', $html );
		$this->assertStringContainsString( 'class="neora-ui-shell"', $html );
		$this->assertStringContainsString( 'Ali Karimi', $html );
		$this->assertStringContainsString( '09123456789', $html );
		$this->assertStringContainsString( 'Dashboard', $html );
		$this->assertStringContainsString( 'Security &amp; Privacy', $html );
		$this->assertStringContainsString( 'Support', $html );
		$this->assertStringContainsString( 'Account Settings', $html );
		$this->assertStringContainsString( 'Projects', $html );
		$this->assertStringContainsString( 'Custom tab body', $html );
		$this->assertStringContainsString( 'Sign Out', $html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_user_panel_renders_sms_auth_card_for_guests(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );

		$html = neora_render_account_panel();
		$this->assertStringContainsString( 'data-neora-auth="1"', $html );
		$this->assertStringContainsString( 'data-neora-auth-step="phone"', $html );
	}

	public function test_phase2_assets_enforce_scoped_logical_css_and_rest_bindings(): void {
		$css_path = dirname( __DIR__, 2 ) . '/assets/frontend/neora-auth-account.css';
		$js_path  = dirname( __DIR__, 2 ) . '/assets/frontend/neora-auth-account.js';
		$this->assertFileExists( $css_path );
		$this->assertFileExists( $js_path );

		$css = (string) file_get_contents( $css_path );
		$this->assertStringContainsString( '.neora-auth-wrap', $css );
		$this->assertStringContainsString( '.neora-account-wrap', $css );
		$this->assertStringContainsString( '.neora-account-stats', $css );
		$this->assertStringContainsString( '.neora-account-order', $css );
		$this->assertStringContainsString( '.neora-ui [hidden]', $css );
		$this->assertStringContainsString( 'padding-inline:', $css );
		$this->assertStringContainsString( 'margin-block-end:', $css );
		$this->assertStringContainsString( '.neora-ticket-thread', $css );
		$this->assertStringContainsString( '.neora-invoice-box', $css );

		$js = (string) file_get_contents( $js_path );
		$this->assertStringContainsString( 'window.NeoraAuthAccount', $js );
		$this->assertStringContainsString( 'neora:otp-complete', $js );
		$this->assertStringContainsString( 'neora:auth-success', $js );
		$this->assertStringContainsString( 'mobileSendOtpUrl', $js );
		$this->assertStringContainsString( 'avatarRemoveUrl', $js );
		$this->assertStringContainsString( 'ticketsBaseUrl', $js );
	}

	public function test_avatar_validation_and_removal_cleanly_manage_user_meta(): void {
		$service = new AccountService();

		$too_large_ini = $service->update_avatar(
			44,
			[
				'name'  => 'avatar.png',
				'size'  => 0,
				'error' => UPLOAD_ERR_INI_SIZE,
			]
		);
		$this->assertInstanceOf( WP_Error::class, $too_large_ini );
		$this->assertSame( 'neora_avatar_too_large', $too_large_ini->get_error_code() );

		$oversized = $service->update_avatar(
			44,
			[
				'name'  => 'avatar.jpg',
				'size'  => 5 * 1024 * 1024,
				'error' => UPLOAD_ERR_OK,
			]
		);
		$this->assertInstanceOf( WP_Error::class, $oversized );
		$this->assertSame( 'neora_avatar_too_large', $oversized->get_error_code() );

		$bad_ext = $service->update_avatar(
			44,
			[
				'name'     => 'avatar.svg',
				'size'     => 1024,
				'error'    => UPLOAD_ERR_OK,
				'tmp_name' => '',
			]
		);
		$this->assertInstanceOf( WP_Error::class, $bad_ext );
		$this->assertSame( 'neora_avatar_invalid_type', $bad_ext->get_error_code() );

		Functions\when( 'delete_user_meta' )->justReturn( true );
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'update_user_meta' )->justReturn( true );
		Functions\when( 'get_avatar_url' )->justReturn( '' );

		$removed = $service->remove_avatar( 44, (object) [ 'ID' => 44, 'user_email' => 'a@example.test' ] );
		$this->assertSame( '', $removed['avatar_url'] );
		$this->assertFalse( $service->has_custom_avatar( 44 ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_mobile_change_send_scopes_otp_checks_local_format_and_rate_limits(): void {
		$captured_keys    = [];
		$captured_queries = [];
		$transients       = [];

		Functions\when( 'get_option' )->justReturn( [ 'sandbox_mode' => true ] );
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
		Functions\when( 'wp_rand' )->justReturn( 54321 );
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'    => 10,
				'roles' => [ 'subscriber' ],
			]
		);
		Functions\when( 'get_users' )->alias(
			static function ( array $args ) use ( &$captured_queries ): array {
				$captured_queries[] = $args;
				return [];
			}
		);
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( &$transients ): mixed {
				return $transients[ $key ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			static function ( string $key, mixed $value ) use ( &$transients, &$captured_keys ): bool {
				$transients[ $key ] = $value;
				$captured_keys[]    = $key;
				return true;
			}
		);

		$service = new AccountService();
		$res     = $service->send_mobile_change_otp( 10, '09129998877', 'IR' );

		$this->assertIsArray( $res );
		$this->assertSame( '+989129998877', $res['e164'] );
		$this->assertNotEmpty( $captured_queries );
		$this->assertSame(
			[ '+989129998877', '09129998877' ],
			$captured_queries[0]['meta_query'][0]['value'] ?? []
		);
		$this->assertContains( 'neora_otp_' . md5( 'change_mobile_10|+989129998877' ), $captured_keys );
		$this->assertNotContains( 'neora_otp_' . md5( 'change_mobile|+989129998877' ), $captured_keys );

		// Exhaust per-user mobile-change send limit directly and verify 429 block.
		$user_limit_key = 'neora_otp_user_change_send_' . md5( '10' );
		$transients[ $user_limit_key ] = [
			'count'        => AccountService::MOBILE_USER_SEND_LIMIT,
			'window_start' => time() - 30,
		];

		$rate_limited = $service->send_mobile_change_otp( 10, '09129998877', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $rate_limited );
		$this->assertSame( 'neora_auth_rate_limited', $rate_limited->get_error_code() );
		$this->assertSame( 429, $rate_limited->get_error_data()['status'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_mobile_change_verify_enforces_atomic_lock_and_race_uniqueness(): void {
		$service    = new AccountService();
		$lock_busy  = true;
		$released   = [];
		$challenge_key = 'neora_otp_' . md5( 'change_mobile_25|+989129998877' );

		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'    => 25,
				'roles' => [ 'subscriber' ],
			]
		);
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn( (string) ( time() + 30 ) );
		Functions\when( 'add_option' )->alias(
			static function ( string $key ) use ( &$lock_busy ): bool {
				if ( str_starts_with( $key, 'neora_lock_otp_user_' ) ) {
					return ! $lock_busy;
				}
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			static function ( string $key ) use ( &$released ): bool {
				$released[] = $key;
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( $challenge_key ): mixed {
				if ( $key === $challenge_key ) {
					return [
						'code_hash'    => hash( 'sha256', 'neora_salt_change_mobile_25|+989129998877|77889' ),
						'attempts'     => 0,
						'requested_at' => time() - 10,
					];
				}
				return false;
			}
		);
		Functions\when( 'delete_transient' )->justReturn( true );

		$busy = $service->verify_mobile_change_otp( 25, '09129998877', '77889', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $busy );
		$this->assertSame( 'neora_mobile_busy', $busy->get_error_code() );
		$this->assertSame( 503, $busy->get_error_data()['status'] );

		// When lock succeeds but another account claimed the number in race, return 409 and release lock.
		$lock_busy = false;
		Functions\when( 'get_users' )->justReturn( [ 88 ] );

		$conflict = $service->verify_mobile_change_otp( 25, '09129998877', '77889', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $conflict );
		$this->assertSame( 'neora_mobile_in_use', $conflict->get_error_code() );
		$this->assertSame( 409, $conflict->get_error_data()['status'] );
		$this->assertContains( 'neora_lock_otp_user_' . md5( '+989129998877' ), $released );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_mobile_change_requires_step_up_password_for_privileged_or_initialized_users(): void {
		$service = new AccountService();
		$users   = [
			5 => (object) [
				'ID'           => 5,
				'user_login'   => 'site_admin',
				'display_name' => 'Admin',
				'first_name'   => 'Site',
				'last_name'    => 'Admin',
				'user_email'   => 'admin@example.test',
				'user_pass'    => '$P$BAdminHash',
				'roles'        => [ 'administrator' ],
			],
			6 => (object) [
				'ID'           => 6,
				'user_login'   => 'neora_pw6',
				'display_name' => 'PW Member',
				'first_name'   => 'PW',
				'last_name'    => 'Member',
				'user_email'   => 'pw@example.test',
				'user_pass'    => '$P$BMemberHash',
				'roles'        => [ 'subscriber' ],
			],
		];

		Functions\when( 'get_option' )->justReturn( [ 'sandbox_mode' => true ] );
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
		Functions\when( 'wp_rand' )->justReturn( 13579 );
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\when( 'get_userdata' )->alias(
			static function ( int $uid ) use ( $users ): mixed {
				return $users[ $uid ] ?? false;
			}
		);
		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 5 === $uid && 'manage_options' === $cap
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ): mixed {
				if ( 6 === $uid && AccountService::META_PASSWORD_INITIALIZED === $key ) {
					return '1';
				}
				return '';
			}
		);
		Functions\when( 'wp_check_password' )->alias(
			static fn( string $password, string $hash ): bool => 'CorrectPass!99' === $password && '$P$BAdminHash' === $hash
		);

		$missing_pw = $service->send_mobile_change_otp( 5, '09123334455', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $missing_pw );
		$this->assertSame( 'neora_step_up_required', $missing_pw->get_error_code() );
		$this->assertSame( 403, $missing_pw->get_error_data()['status'] );

		$wrong_pw = $service->send_mobile_change_otp( 6, '09123334455', 'IR', [ 'current_password' => 'WrongPass!' ] );
		$this->assertInstanceOf( WP_Error::class, $wrong_pw );
		$this->assertSame( 'neora_password_incorrect', $wrong_pw->get_error_code() );
		$this->assertSame( 403, $wrong_pw->get_error_data()['status'] );

		$verify_missing_pw = $service->verify_mobile_change_otp( 5, '09123334455', '13579', 'IR' );
		$this->assertInstanceOf( WP_Error::class, $verify_missing_pw );
		$this->assertSame( 'neora_step_up_required', $verify_missing_pw->get_error_code() );

		$ok = $service->send_mobile_change_otp( 5, '09123334455', 'IR', [ 'current_password' => 'CorrectPass!99' ] );
		$this->assertIsArray( $ok );
		$this->assertSame( '+989123334455', $ok['e164'] );

		// Render profile tab for privileged user and verify step-up password input appears.
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/account/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( $val )
		);
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/wp-login.php?action=logout' );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );

		$_GET['neora_tab'] = 'profile';
		$html              = neora_render_account_panel();
		$this->assertStringContainsString( 'data-neora-mobile-step-up="1"', $html );
		$this->assertStringContainsString( 'name="current_password"', $html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_change_password_blocks_initialized_or_privileged_bypass_and_requires_otp_for_first_setup(): void {
		$transients = [];
		$user_meta  = [
			5  => [
				AccountService::META_MOBILE_E164          => '+989120000005',
				AccountService::META_PASSWORD_INITIALIZED => '0',
			],
			10 => [
				AccountService::META_MOBILE_E164          => '+989120000010',
				AccountService::META_PASSWORD_INITIALIZED => '0',
			],
			11 => [
				AccountService::META_MOBILE_E164 => '+989120000011',
			],
		];

		$users = [
			5  => (object) [
				'ID'         => 5,
				'user_login' => 'neora_admin5',
				'user_email' => 'admin5@example.test',
				'user_pass'  => '$P$BAdmin5Hash',
				'roles'      => [ 'administrator' ],
			],
			10 => (object) [
				'ID'         => 10,
				'user_login' => 'neora_abcdef123456',
				'user_email' => '',
				'user_pass'  => '$P$BOtpRandomHash',
				'roles'      => [ 'subscriber' ],
			],
			11 => (object) [
				'ID'         => 11,
				'user_login' => 'legacy_customer',
				'user_email' => 'legacy@example.test',
				'user_pass'  => '$P$BLegacyHash',
				'roles'      => [ 'customer' ],
			],
		];

		Functions\when( 'get_option' )->justReturn( [ 'sandbox_mode' => true ] );
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
		Functions\when( 'wp_rand' )->justReturn( 24680 );
		Functions\when( 'get_userdata' )->alias(
			static fn( int $uid ): mixed => $users[ $uid ] ?? false
		);
		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 5 === $uid && 'manage_options' === $cap
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$user_meta ): mixed {
				return $user_meta[ $uid ][ $key ] ?? '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			static function ( int $uid, string $key, mixed $val ) use ( &$user_meta ): bool {
				$user_meta[ $uid ][ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( &$transients ): mixed {
				return $transients[ $key ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			static function ( string $key, mixed $val ) use ( &$transients ): bool {
				$transients[ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			static function ( string $key ) use ( &$transients ): bool {
				unset( $transients[ $key ] );
				return true;
			}
		);
		Functions\when( 'wp_check_password' )->alias(
			static fn( string $pw, string $hash ): bool => false
		);
		Functions\when( 'wp_set_password' )->justReturn( null );
		Functions\when( 'wp_set_auth_cookie' )->justReturn( true );

		$otp_manager = new \NeoraStudio\NeoraCore\Services\Sms\OtpManager(
			new \NeoraStudio\NeoraCore\Services\Sms\SmsManager(),
			static fn(): string => '24680'
		);
		$service = new AccountService( $otp_manager );

		// 1. Privileged user with mobile cannot bypass `current_password`.
		$admin_bypass = $service->change_password( 5, $users[5], '', 'NewAdminPass!1', 'NewAdminPass!1' );
		$this->assertInstanceOf( WP_Error::class, $admin_bypass );
		$this->assertSame( 'neora_password_required', $admin_bypass->get_error_code() );

		// 2. Pre-existing non-OTP customer with mobile cannot bypass `current_password`.
		$legacy_bypass = $service->change_password( 11, $users[11], '', 'NewLegacyPass!1', 'NewLegacyPass!1' );
		$this->assertInstanceOf( WP_Error::class, $legacy_bypass );
		$this->assertSame( 'neora_password_required', $legacy_bypass->get_error_code() );

		// 3. Uninitialized OTP subscriber without `otp_code` is blocked with 403 step-up required.
		$otp_missing = $service->change_password( 10, $users[10], '', 'FirstPass!99', 'FirstPass!99' );
		$this->assertInstanceOf( WP_Error::class, $otp_missing );
		$this->assertSame( 'neora_step_up_required', $otp_missing->get_error_code() );
		$this->assertSame( 403, $otp_missing->get_error_data()['status'] );

		// 4. Send user-scoped password setup OTP and confirm initial password succeeds + flips initialized flag.
		$otp_sent = $service->send_password_setup_otp( 10, $users[10] );
		$this->assertIsArray( $otp_sent );

		$first_ok = $service->change_password( 10, $users[10], '', 'FirstPass!99', 'FirstPass!99', [ 'otp_code' => '24680' ] );
		$this->assertTrue( $first_ok );
		$this->assertSame( '1', $user_meta[10][ AccountService::META_PASSWORD_INITIALIZED ] ?? '' );

		// 5. Subsequent empty `current_password` or OTP setup attempts are now blocked.
		$repeat_bypass = $service->change_password( 10, $users[10], '', 'SecondPass!99', 'SecondPass!99' );
		$this->assertInstanceOf( WP_Error::class, $repeat_bypass );
		$this->assertSame( 'neora_password_required', $repeat_bypass->get_error_code() );

		$repeat_otp = $service->send_password_setup_otp( 10, $users[10] );
		$this->assertInstanceOf( WP_Error::class, $repeat_otp );
		$this->assertSame( 'neora_password_already_set', $repeat_otp->get_error_code() );

		// 6. Wrong current_password hits brute-force rate limit after PASSWORD_FAIL_LIMIT failures.
		for ( $i = 0; $i < AccountService::PASSWORD_FAIL_LIMIT; ++$i ) {
			$fail = $service->change_password( 10, $users[10], 'wrong-' . $i, 'SecondPass!99', 'SecondPass!99' );
			$this->assertInstanceOf( WP_Error::class, $fail );
			$this->assertSame( 'neora_password_incorrect', $fail->get_error_code() );
		}
		$locked = $service->change_password( 10, $users[10], 'wrong-again', 'SecondPass!99', 'SecondPass!99' );
		$this->assertInstanceOf( WP_Error::class, $locked );
		$this->assertSame( 'neora_auth_rate_limited', $locked->get_error_code() );
		$this->assertSame( 429, $locked->get_error_data()['status'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_pending_email_verification_enforces_attempts_expiry_lock_and_cancel(): void {
		$user_meta = [];
		$lock_busy = true;
		$user      = (object) [
			'ID'         => 31,
			'user_login' => 'neora_abcdef001122',
			'user_email' => 'before@example.test',
			'user_pass'  => '$P$BHash31',
			'roles'      => [ 'subscriber' ],
		];

		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$user_meta ): mixed {
				return $user_meta[ $key ] ?? '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			static function ( int $uid, string $key, mixed $val ) use ( &$user_meta ): bool {
				$user_meta[ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$user_meta ): bool {
				unset( $user_meta[ $key ] );
				return true;
			}
		);
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn( (string) ( time() + 30 ) );
		Functions\when( 'add_option' )->alias(
			static function ( string $key ) use ( &$lock_busy ): bool {
				if ( str_starts_with( $key, 'neora_lock_email_user_' ) ) {
					return ! $lock_busy;
				}
				return true;
			}
		);
		Functions\when( 'delete_option' )->justReturn( true );

		$service = new AccountService();

		// 1. Expired code deletes pending meta cleanly.
		$user_meta[ AccountService::META_PENDING_EMAIL ] = [
			'email'        => 'after@example.test',
			'code_hash'    => hash( 'sha256', 'neora_salt_email_verify|31|after@example.test|111222' ),
			'expires_at'   => time() - 10,
			'requested_at' => time() - 1900,
			'attempts'     => 0,
		];
		$expired = $service->confirm_email_change( 31, $user, '111222' );
		$this->assertInstanceOf( WP_Error::class, $expired );
		$this->assertSame( 'neora_email_token_expired', $expired->get_error_code() );
		$this->assertArrayNotHasKey( AccountService::META_PENDING_EMAIL, $user_meta );

		// 2. Atomic lock contention returns 503 `neora_email_busy`.
		$user_meta[ AccountService::META_PENDING_EMAIL ] = [
			'email'        => 'after@example.test',
			'code_hash'    => hash( 'sha256', 'neora_salt_email_verify|31|after@example.test|333444' ),
			'expires_at'   => time() + 600,
			'requested_at' => time() - 10,
			'attempts'     => 0,
		];
		$busy = $service->confirm_email_change( 31, $user, '333444' );
		$this->assertInstanceOf( WP_Error::class, $busy );
		$this->assertSame( 'neora_email_busy', $busy->get_error_code() );
		$this->assertSame( 503, $busy->get_error_data()['status'] );

		// 3. Race condition where another account claimed the email in the meantime returns 409 and clears pending meta.
		$lock_busy = false;
		Functions\when( 'email_exists' )->justReturn( 999 );
		$race_conflict = $service->confirm_email_change( 31, $user, '333444' );
		$this->assertInstanceOf( WP_Error::class, $race_conflict );
		$this->assertSame( 'neora_account_email_exists', $race_conflict->get_error_code() );
		$this->assertSame( 409, $race_conflict->get_error_data()['status'] );
		$this->assertArrayNotHasKey( AccountService::META_PENDING_EMAIL, $user_meta );

		// 4. Cancel clears pending email meta cleanly.
		$user_meta[ AccountService::META_PENDING_EMAIL ] = [ 'email' => 'other@example.test' ];
		$this->assertTrue( $service->cancel_email_change( 31 ) );
		$this->assertArrayNotHasKey( AccountService::META_PENDING_EMAIL, $user_meta );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_security_and_profile_tabs_render_conditional_password_and_pending_email_ui(): void {
		$current_uid = 10;
		$users       = [
			10 => (object) [
				'ID'           => 10,
				'user_login'   => 'neora_abcdef123456',
				'display_name' => 'OTP User',
				'first_name'   => 'OTP',
				'last_name'    => 'User',
				'user_email'   => '',
				'user_pass'    => '$P$BOtp',
				'roles'        => [ 'subscriber' ],
			],
			12 => (object) [
				'ID'           => 12,
				'user_login'   => 'neora_pw12',
				'display_name' => 'Initialized User',
				'first_name'   => 'Init',
				'last_name'    => 'User',
				'user_email'   => 'init@example.test',
				'user_pass'    => '$P$BInit',
				'roles'        => [ 'subscriber' ],
			],
		];

		$meta = [
			10 => [
				AccountService::META_MOBILE_E164          => '+989121234567',
				AccountService::META_PASSWORD_INITIALIZED => '0',
				AccountService::META_PENDING_EMAIL        => [
					'email'      => 'pending@example.test',
					'code_hash'  => 'hash',
					'expires_at' => time() + 600,
				],
			],
			12 => [
				AccountService::META_MOBILE_E164          => '+989127654321',
				AccountService::META_PASSWORD_INITIALIZED => '1',
			],
		];

		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->alias(
			static function () use ( &$current_uid ): int {
				return $current_uid;
			}
		);
		Functions\when( 'get_userdata' )->alias(
			static fn( int $uid ): mixed => $users[ $uid ] ?? false
		);
		Functions\when( 'get_user_meta' )->alias(
			static fn( int $uid, string $key ): mixed => $meta[ $uid ][ $key ] ?? ''
		);
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/account/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( $val )
		);
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/wp-login.php?action=logout' );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );

		// Uninitialized OTP user sees SMS verification UI on Security tab and pending email box on Profile tab.
		$_GET['neora_tab'] = 'security';
		$sec_otp           = neora_render_account_panel();
		$this->assertStringContainsString( 'data-neora-pw-setup-otp="1"', $sec_otp );
		$this->assertStringContainsString( 'data-neora-pw-send-otp="1"', $sec_otp );
		$this->assertStringNotContainsString( 'leave current password blank', $sec_otp );

		$_GET['neora_tab'] = 'profile';
		$prof_otp          = neora_render_account_panel();
		$this->assertStringContainsString( 'data-neora-email-step-up="1"', $prof_otp );
		$this->assertStringContainsString( 'data-neora-pending-email-box="1"', $prof_otp );
		$this->assertStringContainsString( 'pending@example.test', $prof_otp );

		// Password-initialized user sees required Current Password (no OTP setup UI).
		$current_uid       = 12;
		$_GET['neora_tab'] = 'security';
		$sec_init          = neora_render_account_panel();
		$this->assertStringNotContainsString( 'data-neora-pw-setup-otp="1"', $sec_init );
		$this->assertStringContainsString( 'id="neora-curr-pw"', $sec_init );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_support_ticket_cpt_registers_dedicated_capabilities_and_provisions_staff_roles(): void {
		$cpt_args = null;
		$options  = [];

		$admin_role = new class() {
			/** @var array<string, bool> */
			public array $caps = [];

			public function has_cap( string $cap ): bool {
				return ! empty( $this->caps[ $cap ] );
			}

			public function add_cap( string $cap ): void {
				$this->caps[ $cap ] = true;
			}
		};

		$editor_role = new class() {
			/** @var array<string, bool> */
			public array $caps = [];

			public function has_cap( string $cap ): bool {
				return ! empty( $this->caps[ $cap ] );
			}

			public function add_cap( string $cap ): void {
				$this->caps[ $cap ] = true;
			}
		};

		$roles = [
			'administrator' => $admin_role,
			'editor'        => $editor_role,
		];

		Functions\when( 'register_post_type' )->alias(
			static function ( string $post_type, array $args ) use ( &$cpt_args ): bool {
				if ( SupportTicketService::POST_TYPE === $post_type ) {
					$cpt_args = $args;
				}
				return true;
			}
		);
		Functions\when( 'get_option' )->alias(
			static function ( string $key, mixed $default = false ) use ( &$options ): mixed {
				return $options[ $key ] ?? $default;
			}
		);
		Functions\when( 'update_option' )->alias(
			static function ( string $key, mixed $val ) use ( &$options ): bool {
				$options[ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'get_role' )->alias(
			static function ( string $role_slug ) use ( $roles ): mixed {
				return $roles[ $role_slug ] ?? null;
			}
		);

		$tickets = new SupportTicketService();
		$tickets->register_post_type();

		$this->assertIsArray( $cpt_args );
		$this->assertFalse( $cpt_args['public'] );
		$this->assertFalse( $cpt_args['show_in_rest'] );
		$this->assertTrue( $cpt_args['map_meta_cap'] );
		$this->assertSame( [ 'neora_ticket', 'neora_tickets' ], $cpt_args['capability_type'] );
		$this->assertSame( SupportTicketService::get_post_type_capabilities(), $cpt_args['capabilities'] );
		$this->assertArrayHasKey( SupportTicketService::CAP_MANAGE_TICKETS, $admin_role->caps );
		$this->assertArrayHasKey( 'edit_others_neora_tickets', $admin_role->caps );
		$this->assertArrayHasKey( 'read_private_neora_tickets', $admin_role->caps );
		$this->assertSame( [], $editor_role->caps );
		$this->assertSame( SupportTicketService::CAPS_VERSION, $options[ SupportTicketService::CAPS_OPTION_KEY ] ?? '' );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_support_ticket_rejects_generic_admin_or_editor_and_enforces_dedicated_capability_and_ownership(): void {
		$current_uid = 0;
		$users       = [
			1  => (object) [ 'ID' => 1, 'display_name' => 'Ticket Agent' ],
			2  => (object) [ 'ID' => 2, 'display_name' => 'Generic Admin Without Ticket Cap' ],
			8  => (object) [ 'ID' => 8, 'display_name' => 'Owner User' ],
			15 => (object) [ 'ID' => 15, 'display_name' => 'Other User' ],
		];
		$posts = [
			501 => (object) [
				'ID'           => 501,
				'post_type'    => SupportTicketService::POST_TYPE,
				'post_status'  => 'private',
				'post_author'  => 8,
				'post_title'   => 'Private Ticket',
				'post_content' => 'Confidential details',
				'post_date'    => '2026-03-01 10:00:00',
			],
			502 => (object) [
				'ID'           => 502,
				'post_type'    => SupportTicketService::POST_TYPE,
				'post_status'  => 'private',
				'post_author'  => 0,
				'post_title'   => 'Orphan Ticket',
				'post_content' => 'Unowned',
				'post_date'    => '2026-03-01 10:05:00',
			],
			503 => (object) [
				'ID'           => 503,
				'post_type'    => SupportTicketService::POST_TYPE,
				'post_status'  => 'trash',
				'post_author'  => 8,
				'post_title'   => 'Trashed Ticket',
				'post_content' => 'Deleted',
				'post_date'    => '2026-03-01 10:10:00',
			],
		];

		$inserted_post = null;
		Functions\when( 'sanitize_textarea_field' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		Functions\when( 'is_user_logged_in' )->alias(
			static function () use ( &$current_uid ): bool {
				return $current_uid > 0;
			}
		);
		Functions\when( 'get_current_user_id' )->alias(
			static function () use ( &$current_uid ): int {
				return $current_uid;
			}
		);
		Functions\when( 'get_userdata' )->alias(
			static fn( int $uid ): mixed => $users[ $uid ] ?? false
		);
		Functions\when( 'get_post' )->alias(
			static fn( int $id ): mixed => $posts[ $id ] ?? null
		);
		Functions\when( 'get_post_meta' )->justReturn( '' );
		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\when( 'wp_insert_comment' )->justReturn( 88 );
		Functions\when( 'get_comments' )->justReturn(
			[
				(object) [
					'comment_ID'      => 88,
					'user_id'         => 1,
					'comment_author'  => 'Ticket Agent',
					'comment_content' => 'Staff investigation',
					'comment_date'    => '2026-03-01 11:00:00',
				],
			]
		);
		Functions\when( 'wp_insert_post' )->alias(
			static function ( array $args ) use ( &$inserted_post ): int {
				$inserted_post = $args;
				return 504;
			}
		);
		Functions\when( 'user_can' )->alias(
			static function ( int $uid, string $cap ): bool {
				if ( 1 === $uid && SupportTicketService::CAP_MANAGE_TICKETS === $cap ) {
					return true;
				}
				// User 2 holds generic manage_options / edit_posts, NOT manage_neora_tickets.
				if ( 2 === $uid && in_array( $cap, [ 'manage_options', 'edit_posts', 'edit_others_posts' ], true ) ) {
					return true;
				}
				return false;
			}
		);

		$tickets = new SupportTicketService();
		$module  = new UserPanelModule( null, $tickets );

		// 1. Unauthenticated / invalid user ID cannot create or access orphan post_author=0 tickets.
		$guest_create = $tickets->create_ticket( 0, 'Subject', 'Body' );
		$this->assertInstanceOf( WP_Error::class, $guest_create );
		$this->assertSame( 'neora_ticket_forbidden', $guest_create->get_error_code() );

		$orphan_denied = $tickets->get_ticket_detail( 8, 502 );
		$this->assertInstanceOf( WP_Error::class, $orphan_denied );
		$this->assertSame( 'neora_ticket_forbidden', $orphan_denied->get_error_code() );

		// 2. New tickets are created with private post_status.
		$tickets->create_ticket( 8, 'Billing issue', 'Please check' );
		$this->assertSame( 'private', $inserted_post['post_status'] ?? '' );

		// 3. Generic manage_options / edit_posts user WITHOUT manage_neora_tickets is denied.
		$current_uid  = 2;
		$generic_deny = $tickets->get_ticket_detail( 2, 501 );
		$this->assertInstanceOf( WP_Error::class, $generic_deny );
		$this->assertSame( 'neora_ticket_forbidden', $generic_deny->get_error_code() );

		$rest_deny = $module->check_ticket_access_permission( new WP_REST_Request( [ 'id' => 501 ] ) );
		$this->assertInstanceOf( WP_Error::class, $rest_deny );
		$this->assertSame( 'neora_ticket_forbidden', $rest_deny->get_error_code() );

		// 4. Trashed tickets return 404 even for owner.
		$trashed = $tickets->get_ticket_detail( 8, 503 );
		$this->assertInstanceOf( WP_Error::class, $trashed );
		$this->assertSame( 'neora_ticket_not_found', $trashed->get_error_code() );

		// 5. Invalid status or non-staff setting 'answered' is rejected with 400.
		$bad_status = $tickets->update_status( 8, 501, 'answered' );
		$this->assertInstanceOf( WP_Error::class, $bad_status );
		$this->assertSame( 'neora_ticket_invalid_status', $bad_status->get_error_code() );

		// 6. Dedicated manage_neora_tickets staff passes REST permission, can view/reply, and receives is_staff=true.
		$current_uid = 1;
		$this->assertTrue( $module->check_ticket_access_permission( new WP_REST_Request( [ 'id' => 501 ] ) ) );
		$staff_reply = $tickets->add_reply( 1, 501, 'Handled by support.' );
		$this->assertIsArray( $staff_reply );
		$this->assertTrue( $staff_reply['replies'][0]['is_staff'] );

		// 7. Defensive ownership check strips foreign tickets from get_user_tickets().
		Functions\when( 'get_posts' )->justReturn( [ $posts[501], (object) [ 'ID' => 999, 'post_type' => SupportTicketService::POST_TYPE, 'post_author' => 15, 'post_title' => 'Foreign' ] ] );
		$listed = $tickets->get_user_tickets( 8 );
		$this->assertCount( 1, $listed );
		$this->assertSame( 501, $listed[0]['id'] );

		// 8. Non-staff comment queries cannot access neora_ticket_reply or ticket threads.
		$current_uid   = 15;
		$comment_query = (object) [
			'query_vars' => [
				'post_id' => 501,
				'type'    => SupportTicketService::COMMENT_TYPE,
			],
		];
		$tickets->exclude_ticket_comments( $comment_query );
		$this->assertSame( [ 0 ], $comment_query->query_vars['post__in'] );
		$this->assertContains( SupportTicketService::COMMENT_TYPE, $comment_query->query_vars['type__not_in'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_phase_b2_stepup_cooldown_session_and_login_dedup_hardening(): void {
		$transients = [];
		$events     = [];
		$user_meta  = [
			6  => [
				AccountService::META_MOBILE_E164          => '+989120000006',
				AccountService::META_PASSWORD_INITIALIZED => '1',
			],
			10 => [
				AccountService::META_MOBILE_E164          => '+989120000010',
				AccountService::META_PASSWORD_INITIALIZED => '0',
			],
		];
		$users = [
			6  => (object) [
				'ID'         => 6,
				'user_login' => 'neora_u6',
				'user_email' => 'u6@example.test',
				'user_pass'  => '$P$BHash6',
				'roles'      => [ 'subscriber' ],
			],
			10 => (object) [
				'ID'         => 10,
				'user_login' => 'neora_abcdef123456',
				'user_email' => '',
				'user_pass'  => '$P$BHash10',
				'roles'      => [ 'subscriber' ],
			],
		];

		Functions\when( 'get_option' )->justReturn( [ 'sandbox_mode' => true ] );
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'wp_hash' )->alias(
			static fn( string $data ): string => hash( 'sha256', 'neora_salt_' . $data )
		);
		Functions\when( 'is_email' )->alias(
			static fn( string $email ): bool => false !== filter_var( $email, FILTER_VALIDATE_EMAIL )
		);
		Functions\when( 'email_exists' )->justReturn( false );
		Functions\when( 'get_users' )->justReturn( [] );
		Functions\when( 'get_userdata' )->alias(
			static fn( int $uid ): mixed => $users[ $uid ] ?? false
		);
		Functions\when( 'user_can' )->justReturn( false );
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$user_meta ): mixed {
				return $user_meta[ $uid ][ $key ] ?? '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			static function ( int $uid, string $key, mixed $val ) use ( &$user_meta ): bool {
				$user_meta[ $uid ][ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$user_meta ): bool {
				unset( $user_meta[ $uid ][ $key ] );
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( &$transients ): mixed {
				return $transients[ $key ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			static function ( string $key, mixed $val ) use ( &$transients ): bool {
				$transients[ $key ] = $val;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			static function ( string $key ) use ( &$transients ): bool {
				unset( $transients[ $key ] );
				return true;
			}
		);
		Functions\when( 'wp_check_password' )->justReturn( false );
		Functions\when( 'wp_set_password' )->justReturn( null );
		Functions\when( 'wp_set_auth_cookie' )->alias(
			static function () use ( &$events ): bool {
				$events[] = 'wp_set_auth_cookie';
				return true;
			}
		);

		$otp_manager = new \NeoraStudio\NeoraCore\Services\Sms\OtpManager(
			new \NeoraStudio\NeoraCore\Services\Sms\SmsManager(),
			static fn(): string => '24680'
		);
		$service = new AccountService( $otp_manager );

		// 1. Mobile change step-up password checks enforce brute-force throttling after PASSWORD_FAIL_LIMIT failures.
		for ( $i = 0; $i < AccountService::PASSWORD_FAIL_LIMIT; ++$i ) {
			$bad_pw = $service->send_mobile_change_otp( 6, '09123334455', 'IR', [ 'current_password' => 'wrong-' . $i ] );
			$this->assertInstanceOf( WP_Error::class, $bad_pw );
			$this->assertSame( 'neora_password_incorrect', $bad_pw->get_error_code() );
		}
		$stepup_throttled = $service->send_mobile_change_otp( 6, '09123334455', 'IR', [ 'current_password' => 'wrong-extra' ] );
		$this->assertInstanceOf( WP_Error::class, $stepup_throttled );
		$this->assertSame( 'neora_auth_rate_limited', $stepup_throttled->get_error_code() );
		$this->assertSame( 429, $stepup_throttled->get_error_data()['status'] );

		// 2. Active email cooldown does NOT consume single-use SMS step-up OTP.
		$user_meta[10][ AccountService::META_PENDING_EMAIL ] = [
			'email'        => 'first@example.test',
			'code_hash'    => 'hash',
			'expires_at'   => time() + 1200,
			'requested_at' => time() - 10,
			'attempts'     => 0,
		];
		$stepup_sent = $service->send_email_step_up_otp( 10, $users[10] );
		$this->assertIsArray( $stepup_sent );

		$cooldown_err = $service->request_email_change( 10, $users[10], 'second@example.test', [ 'otp_code' => '24680' ] );
		$this->assertInstanceOf( WP_Error::class, $cooldown_err );
		$this->assertSame( 'neora_email_cooldown', $cooldown_err->get_error_code() );
		$this->assertSame( 429, $cooldown_err->get_error_data()['status'] );

		$email_otp_key = 'neora_otp_' . md5( 'email_change_10|+989120000010' );
		$this->assertIsArray( $transients[ $email_otp_key ] ?? null );

		// 3. Session revocation rejects non-SHA256 verifier strings, and change_password() calls destroy_all() before cookie issue.
		$manager = \Mockery::mock();
		$manager->shouldReceive( 'destroy_all' )->once()->andReturnUsing(
			static function () use ( &$events ): void {
				$events[] = 'destroy_all';
			}
		);
		$session_alias = \Mockery::mock( 'alias:WP_Session_Tokens' );
		$session_alias->shouldReceive( 'get_instance' )->with( 10 )->andReturn( $manager );

		$bad_session = $service->revoke_session( 10, 'short-not-sha256', false );
		$this->assertInstanceOf( WP_Error::class, $bad_session );
		$this->assertSame( 'neora_session_invalid', $bad_session->get_error_code() );
		$this->assertSame( 400, $bad_session->get_error_data()['status'] );

		$this->assertIsArray( $service->send_password_setup_otp( 10, $users[10] ) );
		$this->assertTrue( $service->change_password( 10, $users[10], '', 'ValidInit!99', 'ValidInit!99', [ 'otp_code' => '24680' ] ) );
		$this->assertSame( [ 'destroy_all', 'wp_set_auth_cookie' ], $events );

		// 4. UserPanelModule deduplicates login counting across register + wp_login + otp_login and checks user ID consistency.
		$panel = new UserPanelModule( $service );
		$panel->handle_otp_register( 10 );
		$panel->handle_wp_login( 'neora_abcdef123456', $users[10] );
		$panel->handle_otp_login( 10 );
		$this->assertSame( 1, $user_meta[10][ AccountService::META_LOGIN_COUNT ] ?? 0 );

		Functions\when( 'get_current_user_id' )->justReturn( 10 );
		Functions\when( 'get_userdata' )->justReturn( (object) [ 'ID' => 999 ] );
		$panel_mismatch = $panel->handle_get_profile();
		$this->assertInstanceOf( WP_Error::class, $panel_mismatch );
		$this->assertSame( 'neora_account_unauthorized', $panel_mismatch->get_error_code() );
		$this->assertSame( 401, $panel_mismatch->get_error_data()['status'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_commerce_order_detail_fails_closed_and_service_items_strip_unsafe_urls_and_invalid_address_email(): void {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			eval( 'function wc_get_orders( array $args = [] ): array { return []; }' );
		}
		if ( ! function_exists( 'wc_get_order' ) ) {
			eval(
				'function wc_get_order( int $id ): mixed {
					if ( 100 === $id ) {
						return new class() {
							public function get_customer_id(): int { return 0; }
							public function get_id(): int { return 100; }
						};
					}
					return null;
				}'
			);
		}
		if ( ! class_exists( 'WooCommerce', false ) ) {
			eval( 'class WooCommerce {}' );
		}

		Functions\when( 'user_can' )->justReturn( false );

		$commerce = new CommerceAccountService();

		$zero_user = $commerce->get_order_detail( 0, 100 );
		$this->assertInstanceOf( WP_Error::class, $zero_user );
		$this->assertSame( 'neora_order_forbidden', $zero_user->get_error_code() );

		$guest_order = $commerce->get_order_detail( 12, 100 );
		$this->assertInstanceOf( WP_Error::class, $guest_order );
		$this->assertSame( 'neora_order_forbidden', $guest_order->get_error_code() );

		// Invalid billing email must fail BEFORE writing any user meta.
		Functions\expect( 'update_user_meta' )->never();
		$bad_email = $commerce->save_address(
			12,
			'billing',
			[
				'first_name' => 'Sara',
				'email'      => 'not-an-email',
			]
		);
		$this->assertInstanceOf( WP_Error::class, $bad_email );
		$this->assertSame( 'neora_address_invalid_email', $bad_email->get_error_code() );

		// Service items filter must sanitize titles/labels and strip javascript:/data:/protocol-relative URLs.
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_account_service_items' === $hook ) {
					return [
						'not-an-array',
						[
							'type'         => 'Course',
							'title'        => 'XSS Link',
							'subtitle'     => 'Module 1',
							'status'       => 'Active',
							'action_label' => 'Launch',
							'action_url'   => 'javascript:alert(1)',
						],
						[
							'type'         => 'Course',
							'title'        => 'Safe Course',
							'subtitle'     => 'Module 2',
							'status'       => 'Active',
							'action_label' => 'Open',
							'action_url'   => 'https://lms.example.test/course/2',
						],
						[
							'type'         => 'Download',
							'title'        => 'Relative File',
							'subtitle'     => 'PDF',
							'status'       => 'Ready',
							'action_label' => 'View',
							'action_url'   => '/account/files/guide.pdf',
						],
					];
				}
				return $value;
			}
		);

		$items = $commerce->get_services_and_content( 12 );
		$this->assertCount( 3, $items );
		$this->assertArrayNotHasKey( 'action_url', $items[0] );
		$this->assertSame( 'https://lms.example.test/course/2', $items[1]['action_url'] );
		$this->assertSame( '/account/files/guide.pdf', $items[2]['action_url'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_avatar_binary_validation_cleanup_and_privileged_deletion_protection(): void {
		$service = new AccountService();

		// 1. Poisoned _neora_avatar_url meta with javascript: scheme must never be returned.
		Functions\when( 'get_user_meta' )->alias(
			static fn( int $uid, string $key ): mixed => AccountService::META_AVATAR_URL === $key ? 'javascript:alert(1)' : ''
		);
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		$this->assertSame( '', $service->get_avatar_url( 44, '' ) );
		$this->assertFalse( $service->has_custom_avatar( 44 ) );

		// 2. Non-image polyglot payload disguised as .png must fail getimagesize() raster validation.
		$fake_png = tempnam( sys_get_temp_dir(), 'neora_fake_' );
		$real_png = tempnam( sys_get_temp_dir(), 'neora_real_' );
		$this->assertIsString( $fake_png );
		$this->assertIsString( $real_png );

		try {
			file_put_contents( $fake_png, '<?php echo "evil";' );
			Functions\when( 'wp_check_filetype_and_ext' )->justReturn( [ 'ext' => 'png', 'type' => 'image/png' ] );
			Functions\when( 'wp_handle_upload' )->justReturn( [] );

			$polyglot = $service->update_avatar(
				44,
				[
					'name'     => 'polyglot.png',
					'size'     => 100,
					'error'    => UPLOAD_ERR_OK,
					'tmp_name' => $fake_png,
				]
			);
			$this->assertInstanceOf( WP_Error::class, $polyglot );
			$this->assertSame( 'neora_avatar_invalid_type', $polyglot->get_error_code() );

			// 3. Valid 1x1 PNG passes raster check, stores new attachment, and deletes user-owned previous attachment on replace/remove.
			$png_bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
			file_put_contents( $real_png, $png_bytes );

			$avatar_meta = [
				44 => [
					AccountService::META_AVATAR_ID => 777,
				],
			];
			$deleted_attachments = [];

			Functions\when( 'get_user_meta' )->alias(
				static function ( int $uid, string $key ) use ( &$avatar_meta ): mixed {
					return $avatar_meta[ $uid ][ $key ] ?? '';
				}
			);
			Functions\when( 'update_user_meta' )->alias(
				static function ( int $uid, string $key, mixed $val ) use ( &$avatar_meta ): bool {
					$avatar_meta[ $uid ][ $key ] = $val;
					return true;
				}
			);
			Functions\when( 'delete_user_meta' )->alias(
				static function ( int $uid, string $key ) use ( &$avatar_meta ): bool {
					unset( $avatar_meta[ $uid ][ $key ] );
					return true;
				}
			);
			Functions\when( 'wp_handle_upload' )->justReturn(
				[
					'file' => $real_png,
					'url'  => 'https://example.test/wp-content/uploads/avatar-901.png',
					'type' => 'image/png',
				]
			);
			Functions\when( 'sanitize_file_name' )->returnArg();
			Functions\when( 'wp_insert_attachment' )->justReturn( 901 );
			Functions\when( 'wp_generate_attachment_metadata' )->justReturn( [] );
			Functions\when( 'get_post' )->alias(
				static function ( int $post_id ): ?object {
					if ( 777 === $post_id || 901 === $post_id ) {
						return (object) [
							'ID'          => $post_id,
							'post_type'   => 'attachment',
							'post_author' => 44,
						];
					}
					return null;
				}
			);
			Functions\when( 'wp_delete_attachment' )->alias(
				static function ( int $post_id, bool $force ) use ( &$deleted_attachments ): bool {
					$deleted_attachments[] = [ $post_id, $force ];
					return true;
				}
			);

			$uploaded = $service->update_avatar(
				44,
				[
					'name'     => 'real.png',
					'size'     => strlen( $png_bytes ),
					'error'    => UPLOAD_ERR_OK,
					'tmp_name' => $real_png,
				]
			);

			$this->assertIsArray( $uploaded );
			$this->assertSame( 901, $uploaded['avatar_id'] );
			$this->assertSame( 'https://example.test/wp-content/uploads/avatar-901.png', $uploaded['avatar_url'] );

			$service->remove_avatar( 44, (object) [ 'ID' => 44, 'user_email' => '' ] );
			$this->assertSame( [ [ 777, true ], [ 901, true ] ], $deleted_attachments );
		} finally {
			@unlink( $fake_png );
			@unlink( $real_png );
		}

		// 4. Non-manage_options privileged staff (manage_neora_tickets) is also blocked from frontend deletion.
		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 55 === $uid && 'manage_neora_tickets' === $cap
		);
		Functions\when( 'get_userdata' )->justReturn( (object) [ 'ID' => 55, 'roles' => [ 'subscriber' ] ] );

		$staff_blocked = $service->request_account_deletion(
			55,
			(object) [ 'ID' => 55, 'user_email' => 'staff@example.test' ],
			'DELETE'
		);
		$this->assertInstanceOf( WP_Error::class, $staff_blocked );
		$this->assertSame( 'neora_delete_admin_blocked', $staff_blocked->get_error_code() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_uninstall_cleans_dynamic_transients_locks_crons_caps_and_user_meta(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'neora-core/neora-core.php' );
		}

		$deleted_options    = [];
		$deleted_transients = [];
		$unscheduled_hooks  = [];
		$deleted_user_meta  = [];
		$removed_caps       = [];

		Functions\when( 'delete_option' )->alias(
			static function ( string $opt ) use ( &$deleted_options ): bool {
				$deleted_options[] = $opt;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			static function ( string $tr ) use ( &$deleted_transients ): bool {
				$deleted_transients[] = $tr;
				return true;
			}
		);
		Functions\when( 'wp_unschedule_hook' )->alias(
			static function ( string $hook ) use ( &$unscheduled_hooks ): int {
				$unscheduled_hooks[] = $hook;
				return 1;
			}
		);
		Functions\when( 'delete_metadata' )->alias(
			static function ( string $type, int $id, string $key ) use ( &$deleted_user_meta ): bool {
				$deleted_user_meta[] = $key;
				return true;
			}
		);
		Functions\when( 'wp_roles' )->justReturn(
			(object) [
				'role_objects' => [
					'administrator' => new class( $removed_caps ) {
						/** @var array<int, string> */
						private array $log;
						/** @param array<int, string> $log */
						public function __construct( array &$log ) { $this->log = &$log; }
						public function remove_cap( string $cap ): void { $this->log[] = $cap; }
					},
				],
			]
		);

		$queries = [];
		$GLOBALS['wpdb'] = new class( $queries ) {
			public string $options  = 'wp_options';
			public string $sitemeta = 'wp_sitemeta';
			public string $usermeta = 'wp_usermeta';
			/** @var array<int, string> */
			private array $queries;
			/** @param array<int, string> $queries */
			public function __construct( array &$queries ) { $this->queries = &$queries; }
			public function prepare( string $query, mixed ...$args ): string {
				return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
			}
			public function query( string $sql ): int {
				$this->queries[] = $sql;
				return 1;
			}
		};

		try {
			require dirname( __DIR__, 2 ) . '/uninstall.php';
		} finally {
			unset( $GLOBALS['wpdb'] );
		}

		$this->assertContains( 'neora_sms_settings', $deleted_options );
		$this->assertContains( 'neora_ticket_caps_version', $deleted_options );
		$this->assertContains( 'neora_core_migration_lock', $deleted_transients );
		$this->assertContains( 'neora_sms_queue_lock', $deleted_transients );
		$this->assertContains( 'neora_sms_process_queue', $unscheduled_hooks );
		$this->assertContains( 'neora_sms_process_queue_job', $unscheduled_hooks );
		$this->assertContains( 'manage_neora_tickets', $removed_caps );
		$this->assertContains( '_neora_pending_email', $deleted_user_meta );
		$this->assertContains( '_neora_password_initialized', $deleted_user_meta );

		$all_sql = implode( "\n", $queries );
		$this->assertStringContainsString( '_transient_neora_otp_%', $all_sql );
		$this->assertStringContainsString( 'neora_lock_%', $all_sql );
		$this->assertStringContainsString( '\_neora\_%', $all_sql );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_commerce_orders_format_iranian_toman_and_rial_without_fatal_error(): void {
		if ( ! class_exists( 'WooCommerce', false ) ) {
			eval( 'class WooCommerce {}' );
		}

		$irt_order = new class() {
			public function get_id(): int { return 501; }
			public function get_customer_id(): int { return 6; }
			public function get_order_number(): string { return '501'; }
			public function get_status(): string { return 'processing'; }
			public function get_date_created(): ?object { return null; }
			public function get_total(): float { return 129999.0; }
			public function get_currency(): string { return 'IRT'; }
			public function get_payment_method_title(): string { return 'Zarinpal'; }
			public function get_transaction_id(): string { return 'TX-501'; }
		};

		$irr_order = new class() {
			public function get_id(): int { return 502; }
			public function get_customer_id(): int { return 6; }
			public function get_order_number(): string { return '502'; }
			public function get_status(): string { return 'completed'; }
			public function get_date_created(): ?object { return null; }
			public function get_total(): float { return 2500000.0; }
			public function get_currency(): string { return 'IRR'; }
			public function get_payment_method_title(): string { return 'Bank'; }
			public function get_transaction_id(): string { return 'TX-502'; }
		};

		$orders = [];
		try {
			if ( ! function_exists( 'wc_get_orders' ) ) {
				$GLOBALS['neora_test_orders'] = [ $irt_order, $irr_order ];
				eval( 'function wc_get_orders( array $args = [] ): array { return $GLOBALS["neora_test_orders"] ?? []; }' );
			}

			$commerce = new CommerceAccountService();
			$orders   = $commerce->get_orders( 6, 5 );
		} finally {
			unset( $GLOBALS['neora_test_orders'] );
		}

		$this->assertCount( 2, $orders );
		$this->assertSame( '129,999 tomans', $orders[0]['total_formatted'] );
		$this->assertSame( '2,500,000 rials', $orders[1]['total_formatted'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_change_password_syncs_logged_in_cookie_and_returns_refreshed_rest_nonce(): void {
		if ( ! defined( 'LOGGED_IN_COOKIE' ) ) {
			define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_test_pw' );
		}

		$user = (object) [
			'ID'         => 15,
			'user_login' => 'neora_15',
			'user_email' => 'member15@example.test',
			'user_pass'  => 'hashed-old',
			'roles'      => [ 'subscriber' ],
		];

		$captured_sync = null;
		Functions\when( 'get_current_user_id' )->justReturn( 15 );
		Functions\when( 'get_userdata' )->justReturn( $user );
		Functions\when( 'user_can' )->justReturn( false );
		Functions\when( 'get_user_meta' )->justReturn( [] );
		Functions\when( 'update_user_meta' )->justReturn( true );
		Functions\when( 'wp_check_password' )->justReturn( true );
		Functions\when( 'wp_set_password' )->justReturn( null );
		Monkey\Actions\expectAdded( 'set_logged_in_cookie' )
			->once()
			->whenHappen(
				static function ( callable $callback ) use ( &$captured_sync ): void {
					$captured_sync = $callback;
				}
			);
		Functions\when( 'wp_set_auth_cookie' )->alias(
			static function () use ( &$captured_sync ): void {
				if ( is_callable( $captured_sync ) ) {
					$captured_sync( 'user15|exp|rotated_token|hmac' );
				}
			}
		);
		Functions\when( 'wp_create_nonce' )->alias(
			static fn(): string => 'nonce:' . ( $_COOKIE[ LOGGED_IN_COOKIE ] ?? '' )
		);

		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$module   = new UserPanelModule();
		$response = $module->handle_change_password(
			new WP_REST_Request(
				[
					'current_password' => 'oldpass1',
					'new_password'     => 'RotatedPass!99',
					'confirm_password' => 'RotatedPass!99',
				]
			)
		);
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'nonce:user15|exp|rotated_token|hmac', $response->get_data()['rest_nonce'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_commerce_orders_exclude_checkout_draft_and_use_wc_format_datetime(): void {
		if ( ! class_exists( 'WooCommerce', false ) ) {
			eval( 'class WooCommerce {}' );
		}

		$captured_args = [];
		$draft_order   = new class() {
			public function get_id(): int { return 601; }
			public function get_customer_id(): int { return 9; }
			public function get_order_number(): string { return '601'; }
			public function get_status(): string { return 'checkout-draft'; }
			public function get_date_created(): ?object { return null; }
			public function get_total(): float { return 50000.0; }
			public function get_currency(): string { return 'IRT'; }
			public function get_payment_method_title(): string { return ''; }
			public function get_transaction_id(): string { return ''; }
		};

		$paid_order = new class() {
			public function get_id(): int { return 602; }
			public function get_customer_id(): int { return 9; }
			public function get_order_number(): string { return '602'; }
			public function get_status(): string { return 'processing'; }
			public function get_date_created(): object { return new \stdClass(); }
			public function get_total(): float { return 185000.0; }
			public function get_currency(): string { return 'IRT'; }
			public function get_payment_method_title(): string { return ''; }
			public function get_transaction_id(): string { return ''; }
		};

		$orders = [];
		try {
			if ( ! function_exists( 'wc_get_order_statuses' ) ) {
				eval(
					'function wc_get_order_statuses(): array {
						return [
							"wc-pending"        => "Pending",
							"wc-processing"     => "Processing",
							"wc-checkout-draft" => "Draft",
							"wc-completed"      => "Completed",
						];
					}'
				);
			}
			if ( ! function_exists( 'wc_format_datetime' ) ) {
				eval( 'function wc_format_datetime( mixed $date ): string { return "1405/09/10"; }' );
			}
			if ( ! function_exists( 'wc_get_orders' ) ) {
				$GLOBALS['neora_test_orders'] = [ $draft_order, $paid_order ];
				eval(
					'function wc_get_orders( array $args = [] ): array {
						$GLOBALS["neora_test_order_args"] = $args;
						return $GLOBALS["neora_test_orders"] ?? [];
					}'
				);
			}

			$commerce      = new CommerceAccountService();
			$orders        = $commerce->get_orders( 9, 10 );
			$captured_args = $GLOBALS['neora_test_order_args'] ?? [];
		} finally {
			unset( $GLOBALS['neora_test_orders'], $GLOBALS['neora_test_order_args'] );
		}

		$this->assertNotContains( 'wc-checkout-draft', $captured_args['status'] ?? [] );
		$this->assertContains( 'wc-processing', $captured_args['status'] ?? [] );
		$this->assertCount( 1, $orders );
		$this->assertSame( 602, $orders[0]['id'] );
		$this->assertSame( '1405/09/10', $orders[0]['date'] );
		$this->assertSame( '', $orders[0]['payment_method'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_support_ticket_receives_wp_admin_comments_and_notifies_customer(): void {
		$inserted_post  = null;
		$ticket_meta    = [];
		$user_meta      = [];

		$post = (object) [
			'ID'           => 710,
			'post_type'    => SupportTicketService::POST_TYPE,
			'post_status'  => 'private',
			'post_author'  => 42,
			'post_title'   => 'Order delay',
			'post_content' => 'Where is my parcel?',
			'post_date'    => '2026-12-01 10:00:00',
		];

		Functions\when( 'sanitize_textarea_field' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		Functions\when( 'wp_insert_post' )->alias(
			static function ( array $args ) use ( &$inserted_post ): int {
				$inserted_post = $args;
				return 710;
			}
		);
		Functions\when( 'get_post' )->justReturn( $post );
		Functions\when( 'get_post_type' )->justReturn( SupportTicketService::POST_TYPE );
		Functions\when( 'get_userdata' )->alias(
			static fn( int $uid ): object => (object) [
				'ID'           => $uid,
				'display_name' => 1 === $uid ? 'Admin Staff' : 'Customer 42',
			]
		);
		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 1 === $uid && in_array( $cap, [ SupportTicketService::CAP_MANAGE_TICKETS, 'manage_options' ], true )
		);
		Functions\when( 'update_post_meta' )->alias(
			static function ( int $pid, string $key, mixed $val ) use ( &$ticket_meta ): bool {
				$ticket_meta[ $pid . ':' . $key ] = $val;
				return true;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $pid, string $key ) use ( &$ticket_meta ): mixed {
				return $ticket_meta[ $pid . ':' . $key ] ?? '';
			}
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( int $uid, string $key ) use ( &$user_meta ): mixed {
				return $user_meta[ $uid . ':' . $key ] ?? [];
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			static function ( int $uid, string $key, mixed $val ) use ( &$user_meta ): bool {
				$user_meta[ $uid . ':' . $key ] = $val;
				return true;
			}
		);
		Functions\when( 'get_comments' )->justReturn(
			[
				(object) [
					'comment_ID'      => 9001,
					'user_id'         => 1,
					'comment_author'  => 'Admin Staff',
					'comment_content' => 'Shipped via express courier.',
					'comment_type'    => 'comment',
					'comment_date'    => '2026-12-01 11:15:00',
				],
			]
		);

		$tickets = new SupportTicketService();
		$tickets->create_ticket( 42, 'Order delay', 'Where is my parcel?' );
		$this->assertSame( 'open', $inserted_post['comment_status'] ?? '' );

		// Normalize admin comment submitted via wp-admin and trigger status + notification.
		$normalized = $tickets->normalize_admin_ticket_comment(
			[
				'comment_post_ID' => 710,
				'user_id'         => 1,
				'comment_type'    => 'comment',
			]
		);
		$this->assertSame( SupportTicketService::COMMENT_TYPE, $normalized['comment_type'] );
		$this->assertSame( 1, $normalized['comment_approved'] );

		Functions\when( 'wp_update_comment' )->justReturn( 1 );
		$tickets->handle_wp_insert_comment(
			9001,
			(object) [
				'comment_post_ID' => 710,
				'user_id'         => 1,
				'comment_type'    => 'comment',
			]
		);
		$this->assertSame( 'answered', $ticket_meta['710:_neora_ticket_status'] ?? '' );

		$notifs = $user_meta[ '42:' . AccountService::META_NOTIFICATIONS ] ?? [];
		$this->assertCount( 1, $notifs );
		$this->assertSame( 'support', $notifs[0]['category'] );

		// Customer fetching ticket detail receives admin reply even if stored as standard WP comment.
		$detail = $tickets->get_ticket_detail( 42, 710 );
		$this->assertIsArray( $detail );
		$this->assertCount( 1, $detail['replies'] );
		$this->assertTrue( $detail['replies'][0]['is_staff'] );
		$this->assertSame( 'Shipped via express courier.', $detail['replies'][0]['message'] );
	}

	public function test_step1_modal_header_and_dom_safe_js_rendering(): void {
		$ui_js     = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-ui.js' );
		$ui_css    = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-ui.css' );
		$acc_js    = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-auth-account.js' );
		$acc_css     = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-auth-account.css' );
		$ui_comp_php = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Services/Frontend/UiComponents.php' );
		$orders_tpl  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/views/frontend/account/tabs/orders.php' );
		$support_tpl = (string) file_get_contents( dirname( __DIR__, 2 ) . '/views/frontend/account/tabs/support.php' );

		$this->assertStringContainsString( 'data-neora-promoted-modal', $ui_js );
		$this->assertStringContainsString( 'data-neora-theme', $ui_js );
		$this->assertStringContainsString( '.neora-ui-modal__header', $ui_css );
		$this->assertStringContainsString( 'body.neora-printing-invoice', $acc_css );
		$this->assertStringContainsString( 'neora-ui-modal__header', $ui_comp_php );
		$this->assertStringContainsString( 'UiComponents::modal(', $orders_tpl );
		$this->assertStringContainsString( 'UiComponents::modal(', $support_tpl );
		$this->assertStringNotContainsString( '.innerHTML', $acc_js );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $acc_js );
		$this->assertStringContainsString( 'window.neoraAuthAccountConfig.restNonce', $acc_js );
		$this->assertStringContainsString( 'isSafeActionUrl', $acc_js );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_commerce_orders_paginated_filters_counts_and_actions(): void {
		if ( ! class_exists( 'WooCommerce', false ) ) {
			eval( 'class WooCommerce {}' );
		}

		$makeOrder = static function ( int $id, string $status, bool $needs_payment = false ): object {
			return new class( $id, $status, $needs_payment ) {
				public function __construct(
					private int $id,
					private string $status,
					private bool $needs_payment
				) {}
				public function get_id(): int { return $this->id; }
				public function get_customer_id(): int { return 9; }
				public function get_order_number(): string { return (string) $this->id; }
				public function get_status(): string { return $this->status; }
				public function get_date_created(): ?object { return null; }
				public function get_total(): float { return 100000.0; }
				public function get_currency(): string { return 'IRT'; }
				public function get_payment_method_title(): string { return 'Gateway'; }
				public function get_transaction_id(): string { return ''; }
				public function needs_payment(): bool { return $this->needs_payment; }
				public function get_checkout_payment_url(): string { return 'https://example.test/checkout/order-pay/' . $this->id . '/'; }
			};
		};

		$orders_pool = [
			$makeOrder( 801, 'checkout-draft', true ),
			$makeOrder( 802, 'pending', true ),
			$makeOrder( 803, 'processing', false ),
			$makeOrder( 804, 'completed', false ),
			$makeOrder( 805, 'completed', false ),
			$makeOrder( 806, 'cancelled', false ),
		];

		try {
			if ( ! function_exists( 'wc_get_cart_url' ) ) {
				eval( 'function wc_get_cart_url(): string { return "https://example.test/cart/"; }' );
			}
			if ( ! function_exists( 'wc_get_orders' ) ) {
				$GLOBALS['neora_test_orders'] = $orders_pool;
				eval( 'function wc_get_orders( array $args = [] ): array { return $GLOBALS["neora_test_orders"] ?? []; }' );
			}

			Functions\when( 'add_query_arg' )->alias(
				static fn( string $key, mixed $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( (string) $val )
			);
			Functions\when( 'wp_nonce_url' )->alias(
				static fn( string $url ): string => $url . '&_wpnonce=reorder123'
			);

			$commerce = new CommerceAccountService();
			$all      = $commerce->get_orders_paginated( 9, 'all', 1, 2 );
			$pending  = $commerce->get_orders_paginated( 9, 'pending', 1, 10 );
			$done     = $commerce->get_orders_paginated( 9, 'completed', 1, 10 );

			$this->assertSame( 5, $all['total'] );
			$this->assertSame( 3, $all['pages'] );
			$this->assertCount( 2, $all['items'] );
			$this->assertSame(
				[
					'all'       => 5,
					'active'    => 1,
					'pending'   => 1,
					'completed' => 2,
					'cancelled' => 1,
				],
				$all['counts']
			);

			$this->assertCount( 1, $pending['items'] );
			$this->assertTrue( $pending['items'][0]['can_pay'] );
			$this->assertTrue( $pending['items'][0]['can_cancel'] );
			$this->assertSame( 'https://example.test/checkout/order-pay/802/', $pending['items'][0]['pay_url'] );

			$this->assertCount( 2, $done['items'] );
			$this->assertTrue( $done['items'][0]['can_reorder'] );
			$this->assertFalse( $done['items'][0]['can_cancel'] );
			$this->assertSame( 'https://example.test/cart/?order_again=804&_wpnonce=reorder123', $done['items'][0]['reorder_url'] );
		} finally {
			unset( $GLOBALS['neora_test_orders'] );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_cancel_order_enforces_ownership_and_eligible_status(): void {
		if ( ! class_exists( 'WooCommerce', false ) ) {
			eval( 'class WooCommerce {}' );
		}

		$pending_order = new class() {
			public string $status = 'pending';
			public function get_id(): int { return 901; }
			public function get_customer_id(): int { return 12; }
			public function get_order_number(): string { return '901'; }
			public function get_status(): string { return $this->status; }
			public function get_total(): float { return 50000.0; }
			public function get_currency(): string { return 'IRT'; }
			public function update_status( string $new_status ): void { $this->status = $new_status; }
		};

		$completed_order = new class() {
			public function get_id(): int { return 902; }
			public function get_customer_id(): int { return 12; }
			public function get_order_number(): string { return '902'; }
			public function get_status(): string { return 'completed'; }
			public function get_total(): float { return 50000.0; }
			public function get_currency(): string { return 'IRT'; }
		};

		try {
			$GLOBALS['neora_test_order_map'] = [
				901 => $pending_order,
				902 => $completed_order,
			];
			if ( ! function_exists( 'wc_get_orders' ) ) {
				eval( 'function wc_get_orders( array $args = [] ): array { return []; }' );
			}
			if ( ! function_exists( 'wc_get_order' ) ) {
				eval( 'function wc_get_order( int $id ): mixed { return $GLOBALS["neora_test_order_map"][ $id ] ?? null; }' );
			}

			$commerce = new CommerceAccountService();

			// Foreign customer cannot cancel order 901.
			$idor = $commerce->cancel_order( 99, 901 );
			$this->assertInstanceOf( WP_Error::class, $idor );
			$this->assertSame( 'neora_order_forbidden', $idor->get_error_code() );

			// Completed order cannot be cancelled.
			$ineligible = $commerce->cancel_order( 12, 902 );
			$this->assertInstanceOf( WP_Error::class, $ineligible );
			$this->assertSame( 'neora_order_not_cancellable', $ineligible->get_error_code() );

			// Owner cancels pending order cleanly.
			$cancelled = $commerce->cancel_order( 12, 901 );
			$this->assertIsArray( $cancelled );
			$this->assertSame( 'cancelled', $cancelled['status'] );
			$this->assertSame( 'cancelled', $pending_order->status );
		} finally {
			unset( $GLOBALS['neora_test_order_map'] );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_order_detail_returns_full_invoice_timeline_tracking_and_sanitized_urls(): void {
		if ( ! class_exists( 'WooCommerce', false ) ) {
			eval( 'class WooCommerce {}' );
		}

		$product = new class() {
			public function get_sku(): string { return 'NEORA-PRO'; }
			public function is_visible(): bool { return true; }
			public function get_permalink(): string { return 'https://example.test/product/pro/'; }
			public function get_image_id(): int { return 301; }
		};

		$item = new class( $product ) {
			public function __construct( private object $product ) {}
			public function get_name(): string { return 'Pro Plan'; }
			public function get_quantity(): int { return 2; }
			public function get_subtotal(): float { return 200000.0; }
			public function get_total(): float { return 180000.0; }
			public function get_product(): object { return $this->product; }
			public function get_formatted_meta_data(): array {
				return [
					(object) [
						'display_key'   => 'Duration',
						'display_value' => '1 Year',
					],
				];
			}
		};

		$order = new class( $item ) {
			public function __construct( private object $item ) {}
			public function get_id(): int { return 950; }
			public function get_customer_id(): int { return 14; }
			public function get_order_number(): string { return '950'; }
			public function get_status(): string { return 'processing'; }
			public function get_date_created(): ?object { return null; }
			public function get_items(): array { return [ $this->item ]; }
			public function get_subtotal(): float { return 200000.0; }
			public function get_discount_total(): float { return 20000.0; }
			public function get_coupon_codes(): array { return [ 'VIP10' ]; }
			public function get_shipping_total(): float { return 30000.0; }
			public function get_shipping_method(): string { return 'Express Post'; }
			public function get_total_tax(): float { return 0.0; }
			public function get_total(): float { return 210000.0; }
			public function get_currency(): string { return 'IRT'; }
			public function get_payment_method_title(): string { return 'Zarinpal'; }
			public function get_transaction_id(): string { return 'ZP-950'; }
			public function get_formatted_billing_address(): string { return 'Tehran<br/>Valiasr St'; }
			public function get_formatted_shipping_address(): string { return 'Tehran<br/>Jordan Blvd'; }
			public function get_billing_email(): string { return 'buyer@example.test'; }
			public function get_billing_phone(): string { return '09123456789'; }
			public function get_customer_order_notes(): array {
				return [
					(object) [
						'comment_content' => 'Packed and ready for courier.',
						'comment_date'    => '2026-12-01 09:00:00',
					],
				];
			}
			public function get_downloadable_items(): array {
				return [
					[
						'download_name' => 'License Key',
						'product_name'  => 'Pro Plan',
						'download_url'  => 'https://example.test/download/950',
					],
					[
						'download_name' => 'Unsafe',
						'product_name'  => 'XSS',
						'download_url'  => 'javascript:alert(1)',
					],
				];
			}
		};

		try {
			$GLOBALS['neora_test_order_950'] = $order;
			if ( ! function_exists( 'wc_get_orders' ) ) {
				eval( 'function wc_get_orders( array $args = [] ): array { return []; }' );
			}
			if ( ! function_exists( 'wc_get_order' ) ) {
				eval( 'function wc_get_order( int $id ): mixed { return 950 === $id ? $GLOBALS["neora_test_order_950"] : null; }' );
			}
			Functions\when( 'user_can' )->justReturn( false );
			Functions\when( 'wp_get_attachment_image_url' )->justReturn( 'https://example.test/uploads/pro.jpg' );
			Functions\when( 'apply_filters' )->alias(
				static function ( string $hook, mixed $val ): mixed {
					if ( 'neora_account_order_tracking' === $hook ) {
						return [
							[
								'label' => 'Tipax Tracking',
								'code'  => 'TPX-8844',
								'url'   => 'https://track.example.test/TPX-8844',
							],
							[
								'label' => 'Bad Link',
								'code'  => 'BAD',
								'url'   => 'javascript:alert(1)',
							],
						];
					}
					return $val;
				}
			);

			$detail = ( new CommerceAccountService() )->get_order_detail( 14, 950 );
			$this->assertIsArray( $detail );
			$this->assertSame( 'NEORA-PRO', $detail['items'][0]['sku'] );
			$this->assertSame( 'Duration: 1 Year', $detail['items'][0]['variation'] );
			$this->assertSame( 'https://example.test/uploads/pro.jpg', $detail['items'][0]['image_url'] );
			$this->assertSame( [ 'VIP10' ], $detail['coupon_codes'] );
			$this->assertSame( 'Express Post', $detail['shipping_method'] );
			$this->assertSame( 'Tehran, Valiasr St', $detail['billing_address'] );
			$this->assertSame( 'buyer@example.test', $detail['customer_email'] );
			$this->assertCount( 3, $detail['status_timeline'] );
			$this->assertCount( 1, $detail['customer_notes'] );
			$this->assertCount( 1, $detail['downloads'] );
			$this->assertSame( 'https://track.example.test/TPX-8844', $detail['tracking'][0]['url'] );
			$this->assertSame( '', $detail['tracking'][1]['url'] );
		} finally {
			unset( $GLOBALS['neora_test_order_950'] );
		}
	}

	public function test_woocommerce_bridge_aligns_view_order_url_with_user_panel(): void {
		Functions\when( 'home_url' )->alias(
			static fn( string $path = '' ): string => 'https://example.test/' . ltrim( $path, '/' )
		);
		Functions\when( 'add_query_arg' )->alias(
			static fn( array $args, string $url ): string => $url . '?' . http_build_query( $args )
		);

		$order  = (object) [ 'id' => 455 ];
		$mocked = new class() {
			public function get_id(): int { return 455; }
		};

		$bridge = new \NeoraStudio\NeoraCore\Modules\WooCommerce\WooCommerceBridgeModule();
		$url    = $bridge->bridge_view_order_url( 'https://example.test/my-account/view-order/455/', $mocked );

		$this->assertSame( 'https://example.test/account/?neora_tab=orders&neora_order=455', $url );
		$this->assertSame(
			'https://example.test/my-account/view-order/455/',
			$bridge->bridge_view_order_url( 'https://example.test/my-account/view-order/455/', $order )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_ticket_history_and_staff_details_update_audit_trail(): void {
		$ticket_meta = [];
		$comments    = [];
		$post        = (object) [
			'ID'           => 810,
			'post_type'    => SupportTicketService::POST_TYPE,
			'post_status'  => 'private',
			'post_author'  => 21,
			'post_title'   => 'Cannot download receipt',
			'post_content' => 'My PDF receipt returns 404.',
			'post_date'    => '2026-12-01 09:00:00',
		];
		$current_uid = 21;

		Functions\when( 'sanitize_textarea_field' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		Functions\when( 'get_current_user_id' )->alias( static function () use ( &$current_uid ): int { return $current_uid; } );
		Functions\when( 'wp_insert_post' )->justReturn( 810 );
		Functions\when( 'get_post' )->justReturn( $post );
		Functions\when( 'get_userdata' )->alias(
			static fn( int $uid ): object => (object) [
				'ID'           => $uid,
				'display_name' => 1 === $uid ? 'Support Agent' : 'Sara',
				'user_email'   => 1 === $uid ? 'agent@example.test' : 'sara@example.test',
			]
		);
		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 1 === $uid && in_array( $cap, [ SupportTicketService::CAP_MANAGE_TICKETS, 'manage_options' ], true )
		);
		Functions\when( 'update_post_meta' )->alias(
			static function ( int $pid, string $key, mixed $val ) use ( &$ticket_meta ): bool {
				$ticket_meta[ $pid . ':' . $key ] = $val;
				return true;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $pid, string $key ) use ( &$ticket_meta ): mixed {
				return $ticket_meta[ $pid . ':' . $key ] ?? '';
			}
		);
		Functions\when( 'wp_insert_comment' )->alias(
			static function ( array $args ) use ( &$comments ): int {
				$cid        = 100 + count( $comments );
				$comments[] = (object) [
					'comment_ID'      => $cid,
					'user_id'         => (int) ( $args['user_id'] ?? 0 ),
					'comment_author'  => (string) ( $args['comment_author'] ?? '' ),
					'comment_content' => (string) ( $args['comment_content'] ?? '' ),
					'comment_type'    => (string) ( $args['comment_type'] ?? SupportTicketService::COMMENT_TYPE ),
					'comment_date'    => '2026-12-01 09:30:00',
				];
				return $cid;
			}
		);
		Functions\when( 'get_comments' )->alias( static function () use ( &$comments ): array { return $comments; } );

		$tickets = new SupportTicketService();
		$created = $tickets->create_ticket( 21, 'Cannot download receipt', 'My PDF receipt returns 404.', 'billing', 'high' );
		$this->assertIsArray( $created );
		$this->assertNotEmpty( $created['history'] );
		$this->assertSame( 'created', $created['history'][0]['event'] );

		// Non-staff customer cannot reassign department/priority via update_ticket_details().
		$forbidden_reassign = $tickets->update_ticket_details( 21, 810, [ 'category' => 'technical', 'priority' => 'low' ] );
		$this->assertInstanceOf( WP_Error::class, $forbidden_reassign );
		$this->assertSame( 'neora_ticket_forbidden', $forbidden_reassign->get_error_code() );

		// Staff can reassign department/priority and reply + track audit events.
		$updated = $tickets->update_ticket_details( 1, 810, [ 'category' => 'technical', 'priority' => 'normal' ] );
		$this->assertIsArray( $updated );
		$this->assertSame( 'technical', $updated['category'] );
		$this->assertSame( 'normal', $updated['priority'] );

		// Meta box save with a reply and closed status preserves 'closed' rather than overwriting with 'answered'.
		$current_uid                          = 1;
		$_POST[ SupportTicketService::ADMIN_NONCE ] = 'valid-nonce';
		$_POST['neora_admin_ticket_category'] = 'technical';
		$_POST['neora_admin_ticket_priority'] = 'normal';
		$_POST['neora_admin_ticket_status']   = 'closed';
		$_POST['neora_admin_ticket_reply']    = 'Closing with resolution attached.';
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );

		$tickets->save_admin_meta_box( 810, $post );
		unset(
			$_POST[ SupportTicketService::ADMIN_NONCE ],
			$_POST['neora_admin_ticket_category'],
			$_POST['neora_admin_ticket_priority'],
			$_POST['neora_admin_ticket_status'],
			$_POST['neora_admin_ticket_reply']
		);

		$final = $tickets->get_ticket_detail( 1, 810 );
		$this->assertIsArray( $final );
		$this->assertSame( 'closed', $final['status'] );
		$events = array_column( $final['history'], 'event' );
		$this->assertContains( 'created', $events );
		$this->assertContains( 'department_changed', $events );
		$this->assertContains( 'priority_changed', $events );
		$this->assertContains( 'reply', $events );
		$this->assertContains( 'status_changed', $events );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_ticket_attachments_validation_and_idor_membership_guard(): void {
		$ticket_meta = [
			'820:_neora_ticket_attachments' => [ 901 ],
		];
		$ticket_post = (object) [
			'ID'           => 820,
			'post_type'    => SupportTicketService::POST_TYPE,
			'post_status'  => 'private',
			'post_author'  => 31,
			'post_title'   => 'Upload error screenshot',
			'post_content' => 'See screenshot.',
			'post_date'    => '2026-12-01 10:00:00',
		];
		$foreign_att = (object) [
			'ID'             => 999,
			'post_type'      => 'attachment',
			'post_parent'    => 777,
			'post_mime_type' => 'image/png',
		];

		Functions\when( 'sanitize_textarea_field' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		Functions\when( 'get_post' )->alias(
			static fn( int $id ) => 820 === $id ? $ticket_post : ( 999 === $id ? $foreign_att : null )
		);
		Functions\when( 'get_post_meta' )->alias(
			static fn( int $pid, string $key ) => $ticket_meta[ $pid . ':' . $key ] ?? ''
		);
		Functions\when( 'get_comments' )->justReturn( [] );
		Functions\when( 'user_can' )->justReturn( false );

		$tickets = new SupportTicketService();

		// 1. Disallowed executable/script extension (.svg / .php) rejected.
		$bad_ext = $tickets->create_ticket(
			31,
			'SVG payload',
			'Attached file',
			'general',
			'normal',
			[
				'name'     => [ 'xss.svg' ],
				'type'     => [ 'image/svg+xml' ],
				'tmp_name' => [ '' ],
				'error'    => [ 0 ],
				'size'     => [ 1200 ],
			]
		);
		$this->assertInstanceOf( WP_Error::class, $bad_ext );
		$this->assertSame( 'neora_ticket_attachment_invalid_type', $bad_ext->get_error_code() );

		// 2. Oversized file (>5MB) rejected.
		$too_big = $tickets->create_ticket(
			31,
			'Large file',
			'Attached file',
			'general',
			'normal',
			[
				'name'     => [ 'huge.pdf' ],
				'type'     => [ 'application/pdf' ],
				'tmp_name' => [ '' ],
				'error'    => [ 0 ],
				'size'     => [ SupportTicketService::MAX_ATTACHMENT_BYTES + 10 ],
			]
		);
		$this->assertInstanceOf( WP_Error::class, $too_big );
		$this->assertSame( 'neora_ticket_attachment_too_large', $too_big->get_error_code() );

		// 3. More than 3 files rejected.
		$too_many = $tickets->create_ticket(
			31,
			'Many files',
			'Attached files',
			'general',
			'normal',
			[
				'name'     => [ 'a.png', 'b.png', 'c.png', 'd.png' ],
				'type'     => [ 'image/png', 'image/png', 'image/png', 'image/png' ],
				'tmp_name' => [ '', '', '', '' ],
				'error'    => [ 0, 0, 0, 0 ],
				'size'     => [ 100, 100, 100, 100 ],
			]
		);
		$this->assertInstanceOf( WP_Error::class, $too_many );
		$this->assertSame( 'neora_ticket_too_many_attachments', $too_many->get_error_code() );

		// 4. Attachment belonging to ticket 777 cannot be downloaded via owned ticket 820 (IDOR protection).
		$idor_att = $tickets->get_authorized_attachment_info( 31, 820, 999 );
		$this->assertInstanceOf( WP_Error::class, $idor_att );
		$this->assertSame( 'neora_ticket_attachment_not_found', $idor_att->get_error_code() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_ticket_inbox_filtering_and_staff_scope_authorization(): void {
		$p1 = (object) [
			'ID'           => 911,
			'post_type'    => SupportTicketService::POST_TYPE,
			'post_status'  => 'private',
			'post_author'  => 41,
			'post_title'   => 'Payment gateway timeout',
			'post_content' => 'Zarinpal timed out on checkout.',
			'post_date'    => '2026-12-01 10:00:00',
		];
		$p2 = (object) [
			'ID'           => 912,
			'post_type'    => SupportTicketService::POST_TYPE,
			'post_status'  => 'private',
			'post_author'  => 42,
			'post_title'   => 'API key question',
			'post_content' => 'How to rotate tokens?',
			'post_date'    => '2026-12-01 11:00:00',
		];
		$meta = [
			'911:_neora_ticket_status'   => 'open',
			'911:_neora_ticket_category' => 'billing',
			'911:_neora_ticket_priority' => 'high',
			'912:_neora_ticket_status'   => 'answered',
			'912:_neora_ticket_category' => 'technical',
			'912:_neora_ticket_priority' => 'normal',
		];

		Functions\when( 'get_posts' )->justReturn( [ $p1, $p2 ] );
		Functions\when( 'get_post_meta' )->alias(
			static fn( int $pid, string $key ) => $meta[ $pid . ':' . $key ] ?? ''
		);
		Functions\when( 'get_userdata' )->alias(
			static fn( int $uid ): object => (object) [ 'ID' => $uid, 'display_name' => 'User ' . $uid ]
		);
		Functions\when( 'user_can' )->alias(
			static fn( int $uid, string $cap ): bool => 1 === $uid && SupportTicketService::CAP_MANAGE_TICKETS === $cap
		);

		$tickets = new SupportTicketService();

		// Non-staff user requesting scope=all is rejected with 403.
		$denied = $tickets->get_tickets_inbox( 41, [ 'scope' => 'all' ] );
		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertSame( 'neora_ticket_forbidden', $denied->get_error_code() );

		// Staff user gets accurate aggregate status counts for all tickets.
		$all_inbox = $tickets->get_tickets_inbox( 1, [ 'scope' => 'all' ] );
		$this->assertIsArray( $all_inbox );
		$this->assertCount( 2, $all_inbox['items'] );
		$this->assertSame( 2, $all_inbox['counts']['all'] );
		$this->assertSame( 1, $all_inbox['counts']['open'] );
		$this->assertSame( 1, $all_inbox['counts']['answered'] );

		// Staff user filters across all tickets by status + category + search.
		$inbox = $tickets->get_tickets_inbox(
			1,
			[
				'scope'    => 'all',
				'status'   => 'open',
				'category' => 'billing',
				'search'   => 'Zarinpal',
			]
		);
		$this->assertIsArray( $inbox );
		$this->assertCount( 1, $inbox['items'] );
		$this->assertSame( 911, $inbox['items'][0]['id'] );
		$this->assertSame( 1, $inbox['counts']['all'] );
		$this->assertSame( 1, $inbox['counts']['open'] );

		$admin_js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/admin/neora-admin.js' );
		$this->assertStringNotContainsString( '.innerHTML', $admin_js );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $admin_js );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_phase2_shell_drawer_navigation_and_legacy_tabs_filter(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->justReturn( 11 );
		$user               = new \stdClass();
		$user->ID           = 11;
		$user->display_name = 'Sara Ahmadi';
		$user->user_email   = 'sara@example.test';
		$user->first_name   = 'Sara';
		$user->last_name    = 'Ahmadi';
		$user->user_login   = 'sara';
		$user->roles        = [ 'subscriber' ];
		Functions\when( 'get_userdata' )->justReturn( $user );
		Functions\when( 'get_user_meta' )->justReturn( [] );
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/account/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( $val )
		);
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/wp-login.php?action=logout' );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );

		Filters\expectApplied( 'neora_account_tabs' )
			->twice()
			->andReturnUsing(
				static function ( array $tabs ): array {
					$tabs['legacy_notes'] = [
						'label'   => 'Legacy Notes',
						'badge'   => '2',
						'content' => '<p>Legacy content</p>',
					];
					return $tabs;
				}
			);

		$module = new UserPanelModule();
		$tabs   = $module->get_tabs( 11 );

		$this->assertSame( 'dashboard', $tabs['dashboard']['icon'] );
		$this->assertSame( 'overview', $tabs['dashboard']['group'] );
		$this->assertSame( 10, $tabs['dashboard']['priority'] );
		$this->assertSame( 'notifications', $tabs['notifications']['badge_key'] );
		$this->assertSame( 'grid', $tabs['legacy_notes']['icon'] );
		$this->assertSame( 'custom', $tabs['legacy_notes']['group'] );
		$this->assertSame( 50, $tabs['legacy_notes']['priority'] );

		$_GET['neora_tab'] = 'legacy_notes';
		$html              = $module->render_panel();

		$this->assertStringContainsString( 'class="neora-ui-shell"', $html );
		$this->assertStringContainsString( 'data-neora-account-topbar="1"', $html );
		$this->assertStringContainsString( 'aria-controls="neora-account-drawer"', $html );
		$this->assertStringContainsString( 'id="neora-account-drawer"', $html );
		$this->assertStringContainsString( 'data-neora-drawer="1"', $html );
		$this->assertStringContainsString( 'data-neora-drawer-close="1"', $html );
		$this->assertStringContainsString( 'data-neora-nav-group="overview"', $html );
		$this->assertStringContainsString( 'data-neora-nav-group="account"', $html );
		$this->assertStringContainsString( 'data-neora-nav-group="system"', $html );
		$this->assertStringContainsString( 'data-neora-nav-group="custom"', $html );
		$this->assertStringContainsString( 'neora-ui-icon', $html );
		$this->assertStringContainsString( 'Legacy Notes', $html );
		$this->assertStringContainsString( 'Legacy content', $html );
	}

	public function test_phase3_account_css_and_js_responsive_drawer_and_safe_dom_contracts(): void {
		$acc_css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-auth-account.css' );
		$acc_js  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-auth-account.js' );

		$this->assertStringContainsString( '.neora-account-topbar', $acc_css );
		$this->assertStringContainsString( '.neora-account-drawer', $acc_css );
		$this->assertStringContainsString( '.neora-ui-nav__group-label', $acc_css );
		$this->assertStringContainsString( '.neora-ui-nav__footer', $acc_css );
		$this->assertStringContainsString( '.neora-order-thumb--placeholder', $acc_css );
		$this->assertStringContainsString( '@media (min-width: 900px)', $acc_css );
		$this->assertStringContainsString( '@media (max-width: 899px)', $acc_css );
		$this->assertStringContainsString( '@media (max-width: 639px)', $acc_css );
		$this->assertStringContainsString( 'body.neora-printing-invoice', $acc_css );
		$this->assertStringNotContainsString( '@media (max-width: 900px)', $acc_css );

		$this->assertStringContainsString( 'initAccountShell', $acc_js );
		$this->assertStringContainsString( 'syncFileInputLabel', $acc_js );
		$this->assertStringContainsString( 'window.NeoraUI.confirm', $acc_js );
		$this->assertStringNotContainsString( '.innerHTML', $acc_js );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $acc_js );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_phase4_security_tab_gates_passkeys_and_trusted_devices_by_auth_settings(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->justReturn( 12 );
		$user               = new \stdClass();
		$user->ID           = 12;
		$user->display_name = 'Reza Nouri';
		$user->user_email   = 'reza@example.test';
		$user->first_name   = 'Reza';
		$user->last_name    = 'Nouri';
		$user->user_login   = 'reza';
		$user->roles        = [ 'subscriber' ];
		Functions\when( 'get_userdata' )->justReturn( $user );
		Functions\when( 'get_user_meta' )->justReturn( [] );
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/account/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( $val )
		);
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/wp-login.php?action=logout' );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );
		Functions\when( 'get_option' )->alias(
			static function ( string $key, mixed $default = false ): mixed {
				if ( 'neora_auth_settings' === $key ) {
					return [
						'enable_passkeys'    => false,
						'enable_risk_stepup' => false,
					];
				}
				return $default;
			}
		);

		if ( ! defined( 'ARRAY_A' ) ) {
			define( 'ARRAY_A', 'ARRAY_A' );
		}
		global $wpdb;
		$wpdb = new class() {
			public string $prefix = 'wp_';
			public function prepare( string $q, mixed ...$args ): string { return $q; }
			/** @return array<int, mixed> */
			public function get_results( string $q, string $output = 'OBJECT' ): array { return []; }
		};

		$module = new UserPanelModule();
		$html   = $module->render_panel( [ 'tab' => 'security' ] );

		$this->assertStringContainsString( 'data-neora-password-form="1"', $html );
		$this->assertStringContainsString( 'data-neora-sessions-panel="1"', $html );
		$this->assertStringNotContainsString( 'data-neora-passkeys-panel="1"', $html );
		$this->assertStringNotContainsString( 'data-neora-devices-panel="1"', $html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_phase4_maybe_enqueue_assets_and_live_passkey_dom_contracts(): void {
		$enqueued_styles = [];
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->alias(
			static function ( string $handle ) use ( &$enqueued_styles ): bool {
				$enqueued_styles[] = $handle;
				return true;
			}
		);
		Functions\when( 'is_singular' )->justReturn( true );
		Functions\when( 'is_page' )->justReturn( true );
		Functions\when( 'get_post' )->justReturn( (object) [ 'post_content' => '<!-- wp:neora/account /-->' ] );
		Functions\when( 'has_shortcode' )->justReturn( false );
		Functions\when( 'has_block' )->alias(
			static fn( string $block ): bool => 'neora/account' === $block
		);
		Functions\when( 'is_account_page' )->justReturn( false );

		$module = new UserPanelModule();
		$module->maybe_enqueue_frontend_assets();
		$this->assertContains( UserPanelModule::FRONTEND_HANDLE, $enqueued_styles );

		$acc_js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-auth-account.js' );
		$this->assertStringContainsString( 'appendPasskeyRow', $acc_js );
		$this->assertStringContainsString( 'data-neora-device-list', $acc_js );
		$this->assertSame( 2, substr_count( $acc_js, 'window.location.reload' ) );
		$this->assertStringNotContainsString( '.innerHTML', $acc_js );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $acc_js );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_phase5_cross_matrix_tabs_rtl_ltr_theme_and_account_page_enqueue(): void {
		if ( ! defined( 'ARRAY_A' ) ) {
			define( 'ARRAY_A', 'ARRAY_A' );
		}
		global $wpdb;
		$wpdb = new class() {
			public string $prefix = 'wp_';
			public function prepare( string $q, mixed ...$args ): string { return $q; }
			/** @return array<int, mixed> */
			public function get_results( string $q, string $output = 'OBJECT' ): array { return []; }
		};

		$is_rtl = true;
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'is_rtl' )->alias( static function () use ( &$is_rtl ): bool { return $is_rtl; } );
		Functions\when( 'get_current_user_id' )->justReturn( 21 );
		$user               = new \stdClass();
		$user->ID           = 21;
		$user->display_name = 'Mina Rad';
		$user->user_email   = 'mina@example.test';
		$user->first_name   = 'Mina';
		$user->last_name    = 'Rad';
		$user->user_login   = 'mina';
		$user->roles        = [ 'subscriber' ];
		Functions\when( 'get_userdata' )->justReturn( $user );
		Functions\when( 'get_user_meta' )->justReturn( [] );
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/my-account/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( $val )
		);
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/wp-login.php?action=logout' );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );
		$enqueued_styles = [];
		Functions\when( 'wp_enqueue_style' )->alias(
			static function ( string $handle ) use ( &$enqueued_styles ): bool {
				$enqueued_styles[] = $handle;
				return true;
			}
		);
		Functions\when( 'get_option' )->alias(
			static function ( string $key, mixed $default = false ): mixed {
				if ( 'neora_auth_settings' === $key ) {
					return [ 'enable_passkeys' => true, 'enable_risk_stepup' => true ];
				}
				return $default;
			}
		);

		// WooCommerce is_account_page() enqueue path.
		Functions\when( 'is_singular' )->justReturn( false );
		Functions\when( 'is_page' )->justReturn( false );
		Functions\when( 'get_post' )->justReturn( null );
		Functions\when( 'is_account_page' )->justReturn( true );

		$module = new UserPanelModule();
		$module->maybe_enqueue_frontend_assets();
		$this->assertContains( UserPanelModule::FRONTEND_HANDLE, $enqueued_styles );

		// Legacy ?neora_tab=overview resolves cleanly to dashboard in RTL + Dark Theme.
		$_GET['neora_tab'] = 'overview';
		$rtl_html          = $module->render_panel( [ 'theme' => 'dark' ] );
		$this->assertStringContainsString( 'dir="rtl"', $rtl_html );
		$this->assertStringContainsString( 'data-neora-theme="dark"', $rtl_html );
		$this->assertStringContainsString( 'data-neora-active-tab="dashboard"', $rtl_html );
		$this->assertStringContainsString( 'data-neora-account-topbar="1"', $rtl_html );

		// Render every core + conditional tab template in LTR mode.
		$is_rtl = false;
		unset( $_GET['neora_tab'] );
		Filters\expectApplied( 'neora_account_addresses_enabled' )->zeroOrMoreTimes()->andReturn( true );
		Filters\expectApplied( 'neora_account_services_enabled' )->zeroOrMoreTimes()->andReturn( true );

		foreach ( [ 'profile', 'security', 'addresses', 'notifications', 'services', 'support', 'settings' ] as $slug ) {
			$tab_html = $module->render_panel( [ 'tab' => $slug ] );
			$this->assertStringContainsString( 'dir="ltr"', $tab_html );
			$this->assertStringContainsString( 'data-neora-active-tab="' . $slug . '"', $tab_html );
		}

		$sec_html = $module->render_panel( [ 'tab' => 'security' ] );
		$this->assertStringContainsString( 'data-neora-passkeys-panel="1"', $sec_html );
		$this->assertStringContainsString( 'data-neora-devices-panel="1"', $sec_html );
		$this->assertStringContainsString( 'data-neora-device-list="1"', $sec_html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_services_and_content_enriches_downloads_subscriptions_and_tab_aliases(): void {
		if ( ! class_exists( 'WooCommerce', false ) ) {
			eval( 'class WooCommerce {}' );
		}
		if ( ! function_exists( 'wc_get_customer_available_downloads' ) ) {
			eval(
				'function wc_get_customer_available_downloads( int $user_id ): array {
					return [
						[
							"download_name"       => "Neora Design System.fig",
							"product_name"        => "UI Kit Pro",
							"downloads_remaining" => "4",
							"access_expires"      => "2027-05-01 00:00:00",
							"download_url"        => "https://example.test/download/?file=uikit",
						],
					];
				}'
			);
		}
		if ( ! function_exists( 'wcs_get_users_subscriptions' ) ) {
			eval(
				'function wcs_get_users_subscriptions( int $user_id ): array {
					return [
						new class() {
							public function get_id(): int { return 702; }
							public function get_status(): string { return "active"; }
							public function get_billing_period(): string { return "month"; }
							public function get_billing_interval(): int { return 1; }
							public function get_formatted_order_total(): string { return "1,200,000 IRT"; }
							public function get_date( string $type ): string { return "next_payment" === $type ? "2027-01-15 10:00:00" : ""; }
							public function get_view_order_url(): string { return "https://example.test/account/?neora_tab=orders&neora_order=702"; }
							public function get_items(): array {
								return [
									new class() {
										public function get_name(): string { return "Studio Retainer"; }
									},
								];
							}
						},
					];
				}'
			);
		}
		Functions\when( 'get_user_meta' )->justReturn( [] );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_account_service_items' === $hook && is_array( $value ) ) {
					$value[] = [
						'type'           => 'Course',
						'title'          => 'Design Systems Mastery',
						'subtitle'       => '6 Lessons',
						'status'         => 'Enrolled',
						'status_variant' => 'info-invalid-falls-back',
						'action_label'   => 'Open Course',
						'action_url'     => 'https://lms.example.test/design-systems/',
					];
				}
				return $value;
			}
		);

		$commerce = new CommerceAccountService();
		$items    = $commerce->get_services_and_content( 18 );
		$this->assertCount( 3, $items );
		$this->assertSame( 'success', $items[0]['status_variant'] );
		$this->assertStringContainsString( 'UI Kit Pro', $items[0]['subtitle'] );
		$this->assertStringContainsString( '4 remaining', $items[0]['subtitle'] );
		$this->assertStringContainsString( '2027-05-01', $items[0]['subtitle'] );
		$this->assertSame( 'Studio Retainer (#702)', $items[1]['title'] );
		$this->assertStringContainsString( '2027-01-15', $items[1]['subtitle'] );
		$this->assertSame( 'success', $items[1]['status_variant'] );
		$this->assertSame( 'https://example.test/account/?neora_tab=orders&neora_order=702', $items[1]['action_url'] );
		$this->assertSame( 'primary', $items[2]['status_variant'] );
		$this->assertSame( 'https://lms.example.test/design-systems/', $items[2]['action_url'] );

		// Alias query tabs (`downloads`, `subscriptions`, `edit-address`, `edit-account`) resolve onto existing sections.
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 18 );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'           => 18,
				'user_login'   => 'neora_18',
				'user_email'   => 'member18@example.test',
				'display_name' => 'Sara',
			]
		);
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/account/' );
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/logout/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . $val
		);

		$panel = new UserPanelModule();
		$this->assertStringContainsString( 'data-neora-active-tab="services"', $panel->render_panel( [ 'tab' => 'downloads' ] ) );
		$this->assertStringContainsString( 'data-neora-active-tab="services"', $panel->render_panel( [ 'tab' => 'subscriptions' ] ) );
		$this->assertStringContainsString( 'data-neora-active-tab="addresses"', $panel->render_panel( [ 'tab' => 'edit-address' ] ) );
		$this->assertStringContainsString( 'data-neora-active-tab="profile"', $panel->render_panel( [ 'tab' => 'edit-account' ] ) );
	}
}
