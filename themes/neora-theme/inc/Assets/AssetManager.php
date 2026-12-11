<?php
/**
 * Neora Theme — Vite Asset Manager & Conditional Loader.
 *
 * Resolves Vite production manifests and optional Vite HMR dev server entries
 * for both parent and active child themes, injects design-system inline tokens,
 * and supports component-level conditional asset enqueueing.
 *
 * @package NeoraTheme\Assets
 */

declare(strict_types=1);

namespace NeoraTheme\Assets;

use NeoraTheme\Compat\LocaleContext;

final class AssetManager {

	public const MANIFEST_REL        = 'dist/.vite/manifest.json';
	public const STYLE_HANDLE        = 'neora-theme-styles';
	public const SCRIPT_HANDLE       = 'neora-theme-main';
	public const CHILD_STYLE_HANDLE  = 'neora-child-styles';
	public const CHILD_SCRIPT_HANDLE = 'neora-child-main';
	public const VITE_CLIENT_HANDLE  = 'neora-vite-client';

	private LocaleContext $locale;

	/**
	 * Cached Vite manifests keyed by theme directory path.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $manifests = [];

	/**
	 * Inline CSS fragments (Design System Engine tokens, responsive vars) attached to STYLE_HANDLE.
	 *
	 * @var array<int, string>
	 */
	private array $inline_tokens = [];

	/**
	 * Handles registered as ES modules for script_loader_tag filtering.
	 *
	 * @var array<string, true>
	 */
	private array $module_handles = [];

	/**
	 * Module chunk URLs queued for <link rel="modulepreload">.
	 *
	 * @var array<int, string>
	 */
	private array $preload_urls = [];

	/**
	 * Conditionally requested styles keyed by handle.
	 *
	 * @var array<string, array{entry: string, deps: array<int, string>, dir: string, uri: string, enqueued: bool}>
	 */
	private array $conditional_styles = [];

	/**
	 * Conditionally requested scripts keyed by handle.
	 *
	 * @var array<string, array{entry: string, deps: array<int, string>, in_footer: bool, strategy: string, dir: string, uri: string, enqueued: bool}>
	 */
	private array $conditional_scripts = [];

	private bool $frontend_enqueued = false;

	private string $parent_dir_override;

	private string $parent_uri_override;

	public function __construct(
		?LocaleContext $locale = null,
		string $parent_dir = '',
		string $parent_uri = ''
	) {
		$this->locale              = $locale ?? new LocaleContext();
		$this->parent_dir_override = rtrim( $parent_dir, '/\\' );
		$this->parent_uri_override = rtrim( $parent_uri, '/' );
	}

	/**
	 * Reset internal request state and manifest cache (for isolated tests).
	 */
	public function reset(): void {
		$this->manifests           = [];
		$this->inline_tokens       = [];
		$this->module_handles      = [];
		$this->preload_urls        = [];
		$this->conditional_styles  = [];
		$this->conditional_scripts = [];
		$this->frontend_enqueued   = false;
	}

	/**
	 * Append inline CSS (typically generated Design System CSS variables) to the theme stylesheet.
	 */
	public function add_inline_tokens_css( string $css ): void {
		$trimmed = trim( $css );
		if ( '' !== $trimmed ) {
			$this->inline_tokens[] = $trimmed;
		}
	}

	/**
	 * Return combined inline CSS token blocks queued for emission.
	 */
	public function get_inline_tokens_css(): string {
		$combined = implode( "\n", $this->inline_tokens );
		if ( function_exists( 'apply_filters' ) ) {
			$combined = (string) apply_filters( 'neora_theme_inline_tokens_css', $combined );
		}
		return trim( $combined );
	}

	/**
	 * Request a conditional stylesheet resolved via the active or parent Vite manifest.
	 *
	 * @param array<int, string> $deps Handle dependencies.
	 */
	public function request_style( string $handle, string $entry, array $deps = [], string $dir = '', string $uri = '' ): void {
		if ( isset( $this->conditional_styles[ $handle ] ) ) {
			return;
		}

		$this->conditional_styles[ $handle ] = [
			'entry'    => $entry,
			'deps'     => $deps,
			'dir'      => '' !== $dir ? $dir : $this->get_parent_dir(),
			'uri'      => '' !== $uri ? $uri : $this->get_parent_uri(),
			'enqueued' => false,
		];

		if ( $this->frontend_enqueued ) {
			$this->enqueue_conditional_assets();
		}
	}

	/**
	 * Request a conditional ES module script resolved via the active or parent Vite manifest.
	 *
	 * @param array<int, string> $deps Handle dependencies.
	 */
	public function request_script(
		string $handle,
		string $entry,
		array $deps = [],
		bool $in_footer = true,
		string $strategy = 'defer',
		string $dir = '',
		string $uri = ''
	): void {
		if ( isset( $this->conditional_scripts[ $handle ] ) ) {
			return;
		}

		$this->conditional_scripts[ $handle ] = [
			'entry'     => $entry,
			'deps'      => $deps,
			'in_footer' => $in_footer,
			'strategy'  => $strategy,
			'dir'       => '' !== $dir ? $dir : $this->get_parent_dir(),
			'uri'       => '' !== $uri ? $uri : $this->get_parent_uri(),
			'enqueued'  => false,
		];

		if ( $this->frontend_enqueued ) {
			$this->enqueue_conditional_assets();
		}
	}

	/**
	 * Read and cache Vite's .vite/manifest.json for the given theme directory.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_manifest( string $theme_dir ): array {
		$normalized = rtrim( $theme_dir, '/\\' );
		if ( isset( $this->manifests[ $normalized ] ) ) {
			return $this->manifests[ $normalized ];
		}

		$manifest_path = $normalized . '/' . self::MANIFEST_REL;
		if ( ! is_file( $manifest_path ) ) {
			$this->manifests[ $normalized ] = [];
			return [];
		}

		$raw = file_get_contents( $manifest_path );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			$this->manifests[ $normalized ] = [];
			return [];
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			$this->manifests[ $normalized ] = [];
			return [];
		}

		$clean = [];
		foreach ( $decoded as $key => $entry ) {
			if ( is_string( $key ) && is_array( $entry ) ) {
				$clean[ $key ] = $entry;
			}
		}

		$this->manifests[ $normalized ] = $clean;
		return $clean;
	}

	/**
	 * Resolve an asset URL from a theme's Vite manifest (or dev server).
	 *
	 * @return array{url: string, css: array<int, string>, imports: array<int, string>, version: ?string}|null
	 */
	public function resolve_entry( string $entry, string $theme_dir, string $theme_uri ): ?array {
		$dev_server = $this->get_vite_dev_server();
		if ( '' !== $dev_server ) {
			return [
				'url'     => rtrim( $dev_server, '/' ) . '/' . ltrim( $entry, '/' ),
				'css'     => [],
				'imports' => [],
				'version' => null,
			];
		}

		$manifest = $this->get_manifest( $theme_dir );
		if ( empty( $manifest[ $entry ] ) || empty( $manifest[ $entry ]['file'] ) || ! is_string( $manifest[ $entry ]['file'] ) ) {
			return null;
		}

		$record   = $manifest[ $entry ];
		$base_uri = rtrim( $theme_uri, '/' ) . '/dist/';
		$css_urls = [];

		if ( ! empty( $record['css'] ) && is_array( $record['css'] ) ) {
			foreach ( $record['css'] as $css_rel ) {
				if ( is_string( $css_rel ) && '' !== $css_rel ) {
					$css_urls[] = $base_uri . ltrim( $css_rel, '/' );
				}
			}
		}

		$import_urls = [];
		if ( ! empty( $record['imports'] ) && is_array( $record['imports'] ) ) {
			foreach ( $record['imports'] as $import_key ) {
				if ( is_string( $import_key ) && ! empty( $manifest[ $import_key ]['file'] ) && is_string( $manifest[ $import_key ]['file'] ) ) {
					$import_urls[] = $base_uri . ltrim( $manifest[ $import_key ]['file'], '/' );
				}
			}
		}

		return [
			'url'     => $base_uri . ltrim( $record['file'], '/' ),
			'css'     => $css_urls,
			'imports' => $import_urls,
			'version' => null,
		];
	}

	/**
	 * Enqueue parent theme assets, active child theme overrides, and requested conditionals.
	 */
	public function enqueue_frontend(): void {
		$parent_dir = $this->get_parent_dir();
		$parent_uri = $this->get_parent_uri();
		$dev_server = $this->get_vite_dev_server();

		if ( '' !== $dev_server && function_exists( 'wp_enqueue_script' ) ) {
			$this->module_handles[ self::VITE_CLIENT_HANDLE ] = true;
			wp_enqueue_script(
				self::VITE_CLIENT_HANDLE,
				rtrim( $dev_server, '/' ) . '/@vite/client',
				[],
				null,
				false
			);
		}

		$this->enqueue_theme_bundle(
			self::STYLE_HANDLE,
			self::SCRIPT_HANDLE,
			$parent_dir,
			$parent_uri,
			[],
			[],
			true
		);

		$child_dir = $this->get_child_dir();
		$child_uri = $this->get_child_uri();
		if ( $child_dir !== $parent_dir ) {
			$this->enqueue_theme_bundle(
				self::CHILD_STYLE_HANDLE,
				self::CHILD_SCRIPT_HANDLE,
				$child_dir,
				$child_uri,
				[ self::STYLE_HANDLE ],
				[ self::SCRIPT_HANDLE ],
				false
			);
		}

		$this->frontend_enqueued = true;
		$this->enqueue_conditional_assets();

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_enqueue_assets', $this );
		}
	}

	/**
	 * Enqueue any conditional assets requested by templates or components.
	 */
	public function enqueue_conditional_assets(): void {
		foreach ( $this->conditional_styles as $handle => &$item ) {
			if ( $item['enqueued'] ) {
				continue;
			}
			$resolved = $this->resolve_entry( $item['entry'], $item['dir'], $item['uri'] );
			if ( null !== $resolved && function_exists( 'wp_enqueue_style' ) ) {
				wp_enqueue_style( $handle, $resolved['url'], $item['deps'], $resolved['version'] );
				$item['enqueued'] = true;
			}
		}
		unset( $item );

		foreach ( $this->conditional_scripts as $handle => &$item ) {
			if ( $item['enqueued'] ) {
				continue;
			}
			$resolved = $this->resolve_entry( $item['entry'], $item['dir'], $item['uri'] );
			if ( null !== $resolved && function_exists( 'wp_enqueue_script' ) ) {
				$this->module_handles[ $handle ] = true;
				$args                           = [
					'in_footer' => $item['in_footer'],
					'strategy'  => $item['strategy'],
				];
				wp_enqueue_script( $handle, $resolved['url'], $item['deps'], $resolved['version'], $args );
				foreach ( $resolved['imports'] as $preload_url ) {
					$this->queue_preload( $preload_url );
				}
				$item['enqueued'] = true;
			}
		}
		unset( $item );
	}

	/**
	 * Add type="module" to Vite ES module script tags.
	 */
	public function filter_script_loader_tag( string $tag, string $handle, string $src ): string {
		if ( ! isset( $this->module_handles[ $handle ] ) || '' === $src ) {
			return $tag;
		}

		if ( false !== stripos( $tag, 'type="module"' ) || false !== stripos( $tag, "type='module'" ) ) {
			return $tag;
		}

		if ( 1 === preg_match( '/\btype\s*=\s*["\'][^"\']*["\']/i', $tag ) ) {
			return (string) preg_replace( '/\btype\s*=\s*["\'][^"\']*["\']/i', 'type="module"', $tag, 1 );
		}

		return (string) preg_replace( '/<script\b/i', '<script type="module"', $tag, 1 );
	}

	/**
	 * Output <link rel="modulepreload"> tags for Vite chunk imports.
	 */
	public function render_module_preloads(): void {
		foreach ( array_unique( $this->preload_urls ) as $url ) {
			echo '<link rel="modulepreload" href="' . esc_url( $url ) . '" />' . "\n";
		}
	}

	/**
	 * Build safe localized frontend JS config without hard dependency on Neora Core.
	 *
	 * @return array<string, mixed>
	 */
	public function get_frontend_config(): array {
		$locale_data = $this->locale->to_array();
		$config      = [
			'version'      => defined( 'NEORA_THEME_VERSION' ) ? NEORA_THEME_VERSION : '0.1.0',
			'isRtl'        => $locale_data['isRtl'],
			'dir'          => $locale_data['dir'],
			'locale'       => $locale_data['locale'],
			'lang'         => $locale_data['lang'],
			'homeUrl'      => function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/',
			'isChildTheme' => $this->get_child_dir() !== $this->get_parent_dir(),
			'hasCore'      => function_exists( 'neora_adapter_registry' ),
			'auth'         => [
				'labels' => [
					'verificationSent' => function_exists( '__' ) ? __( 'Verification code sent.', 'neora-theme' ) : 'Verification code sent.',
					'signedInSuccess'  => function_exists( '__' ) ? __( 'Signed in successfully.', 'neora-theme' ) : 'Signed in successfully.',
					'authFailed'       => function_exists( '__' ) ? __( 'Authentication request failed.', 'neora-theme' ) : 'Authentication request failed.',
				],
			],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_frontend_config', $config );
			if ( is_array( $filtered ) ) {
				$config = $filtered;
			}
		}

		return $config;
	}

	/**
	 * Return registered module handles (for testing/inspection).
	 *
	 * @return array<int, string>
	 */
	public function get_module_handles(): array {
		return array_keys( $this->module_handles );
	}

	/**
	 * Return queued modulepreload URLs (for testing/inspection).
	 *
	 * @return array<int, string>
	 */
	public function get_preload_urls(): array {
		return array_values( array_unique( $this->preload_urls ) );
	}

	/**
	 * Enqueue CSS + JS bundle pair for a parent or child theme directory.
	 *
	 * @param array<int, string> $style_deps  Stylesheet dependencies.
	 * @param array<int, string> $script_deps Script dependencies.
	 */
	private function enqueue_theme_bundle(
		string $style_handle,
		string $script_handle,
		string $theme_dir,
		string $theme_uri,
		array $style_deps,
		array $script_deps,
		bool $is_parent
	): void {
		$dev_server = $this->get_vite_dev_server();

		if ( '' !== $dev_server ) {
			if ( $is_parent && function_exists( 'wp_enqueue_style' ) ) {
				wp_enqueue_style( $style_handle, rtrim( $dev_server, '/' ) . '/src/styles/main.css', $style_deps, null );
				$this->attach_inline_tokens( $style_handle );
			}
			if ( function_exists( 'wp_enqueue_script' ) ) {
				$this->module_handles[ $script_handle ] = true;
				wp_enqueue_script(
					$script_handle,
					rtrim( $dev_server, '/' ) . '/src/main.js',
					$script_deps,
					null,
					[
						'in_footer' => true,
						'strategy'  => 'defer',
					]
				);
				if ( $is_parent && function_exists( 'wp_localize_script' ) ) {
					wp_localize_script( $script_handle, 'NeoraThemeConfig', $this->get_frontend_config() );
				}
			}
			return;
		}

		$style_entry = $this->resolve_entry( 'src/styles/main.css', $theme_dir, $theme_uri );
		if ( null !== $style_entry && function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( $style_handle, $style_entry['url'], $style_deps, $style_entry['version'] );
			if ( $is_parent ) {
				$this->attach_inline_tokens( $style_handle );
			}
		} elseif ( $is_parent && '' !== $this->get_inline_tokens_css() && function_exists( 'wp_register_style' ) && function_exists( 'wp_enqueue_style' ) ) {
			wp_register_style( $style_handle, false, [], defined( 'NEORA_THEME_VERSION' ) ? NEORA_THEME_VERSION : '0.1.0' );
			wp_enqueue_style( $style_handle );
			$this->attach_inline_tokens( $style_handle );
		}

		$script_entry = $this->resolve_entry( 'src/main.js', $theme_dir, $theme_uri );
		if ( null !== $script_entry && function_exists( 'wp_enqueue_script' ) ) {
			foreach ( $script_entry['css'] as $idx => $extra_css_url ) {
				if ( function_exists( 'wp_enqueue_style' ) ) {
					wp_enqueue_style( $script_handle . '-css-' . $idx, $extra_css_url, [ $style_handle ], null );
				}
			}
			$this->module_handles[ $script_handle ] = true;
			wp_enqueue_script(
				$script_handle,
				$script_entry['url'],
				$script_deps,
				$script_entry['version'],
				[
					'in_footer' => true,
					'strategy'  => 'defer',
				]
			);
			foreach ( $script_entry['imports'] as $preload_url ) {
				$this->queue_preload( $preload_url );
			}
			if ( $is_parent && function_exists( 'wp_localize_script' ) ) {
				wp_localize_script( $script_handle, 'NeoraThemeConfig', $this->get_frontend_config() );
			}
		}
	}

	private function attach_inline_tokens( string $handle ): void {
		$css = $this->get_inline_tokens_css();
		if ( '' !== $css && function_exists( 'wp_add_inline_style' ) ) {
			wp_add_inline_style( $handle, $css );
		}
	}

	private function queue_preload( string $url ): void {
		if ( '' !== $url && ! in_array( $url, $this->preload_urls, true ) ) {
			$this->preload_urls[] = $url;
		}
	}

	private function get_vite_dev_server(): string {
		$server = '';
		if ( defined( 'NEORA_VITE_DEV' ) && NEORA_VITE_DEV ) {
			$server = defined( 'NEORA_VITE_DEV_URL' ) && is_string( NEORA_VITE_DEV_URL )
				? NEORA_VITE_DEV_URL
				: 'http://127.0.0.1:5173';
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_vite_dev_server', $server );
			if ( is_string( $filtered ) ) {
				$server = $filtered;
			}
		}

		return trim( $server );
	}

	private function get_parent_dir(): string {
		if ( '' !== $this->parent_dir_override ) {
			return $this->parent_dir_override;
		}

		return defined( 'NEORA_THEME_DIR' )
			? (string) NEORA_THEME_DIR
			: ( function_exists( 'get_template_directory' ) ? (string) get_template_directory() : dirname( __DIR__, 2 ) );
	}

	private function get_parent_uri(): string {
		if ( '' !== $this->parent_uri_override ) {
			return $this->parent_uri_override;
		}

		return defined( 'NEORA_THEME_URI' )
			? (string) NEORA_THEME_URI
			: ( function_exists( 'get_template_directory_uri' ) ? (string) get_template_directory_uri() : '' );
	}

	private function get_child_dir(): string {
		return function_exists( 'get_stylesheet_directory' )
			? (string) get_stylesheet_directory()
			: $this->get_parent_dir();
	}

	private function get_child_uri(): string {
		return function_exists( 'get_stylesheet_directory_uri' )
			? (string) get_stylesheet_directory_uri()
			: $this->get_parent_uri();
	}
}
