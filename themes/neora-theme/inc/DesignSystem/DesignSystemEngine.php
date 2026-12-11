<?php
/**
 * Neora Theme — Custom Design System Engine.
 *
 * Loads structural default tokens from the parent theme, merges client-specific
 * child theme token manifests and programmatic overrides, and compiles the
 * resulting @layer neora.tokens CSS custom property sheet without requiring any
 * modification to shared parent theme files.
 *
 * @package NeoraTheme\DesignSystem
 */

declare(strict_types=1);

namespace NeoraTheme\DesignSystem;

use NeoraTheme\Compat\LocaleContext;

final class DesignSystemEngine {
	public const DEFAULT_MANIFEST_REL = 'design-system/tokens.default.json';
	public const CHILD_MANIFEST_REL   = 'design-system/tokens.json';

	private LocaleContext $locale;

	private TokenCompiler $compiler;

	private string $parent_dir_override;

	private string $child_dir_override;

	/**
	 * Programmatically registered token sets grouped by priority.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private array $registrations = [];

	/**
	 * Request-level cache for resolved tokens.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $resolved_cache = null;

	public function __construct(
		?LocaleContext $locale = null,
		?TokenCompiler $compiler = null,
		string $parent_dir = '',
		string $child_dir = ''
	) {
		$this->locale              = $locale ?? new LocaleContext();
		$this->compiler            = $compiler ?? new TokenCompiler();
		$this->parent_dir_override = rtrim( $parent_dir, '/\\' );
		$this->child_dir_override  = rtrim( $child_dir, '/\\' );
	}

	/**
	 * Reset programmatic registrations and cached resolved tokens (for isolated tests).
	 */
	public function reset(): void {
		$this->registrations  = [];
		$this->resolved_cache = null;
	}

	/**
	 * Register client or plugin design token overrides programmatically.
	 *
	 * @param array<string, mixed> $tokens   Partial token tree (primitive, semantic, component, responsive, directions, breakpoints).
	 * @param int                  $priority Lower numbers apply earlier; higher numbers win.
	 */
	public function register_tokens( array $tokens, int $priority = 10 ): void {
		if ( ! isset( $this->registrations[ $priority ] ) ) {
			$this->registrations[ $priority ] = [];
		}

		$this->registrations[ $priority ][] = $tokens;
		$this->resolved_cache               = null;
	}

	/**
	 * Resolve merged design token schema across defaults, child manifest,
	 * programmatic registrations, and WordPress filters.
	 *
	 * @return array<string, mixed>
	 */
	public function get_tokens(): array {
		if ( null !== $this->resolved_cache ) {
			return $this->resolved_cache;
		}

		$tokens = $this->read_manifest_file( $this->get_parent_dir() . '/' . self::DEFAULT_MANIFEST_REL );

		$child_manifest = $this->get_child_dir() . '/' . self::CHILD_MANIFEST_REL;
		if ( is_file( $child_manifest ) ) {
			$child_tokens = $this->read_manifest_file( $child_manifest );
			$tokens       = self::deep_merge( $tokens, $child_tokens );
		}

		if ( ! empty( $this->registrations ) ) {
			ksort( $this->registrations );
			foreach ( $this->registrations as $bucket ) {
				foreach ( $bucket as $override ) {
					$tokens = self::deep_merge( $tokens, $override );
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_design_tokens', $tokens, $this->locale );
			if ( is_array( $filtered ) ) {
				$tokens = $filtered;
			}
		}

		$this->resolved_cache = $tokens;
		return $tokens;
	}

	/**
	 * Retrieve a single compiled token value for the active text direction.
	 */
	public function get_token( string $key, string $default = '' ): string {
		$clean_key = TokenSanitizer::sanitize_key( $key );
		if ( '' === $clean_key ) {
			return $default;
		}

		$flat = $this->compiler->collect_flat_map( $this->get_tokens(), $this->locale->direction() );
		return $flat[ $clean_key ] ?? $default;
	}

	/**
	 * Compile active tokens into @layer neora.tokens CSS.
	 */
	public function compile_css(): string {
		$tokens = $this->get_tokens();
		$css    = $this->compiler->compile( $tokens );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_compiled_tokens_css', $css, $tokens, $this->locale );
			if ( is_string( $filtered ) ) {
				$css = $filtered;
			}
		}

		return trim( $css );
	}

	/**
	 * Recursive associative merge where child scalar values replace parent keys.
	 *
	 * @param array<string, mixed> $base     Base token tree.
	 * @param array<string, mixed> $override Override token tree.
	 * @return array<string, mixed>
	 */
	private static function deep_merge( array $base, array $override ): array {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) ) {
				$base[ $key ] = self::deep_merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}

		return $base;
	}

	/**
	 * Read and decode a JSON token manifest safely.
	 *
	 * @return array<string, mixed>
	 */
	private function read_manifest_file( string $path ): array {
		if ( ! is_file( $path ) ) {
			return [];
		}

		$raw = file_get_contents( $path );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return [];
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : [];
	}

	private function get_parent_dir(): string {
		if ( '' !== $this->parent_dir_override ) {
			return $this->parent_dir_override;
		}

		return defined( 'NEORA_THEME_DIR' )
			? (string) NEORA_THEME_DIR
			: ( function_exists( 'get_template_directory' ) ? (string) get_template_directory() : dirname( __DIR__, 2 ) );
	}

	private function get_child_dir(): string {
		if ( '' !== $this->child_dir_override ) {
			return $this->child_dir_override;
		}

		return function_exists( 'get_stylesheet_directory' )
			? (string) get_stylesheet_directory()
			: $this->get_parent_dir();
	}
}
