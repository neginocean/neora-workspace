<?php
/**
 * Unit & integration tests for Phase 4 ComponentRegistry, ComponentContract,
 * built-in component templates, child overrides, and conditional asset loading.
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
use NeoraTheme\Components\ComponentContract;
use NeoraTheme\Components\ComponentRegistry;
use NeoraTheme\Core\ThemeKernel;
use NeoraTheme\Templates\TemplateLocator;
use PHPUnit\Framework\TestCase;

final class Phase4ComponentTest extends TestCase {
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
		$this->temp_dir = sys_get_temp_dir() . '/neora-comp-test-' . uniqid( '', true );
		mkdir( $this->temp_dir, 0777, true );
	}

	protected function tearDown(): void {
		$this->remove_dir( $this->temp_dir );
		ThemeKernel::reset();
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_builtin_components_render_and_request_conditional_assets_only_on_render(): void {
		$parent_dir = $this->temp_dir . '/parent';
		mkdir( $parent_dir . '/dist/.vite', 0777, true );
		file_put_contents(
			$parent_dir . '/dist/.vite/manifest.json',
			json_encode(
				[
					'src/styles/main.css'      => [ 'file' => 'css/styles-1.css' ],
					'src/main.js'              => [ 'file' => 'js/main-1.js' ],
					'src/components/modal.js'  => [ 'file' => 'js/component-modal-1.js' ],
					'src/components/tabs.js'   => [ 'file' => 'js/component-tabs-1.js' ],
				]
			)
		);

		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory_uri' )->justReturn( NEORA_THEME_URI );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );

		$enqueued_scripts = [];
		Functions\when( 'wp_enqueue_style' )->justReturn( true );
		Functions\when( 'wp_localize_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->alias(
			static function ( string $handle, string $src ) use ( &$enqueued_scripts ): void {
				$enqueued_scripts[ $handle ] = $src;
			}
		);

		$assets   = new AssetManager( new LocaleContext(), $parent_dir, 'https://example.test/wp-content/themes/neora-theme' );
		$registry = new ComponentRegistry( new TemplateLocator(), $assets );

		// Render simple primitive first -> conditional modal JS must NOT be queued yet.
		$btn_html = $registry->render(
			'primitives/button',
			[
				'label'   => 'Get Started',
				'href'    => 'https://example.test/start',
				'variant' => 'primary',
			]
		);

		$this->assertStringContainsString( 'class="neora-btn neora-btn--primary neora-btn--md"', $btn_html );
		$this->assertStringContainsString( 'href="https://example.test/start"', $btn_html );

		$assets->enqueue_frontend();
		$this->assertArrayNotHasKey( 'neora-component-modal', $enqueued_scripts );
		$this->assertArrayNotHasKey( 'neora-component-tabs', $enqueued_scripts );

		// Now render modal -> conditional asset queues cleanly even post-enqueue.
		$modal_html = $registry->render(
			'ui/modal',
			[
				'id'      => 'promo-dialog',
				'title'   => 'Special Offer',
				'content' => 'Welcome aboard.',
			]
		);

		$this->assertStringContainsString( 'id="promo-dialog"', $modal_html );
		$this->assertStringContainsString( 'role="dialog"', $modal_html );
		$this->assertArrayHasKey( 'neora-component-modal', $enqueued_scripts );
		$this->assertSame(
			'https://example.test/wp-content/themes/neora-theme/dist/js/component-modal-1.js',
			$enqueued_scripts['neora-component-modal']
		);
		$this->assertArrayNotHasKey( 'neora-component-tabs', $enqueued_scripts );
	}

	public function test_custom_component_contract_and_child_template_override_precedence(): void {
		$child_dir = $this->temp_dir . '/child';
		mkdir( $child_dir . '/components/custom', 0777, true );
		file_put_contents(
			$child_dir . '/components/custom/pricing.php',
			'<?php echo "CHILD_OVERRIDE:" . esc_html( (string) ( $neora_args["plan"] ?? "" ) );'
		);

		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( $child_dir );
		Filters\expectApplied( 'neora_theme_template_paths' )
			->zeroOrMoreTimes()
			->andReturn( [ $child_dir, NEORA_THEME_DIR ] );

		$assets   = new AssetManager( new LocaleContext() );
		$registry = new ComponentRegistry( new TemplateLocator(), $assets );

		$contract = new class() implements ComponentContract {
			public function get_slug(): string {
				return 'custom/banner';
			}

			public function get_default_props(): array {
				return [ 'headline' => 'Default Headline' ];
			}

			public function get_assets(): array {
				return [];
			}

			public function render( array $props ): string {
				return '<div class="neora-custom-banner">' . esc_html( (string) $props['headline'] ) . '</div>';
			}
		};

		$this->assertTrue( $registry->register( $contract->get_slug(), $contract ) );
		$this->assertTrue( $registry->register( 'custom/pricing', [ 'defaults' => [ 'plan' => 'Starter' ] ] ) );

		$banner_html  = $registry->render( 'custom/banner' );
		$pricing_html = $registry->render( 'custom/pricing', [ 'plan' => 'Enterprise' ] );

		$this->assertSame( '<div class="neora-custom-banner">Default Headline</div>', $banner_html );
		$this->assertSame( 'CHILD_OVERRIDE:Enterprise', $pricing_html );
		$this->assertContains( 'custom/banner', $registry->get_rendered_slugs() );
		$this->assertSame( '', $registry->render( '../../wp-config' ) );
	}

	public function test_hero_and_feature_grid_compose_nested_components_and_tabs_renders_accessible_markup(): void {
		Functions\when( 'get_template_directory' )->justReturn( NEORA_THEME_DIR );
		Functions\when( 'get_stylesheet_directory' )->justReturn( NEORA_THEME_DIR );

		$registry = ThemeKernel::instance()->components();

		$hero = $registry->render(
			'sections/hero',
			[
				'eyebrow'       => 'New Release',
				'title'         => 'Custom Client Platform',
				'subtitle'      => 'Built on tokens.',
				'primary_label' => 'Explore',
				'primary_href'  => 'https://example.test/explore',
				'align'         => 'center',
			]
		);
		$this->assertStringContainsString( 'neora-hero--center', $hero );
		$this->assertStringContainsString( 'neora-badge--accent', $hero );
		$this->assertStringContainsString( '<h1 class="neora-heading neora-heading--3xl neora-hero__title">Custom Client Platform</h1>', $hero );

		$tabs = $registry->render(
			'ui/tabs',
			[
				'id'    => 'spec-tabs',
				'items' => [
					[ 'title' => 'Overview', 'content' => 'First panel' ],
					[ 'title' => 'Pricing', 'content' => 'Second panel' ],
				],
			]
		);
		$this->assertStringContainsString( 'role="tablist"', $tabs );
		$this->assertStringContainsString( 'aria-selected="true"', $tabs );
		$this->assertStringContainsString( 'aria-controls="spec-tabs-panel-1"', $tabs );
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
