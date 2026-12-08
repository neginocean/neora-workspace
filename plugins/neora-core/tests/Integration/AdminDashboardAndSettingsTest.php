<?php
/**
 * Integration tests for Phase 0B Admin Dashboard & Modular Settings architecture.
 *
 * @package NeoraStudio\NeoraCore\Tests\Integration
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NeoraStudio\NeoraCore\Admin\AdminMenu;
use NeoraStudio\NeoraCore\Admin\Settings\GeneralSettingsTab;
use NeoraStudio\NeoraCore\Admin\Settings\RegionalSettingsTab;
use NeoraStudio\NeoraCore\Admin\Settings\SettingsTabInterface;
use NeoraStudio\NeoraCore\Admin\Settings\SmsSettingsTab;
use NeoraStudio\NeoraCore\Admin\SettingsPage;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Core\HookRegistry;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'NEORA_CORE_VERSION' ) ) {
	define( 'NEORA_CORE_VERSION', '0.1.0' );
}
if ( ! defined( 'NEORA_CORE_PATH' ) ) {
	define( 'NEORA_CORE_PATH', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'NEORA_CORE_URL' ) ) {
	define( 'NEORA_CORE_URL', 'https://example.test/wp-content/plugins/neora-core/' );
}

final class AdminDashboardAndSettingsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'get_option' )->justReturn( [] );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'sanitize_html_class' )->returnArg();
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'admin_url' )->alias(
			static fn( string $path = '' ): string => 'https://example.test/wp-admin/' . ltrim( $path, '/' )
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( array $args, string $url ): string {
				return $url . '?' . http_build_query( $args );
			}
		);
		Functions\when( 'wp_create_nonce' )->justReturn( 'test-nonce' );
		Functions\when( 'settings_fields' )->justReturn( null );
		Functions\when( 'do_settings_sections' )->justReturn( null );
		Functions\when( 'settings_errors' )->justReturn( null );
		Functions\when( 'selected' )->justReturn( '' );
		Functions\when( 'checked' )->justReturn( '' );
		Functions\when( 'disabled' )->justReturn( '' );
		Functions\when( 'get_bloginfo' )->justReturn( '6.7' );
	}

	protected function tearDown(): void {
		unset( $_GET['tab'] );
		$prop = new \ReflectionProperty( Bootstrap::class, 'app' );
		$prop->setAccessible( true );
		$prop->setValue( null, null );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_builtin_settings_tabs_implement_interface_and_register(): void {
		$page = new SettingsPage();
		$tabs = $page->get_builtin_tabs();

		$this->assertSame( [ 'general', 'regional', 'sms' ], array_keys( $tabs ) );
		foreach ( $tabs as $tab ) {
			$this->assertInstanceOf( SettingsTabInterface::class, $tab );
			$this->assertNotSame( '', $tab->get_title() );
			$this->assertNotSame( '', $tab->get_description() );
		}

		Functions\expect( 'register_setting' )->times( 3 )->andReturn( true );
		Functions\expect( 'add_settings_section' )->atLeast()->times( 5 )->andReturn( true );
		Functions\expect( 'add_settings_field' )->atLeast()->times( 20 )->andReturn( true );

		$page->register_settings();
		$this->addToAssertionCount( 1 );
	}

	public function test_settings_page_renders_builtin_and_custom_filter_tabs(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$_GET['tab'] = 'sms';
		ob_start();
		( new SettingsPage() )->render_settings_page();
		$sms_html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Gateway Readiness', $sms_html );
		$this->assertStringContainsString( 'neora-test-sms-phone', $sms_html );
		$this->assertStringContainsString( 'neora-sms-queue-card', $sms_html );
		$this->assertStringContainsString( 'aria-current="page"', $sms_html );

		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, mixed $value ): mixed {
				if ( 'neora_core_settings_tabs' === $hook && is_array( $value ) ) {
					$value['custom_tab'] = [
						'title'    => 'Custom Addon',
						'callback' => static function (): void {
							echo '<p>Custom Addon Form</p>';
						},
					];
				}
				return $value;
			}
		);

		$_GET['tab'] = 'custom_tab';
		ob_start();
		( new SettingsPage() )->render_settings_page();
		$custom_html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Custom Addon Form', $custom_html );
		$this->assertStringContainsString( '<div class="neora-card">', $custom_html );
	}

	public function test_admin_menu_categorizes_modules_into_features_bridges_and_core(): void {
		$app     = Bootstrap::create_application();
		$modules = $app->module_manager()->all();
		$menu    = new AdminMenu();

		$grouped = $menu->categorize_modules( $modules );

		$this->assertSame( [ 'features', 'integrations', 'core' ], array_keys( $grouped ) );
		$this->assertArrayHasKey( 'neora/auth', $grouped['features']['modules'] );
		$this->assertArrayHasKey( 'neora/services', $grouped['features']['modules'] );
		$this->assertArrayHasKey( 'neora/portfolio', $grouped['features']['modules'] );
		$this->assertArrayHasKey( 'neora/woocommerce', $grouped['integrations']['modules'] );
		$this->assertArrayHasKey( 'neora/polylang', $grouped['integrations']['modules'] );
		$this->assertArrayHasKey( 'neora/admin-menu', $grouped['core']['modules'] );
		$this->assertArrayHasKey( 'neora/settings-page', $grouped['core']['modules'] );
	}

	public function test_admin_menu_dashboard_renders_platform_overview_and_grouped_modules(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->alias(
			static fn( string $action ): string => '<input type="hidden" name="_wpnonce" value="nonce_' . $action . '" />'
		);

		$menu = new AdminMenu();

		$overview = $menu->build_platform_overview();
		$this->assertSame( 'melipayamak', $overview['sms_provider_key'] );
		$this->assertTrue( $overview['sms_sandbox_mode'] );
		$this->assertFalse( $overview['secret_decrypt_error'] );
		$this->assertArrayHasKey( 'queue_stats', $overview );
		$this->assertArrayHasKey( 'currency_code', $overview );

		$css = $menu->build_admin_layout_css();
		$this->assertStringContainsString( '.neora-overview-grid', $css );
		$this->assertStringContainsString( '.neora-module-group', $css );

		Bootstrap::init();
		ob_start();
		$menu->render_dashboard();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Platform Overview', $html );
		$this->assertStringContainsString( 'Feature Modules', $html );
		$this->assertStringContainsString( 'Ecosystem Bridges', $html );
		$this->assertStringContainsString( 'Core Infrastructure', $html );
		$this->assertStringContainsString( 'name="neora_modules[neora/auth]"', $html );
	}

	public function test_sms_settings_tab_shows_decryption_warning_when_secret_corrupted(): void {
		Functions\when( 'wp_salt' )->justReturn( 'test-salt' );
		Functions\when( 'get_option' )->justReturn(
			[
				'sandbox_mode'   => false,
				'webhook_secret' => 'neora_enc_v1:' . base64_encode( random_bytes( 64 ) ),
			]
		);

		ob_start();
		( new SmsSettingsTab() )->render( 'sms' );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Live Delivery', $html );
		$this->assertStringContainsString( 'Decryption Attention Required', $html );
	}
}
