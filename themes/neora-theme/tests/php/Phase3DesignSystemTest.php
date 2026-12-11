<?php
/**
 * Unit & integration tests for Phase 3 Design System Engine, TokenCompiler,
 * TokenSanitizer, child-theme overrides, and ThemeKernel inline CSS injection.
 *
 * @package NeoraTheme\Tests
 */

declare(strict_types=1);

namespace NeoraTheme\Tests;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use NeoraTheme\Assets\AssetManager;
use NeoraTheme\Compat\LocaleContext;
use NeoraTheme\Compat\SeoCompat;
use NeoraTheme\Core\ThemeKernel;
use NeoraTheme\DesignSystem\DesignSystemEngine;
use NeoraTheme\DesignSystem\ThemeMode;
use NeoraTheme\DesignSystem\TokenCompiler;
use NeoraTheme\DesignSystem\TokenSanitizer;
use NeoraTheme\Templates\TemplateLocator;
use PHPUnit\Framework\TestCase;

final class Phase3DesignSystemTest extends TestCase {
	private string $temp_dir = '';

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		ThemeKernel::reset();
		$this->temp_dir = sys_get_temp_dir() . '/neora-ds-test-' . uniqid( '', true );
		mkdir( $this->temp_dir, 0777, true );
	}

	protected function tearDown(): void {
		$this->remove_dir( $this->temp_dir );
		ThemeKernel::reset();
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_token_sanitizer_compiles_references_and_blocks_css_injection(): void {
		$this->assertSame(
			'var(--neora-color-brand-600)',
			TokenSanitizer::compile_value( '{primitive.color-brand-600}' )
		);
		$this->assertSame(
			'var(--neora-color-surface)',
			TokenSanitizer::compile_value( '{semantic.color.surface}' )
		);

		$flat = TokenSanitizer::flatten_token_map(
			[
				'color' => [
					'brand-600' => '#0f766e',
					'bad-semi'  => 'red; } body { display: none',
					'bad-tag'   => '</style><script>alert(1)</script>',
					'bad-expr'  => 'expression(alert(1))',
					'bad-js'    => 'url(javascript:alert(1))',
					'bad-quote' => '"unclosed',
					'bad-paren' => 'calc(1rem + 2px',
				],
				'bg-img' => 'url("https://cdn.example.test/bg.webp")',
			]
		);

		$this->assertSame( '#0f766e', $flat['color-brand-600'] ?? '' );
		$this->assertSame( 'url("https://cdn.example.test/bg.webp")', $flat['bg-img'] ?? '' );
		$this->assertArrayNotHasKey( 'color-bad-semi', $flat );
		$this->assertArrayNotHasKey( 'color-bad-tag', $flat );
		$this->assertArrayNotHasKey( 'color-bad-expr', $flat );
		$this->assertArrayNotHasKey( 'color-bad-js', $flat );
		$this->assertArrayNotHasKey( 'color-bad-quote', $flat );
		$this->assertArrayNotHasKey( 'color-bad-paren', $flat );
	}

	public function test_token_compiler_emits_layered_css_with_directions_and_responsive_media(): void {
		$compiler = new TokenCompiler();
		$css      = $compiler->compile(
			[
				'primitive'   => [ 'color-brand-600' => '#0f766e' ],
				'semantic'    => [ 'color-primary' => '{primitive.color-brand-600}' ],
				'component'   => [ 'button-bg' => '{semantic.color-primary}' ],
				'breakpoints' => [ 'md' => '52rem' ],
				'responsive'  => [
					'md' => [ 'gutter' => '2rem' ],
				],
				'directions'  => [
					'rtl' => [ 'leading-normal' => '1.85' ],
				],
			]
		);

		$this->assertStringStartsWith( '@layer neora.tokens {', $css );
		$this->assertStringContainsString( '--neora-color-brand-600: #0f766e;', $css );
		$this->assertStringContainsString( '--neora-color-primary: var(--neora-color-brand-600);', $css );
		$this->assertStringContainsString( '--neora-button-bg: var(--neora-color-primary);', $css );
		$this->assertStringContainsString( ':root[dir="rtl"]', $css );
		$this->assertStringContainsString( '--neora-leading-normal: 1.85;', $css );
		$this->assertStringContainsString( '@media (width >= 52rem)', $css );
		$this->assertStringContainsString( '--neora-gutter: 2rem;', $css );
	}

	public function test_design_system_engine_merges_parent_child_programmatic_and_filter_precedence(): void {
		$parent_dir = $this->temp_dir . '/parent';
		$child_dir  = $this->temp_dir . '/child';
		mkdir( $parent_dir . '/design-system', 0777, true );
		mkdir( $child_dir . '/design-system', 0777, true );

		file_put_contents(
			$parent_dir . '/design-system/tokens.default.json',
			json_encode(
				[
					'primitive' => [
						'color-brand-600' => '#1d4ed8',
						'radius-sm'       => '0.25rem',
					],
					'semantic' => [
						'color-primary' => '{primitive.color-brand-600}',
						'container-max' => '78rem',
					],
					'directions' => [
						'rtl' => [ 'leading-normal' => '1.75' ],
					],
				]
			)
		);

		file_put_contents(
			$child_dir . '/design-system/tokens.json',
			json_encode(
				[
					'primitive' => [ 'color-brand-600' => '#0f766e' ],
					'semantic'  => [ 'container-max' => '72rem' ],
					'directions' => [
						'rtl' => [ 'leading-normal' => '1.85' ],
					],
				]
			)
		);

		Functions\when( 'is_rtl' )->justReturn( true );
		Functions\when( 'get_locale' )->justReturn( 'fa_IR' );

		Filters\expectApplied( 'neora_theme_design_tokens' )
			->once()
			->andReturnUsing(
				static function ( array $tokens ): array {
					$tokens['semantic']['filtered-accent'] = '#9333ea';
					return $tokens;
				}
			);

		$engine = new DesignSystemEngine( new LocaleContext(), new TokenCompiler(), $parent_dir, $child_dir );
		$engine->register_tokens( [ 'primitive' => [ 'radius-sm' => '0.5rem' ] ], 5 );
		$engine->register_tokens( [ 'primitive' => [ 'radius-sm' => '0.75rem' ] ], 20 );

		$this->assertSame( '#0f766e', $engine->get_token( 'color-brand-600' ) );
		$this->assertSame( '72rem', $engine->get_token( 'container-max' ) );
		$this->assertSame( '0.75rem', $engine->get_token( 'radius-sm' ) );
		$this->assertSame( '#9333ea', $engine->get_token( 'filtered-accent' ) );
		$this->assertSame( '1.85', $engine->get_token( 'leading-normal' ) );
	}

	public function test_theme_kernel_injects_compiled_design_system_tokens_on_enqueue(): void {
		$parent_dir = $this->temp_dir . '/theme-parent';
		$child_dir  = $this->temp_dir . '/theme-child';
		mkdir( $parent_dir . '/dist/.vite', 0777, true );
		mkdir( $parent_dir . '/design-system', 0777, true );
		mkdir( $child_dir . '/design-system', 0777, true );

		file_put_contents(
			$parent_dir . '/dist/.vite/manifest.json',
			json_encode(
				[
					'src/styles/main.css' => [ 'file' => 'css/styles-111.css' ],
					'src/main.js'         => [ 'file' => 'js/main-222.js' ],
				]
			)
		);
		file_put_contents(
			$parent_dir . '/design-system/tokens.default.json',
			file_get_contents( dirname( __DIR__, 2 ) . '/design-system/tokens.default.json' )
		);
		file_put_contents(
			$child_dir . '/design-system/tokens.json',
			json_encode(
				[
					'primitive' => [ 'color-brand-600' => '#be123c' ],
				]
			)
		);

		Functions\when( 'get_stylesheet_directory' )->justReturn( $child_dir );
		Functions\when( 'get_stylesheet_directory_uri' )->justReturn( 'https://example.test/wp-content/themes/client-child' );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );

		$inline = [];
		Functions\when( 'wp_add_inline_style' )->alias(
			static function ( string $handle, string $css ) use ( &$inline ): bool {
				$inline[ $handle ] = $css;
				return true;
			}
		);

		$locale = new LocaleContext();
		$assets = new AssetManager( $locale, $parent_dir, 'https://example.test/wp-content/themes/neora-theme' );
		$engine = new DesignSystemEngine( $locale, new TokenCompiler(), $parent_dir, $child_dir );
		$kernel = new ThemeKernel( $locale, new SeoCompat(), new TemplateLocator(), $assets, $engine );

		$kernel->enqueue_assets();
		$kernel->enqueue_assets(); // Second call must not duplicate tokens CSS.

		$this->assertArrayHasKey( AssetManager::STYLE_HANDLE, $inline );
		$css = $inline[ AssetManager::STYLE_HANDLE ];
		$this->assertSame( 1, substr_count( $css, '@layer neora.tokens' ) );
		$this->assertStringContainsString( '--neora-color-brand-600: #be123c;', $css );
	}

	public function test_token_compiler_emits_dark_theme_and_theme_mode_generates_bootstrap(): void {
		$compiler = new TokenCompiler();
		$css      = $compiler->compile(
			[
				'primitive' => [ 'color-white' => '#fff' ],
				'themes'    => [
					'dark' => [ 'color-surface' => '#0b1220' ],
				],
			]
		);

		$this->assertStringContainsString( ':root[data-neora-theme="dark"]', $css );
		$this->assertStringContainsString( ':root:not([data-neora-theme="light"])', $css );
		$this->assertStringContainsString( '--neora-color-surface: #0b1220;', $css );

		Functions\when( 'is_user_logged_in' )->justReturn( false );
		$theme_mode = new ThemeMode();
		$bootstrap  = $theme_mode->get_inline_bootstrap_js();
		$this->assertStringContainsString( 'data-neora-theme', $bootstrap );
		$this->assertStringContainsString( 'neora-theme-preference', $bootstrap );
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
