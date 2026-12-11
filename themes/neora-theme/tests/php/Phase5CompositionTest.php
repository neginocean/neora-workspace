<?php
/**
 * Unit & integration tests for Phase 5 PageComposer and ShortcodeRegistry.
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
use NeoraTheme\Components\ComponentRegistry;
use NeoraTheme\Composition\PageComposer;
use NeoraTheme\Composition\ShortcodeRegistry;
use NeoraTheme\Core\ThemeKernel;
use NeoraTheme\Templates\TemplateLocator;
use PHPUnit\Framework\TestCase;

final class Phase5CompositionTest extends TestCase {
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
		Functions\when( 'wp_strip_all_tags' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		Functions\when( 'wp_kses_post' )->returnArg();
		ThemeKernel::reset();
	}

	protected function tearDown(): void {
		ThemeKernel::reset();
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_page_composer_renders_sections_and_applies_context_filter(): void {
		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( NEORA_THEME_DIR );

		Filters\expectApplied( 'neora_theme_compose_sections' )
			->once()
			->with( \Mockery::type( 'array' ), 'landing-before' )
			->andReturnUsing(
				static function ( array $sections ): array {
					$sections[] = [
						'component' => 'sections/hero',
						'props'     => [
							'title'         => 'Injected Landing Hero',
							'primary_label' => 'Start Now',
							'primary_href'  => 'https://example.test/start',
						],
					];
					$sections[] = [
						'template' => 'template-parts/page-header',
						'args'     => [ 'title' => 'Overview Header' ],
					];
					return $sections;
				}
			);

		$composer = ThemeKernel::instance()->composer();
		$html     = $composer->render_sections( [], 'landing-before' );

		$this->assertStringContainsString( 'Injected Landing Hero', $html );
		$this->assertStringContainsString( 'neora-btn--primary', $html );
		$this->assertStringContainsString( 'Overview Header', $html );
	}

	public function test_shortcode_registry_registers_tags_enforces_allowlist_and_triggers_conditional_assets(): void {
		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( NEORA_THEME_DIR );

		$registered_tags = [];
		Functions\when( 'add_shortcode' )->alias(
			static function ( string $tag, callable $cb ) use ( &$registered_tags ): void {
				$registered_tags[ $tag ] = $cb;
			}
		);
		Functions\when( 'do_shortcode' )->alias(
			static function ( string $content ) use ( &$registered_tags ): string {
				if ( preg_match_all( '/\[neora_tab([^\]]*)\](.*?)\[\/neora_tab\]/s', $content, $matches, PREG_SET_ORDER ) ) {
					foreach ( $matches as $match ) {
						$attrs = [];
						if ( preg_match( '/title="([^"]*)"/', $match[1], $t ) ) {
							$attrs['title'] = $t[1];
						}
						if ( isset( $registered_tags['neora_tab'] ) ) {
							call_user_func( $registered_tags['neora_tab'], $attrs, $match[2] );
						}
					}
					return '';
				}
				return $content;
			}
		);

		$assets     = new AssetManager( new LocaleContext() );
		$components = new ComponentRegistry( new TemplateLocator(), $assets );
		$shortcodes = new ShortcodeRegistry( $components );
		$shortcodes->register();

		foreach ( [ 'neora_component', 'neora_button', 'neora_badge', 'neora_card', 'neora_modal', 'neora_tabs', 'neora_tab', 'neora_hero', 'neora_container' ] as $tag ) {
			$this->assertArrayHasKey( $tag, $registered_tags );
		}

		// Disallowed / unsafe component slugs must return empty string.
		$this->assertSame( '', $shortcodes->handle_generic_component( [ 'slug' => '../../wp-config' ] ) );
		$this->assertSame( '', $shortcodes->handle_generic_component( [ 'slug' => 'custom/unlisted' ] ) );

		// Allowed shortcode component renders identically via ComponentRegistry.
		$btn = $shortcodes->handle_button( [ 'label' => 'Join Today', 'href' => 'https://example.test/join' ] );
		$this->assertStringContainsString( 'Join Today', $btn );
		$this->assertStringContainsString( 'neora-btn--primary', $btn );

		// Nested [neora_tabs] + [neora_tab] composes accessible tabs markup and marks component rendered.
		$tabs_html = $shortcodes->handle_tabs(
			[ 'id' => 'faq-tabs', 'label' => 'FAQ' ],
			'[neora_tab title="First"]Alpha content[/neora_tab][neora_tab title="Second"]Beta content[/neora_tab]'
		);
		$this->assertStringContainsString( 'role="tablist"', $tabs_html );
		$this->assertStringContainsString( 'Alpha content', $tabs_html );
		$this->assertStringContainsString( 'Beta content', $tabs_html );
		$this->assertContains( 'ui/tabs', $components->get_rendered_slugs() );
	}
}
