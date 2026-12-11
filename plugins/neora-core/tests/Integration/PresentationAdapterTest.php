<?php
/**
 * Integration tests for Phase 1 Presentation Adapter, View Models, WooCommerce Boundary, and Headless SDK.
 *
 * @package NeoraStudio\NeoraCore\Tests\Integration
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use NeoraStudio\NeoraCore\Contracts\AdapterRegistry;
use NeoraStudio\NeoraCore\Contracts\PresentationAdapterInterface;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AccountViewModel;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AuthViewModel;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Modules\Account\UserPanelModule;
use NeoraStudio\NeoraCore\Modules\Auth\AuthModule;
use NeoraStudio\NeoraCore\Modules\WooCommerce\WooCommerceBridgeModule;
use NeoraStudio\NeoraCore\Services\Frontend\FrontendAssets;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'NEORA_CORE_VERSION' ) ) {
	define( 'NEORA_CORE_VERSION', '0.1.0' );
}
if ( ! defined( 'NEORA_CORE_URL' ) ) {
	define( 'NEORA_CORE_URL', 'https://example.test/wp-content/plugins/neora-core/' );
}

final class PresentationAdapterTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		AdapterRegistry::reset_fallback();
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'sanitize_text_field' )->alias(
			static fn( string $value ): string => trim( strip_tags( $value ) )
		);
		Functions\when( 'sanitize_html_class' )->alias(
			static fn( string $cls ): string => preg_replace( '/[^A-Za-z0-9_-]/', '', $cls ) ?? ''
		);
		Functions\when( 'wp_unslash' )->returnArg();
	}

	protected function tearDown(): void {
		unset( $_GET['neora_tab'], $_GET['neora_order'], $_GET['neora_magic'], $_GET['neora_stepup'], $_GET['neora_auth_error'] );
		AdapterRegistry::reset_fallback();
		$prop = new \ReflectionProperty( Bootstrap::class, 'app' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_bootstrap_binds_adapter_registry_and_discovers_on_after_setup_theme(): void {
		Bootstrap::init();

		$app = Bootstrap::app();
		$this->assertNotNull( $app );
		$this->assertTrue( $app->container()->has( 'neora.adapters' ) );
		$registry = neora_adapter_registry();
		$this->assertInstanceOf( AdapterRegistry::class, $registry );
		$this->assertNotFalse( has_action( 'after_setup_theme' ) );

		$adapter = $this->create_stub_adapter( '1.0', 'neora-theme' );
		Actions\expectDone( 'neora_core_register_presentation_adapter' )->once()->with( $registry );
		Filters\expectApplied( 'neora_core_presentation_adapter' )->once()->with( null, $registry )->andReturn( $adapter );

		$discovered = $registry->discover();
		$this->assertSame( $adapter, $discovered );
		$this->assertTrue( $registry->has_active() );
	}

	public function test_adapter_registry_validates_api_version_and_rejects_incompatible_adapters(): void {
		$registry = new AdapterRegistry();

		$bad_version = $this->create_stub_adapter( '2.0', 'future-theme' );
		Actions\expectDone( 'neora_core_adapter_rejected' )->once()->with( $bad_version, 'incompatible_api_version' );
		$this->assertFalse( $registry->register( $bad_version ) );
		$this->assertFalse( $registry->has_active() );

		$empty_slug = $this->create_stub_adapter( '1.0', '' );
		Actions\expectDone( 'neora_core_adapter_rejected' )->once()->with( $empty_slug, 'empty_slug' );
		$this->assertFalse( $registry->register( $empty_slug ) );

		$valid = $this->create_stub_adapter( '1.0', 'neora-theme' );
		Actions\expectDone( 'neora_core_adapter_registered' )->once()->with( $valid );
		$this->assertTrue( $registry->register( $valid ) );
		$this->assertTrue( $registry->has_active() );
		$this->assertTrue( $registry->has_active( 'auth' ) );
		$this->assertTrue( $registry->has_active( 'account' ) );
		$this->assertFalse( $registry->should_enqueue_core_styles() );
		$this->assertFalse( $registry->should_enqueue_core_scripts() );
		$this->assertFalse( $registry->overrides_woocommerce_account() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_auth_module_delegates_to_adapter_and_suppresses_core_styles(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'is_rtl' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );

		$enqueued_styles  = [];
		$enqueued_scripts = [];
		Functions\when( 'wp_enqueue_style' )->alias(
			static function ( string $handle ) use ( &$enqueued_styles ): bool {
				$enqueued_styles[] = $handle;
				return true;
			}
		);
		Functions\when( 'wp_enqueue_script' )->alias(
			static function ( string $handle ) use ( &$enqueued_scripts ): bool {
				$enqueued_scripts[] = $handle;
				return true;
			}
		);

		$captured_model = null;
		$adapter        = $this->create_stub_adapter(
			'1.0',
			'neora-theme',
			false,
			false,
			false,
			static function ( AuthViewModel $model ) use ( &$captured_model ): string {
				$captured_model = $model;
				return '<section data-theme-adapter="neora-theme" dir="' . esc_attr( $model->direction ) . '">' . esc_html( $model->title ) . '</section>';
			}
		);

		$this->assertTrue( neora_register_presentation_adapter( $adapter ) );

		$html = neora_render_auth_form(
			[
				'title'    => 'Client Sign In',
				'redirect' => 'https://example.test/dashboard/',
			]
		);

		$this->assertSame( '<section data-theme-adapter="neora-theme" dir="rtl">Client Sign In</section>', $html );
		$this->assertInstanceOf( AuthViewModel::class, $captured_model );
		$this->assertSame( 'rtl', $captured_model->direction );
		$this->assertTrue( $captured_model->is_rtl );
		$this->assertSame( 'card', $captured_model->mode );
		$this->assertArrayHasKey( 'mobile_otp', $captured_model->methods );
		$this->assertSame( [], $enqueued_styles );
		$this->assertContains( FrontendAssets::SDK_HANDLE, $enqueued_scripts );
		$this->assertNotContains( FrontendAssets::SCRIPT_HANDLE, $enqueued_scripts );
		$this->assertNotContains( AuthModule::FRONTEND_HANDLE, $enqueued_scripts );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_user_panel_delegates_to_adapter_with_guest_and_tab_view_models(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );

		$captured_guest = null;
		$captured_auth  = null;
		$adapter        = $this->create_stub_adapter(
			'1.0',
			'neora-theme',
			false,
			false,
			false,
			null,
			static function ( AccountViewModel $model ) use ( &$captured_guest, &$captured_auth ): string {
				if ( ! $model->logged_in ) {
					$captured_guest = $model;
					return '<div data-adapter-account="guest"></div>';
				}
				$captured_auth = $model;
				return '<main data-adapter-account="member" data-tab="' . esc_attr( $model->active_tab ) . '">' . esc_html( $model->tab_title ) . '</main>';
			}
		);

		$this->assertTrue( neora_register_presentation_adapter( $adapter ) );

		$guest_html = neora_render_account_panel();
		$this->assertSame( '<div data-adapter-account="guest"></div>', $guest_html );
		$this->assertInstanceOf( AccountViewModel::class, $captured_guest );
		$this->assertSame( 'auth', $captured_guest->guest_mode );
		$this->assertInstanceOf( AuthViewModel::class, $captured_guest->auth_model );

		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 9 );
		Functions\when( 'get_userdata' )->justReturn(
			(object) [
				'ID'           => 9,
				'user_login'   => 'client9',
				'display_name' => 'Sara Bahrami',
				'first_name'   => 'Sara',
				'last_name'    => 'Bahrami',
				'user_email'   => 'sara@example.test',
				'roles'        => [ 'subscriber' ],
			]
		);
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'get_avatar_url' )->justReturn( '' );
		Functions\when( 'get_posts' )->justReturn( [] );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/account/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( string $key, string $val, string $url ): string => $url . '?' . $key . '=' . rawurlencode( $val )
		);
		Functions\when( 'wp_logout_url' )->justReturn( 'https://example.test/wp-login.php?action=logout' );

		Filters\expectApplied( 'neora_account_tabs' )
			->once()
			->andReturnUsing(
				static function ( array $tabs ): array {
					$tabs['invoices'] = [
						'label'   => 'Client Invoices',
						'content' => '<p>Invoice table</p>',
					];
					return $tabs;
				}
			);

		$_GET['neora_tab'] = 'invoices';
		$member_html       = neora_render_account_panel();
		$this->assertSame( '<main data-adapter-account="member" data-tab="invoices">Client Invoices</main>', $member_html );
		$this->assertInstanceOf( AccountViewModel::class, $captured_auth );
		$this->assertTrue( $captured_auth->logged_in );
		$this->assertSame( 'custom', $captured_auth->tab_data['type'] ?? '' );
		$this->assertSame( '<p>Invoice table</p>', $captured_auth->tab_data['custom_html'] ?? '' );
		$this->assertArrayHasKey( 'invoices', $captured_auth->tabs );
		$this->assertSame( 'https://example.test/account/?neora_tab=invoices', $captured_auth->tabs['invoices']['url'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_my_account_and_view_order_url_preserved_when_adapter_does_not_override(): void {
		$enqueued = [];
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->alias(
			static function ( string $handle ) use ( &$enqueued ): bool {
				$enqueued[] = $handle;
				return true;
			}
		);
		Functions\when( 'is_singular' )->justReturn( false );
		Functions\when( 'is_page' )->justReturn( false );
		Functions\when( 'get_post' )->justReturn( null );
		Functions\when( 'is_account_page' )->justReturn( true );
		Functions\when( 'home_url' )->alias(
			static fn( string $path = '' ): string => 'https://example.test/' . ltrim( $path, '/' )
		);
		Functions\when( 'add_query_arg' )->alias(
			static fn( array $args, string $url ): string => $url . '?' . http_build_query( $args )
		);

		$non_override_adapter = $this->create_stub_adapter( '1.0', 'neora-theme', false, false, false );
		$this->assertTrue( neora_register_presentation_adapter( $non_override_adapter ) );

		$panel = new UserPanelModule();
		$panel->maybe_enqueue_frontend_assets();
		$this->assertSame( [], $enqueued );

		$mock_order = new class() {
			public function get_id(): int {
				return 455;
			}
		};
		$bridge = new WooCommerceBridgeModule();
		$native = 'https://example.test/my-account/view-order/455/';
		$this->assertSame( $native, $bridge->bridge_view_order_url( $native, $mock_order ) );

		$override_adapter = $this->create_stub_adapter( '1.0', 'custom-wc-override', false, false, true );
		$this->assertTrue( neora_register_presentation_adapter( $override_adapter ) );
		$this->assertSame( 'https://example.test/account/?neora_tab=orders&neora_order=455', $bridge->bridge_view_order_url( $native, $mock_order ) );
	}

	public function test_headless_sdk_script_exists_and_enforces_safe_dom_and_class_isolation(): void {
		$sdk_path = dirname( __DIR__, 2 ) . '/assets/frontend/neora-core-sdk.js';
		$this->assertFileExists( $sdk_path );
		$sdk = (string) file_get_contents( $sdk_path );

		$this->assertStringContainsString( 'window.NeoraCoreSDK', $sdk );
		$this->assertStringContainsString( 'data-neora-otp-group', $sdk );
		$this->assertStringContainsString( 'neora:otp-complete', $sdk );
		$this->assertStringNotContainsString( '.innerHTML', $sdk );
		$this->assertStringNotContainsString( '.outerHTML', $sdk );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $sdk );
	}

	private function create_stub_adapter(
		string $api_version,
		string $slug,
		bool $core_styles = false,
		bool $core_scripts = false,
		bool $override_wc = false,
		?callable $auth_renderer = null,
		?callable $account_renderer = null
	): PresentationAdapterInterface {
		return new class(
			$api_version,
			$slug,
			$core_styles,
			$core_scripts,
			$override_wc,
			$auth_renderer,
			$account_renderer
		) implements PresentationAdapterInterface {

			private string $api_version;
			private string $slug;
			private bool $core_styles;
			private bool $core_scripts;
			private bool $override_wc;
			/** @var callable|null */
			private $auth_renderer;
			/** @var callable|null */
			private $account_renderer;

			public function __construct(
				string $api_version,
				string $slug,
				bool $core_styles,
				bool $core_scripts,
				bool $override_wc,
				?callable $auth_renderer,
				?callable $account_renderer
			) {
				$this->api_version      = $api_version;
				$this->slug             = $slug;
				$this->core_styles      = $core_styles;
				$this->core_scripts     = $core_scripts;
				$this->override_wc      = $override_wc;
				$this->auth_renderer    = $auth_renderer;
				$this->account_renderer = $account_renderer;
			}

			public function get_api_version(): string {
				return $this->api_version;
			}

			public function get_slug(): string {
				return $this->slug;
			}

			public function supports( string $surface ): bool {
				return in_array( $surface, [ 'auth', 'account' ], true );
			}

			public function should_enqueue_core_styles(): bool {
				return $this->core_styles;
			}

			public function should_enqueue_core_scripts(): bool {
				return $this->core_scripts;
			}

			public function overrides_woocommerce_account(): bool {
				return $this->override_wc;
			}

			public function render_auth( AuthViewModel $model ): string {
				return null !== $this->auth_renderer ? (string) call_user_func( $this->auth_renderer, $model ) : '';
			}

			public function render_account( AccountViewModel $model ): string {
				return null !== $this->account_renderer ? (string) call_user_func( $this->account_renderer, $model ) : '';
			}
		};
	}
}
