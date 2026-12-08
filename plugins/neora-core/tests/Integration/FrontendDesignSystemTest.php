<?php
/**
 * Integration tests for Phase 1 Glassmorphism Design System & Frontend UI Core.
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
use NeoraStudio\NeoraCore\Core\HookRegistry;
use NeoraStudio\NeoraCore\Services\Branding\BrandingService;
use NeoraStudio\NeoraCore\Services\Frontend\FrontendAssets;
use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'NEORA_CORE_VERSION' ) ) {
	define( 'NEORA_CORE_VERSION', '0.1.0' );
}
if ( ! defined( 'NEORA_CORE_URL' ) ) {
	define( 'NEORA_CORE_URL', 'https://example.test/wp-content/plugins/neora-core/' );
}

final class FrontendDesignSystemTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'sanitize_html_class' )->alias(
			static fn( string $cls ): string => preg_replace( '/[^A-Za-z0-9_-]/', '', $cls ) ?? ''
		);
	}

	protected function tearDown(): void {
		$prop = new \ReflectionProperty( Bootstrap::class, 'app' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_branding_service_builds_scoped_frontend_tokens_and_rgb(): void {
		$service = new BrandingService();
		$vars    = $service->get_frontend_css_variables( [ 'brand_color' => '#10b981' ] );

		$this->assertSame( '#10b981', $vars['--neora-primary'] );
		$this->assertSame( '16, 185, 129', $vars['--neora-primary-rgb'] );
		$this->assertSame( 'rgba(16, 185, 129, 0.12)', $vars['--neora-primary-soft'] );
		$this->assertSame( 'rgba(16, 185, 129, 0.28)', $vars['--neora-primary-border'] );
		$this->assertArrayHasKey( '--neora-primary-contrast', $vars );

		$css = $service->build_frontend_inline_css( [ 'brand_color' => '#4f46e5' ] );
		$this->assertStringStartsWith( '.neora-ui{', $css );
		$this->assertStringContainsString( '--neora-primary:#4f46e5', $css );
		$this->assertStringContainsString( '--neora-primary-rgb:79, 70, 229', $css );
	}

	public function test_branding_service_frontend_tokens_filter_overrides_and_sanitizes(): void {
		Filters\expectApplied( 'neora_core_frontend_design_tokens' )
			->once()
			->andReturnUsing(
				static function ( array $tokens ): array {
					$tokens['--neora-glass-blur'] = '24px';
					$tokens['unsafe-key']         = 'evil';
					$tokens['--neora-bad']        = '1px; } body { display:none';
					return $tokens;
				}
			);

		$service = new BrandingService();
		$css     = $service->build_frontend_inline_css( [ 'brand_color' => '#4f46e5' ] );

		$this->assertStringContainsString( '--neora-glass-blur:24px', $css );
		$this->assertStringNotContainsString( 'unsafe-key', $css );
		$this->assertStringNotContainsString( '}', rtrim( $css, '}' ) );
	}

	public function test_bootstrap_binds_frontend_assets_and_boots_hooks(): void {
		$app = Bootstrap::create_application();
		$this->assertTrue( $app->container()->has( 'neora.frontend_assets' ) );
		$this->assertInstanceOf( FrontendAssets::class, $app->container()->get( 'neora.frontend_assets' ) );

		$assets = new FrontendAssets();
		$hooks  = new HookRegistry();
		$assets->boot( $hooks );

		$this->assertNotFalse( has_action( 'wp_enqueue_scripts', [ $assets, 'register_assets' ] ) );
		$this->assertNotFalse( has_action( 'wp_enqueue_scripts', [ $assets, 'maybe_enqueue_requested' ] ) );
	}

	public function test_conditional_asset_loading_does_not_enqueue_when_not_requested(): void {
		$assets = new FrontendAssets();

		Functions\expect( 'wp_register_style' )
			->once()
			->with(
				FrontendAssets::STYLE_HANDLE,
				NEORA_CORE_URL . 'assets/frontend/neora-ui.css',
				[],
				NEORA_CORE_VERSION
			);
		Functions\expect( 'wp_add_inline_style' )
			->once()
			->with( FrontendAssets::STYLE_HANDLE, \Mockery::type( 'string' ) );
		Functions\expect( 'wp_register_script' )
			->once()
			->with(
				FrontendAssets::SCRIPT_HANDLE,
				NEORA_CORE_URL . 'assets/frontend/neora-ui.js',
				[],
				NEORA_CORE_VERSION,
				true
			);
		Functions\expect( 'wp_localize_script' )
			->once()
			->with( FrontendAssets::SCRIPT_HANDLE, 'neoraUiConfig', \Mockery::type( 'array' ) );

		Functions\expect( 'wp_enqueue_style' )->never();
		Functions\expect( 'wp_enqueue_script' )->never();

		$assets->register_assets();
		$assets->maybe_enqueue_requested();

		$this->assertTrue( $assets->is_registered() );
		$this->assertFalse( $assets->is_enqueued() );
	}

	public function test_conditional_asset_loading_enqueues_once_when_requested(): void {
		$assets = new FrontendAssets();

		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );

		Functions\expect( 'wp_enqueue_style' )->once()->with( FrontendAssets::STYLE_HANDLE );
		Functions\expect( 'wp_enqueue_script' )->once()->with( FrontendAssets::SCRIPT_HANDLE );
		Actions\expectDone( 'neora_core_enqueue_frontend_assets' )->once()->with( $assets );

		$assets->request();
		$assets->maybe_enqueue_requested();
		$assets->enqueue();

		$this->assertTrue( $assets->is_registered() );
		$this->assertTrue( $assets->is_enqueued() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rtl_and_ltr_detection_and_root_attributes(): void {
		$assets = new FrontendAssets();

		// Default en_US -> LTR.
		$this->assertFalse( $assets->is_rtl() );
		$this->assertSame( 'ltr', $assets->get_direction() );

		// Simulate WordPress is_rtl() returning true (e.g., fa_IR site).
		Functions\when( 'is_rtl' )->justReturn( true );
		$this->assertTrue( $assets->is_rtl() );
		$this->assertSame( 'rtl', $assets->get_direction() );

		$attrs_html = $assets->render_root_attributes(
			[
				'surface' => 'auth_modal',
				'theme'   => 'dark',
				'class'   => 'my-panel',
			]
		);

		$this->assertStringContainsString( 'class="neora-ui neora-ui--glass my-panel"', $attrs_html );
		$this->assertStringContainsString( 'dir="rtl"', $attrs_html );
		$this->assertStringContainsString( 'data-neora-theme="dark"', $attrs_html );
		$this->assertStringContainsString( 'data-neora-surface="auth_modal"', $attrs_html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rtl_direction_can_be_overridden_via_filter(): void {
		Functions\when( 'is_rtl' )->justReturn( true );
		Filters\expectApplied( 'neora_core_is_rtl' )->once()->andReturn( false );

		$assets = new FrontendAssets();
		$this->assertSame( 'ltr', $assets->get_direction() );
	}

	public function test_ui_components_render_escaped_glass_and_rtl_safe_primitives(): void {
		$phone_html = UiComponents::phone_field(
			[
				'id'      => 'login-mobile',
				'country' => 'IR',
				'hint'    => 'We will send a 5-digit SMS code.',
			]
		);

		$this->assertStringContainsString( 'class="neora-ui-phone-group" dir="ltr"', $phone_html );
		$this->assertStringContainsString( 'value="IR" selected="selected"', $phone_html );
		$this->assertStringContainsString( 'name="mobile"', $phone_html );

		$otp_html = UiComponents::otp_field( [ 'id' => 'login-otp', 'length' => 5 ] );
		$this->assertSame( 5, substr_count( $otp_html, 'class="neora-ui-otp-digit"' ) );
		$this->assertStringContainsString( 'data-neora-otp-group="1" dir="ltr"', $otp_html );
		$this->assertStringContainsString( 'data-neora-otp-value="1"', $otp_html );

		$btn_html = UiComponents::button(
			[
				'label'   => 'Sign In',
				'variant' => 'primary',
				'type'    => 'submit',
				'block'   => true,
			]
		);
		$this->assertStringContainsString( 'neora-ui-btn neora-ui-btn--primary neora-ui-btn--block', $btn_html );
		$this->assertStringContainsString( 'type="submit"', $btn_html );

		$badge_html = UiComponents::badge( 'Active', 'success' );
		$this->assertStringContainsString( 'neora-ui-badge neora-ui-badge--success', $badge_html );

		$alert_html = UiComponents::alert( 'Invalid code', 'danger', [ 'title' => 'Error' ] );
		$this->assertStringContainsString( 'neora-ui-alert--danger', $alert_html );
		$this->assertStringContainsString( 'role="alert"', $alert_html );

		$empty_html = UiComponents::empty_state(
			[
				'title'        => 'No orders yet',
				'description'  => 'Your recent orders will appear here.',
				'action_label' => 'Browse Shop',
				'action_href'  => 'https://example.test/shop/',
			]
		);
		$this->assertStringContainsString( 'neora-ui-empty', $empty_html );
		$this->assertStringContainsString( 'https://example.test/shop/', $empty_html );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_procedural_helpers_delegate_to_frontend_assets(): void {
		Functions\when( 'is_rtl' )->justReturn( true );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\expect( 'wp_enqueue_style' )->once()->with( FrontendAssets::STYLE_HANDLE );
		Functions\expect( 'wp_enqueue_script' )->once()->with( FrontendAssets::SCRIPT_HANDLE );

		$this->assertInstanceOf( FrontendAssets::class, neora_frontend_assets() );
		$this->assertTrue( neora_is_rtl() );
		$this->assertTrue( neora_enqueue_ui() );

		$root_attrs = neora_ui_root_attributes( [ 'surface' => 'account' ] );
		$this->assertStringContainsString( 'dir="rtl"', $root_attrs );
		$this->assertStringContainsString( 'data-neora-surface="account"', $root_attrs );
	}

	public function test_frontend_stylesheet_and_script_enforce_glassmorphism_and_logical_properties(): void {
		$css_path = dirname( __DIR__, 2 ) . '/assets/frontend/neora-ui.css';
		$js_path  = dirname( __DIR__, 2 ) . '/assets/frontend/neora-ui.js';
		$this->assertFileExists( $css_path );
		$this->assertFileExists( $js_path );

		$css = (string) file_get_contents( $css_path );
		$this->assertStringContainsString( '.neora-ui', $css );
		$this->assertStringContainsString( 'backdrop-filter:', $css );
		$this->assertStringContainsString( '--neora-glass-bg', $css );
		$this->assertStringContainsString( 'padding-inline:', $css );
		$this->assertStringContainsString( 'margin-block-end:', $css );
		$this->assertStringContainsString( '[data-neora-theme="dark"]', $css );

		$js = (string) file_get_contents( $js_path );
		$this->assertStringContainsString( 'window.NeoraUI', $js );
		$this->assertStringContainsString( 'neora:otp-complete', $js );
	}

	public function test_phase1_foundation_primitives_and_drawer_contracts(): void {
		$icon_html = UiComponents::icon( 'chevron-start' );
		$this->assertStringContainsString( 'neora-ui-icon neora-ui-icon--flip-rtl', $icon_html );
		$this->assertStringContainsString( '<svg ', $icon_html );

		$switch_html = UiComponents::switch_field(
			[
				'id'          => 'pref-sms',
				'name'        => 'sms_enabled',
				'label'       => 'SMS Alerts',
				'description' => 'Receive order updates via SMS.',
				'checked'     => true,
			]
		);
		$this->assertStringContainsString( 'class="neora-ui-switch"', $switch_html );
		$this->assertStringContainsString( 'role="switch"', $switch_html );
		$this->assertStringContainsString( 'checked="checked"', $switch_html );

		$file_html = UiComponents::file_field(
			[
				'id'    => 'avatar-file',
				'name'  => 'avatar',
				'label' => 'Profile Photo',
				'attrs' => [ 'data-neora-avatar-input' => '1' ],
			]
		);
		$this->assertStringContainsString( 'class="neora-ui-file"', $file_html );
		$this->assertStringContainsString( 'data-neora-avatar-input="1"', $file_html );
		$this->assertStringContainsString( 'data-neora-file-label="1"', $file_html );

		$modal_html = UiComponents::modal(
			[
				'id'    => 'test-modal',
				'title' => 'Confirm',
				'size'  => 'lg',
				'body'  => '<p>Body</p>',
			]
		);
		$this->assertStringContainsString( 'neora-ui-modal__dialog--lg', $modal_html );
		$this->assertStringContainsString( 'neora-ui-modal__header', $modal_html );
		$this->assertStringContainsString( 'data-neora-modal-close="1"', $modal_html );

		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-ui.css' );
		$this->assertStringNotContainsString( 'html {', $css );
		$this->assertStringContainsString( '.neora-ui-drawer', $css );
		$this->assertStringContainsString( '.neora-ui[dir="rtl"] .neora-ui-drawer', $css );
		$this->assertStringContainsString( '.neora-ui[dir="ltr"] .neora-ui-drawer', $css );
		$this->assertStringContainsString( '@media (min-width: 900px)', $css );

		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/frontend/neora-ui.js' );
		$this->assertStringContainsString( 'openDrawer', $js );
		$this->assertStringContainsString( 'closeDrawer', $js );
		$this->assertStringContainsString( 'neora-ui-scroll-locked', $js );
		$this->assertStringNotContainsString( '.innerHTML', $js );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $js );
	}
}
