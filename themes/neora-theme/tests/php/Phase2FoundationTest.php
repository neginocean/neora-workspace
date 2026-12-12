<?php
/**
 * Unit & integration tests for Phase 2 ThemeKernel, AssetManager, TemplateLocator,
 * SeoCompat, and LocaleContext.
 *
 * @package NeoraTheme\Tests
 */

declare(strict_types=1);

namespace NeoraTheme\Tests;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use NeoraTheme\Assets\AssetManager;
use NeoraTheme\Compat\LocaleContext;
use NeoraTheme\Compat\SeoCompat;
use NeoraTheme\Core\ThemeKernel;
use NeoraTheme\Templates\TemplateLocator;
use PHPUnit\Framework\TestCase;

final class Phase2FoundationTest extends TestCase {
	private string $temp_dir = '';

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		ThemeKernel::reset();
		$this->temp_dir = sys_get_temp_dir() . '/neora-theme-test-' . uniqid( '', true );
		mkdir( $this->temp_dir, 0777, true );
	}

	protected function tearDown(): void {
		$this->remove_dir( $this->temp_dir );
		ThemeKernel::reset();
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_theme_kernel_boots_hooks_and_setup_supports(): void {
		$kernel = ThemeKernel::instance();

		Actions\expectAdded( 'after_setup_theme' )->once();
		Actions\expectAdded( 'widgets_init' )->once();
		Actions\expectAdded( 'wp_enqueue_scripts' )->once();
		Actions\expectAdded( 'template_redirect' )->once();
		Actions\expectAdded( 'wp_head' )->times( 3 );

		Filters\expectAdded( 'script_loader_tag' )->once();
		Filters\expectAdded( 'language_attributes' )->once();
		Filters\expectAdded( 'body_class' )->once();

		Actions\expectDone( 'neora_theme_booted' )
			->once()
			->with( $kernel );

		$kernel->boot();
		$kernel->boot(); // Idempotent.
		$this->assertTrue( $kernel->is_booted() );

		$supports = [];
		$menus    = [];
		Functions\when( 'load_theme_textdomain' )->justReturn( true );
		Functions\when( 'add_theme_support' )->alias(
			static function ( string $feature ) use ( &$supports ): bool {
				$supports[] = $feature;
				return true;
			}
		);
		Functions\when( 'register_nav_menus' )->alias(
			static function ( array $locations ) use ( &$menus ): void {
				$menus = $locations;
			}
		);

		$kernel->setup_theme();

		$this->assertContains( 'title-tag', $supports );
		$this->assertContains( 'post-thumbnails', $supports );
		$this->assertContains( 'html5', $supports );
		$this->assertContains( 'custom-logo', $supports );
		$this->assertContains( 'woocommerce', $supports );
		$this->assertArrayHasKey( 'primary', $menus );
		$this->assertArrayHasKey( 'footer', $menus );
		$this->assertArrayHasKey( 'account', $menus );
	}

	public function test_asset_manager_resolves_parent_and_child_vite_manifests_and_inline_tokens(): void {
		$parent_dir = $this->temp_dir . '/parent';
		$child_dir  = $this->temp_dir . '/child';
		mkdir( $parent_dir . '/dist/.vite', 0777, true );
		mkdir( $child_dir . '/dist/.vite', 0777, true );

		file_put_contents(
			$parent_dir . '/dist/.vite/manifest.json',
			json_encode(
				[
					'src/styles/main.css' => [
						'file' => 'css/styles-abc123.css',
					],
					'src/main.js' => [
						'file'    => 'js/main-xyz789.js',
						'imports' => [ '_vendor-111.js' ],
					],
					'_vendor-111.js' => [
						'file' => 'js/chunks/vendor-111.js',
					],
					'src/sections/hero.js' => [
						'file' => 'js/hero-456.js',
					],
				]
			)
		);

		file_put_contents(
			$child_dir . '/dist/.vite/manifest.json',
			json_encode(
				[
					'src/styles/main.css' => [
						'file' => 'css/child-999.css',
					],
					'src/main.js' => [
						'file' => 'js/child-888.js',
					],
				]
			)
		);

		Functions\when( 'get_template_directory' )->justReturn( $parent_dir );
		Functions\when( 'get_template_directory_uri' )->justReturn( 'https://example.test/wp-content/themes/neora-theme' );
		Functions\when( 'get_stylesheet_directory' )->justReturn( $child_dir );
		Functions\when( 'get_stylesheet_directory_uri' )->justReturn( 'https://example.test/wp-content/themes/neora-child' );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );

		$enqueued_styles  = [];
		$enqueued_scripts = [];
		$inline_styles    = [];
		$localized        = [];

		Functions\when( 'wp_enqueue_style' )->alias(
			static function ( string $handle, string $src, array $deps ) use ( &$enqueued_styles ): void {
				$enqueued_styles[ $handle ] = [ 'src' => $src, 'deps' => $deps ];
			}
		);
		Functions\when( 'wp_enqueue_script' )->alias(
			static function ( string $handle, string $src, array $deps ) use ( &$enqueued_scripts ): void {
				$enqueued_scripts[ $handle ] = [ 'src' => $src, 'deps' => $deps ];
			}
		);
		Functions\when( 'wp_add_inline_style' )->alias(
			static function ( string $handle, string $css ) use ( &$inline_styles ): bool {
				$inline_styles[ $handle ] = $css;
				return true;
			}
		);
		Functions\when( 'wp_localize_script' )->alias(
			static function ( string $handle, string $object_name, array $data ) use ( &$localized ): bool {
				$localized[ $object_name ] = $data;
				return true;
			}
		);

		$parent_uri = 'https://example.test/wp-content/themes/neora-theme';
		$assets     = new AssetManager( new LocaleContext(), $parent_dir, $parent_uri );
		$assets->add_inline_tokens_css( ':root { --neora-color-primary: #2563eb; }' );
		$assets->request_script( 'neora-hero-section', 'src/sections/hero.js', [ AssetManager::SCRIPT_HANDLE ], true, 'defer' );

		$resolved_parent = $assets->resolve_entry( 'src/main.js', $parent_dir, 'https://example.test/wp-content/themes/neora-theme' );
		$this->assertNotNull( $resolved_parent );
		$this->assertSame( 'https://example.test/wp-content/themes/neora-theme/dist/js/main-xyz789.js', $resolved_parent['url'] );
		$this->assertSame(
			[ 'https://example.test/wp-content/themes/neora-theme/dist/js/chunks/vendor-111.js' ],
			$resolved_parent['imports']
		);

		$assets->enqueue_frontend();

		$this->assertArrayHasKey( AssetManager::STYLE_HANDLE, $enqueued_styles );
		$this->assertSame( 'https://example.test/wp-content/themes/neora-theme/dist/css/styles-abc123.css', $enqueued_styles[ AssetManager::STYLE_HANDLE ]['src'] );
		$this->assertArrayHasKey( AssetManager::SCRIPT_HANDLE, $enqueued_scripts );
		$this->assertArrayHasKey( AssetManager::CHILD_STYLE_HANDLE, $enqueued_styles );
		$this->assertSame( [ AssetManager::STYLE_HANDLE ], $enqueued_styles[ AssetManager::CHILD_STYLE_HANDLE ]['deps'] );
		$this->assertArrayHasKey( AssetManager::CHILD_SCRIPT_HANDLE, $enqueued_scripts );
		$this->assertSame( [ AssetManager::SCRIPT_HANDLE ], $enqueued_scripts[ AssetManager::CHILD_SCRIPT_HANDLE ]['deps'] );
		$this->assertArrayHasKey( 'neora-hero-section', $enqueued_scripts );
		$this->assertSame( ':root { --neora-color-primary: #2563eb; }', $inline_styles[ AssetManager::STYLE_HANDLE ] ?? '' );
		$this->assertArrayHasKey( 'NeoraThemeConfig', $localized );
		$this->assertFalse( $localized['NeoraThemeConfig']['hasCore'] );

		$tag = $assets->filter_script_loader_tag(
			'<script src="https://example.test/dist/js/main.js"></script>',
			AssetManager::CHILD_SCRIPT_HANDLE,
			'https://example.test/dist/js/main.js'
		);
		$this->assertStringContainsString( 'type="module"', $tag );

		ob_start();
		$assets->render_module_preloads();
		$preloads_html = (string) ob_get_clean();
		$this->assertStringContainsString( '<link rel="modulepreload" href="https://example.test/wp-content/themes/neora-theme/dist/js/chunks/vendor-111.js" />', $preloads_html );
	}

	public function test_asset_manager_supports_vite_dev_server_filter(): void {
		$enqueued_scripts = [];
		Functions\when( 'get_stylesheet_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory_uri' )->justReturn( NEORA_THEME_URI );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->alias(
			static function ( string $handle, string $src ) use ( &$enqueued_scripts ): void {
				$enqueued_scripts[ $handle ] = $src;
			}
		);
		Filters\expectApplied( 'neora_theme_vite_dev_server' )
			->andReturn( 'http://127.0.0.1:5173' );

		$assets = new AssetManager( new LocaleContext() );
		$assets->enqueue_frontend();

		$this->assertSame( 'http://127.0.0.1:5173/@vite/client', $enqueued_scripts[ AssetManager::VITE_CLIENT_HANDLE ] ?? '' );
		$this->assertSame( 'http://127.0.0.1:5173/src/main.js', $enqueued_scripts[ AssetManager::SCRIPT_HANDLE ] ?? '' );
		$this->assertContains( AssetManager::VITE_CLIENT_HANDLE, $assets->get_module_handles() );
	}

	public function test_template_locator_resolves_child_override_blocks_traversal_and_isolates_args(): void {
		$parent_dir = $this->temp_dir . '/parent-tpl';
		$child_dir  = $this->temp_dir . '/child-tpl';
		mkdir( $parent_dir . '/template-parts', 0777, true );
		mkdir( $child_dir . '/template-parts', 0777, true );

		file_put_contents(
			$parent_dir . '/template-parts/card.php',
			'<?php echo "PARENT:" . esc_html( (string) ( $neora_args["title"] ?? "" ) );'
		);
		file_put_contents(
			$child_dir . '/template-parts/card-featured.php',
			'<?php echo "CHILD_SPECIAL:" . esc_html( (string) ( $neora_args["title"] ?? "" ) );'
		);

		Functions\when( 'get_stylesheet_directory' )->justReturn( $child_dir );
		Functions\when( 'get_template_directory' )->justReturn( $parent_dir );
		Filters\expectApplied( 'neora_theme_template_paths' )
			->andReturn( [ $child_dir, $parent_dir ] );

		$locator = new TemplateLocator();

		// Specialized child template wins over generic parent template.
		$output = $locator->render( 'template-parts/card', [ 'title' => 'Hero' ], 'featured' );
		$this->assertSame( 'CHILD_SPECIAL:Hero', $output );

		// Directory traversal attempts resolve inside sanitized slug, never escaping to wp-config.
		$this->assertSame( '', $locator->locate( '../../wp-config' ) );
		$fallback = $locator->render( '../template-parts/card', [ 'title' => 'Safe' ] );
		$this->assertSame( 'PARENT:Safe', $fallback );
	}

	public function test_seo_compat_and_locale_context_behavior(): void {
		Functions\when( 'is_singular' )->justReturn( false );
		Functions\when( 'get_bloginfo' )->justReturn( 'Clean custom storefront.' );

		$seo = new SeoCompat();
		ob_start();
		$seo->render_meta_description();
		$meta_html = (string) ob_get_clean();
		$this->assertStringContainsString( '<meta name="description" content="Clean custom storefront." />', $meta_html );

		Filters\expectApplied( 'neora_theme_has_seo_plugin' )->andReturn( true );
		ob_start();
		$seo->render_meta_description();
		$suppressed = (string) ob_get_clean();
		$this->assertSame( '', $suppressed );

		Functions\when( 'is_rtl' )->justReturn( true );
		Functions\when( 'get_locale' )->justReturn( 'fa_IR' );
		$locale = new LocaleContext();
		$this->assertTrue( $locale->is_rtl() );
		$this->assertSame( 'rtl', $locale->direction() );
		$this->assertSame( 'fa', $locale->lang_slug() );

		$attrs = $locale->filter_language_attributes( 'lang="fa-IR"' );
		$this->assertStringContainsString( 'dir="rtl"', $attrs );
		$this->assertStringContainsString( 'data-neora-dir="rtl"', $attrs );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seo_compat_detects_yoast_constant_and_suppresses_meta(): void {
		define( 'WPSEO_VERSION', '22.0' );
		$seo = new SeoCompat();
		$this->assertTrue( $seo->has_seo_plugin() );
		$this->assertFalse( $seo->should_emit_meta_description() );
		$this->assertFalse( $seo->should_emit_canonical() );
		$this->assertFalse( $seo->should_emit_open_graph() );
		$this->assertFalse( $seo->should_emit_hreflang() );
		$this->assertFalse( $seo->should_emit_schema() );
		$this->assertSame( '', $seo->get_fallback_meta_description() );
		$this->assertSame( [], $seo->get_open_graph_data() );
		$this->assertSame( [], $seo->get_schema_graph() );
	}

	public function test_phase_5_seo_compat_emits_canonical_opengraph_hreflang_and_json_ld(): void {
		Functions\when( 'is_404' )->justReturn( false );
		Functions\when( 'is_search' )->justReturn( false );
		Functions\when( 'is_front_page' )->justReturn( false );
		Functions\when( 'is_singular' )->justReturn( true );
		Functions\when( 'is_home' )->justReturn( false );
		Functions\when( 'is_archive' )->justReturn( false );
		Functions\when( 'home_url' )->justReturn( 'https://neorastudio.ir/' );
		Functions\when( 'get_bloginfo' )->alias(
			static fn( string $show ): string => 'name' === $show ? 'Neora Studio' : 'Independent digital design studio.'
		);
		Functions\when( 'wp_get_document_title' )->justReturn( 'Brand Identity System – Neora Studio' );
		Functions\when( 'get_permalink' )->justReturn( 'https://neorastudio.ir/services/brand-identity/' );
		Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://neorastudio.ir/services/brand-identity/' );
		Functions\when( 'get_queried_object' )->justReturn(
			(object) [
				'ID'           => 42,
				'post_type'    => 'service',
				'post_title'   => 'Brand Identity System',
				'post_excerpt' => 'Distinctive identity and typography systems.',
			]
		);
		Functions\when( 'get_queried_object_id' )->justReturn( 42 );
		Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
		Functions\when( 'get_theme_mod' )->justReturn( 0 );
		Functions\when( 'get_post_type_object' )->justReturn( (object) [ 'labels' => (object) [ 'name' => 'Services' ] ] );
		Functions\when( 'get_post_type_archive_link' )->justReturn( 'https://neorastudio.ir/services/' );
		Functions\when( 'is_rtl' )->justReturn( true );
		Functions\when( 'get_locale' )->justReturn( 'fa_IR' );
		Functions\when( 'pll_the_languages' )->justReturn(
			[
				'fa' => [ 'slug' => 'fa', 'locale' => 'fa_IR', 'url' => 'https://neorastudio.ir/fa/services/brand-identity/', 'current_lang' => true ],
				'en' => [ 'slug' => 'en', 'locale' => 'en_US', 'url' => 'https://neorastudio.ir/en/services/brand-identity/', 'current_lang' => false ],
			]
		);
		Functions\when( 'pll_default_language' )->justReturn( 'fa' );

		$seo = new SeoCompat( new LocaleContext() );
		ob_start();
		$seo->render_document_head();
		$head_html = (string) ob_get_clean();

		$this->assertStringContainsString( '<meta name="description" content="Distinctive identity and typography systems." />', $head_html );
		$this->assertStringContainsString( '<link rel="canonical" href="https://neorastudio.ir/services/brand-identity/" />', $head_html );
		$this->assertStringContainsString( '<link rel="alternate" hreflang="fa-IR"', $head_html );
		$this->assertStringContainsString( '<link rel="alternate" hreflang="x-default"', $head_html );
		$this->assertStringContainsString( '<meta property="og:title" content="Brand Identity System – Neora Studio" />', $head_html );
		$this->assertStringContainsString( '<meta property="og:locale" content="fa_IR" />', $head_html );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary" />', $head_html );
		$this->assertStringContainsString( '<script type="application/ld+json">', $head_html );
		$this->assertStringContainsString( '"@type":"Organization"', $head_html );
		$this->assertStringContainsString( '"@type":"WebSite"', $head_html );
		$this->assertStringContainsString( '"@type":"BreadcrumbList"', $head_html );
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
