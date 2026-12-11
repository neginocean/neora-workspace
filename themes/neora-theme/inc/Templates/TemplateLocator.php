<?php
/**
 * Neora Theme — Child-First Template Locator & Isolated Renderer.
 *
 * Resolves templates in strict child-theme -> parent-theme -> registered
 * fallback order and renders them inside an isolated closure scope with
 * explicit $neora_args instead of extract().
 *
 * @package NeoraTheme\Templates
 */

declare(strict_types=1);

namespace NeoraTheme\Templates;

final class TemplateLocator {

	/**
	 * Locate a template PHP file by slug and optional specialized name.
	 *
	 * @param array<string, mixed> $args Optional template data passed to path filters.
	 */
	public function locate( string $slug, string $name = '', array $args = [] ): string {
		$clean_slug = self::sanitize_relative_slug( $slug );
		if ( '' === $clean_slug ) {
			return '';
		}

		$clean_name = self::sanitize_name_segment( $name );
		$candidates = [];
		if ( '' !== $clean_name ) {
			$candidates[] = $clean_slug . '-' . $clean_name . '.php';
		}
		$candidates[] = $clean_slug . '.php';

		$directories = $this->get_search_directories( $clean_slug, $clean_name, $args );

		foreach ( $candidates as $relative_file ) {
			foreach ( $directories as $dir ) {
				$full_path = rtrim( $dir, '/\\' ) . '/' . $relative_file;
				if ( is_file( $full_path ) ) {
					return $full_path;
				}
			}
		}

		return '';
	}

	/**
	 * Render a located template safely in an isolated scope with buffered output.
	 *
	 * @param array<string, mixed> $args Template data available as $neora_args.
	 */
	public function render( string $slug, array $args = [], string $name = '', bool $echo = false ): string {
		$file = $this->locate( $slug, $name, $args );
		if ( '' === $file ) {
			return '';
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_before_template', $slug, $name, $args, $file );
		}

		$renderer = static function ( string $__neora_template_file, array $neora_args ): string {
			ob_start();
			include $__neora_template_file;
			$buffer = ob_get_clean();
			return is_string( $buffer ) ? $buffer : '';
		};

		$output = $renderer( $file, $args );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_after_template', $slug, $name, $args, $file );
		}

		if ( $echo ) {
			echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered template parts escape their own output.
		}

		return $output;
	}

	/**
	 * Build prioritized directory search list (child theme -> parent theme -> filtered paths).
	 *
	 * @param array<string, mixed> $args Optional template data.
	 * @return array<int, string>
	 */
	private function get_search_directories( string $slug, string $name, array $args ): array {
		$parent_dir = defined( 'NEORA_THEME_DIR' )
			? NEORA_THEME_DIR
			: ( function_exists( 'get_template_directory' ) ? (string) get_template_directory() : dirname( __DIR__, 2 ) );
		$child_dir  = function_exists( 'get_stylesheet_directory' )
			? (string) get_stylesheet_directory()
			: $parent_dir;

		$dirs = [];
		if ( '' !== $child_dir ) {
			$dirs[] = $child_dir;
		}
		if ( '' !== $parent_dir && $parent_dir !== $child_dir ) {
			$dirs[] = $parent_dir;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_template_paths', $dirs, $slug, $name, $args );
			if ( is_array( $filtered ) ) {
				$dirs = array_values(
					array_filter(
						$filtered,
						static fn( mixed $item ): bool => is_string( $item ) && '' !== trim( $item )
					)
				);
			}
		}

		return $dirs;
	}

	/**
	 * Sanitize relative template slug and block directory traversal.
	 */
	private static function sanitize_relative_slug( string $slug ): string {
		$normalized = str_replace( [ '\\', "\0" ], [ '/', '' ], trim( $slug ) );
		$normalized = preg_replace( '/\.php$/i', '', $normalized ) ?? '';
		$segments   = explode( '/', $normalized );
		$clean      = [];

		foreach ( $segments as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				continue;
			}
			$safe = preg_replace( '/[^a-zA-Z0-9_\-]/', '', $segment ) ?? '';
			if ( '' !== $safe ) {
				$clean[] = $safe;
			}
		}

		return implode( '/', $clean );
	}

	/**
	 * Sanitize optional template variation segment.
	 */
	private static function sanitize_name_segment( string $name ): string {
		$safe = preg_replace( '/[^a-zA-Z0-9_\-]/', '', trim( $name ) ) ?? '';
		return $safe;
	}
}
