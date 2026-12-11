<?php
/**
 * Integration tests for Phase 7 Child Starter blueprint and Client Example plugin.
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

final class Phase7ChildStarterTest extends TestCase {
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
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		ThemeKernel::reset();
	}

	protected function tearDown(): void {
		ThemeKernel::reset();
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_child_starter_registers_custom_component_and_overrides_parent_badge(): void {
		$child_dir = dirname( __DIR__, 3 ) . '/neora-child-starter';

		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( $child_dir );
		Functions\when( 'get_stylesheet_directory_uri' )->justReturn( 'https://example.test/wp-content/themes/neora-child-starter' );

		// Load child functions.php cleanly once in isolation.
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'add_filter' )->justReturn( true );
		require_once $child_dir . '/functions.php';

		Filters\expectApplied( 'neora_theme_template_paths' )
			->zeroOrMoreTimes()
			->andReturn( [ $child_dir, NEORA_THEME_DIR ] );

		$registry = new ComponentRegistry( new TemplateLocator(), new AssetManager( new LocaleContext() ) );
		neora_child_register_components( $registry );

		$badge_html = $registry->render(
			'primitives/badge',
			[
				'label'   => 'Client Identity',
				'variant' => 'accent',
			]
		);
		$this->assertStringContainsString( 'neora-badge--child', $badge_html );
		$this->assertStringContainsString( 'data-neora-child-badge="1"', $badge_html );

		$cta_html = $registry->render(
			'child/cta-banner',
			[
				'title'   => 'Custom Client Banner',
				'summary' => 'No parent edits required.',
				'href'    => 'https://example.test/contact',
			]
		);
		$this->assertStringContainsString( 'neora-child-cta', $cta_html );
		$this->assertStringContainsString( 'Custom Client Banner', $cta_html );

		$allowed = neora_child_allow_shortcodes( ( new ShortcodeRegistry( $registry ) )->get_allowed_components() );
		$this->assertContains( 'child/cta-banner', $allowed );

		$sections = neora_child_landing_sections( [], 'landing-after' );
		$this->assertCount( 1, $sections );
		$this->assertSame( 'child/cta-banner', $sections[0]['component'] );

		$composer = new PageComposer( $registry, new TemplateLocator() );
		$rendered = $composer->render_section( $sections[0] );
		$this->assertStringContainsString( 'Tailored Client Frontend Architecture', $rendered );
	}

	public function test_client_example_plugin_registers_cpt_and_account_tab(): void {
		$plugin_file = dirname( __DIR__, 4 ) . '/plugins/neora-client-example/neora-client-example.php';
		$this->assertFileExists( $plugin_file );

		$registered_cpts = [];
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'add_filter' )->justReturn( true );
		Functions\when( 'register_post_type' )->alias(
			static function ( string $post_type, array $args ) use ( &$registered_cpts ): void {
				$registered_cpts[ $post_type ] = $args;
			}
		);

		require_once $plugin_file;

		neora_client_register_project_cpt();
		$this->assertArrayHasKey( 'neora_project', $registered_cpts );
		$this->assertTrue( $registered_cpts['neora_project']['show_in_rest'] );

		$tabs = neora_client_extend_account_tabs( [] );
		$this->assertArrayHasKey( 'projects', $tabs );
		$this->assertStringContainsString( 'data-neora-client-projects="1"', $tabs['projects']['content'] );
	}
}
