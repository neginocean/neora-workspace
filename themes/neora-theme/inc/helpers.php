<?php
/**
 * Neora Theme — Public Helper Functions.
 *
 * Stable procedural wrappers for child themes and templates to interact with
 * ThemeKernel services without coupling to internal instantiation.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

use NeoraTheme\Assets\AssetManager;
use NeoraTheme\Components\ComponentContract;
use NeoraTheme\Components\ComponentRegistry;
use NeoraTheme\Composition\PageComposer;
use NeoraTheme\Composition\ShortcodeRegistry;
use NeoraTheme\Core\ThemeKernel;
use NeoraTheme\DesignSystem\DesignSystemEngine;
use NeoraTheme\Templates\TemplateLocator;

if ( ! function_exists( 'neora_theme_kernel' ) ) {
	/**
	 * Return the shared ThemeKernel instance.
	 */
	function neora_theme_kernel(): ThemeKernel {
		return ThemeKernel::instance();
	}
}

if ( ! function_exists( 'neora_theme_asset_manager' ) ) {
	/**
	 * Return the active theme AssetManager service.
	 */
	function neora_theme_asset_manager(): AssetManager {
		return neora_theme_kernel()->assets();
	}
}

if ( ! function_exists( 'neora_theme_template_locator' ) ) {
	/**
	 * Return the active theme TemplateLocator service.
	 */
	function neora_theme_template_locator(): TemplateLocator {
		return neora_theme_kernel()->templates();
	}
}

if ( ! function_exists( 'neora_theme_locate_template' ) ) {
	/**
	 * Locate a child-overridable theme template file.
	 *
	 * @param array<string, mixed> $args Optional context passed to template path filters.
	 */
	function neora_theme_locate_template( string $slug, string $name = '', array $args = [] ): string {
		return neora_theme_template_locator()->locate( $slug, $name, $args );
	}
}

if ( ! function_exists( 'neora_theme_render_template' ) ) {
	/**
	 * Render a child-overridable theme template file safely.
	 *
	 * @param array<string, mixed> $args Template arguments exposed as $neora_args.
	 */
	function neora_theme_render_template( string $slug, array $args = [], string $name = '', bool $echo = false ): string {
		return neora_theme_template_locator()->render( $slug, $args, $name, $echo );
	}
}

if ( ! function_exists( 'neora_theme_is_rtl' ) ) {
	/**
	 * Determine whether the current theme request renders in RTL mode.
	 */
	function neora_theme_is_rtl(): bool {
		return neora_theme_kernel()->i18n()->is_rtl();
	}
}

if ( ! function_exists( 'neora_theme_direction' ) ) {
	/**
	 * Return 'rtl' or 'ltr' for the active frontend locale.
	 */
	function neora_theme_direction(): string {
		return neora_theme_kernel()->i18n()->direction();
	}
}

if ( ! function_exists( 'neora_theme_has_seo_plugin' ) ) {
	/**
	 * Check whether a recognized WordPress SEO plugin is active.
	 */
	function neora_theme_has_seo_plugin(): bool {
		return neora_theme_kernel()->seo()->has_seo_plugin();
	}
}

if ( ! function_exists( 'neora_theme_design_system' ) ) {
	/**
	 * Return the active DesignSystemEngine service.
	 */
	function neora_theme_design_system(): DesignSystemEngine {
		return neora_theme_kernel()->design_system();
	}
}

if ( ! function_exists( 'neora_theme_register_tokens' ) ) {
	/**
	 * Register client or plugin design token overrides programmatically.
	 *
	 * @param array<string, mixed> $tokens   Partial token tree.
	 * @param int                  $priority Merge priority (higher overrides lower).
	 */
	function neora_theme_register_tokens( array $tokens, int $priority = 10 ): void {
		neora_theme_design_system()->register_tokens( $tokens, $priority );
	}
}

if ( ! function_exists( 'neora_theme_get_token' ) ) {
	/**
	 * Read a compiled design token value for the current text direction.
	 */
	function neora_theme_get_token( string $key, string $default = '' ): string {
		return neora_theme_design_system()->get_token( $key, $default );
	}
}

if ( ! function_exists( 'neora_theme_components' ) ) {
	/**
	 * Return the active ComponentRegistry service.
	 */
	function neora_theme_components(): ComponentRegistry {
		return neora_theme_kernel()->components();
	}
}

if ( ! function_exists( 'neora_theme_register_component' ) ) {
	/**
	 * Register or override a component definition on the theme registry.
	 *
	 * @param array<string, mixed>|ComponentContract $definition Component contract or config array.
	 */
	function neora_theme_register_component( string $slug, array|ComponentContract $definition ): bool {
		return neora_theme_components()->register( $slug, $definition );
	}
}

if ( ! function_exists( 'neora_theme_render_component' ) ) {
	/**
	 * Render a registered component using shared prop normalization and assets.
	 *
	 * @param array<string, mixed> $props Component props.
	 */
	function neora_theme_render_component( string $slug, array $props = [], bool $echo = false ): string {
		return neora_theme_components()->render( $slug, $props, $echo );
	}
}

if ( ! function_exists( 'neora_theme_composer' ) ) {
	/**
	 * Return the active PageComposer service.
	 */
	function neora_theme_composer(): PageComposer {
		return neora_theme_kernel()->composer();
	}
}

if ( ! function_exists( 'neora_theme_render_sections' ) ) {
	/**
	 * Compose an array of declarative sections through the unified composition API.
	 *
	 * @param array<int, array<string, mixed>> $sections Section list.
	 */
	function neora_theme_render_sections( array $sections, string $context = 'default', bool $echo = false ): string {
		return neora_theme_composer()->render_sections( $sections, $context, $echo );
	}
}

if ( ! function_exists( 'neora_theme_shortcodes' ) ) {
	/**
	 * Return the active ShortcodeRegistry service.
	 */
	function neora_theme_shortcodes(): ShortcodeRegistry {
		return neora_theme_kernel()->shortcodes();
	}
}
