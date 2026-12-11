<?php
/**
 * Neora Theme — Component Registry & Conditional Asset Coordinator.
 *
 * Central catalog for primitives, UI components, sections, and layouts.
 * Enforces prop defaults, resolves child-theme component template overrides
 * first via TemplateLocator, triggers conditional asset requests strictly on
 * render, and supports third-party client/plugin extensions without touching
 * parent theme core files.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

namespace NeoraTheme\Components;

use NeoraTheme\Assets\AssetManager;
use NeoraTheme\Templates\TemplateLocator;

final class ComponentRegistry {
	private TemplateLocator $templates;

	private AssetManager $assets;

	/**
	 * Registered component definitions keyed by normalized slug.
	 *
	 * @var array<string, array<string, mixed>|ComponentContract>
	 */
	private array $components = [];

	/**
	 * Slugs rendered during the current request (for conditional asset deduplication).
	 *
	 * @var array<string, true>
	 */
	private array $rendered = [];

	private bool $defaults_loaded = false;

	public function __construct(
		?TemplateLocator $templates = null,
		?AssetManager $assets = null
	) {
		$this->templates = $templates ?? new TemplateLocator();
		$this->assets    = $assets ?? new AssetManager();
	}

	/**
	 * Reset registry state (for isolated tests).
	 */
	public function reset(): void {
		$this->components      = [];
		$this->rendered        = [];
		$this->defaults_loaded = false;
	}

	/**
	 * Register built-in catalog once and invoke external registration hooks.
	 */
	public function register_defaults(): void {
		if ( $this->defaults_loaded ) {
			return;
		}

		$this->defaults_loaded = true;

		$builtins = [
			'primitives/button' => [
				'template' => 'components/primitives/button',
				'defaults' => [
					'label'      => '',
					'href'       => '',
					'type'       => 'button',
					'variant'    => 'primary',
					'size'       => 'md',
					'class'      => '',
					'attrs'      => [],
					'target'     => '',
					'rel'        => '',
				],
			],
			'primitives/badge' => [
				'template' => 'components/primitives/badge',
				'defaults' => [
					'label'   => '',
					'variant' => 'neutral',
					'class'   => '',
				],
			],
			'primitives/heading' => [
				'template' => 'components/primitives/heading',
				'defaults' => [
					'text'  => '',
					'level' => 2,
					'size'  => 'lg',
					'class' => '',
					'id'    => '',
				],
			],
			'ui/card' => [
				'template' => 'components/ui/card',
				'defaults' => [
					'title'       => '',
					'eyebrow'     => '',
					'description' => '',
					'html'        => '',
					'href'        => '',
					'cta_label'   => '',
					'class'       => '',
				],
			],
			'ui/modal' => [
				'template' => 'components/ui/modal',
				'defaults' => [
					'id'          => 'neora-modal',
					'title'       => '',
					'content'     => '',
					'html'        => '',
					'close_label' => 'Close dialog',
					'class'       => '',
				],
				'assets'   => [
					'scripts' => [
						[
							'handle' => 'neora-component-modal',
							'entry'  => 'src/components/modal.js',
							'deps'   => [ AssetManager::SCRIPT_HANDLE ],
						],
					],
				],
			],
			'ui/tabs' => [
				'template' => 'components/ui/tabs',
				'defaults' => [
					'id'    => 'neora-tabs',
					'label' => 'Content sections',
					'items' => [],
					'class' => '',
				],
				'assets'   => [
					'scripts' => [
						[
							'handle' => 'neora-component-tabs',
							'entry'  => 'src/components/tabs.js',
							'deps'   => [ AssetManager::SCRIPT_HANDLE ],
						],
					],
				],
			],
			'sections/hero' => [
				'template' => 'components/sections/hero',
				'defaults' => [
					'eyebrow'           => '',
					'title'             => '',
					'subtitle'          => '',
					'primary_label'     => '',
					'primary_href'      => '',
					'secondary_label'   => '',
					'secondary_href'    => '',
					'align'             => 'start',
					'class'             => '',
				],
			],
			'sections/feature-grid' => [
				'template' => 'components/sections/feature-grid',
				'defaults' => [
					'title'    => '',
					'subtitle' => '',
					'items'    => [],
					'columns'  => 3,
					'class'    => '',
				],
			],
			'layouts/container' => [
				'template' => 'components/layouts/container',
				'defaults' => [
					'tag'     => 'div',
					'width'   => 'default',
					'html'    => '',
					'content' => '',
					'class'   => '',
				],
			],
			'layouts/grid' => [
				'template' => 'components/layouts/grid',
				'defaults' => [
					'columns' => 3,
					'gap'     => 'md',
					'items'   => [],
					'html'    => '',
					'class'   => '',
				],
			],
		];

		foreach ( $builtins as $slug => $definition ) {
			if ( ! isset( $this->components[ $slug ] ) ) {
				$this->components[ $slug ] = $definition;
			}
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_register_components', $this );
		}
	}

	/**
	 * Register or override a component definition.
	 *
	 * @param array<string, mixed>|ComponentContract $definition Component contract or config array.
	 */
	public function register( string $slug, array|ComponentContract $definition ): bool {
		$clean_slug = self::sanitize_slug( $slug );
		if ( '' === $clean_slug ) {
			return false;
		}

		$this->components[ $clean_slug ] = $definition;
		return true;
	}

	/**
	 * Check whether a component slug is registered or backed by a theme template.
	 */
	public function has( string $slug ): bool {
		$this->register_defaults();
		$clean_slug = self::sanitize_slug( $slug );
		if ( '' === $clean_slug ) {
			return false;
		}

		if ( isset( $this->components[ $clean_slug ] ) ) {
			return true;
		}

		return '' !== $this->templates->locate( 'components/' . $clean_slug );
	}

	/**
	 * List all registered component slugs.
	 *
	 * @return array<int, string>
	 */
	public function get_registered_slugs(): array {
		$this->register_defaults();
		return array_keys( $this->components );
	}

	/**
	 * Return component slugs rendered during the active request.
	 *
	 * @return array<int, string>
	 */
	public function get_rendered_slugs(): array {
		return array_keys( $this->rendered );
	}

	/**
	 * Render a component by slug with merged props and conditional asset loading.
	 *
	 * @param array<string, mixed> $props Input props.
	 */
	public function render( string $slug, array $props = [], bool $echo = false ): string {
		$this->register_defaults();
		$clean_slug = self::sanitize_slug( $slug );
		if ( '' === $clean_slug ) {
			return '';
		}

		$definition = $this->components[ $clean_slug ] ?? null;
		$defaults   = [];
		$assets     = [];

		if ( $definition instanceof ComponentContract ) {
			$defaults = $definition->get_default_props();
			$assets   = $definition->get_assets();
		} elseif ( is_array( $definition ) ) {
			$defaults = isset( $definition['defaults'] ) && is_array( $definition['defaults'] )
				? $definition['defaults']
				: [];
			$assets   = isset( $definition['assets'] ) && is_array( $definition['assets'] )
				? $definition['assets']
				: [];
		}

		$merged_props = array_merge( $defaults, $props );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_props = apply_filters( 'neora_theme_component_props', $merged_props, $clean_slug );
			if ( is_array( $filtered_props ) ) {
				$merged_props = $filtered_props;
			}
		}

		$this->request_component_assets( $clean_slug, $assets );
		$this->rendered[ $clean_slug ] = true;

		$html          = '';
		$template_slug = ( is_array( $definition ) && ! empty( $definition['template'] ) && is_string( $definition['template'] ) )
			? $definition['template']
			: 'components/' . $clean_slug;

		// Child-theme template overrides take precedence even over callable/contract renderers.
		$child_dir      = function_exists( 'get_stylesheet_directory' ) ? (string) get_stylesheet_directory() : '';
		$parent_dir     = defined( 'NEORA_THEME_DIR' ) ? (string) NEORA_THEME_DIR : dirname( __DIR__, 2 );
		$located        = $this->templates->locate( $template_slug, '', $merged_props );
		$is_child_tpl   = '' !== $located && '' !== $child_dir && $child_dir !== $parent_dir && 0 === strpos( $located, rtrim( $child_dir, '/\\' ) . '/' );

		if ( $definition instanceof ComponentContract && ! $is_child_tpl ) {
			$html = $definition->render( $merged_props );
		} elseif ( is_array( $definition ) && isset( $definition['render_callback'] ) && is_callable( $definition['render_callback'] ) && ! $is_child_tpl ) {
			$html = (string) call_user_func( $definition['render_callback'], $merged_props );
		} elseif ( '' !== $located ) {
			$html = $this->templates->render( $template_slug, $merged_props );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_html = apply_filters( 'neora_theme_render_component', $html, $clean_slug, $merged_props );
			if ( is_string( $filtered_html ) ) {
				$html = $filtered_html;
			}
		}

		if ( $echo ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component templates and contracts escape their own output.
		}

		return $html;
	}

	/**
	 * Normalize arbitrary CSS class string or array into safe sanitized class list.
	 *
	 * @param string|array<int, string> $classes Input class string or array.
	 */
	public static function sanitize_class_list( string|array $classes ): string {
		$items = is_array( $classes ) ? $classes : preg_split( '/\s+/', trim( $classes ) );
		if ( ! is_array( $items ) ) {
			return '';
		}

		$clean = [];
		foreach ( $items as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$safe = function_exists( 'sanitize_html_class' )
				? (string) sanitize_html_class( $item )
				: ( preg_replace( '/[^A-Za-z0-9_-]/', '', $item ) ?? '' );
			if ( '' !== $safe ) {
				$clean[] = $safe;
			}
		}

		return implode( ' ', array_unique( $clean ) );
	}

	/**
	 * Queue conditional styles and scripts declared by a rendered component.
	 *
	 * @param array<string, mixed> $assets Component asset declaration.
	 */
	private function request_component_assets( string $slug, array $assets ): void {
		if ( ! empty( $assets['styles'] ) && is_array( $assets['styles'] ) ) {
			foreach ( $assets['styles'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['handle'] ) || empty( $item['entry'] ) ) {
					continue;
				}
				$this->assets->request_style(
					(string) $item['handle'],
					(string) $item['entry'],
					isset( $item['deps'] ) && is_array( $item['deps'] ) ? $item['deps'] : []
				);
			}
		}

		if ( ! empty( $assets['scripts'] ) && is_array( $assets['scripts'] ) ) {
			foreach ( $assets['scripts'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['handle'] ) || empty( $item['entry'] ) ) {
					continue;
				}
				$this->assets->request_script(
					(string) $item['handle'],
					(string) $item['entry'],
					isset( $item['deps'] ) && is_array( $item['deps'] ) ? $item['deps'] : [],
					isset( $item['in_footer'] ) ? (bool) $item['in_footer'] : true,
					isset( $item['strategy'] ) && is_string( $item['strategy'] ) ? $item['strategy'] : 'defer'
				);
			}
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_component_assets', $slug, $this->assets );
		}
	}

	/**
	 * Normalize component slug while rejecting path traversal segments.
	 */
	private static function sanitize_slug( string $slug ): string {
		$normalized = str_replace( [ '\\', "\0" ], [ '/', '' ], strtolower( trim( $slug ) ) );
		$parts      = explode( '/', $normalized );
		$clean      = [];

		foreach ( $parts as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				continue;
			}
			$safe = preg_replace( '/[^a-z0-9\-_]/', '', $part ) ?? '';
			if ( '' !== $safe ) {
				$clean[] = $safe;
			}
		}

		return implode( '/', $clean );
	}
}
