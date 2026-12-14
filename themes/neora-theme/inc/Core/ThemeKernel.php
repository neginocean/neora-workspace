<?php
/**
 * Neora Theme — Theme Kernel.
 *
 * Central WordPress theme orchestrator coordinating theme supports, navigation
 * menus, Design System Engine token compilation, Vite asset management,
 * child-first template location, SEO plugin compatibility, and RTL/LTR
 * Polylang-aware i18n context.
 *
 * @package NeoraTheme\Core
 */

declare(strict_types=1);

namespace NeoraTheme\Core;

use NeoraTheme\Assets\AssetManager;
use NeoraTheme\Components\ComponentRegistry;
use NeoraTheme\Composition\PageComposer;
use NeoraTheme\Composition\ShortcodeRegistry;
use NeoraTheme\Compat\LocaleContext;
use NeoraTheme\Compat\SeoCompat;
use NeoraTheme\DesignSystem\DesignSystemEngine;
use NeoraTheme\DesignSystem\ThemeMode;
use NeoraTheme\Integration\CorePresentationAdapter;
use NeoraTheme\Integration\CoreSurfaceRenderer;
use NeoraTheme\Integration\WooCommerceCompat;
use NeoraTheme\Templates\TemplateLocator;

final class ThemeKernel {
	private static ?self $instance = null;

	private LocaleContext $i18n;

	private SeoCompat $seo;

	private TemplateLocator $templates;

	private AssetManager $assets;

	private DesignSystemEngine $design_system;

	private ComponentRegistry $components;

	private PageComposer $composer;

	private ShortcodeRegistry $shortcodes;

	private CoreSurfaceRenderer $core_renderer;

	private ThemeMode $theme_mode;
	private WooCommerceCompat $woocommerce;

	private bool $booted = false;

	private bool $tokens_injected = false;

	public function __construct(
		?LocaleContext $i18n = null,
		?SeoCompat $seo = null,
		?TemplateLocator $templates = null,
		?AssetManager $assets = null,
		?DesignSystemEngine $design_system = null,
		?ComponentRegistry $components = null,
		?PageComposer $composer = null,
		?ShortcodeRegistry $shortcodes = null,
		?CoreSurfaceRenderer $core_renderer = null,
		?ThemeMode $theme_mode = null,
		?WooCommerceCompat $woocommerce = null
	) {
		$this->i18n          = $i18n ?? new LocaleContext();
		$this->seo           = $seo ?? new SeoCompat( $this->i18n );
		$this->templates     = $templates ?? new TemplateLocator();
		$this->assets        = $assets ?? new AssetManager( $this->i18n );
		$this->design_system = $design_system ?? new DesignSystemEngine( $this->i18n );
		$this->components    = $components ?? new ComponentRegistry( $this->templates, $this->assets );
		$this->composer      = $composer ?? new PageComposer( $this->components, $this->templates );
		$this->shortcodes    = $shortcodes ?? new ShortcodeRegistry( $this->components );
		$this->core_renderer = $core_renderer ?? new CoreSurfaceRenderer( $this->templates, $this->assets );
		$this->theme_mode    = $theme_mode ?? new ThemeMode();
		$this->woocommerce   = $woocommerce ?? new WooCommerceCompat();
	}

	/**
	 * Return the singleton ThemeKernel instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Reset singleton instance (primarily for isolated tests).
	 */
	public static function reset(): void {
		if ( null !== self::$instance ) {
			self::$instance->assets->reset();
			self::$instance->design_system->reset();
			self::$instance->components->reset();
			self::$instance->shortcodes->reset();
			self::$instance = null;
		}
	}

	/**
	 * Register WordPress theme hooks cleanly once.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		if ( function_exists( 'add_action' ) ) {
			add_action( 'after_setup_theme', [ $this, 'setup_theme' ], 10 );
			add_action( 'pll_language_defined', [ $this, 'reload_textdomain' ], 10 );
			add_action( 'init', [ $this->shortcodes, 'register' ], 10 );
			add_action( 'init', [ $this, 'register_core_shortcode_compat_aliases' ], 20 );
			add_action( 'neora_core_register_presentation_adapter', [ $this, 'register_core_presentation_adapter' ], 10 );
			add_action( 'widgets_init', [ $this, 'register_sidebars' ], 10 );
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ], 20 );
			add_action( 'template_redirect', [ $this->seo, 'maybe_suppress_core_canonical' ], 10 );
			add_action( 'wp_head', [ $this->theme_mode, 'render_head_bootstrap' ], 0 );
			add_action( 'wp_head', [ $this->seo, 'render_document_head' ], 1 );
			add_action( 'wp_head', [ $this->assets, 'render_module_preloads' ], 2 );
		}

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'script_loader_tag', [ $this->assets, 'filter_script_loader_tag' ], 10, 3 );
			add_filter( 'language_attributes', [ $this->i18n, 'filter_language_attributes' ], 20 );
			add_filter( 'body_class', [ $this, 'filter_body_class' ], 20 );
			add_filter( 'neora_core_frontend_theme', [ $this->theme_mode, 'filter_core_frontend_theme' ], 10 );
			add_filter( 'neora_theme_frontend_config', [ $this->theme_mode, 'filter_frontend_config' ], 10 );
		}

		$this->woocommerce->boot();

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_booted', $this );
		}
	}

	/**
	 * Compile Design System tokens and enqueue Vite frontend assets.
	 */
	public function enqueue_assets(): void {
		if ( ! $this->tokens_injected ) {
			$tokens_css = $this->design_system->compile_css();
			if ( '' !== $tokens_css ) {
				$this->assets->add_inline_tokens_css( $tokens_css );
			}
			$this->tokens_injected = true;
		}

		$this->assets->enqueue_frontend();
	}

	/**
	 * Reload theme translations when Polylang defines or switches the active language.
	 */
	public function reload_textdomain(): void {
		if ( function_exists( 'did_action' ) && did_action( 'after_setup_theme' ) <= 0 ) {
			return;
		}
		if ( function_exists( 'unload_textdomain' ) ) {
			unload_textdomain( 'neora-theme' );
		}
		$lang_dir = ( defined( 'NEORA_THEME_DIR' ) ? NEORA_THEME_DIR : dirname( __DIR__, 2 ) ) . '/languages';
		if ( function_exists( 'load_theme_textdomain' ) ) {
			load_theme_textdomain( 'neora-theme', $lang_dir );
		}
	}

	/**
	 * Configure WordPress theme supports, textdomain, and navigation menus.
	 */
	public function setup_theme(): void {
		$this->components->register_defaults();
		$lang_dir = ( defined( 'NEORA_THEME_DIR' ) ? NEORA_THEME_DIR : dirname( __DIR__, 2 ) ) . '/languages';

		if ( function_exists( 'load_theme_textdomain' ) ) {
			load_theme_textdomain( 'neora-theme', $lang_dir );
		}

		if ( function_exists( 'add_theme_support' ) ) {
			add_theme_support( 'title-tag' );
			add_theme_support( 'post-thumbnails' );
			add_theme_support(
				'html5',
				[
					'search-form',
					'comment-form',
					'comment-list',
					'gallery',
					'caption',
					'style',
					'script',
				]
			);
			add_theme_support( 'responsive-embeds' );
			add_theme_support( 'automatic-feed-links' );
			add_theme_support(
				'custom-logo',
				[
					'height'      => 120,
					'width'       => 360,
					'flex-height' => true,
					'flex-width'  => true,
				]
			);
			add_theme_support( 'woocommerce' );
		}

		if ( function_exists( 'register_nav_menus' ) ) {
			register_nav_menus(
				[
					'primary' => __( 'Primary Navigation', 'neora-theme' ),
					'footer'  => __( 'Footer Navigation', 'neora-theme' ),
					'account' => __( 'Account Quick Links', 'neora-theme' ),
				]
			);
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_setup', $this );
		}
	}

	/**
	 * Allow themes and extensions to register widget areas cleanly.
	 */
	public function register_sidebars(): void {
		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_widgets_init', $this );
		}
	}

	/**
	 * Append semantic Neora layout and direction classes to <body>.
	 *
	 * @param array<int, string> $classes Existing WordPress body classes.
	 * @return array<int, string>
	 */
	public function filter_body_class( array $classes ): array {
		$extra = [
			'neora-theme',
			'neora-dir-' . $this->i18n->direction(),
		];

		foreach ( $extra as $cls ) {
			if ( ! in_array( $cls, $classes, true ) ) {
				$classes[] = $cls;
			}
		}

		return $classes;
	}

	public function is_booted(): bool {
		return $this->booted;
	}

	public function i18n(): LocaleContext {
		return $this->i18n;
	}

	public function seo(): SeoCompat {
		return $this->seo;
	}

	public function templates(): TemplateLocator {
		return $this->templates;
	}

	public function assets(): AssetManager {
		return $this->assets;
	}

	public function design_system(): DesignSystemEngine {
		return $this->design_system;
	}

	public function components(): ComponentRegistry {
		return $this->components;
	}

	public function composer(): PageComposer {
		return $this->composer;
	}

	public function shortcodes(): ShortcodeRegistry {
		return $this->shortcodes;
	}

	public function core_renderer(): CoreSurfaceRenderer {
		return $this->core_renderer;
	}

	public function theme_mode(): ThemeMode {
		return $this->theme_mode;
	}

	public function woocommerce(): WooCommerceCompat {
		return $this->woocommerce;
	}

	/**
	 * Register Neora Theme's adapter when Neora Core discovers presentation adapters.
	 */
	public function register_core_presentation_adapter( object $registry ): void {
		if ( ! interface_exists( '\\NeoraStudio\\NeoraCore\\Contracts\\PresentationAdapterInterface' ) ) {
			return;
		}

		if ( method_exists( $registry, 'register' ) ) {
			$registry->register( new CorePresentationAdapter( $this->core_renderer ) );
		}
	}

	/**
	 * Provide compatibility shortcode aliases documented for standalone Core auth and account pages.
	 */
	public function register_core_shortcode_compat_aliases(): void {
		if ( ! function_exists( 'shortcode_exists' ) || ! function_exists( 'add_shortcode' ) ) {
			return;
		}

		if ( ! shortcode_exists( 'neora_auth_panel' ) && function_exists( 'neora_render_auth_form' ) ) {
			add_shortcode(
				'neora_auth_panel',
				static function ( array|string $atts = [] ): string {
					$args = is_array( $atts ) ? $atts : [];
					return (string) neora_render_auth_form( $args );
				}
			);
		}

		if ( ! shortcode_exists( 'neora_user_panel' ) && function_exists( 'neora_render_account_panel' ) ) {
			add_shortcode(
				'neora_user_panel',
				static function ( array|string $atts = [] ): string {
					$args = is_array( $atts ) ? $atts : [];
					return (string) neora_render_account_panel( $args );
				}
			);
		}
	}
}
