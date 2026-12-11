<?php
/**
 * Integration tests for Phase 6 CorePresentationAdapter, CoreSurfaceRenderer,
 * WooCommerce preservation boundary, and child-theme template overrides.
 *
 * @package NeoraTheme\Tests
 */

declare(strict_types=1);

namespace NeoraTheme\Tests;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use NeoraStudio\NeoraCore\Contracts\AdapterRegistry;
use NeoraStudio\NeoraCore\Contracts\PresentationAdapterInterface;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AccountViewModel;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AuthViewModel;
use NeoraTheme\Assets\AssetManager;
use NeoraTheme\Compat\LocaleContext;
use NeoraTheme\Compat\SeoCompat;
use NeoraTheme\Core\ThemeKernel;
use NeoraTheme\Integration\CorePresentationAdapter;
use NeoraTheme\Integration\CoreSurfaceRenderer;
use NeoraTheme\Templates\TemplateLocator;
use PHPUnit\Framework\TestCase;

final class Phase6CoreIntegrationTest extends TestCase {
	private string $temp_dir = '';

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'sanitize_key' )->alias(
			static fn( string $key ): string => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''
		);
		Functions\when( 'sanitize_html_class' )->alias(
			static fn( string $cls ): string => preg_replace( '/[^A-Za-z0-9_-]/', '', $cls ) ?? ''
		);
		ThemeKernel::reset();
		AdapterRegistry::reset_fallback();
		$this->temp_dir = sys_get_temp_dir() . '/neora-p6-test-' . uniqid( '', true );
		mkdir( $this->temp_dir, 0777, true );
	}

	protected function tearDown(): void {
		$this->remove_dir( $this->temp_dir );
		ThemeKernel::reset();
		AdapterRegistry::reset_fallback();
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_adapter_delegates_surfaces_to_core_by_default_and_supports_opt_in_theme_templates(): void {
		$adapter = new CorePresentationAdapter( new CoreSurfaceRenderer() );

		$this->assertInstanceOf( PresentationAdapterInterface::class, $adapter );
		$this->assertSame( PresentationAdapterInterface::API_VERSION, $adapter->get_api_version() );
		$this->assertSame( 'neora-theme', $adapter->get_slug() );
		$this->assertFalse( $adapter->supports( 'auth' ) );
		$this->assertFalse( $adapter->supports( 'account' ) );
		$this->assertTrue( $adapter->should_enqueue_core_styles() );
		$this->assertTrue( $adapter->should_enqueue_core_scripts() );
		$this->assertFalse( $adapter->overrides_woocommerce_account() );

		Filters\expectApplied( 'neora_theme_use_theme_core_templates' )->zeroOrMoreTimes()->andReturn( true );
		$this->assertTrue( $adapter->supports( 'auth' ) );
		$this->assertTrue( $adapter->supports( 'account' ) );
		$this->assertFalse( $adapter->should_enqueue_core_styles() );
		$this->assertFalse( $adapter->should_enqueue_core_scripts() );

		Filters\expectApplied( 'neora_theme_override_woocommerce_account' )->once()->andReturn( true );
		$this->assertTrue( $adapter->overrides_woocommerce_account() );
	}

	public function test_theme_kernel_registers_adapter_and_renders_opt_in_auth_modal_and_account(): void {
		$parent_dir = $this->temp_dir . '/parent';
		mkdir( $parent_dir . '/dist/.vite', 0777, true );
		file_put_contents(
			$parent_dir . '/dist/.vite/manifest.json',
			json_encode(
				[
					'src/styles/main.css'          => [ 'file' => 'css/styles-1.css' ],
					'src/main.js'                  => [ 'file' => 'js/main-1.js' ],
					'src/components/core-auth.js'  => [ 'file' => 'js/component-core-auth-1.js' ],
					'src/components/modal.js'      => [ 'file' => 'js/component-modal-1.js' ],
				]
			)
		);

		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory_uri' )->justReturn( NEORA_THEME_URI );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );

		$enqueued_scripts = [];
		Functions\when( 'wp_enqueue_script' )->alias(
			static function ( string $handle, string $src ) use ( &$enqueued_scripts ): void {
				$enqueued_scripts[ $handle ] = $src;
			}
		);

		$locale   = new LocaleContext();
		$assets   = new AssetManager( $locale, $parent_dir, 'https://example.test/wp-content/themes/neora-theme' );
		$renderer = new CoreSurfaceRenderer( new TemplateLocator(), $assets );
		$kernel   = new ThemeKernel( $locale, new SeoCompat(), new TemplateLocator(), $assets, null, null, null, null, $renderer );

		$registry = new AdapterRegistry();
		$kernel->register_core_presentation_adapter( $registry );

		$adapter = $registry->get();
		$this->assertInstanceOf( CorePresentationAdapter::class, $adapter );

		$assets->enqueue_frontend();

		$auth_model = AuthViewModel::from_array(
			[
				'mode'      => 'modal',
				'modal_id'  => 'client-login',
				'direction' => 'rtl',
				'is_rtl'    => true,
				'title'     => 'Member Access',
				'methods'   => [ 'mobile_otp' => true, 'google' => true ],
			]
		);

		$auth_html = $adapter->render_auth( $auth_model );
		$this->assertStringContainsString( 'data-neora-modal-open="client-login"', $auth_html );
		$this->assertStringContainsString( 'data-neora-otp-group="1"', $auth_html );
		$this->assertStringContainsString( 'dir="rtl"', $auth_html );
		$this->assertArrayHasKey( CoreSurfaceRenderer::FRONTEND_HANDLE, $enqueued_scripts );
		$this->assertArrayHasKey( 'neora-component-modal', $enqueued_scripts );

		$account_model = AccountViewModel::from_array(
			[
				'logged_in'  => true,
				'active_tab' => 'invoices',
				'tab_title'  => 'Invoices',
				'logout_url' => 'https://example.test/logout',
				'profile'    => [ 'display_name' => 'Negin', 'email' => 'negin@example.test' ],
				'tabs'       => [
					'invoices' => [ 'label' => 'Invoices', 'url' => 'https://example.test/account/?neora_tab=invoices' ],
				],
				'tab_data'   => [
					'type'        => 'custom',
					'custom_html' => '<div data-client-invoices="1">INV-1001</div>',
				],
			]
		);

		$account_html = $adapter->render_account( $account_model );
		$this->assertStringContainsString( 'data-neora-account-surface="1"', $account_html );
		$this->assertStringContainsString( 'aria-current="page"', $account_html );
		$this->assertStringContainsString( '<div data-client-invoices="1">INV-1001</div>', $account_html );
	}

	public function test_theme_kernel_registers_core_shortcode_compat_aliases_when_missing(): void {
		Functions\when( 'shortcode_exists' )->justReturn( false );
		$registered = [];
		Functions\when( 'add_shortcode' )->alias(
			static function ( string $tag, callable $callback ) use ( &$registered ): void {
				$registered[ $tag ] = $callback;
			}
		);
		Functions\when( 'neora_render_auth_form' )->justReturn( '<div data-core-auth="1"></div>' );
		Functions\when( 'neora_render_account_panel' )->justReturn( '<div data-core-account="1"></div>' );

		$kernel = new ThemeKernel();
		$kernel->register_core_shortcode_compat_aliases();

		$this->assertArrayHasKey( 'neora_auth_panel', $registered );
		$this->assertArrayHasKey( 'neora_user_panel', $registered );
		$this->assertSame( '<div data-core-auth="1"></div>', call_user_func( $registered['neora_auth_panel'], [] ) );
		$this->assertSame( '<div data-core-account="1"></div>', call_user_func( $registered['neora_user_panel'], [] ) );
	}

	public function test_child_theme_can_override_core_account_template(): void {
		$child_dir = $this->temp_dir . '/child';
		mkdir( $child_dir . '/components/core', 0777, true );
		file_put_contents(
			$child_dir . '/components/core/account.php',
			'<?php echo "<section data-child-account=\"1\">" . esc_html( (string) ( $neora_args["tab_title"] ?? "" ) ) . "</section>";'
		);

		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( $child_dir );
		Filters\expectApplied( 'neora_theme_template_paths' )
			->zeroOrMoreTimes()
			->andReturn( [ $child_dir, NEORA_THEME_DIR ] );

		$adapter = new CorePresentationAdapter( new CoreSurfaceRenderer() );
		$model   = AccountViewModel::from_array(
			[
				'logged_in' => true,
				'tab_title' => 'Custom Client Portal',
			]
		);

		$this->assertSame( '<section data-child-account="1">Custom Client Portal</section>', $adapter->render_account( $model ) );
	}

	private function remove_dir( string $dir ): void {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				$this->remove_dir( $path );
			} else {
				unlink( $path );
			}
		}
		rmdir( $dir );
	}
}
