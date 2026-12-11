<?php
/**
 * Neora Theme — Design Token Sanitizer & Reference Compiler.
 *
 * Normalizes nested or flat token keys to valid --neora-* custom properties,
 * resolves declarative {tier.token} references into CSS var(--neora-*) calls,
 * and rejects unsafe CSS characters or injection payloads.
 *
 * @package NeoraTheme\DesignSystem
 */

declare(strict_types=1);

namespace NeoraTheme\DesignSystem;

final class TokenSanitizer {
	/**
	 * Normalize a single token key segment to lowercase kebab-case.
	 */
	public static function sanitize_key( string $key ): string {
		$normalized = strtolower( str_replace( [ '_', '.' ], '-', trim( $key ) ) );
		$normalized = preg_replace( '/[^a-z0-9\-]/', '', $normalized ) ?? '';
		$normalized = preg_replace( '/-+/', '-', $normalized ) ?? '';
		$normalized = trim( $normalized, '-' );

		if ( 0 === strpos( $normalized, 'neora-' ) ) {
			$normalized = substr( $normalized, 6 );
		}

		return $normalized;
	}

	/**
	 * Convert a token key into its CSS custom property name.
	 */
	public static function to_css_var_name( string $key ): string {
		$clean = self::sanitize_key( $key );
		return '' !== $clean ? '--neora-' . $clean : '';
	}

	/**
	 * Flatten nested or flat token maps into [ clean_key => compiled_value ].
	 *
	 * @param array<string, mixed> $map    Raw token map.
	 * @param string               $prefix Optional prefix for nested recursion.
	 * @return array<string, string>
	 */
	public static function flatten_token_map( array $map, string $prefix = '' ): array {
		$flat = [];

		foreach ( $map as $raw_key => $raw_value ) {
			if ( ! is_string( $raw_key ) && ! is_int( $raw_key ) ) {
				continue;
			}

			$segment = self::sanitize_key( (string) $raw_key );
			if ( '' === $segment ) {
				continue;
			}

			$full_key = '' !== $prefix ? $prefix . '-' . $segment : $segment;

			if ( is_array( $raw_value ) ) {
				$nested = self::flatten_token_map( $raw_value, $full_key );
				foreach ( $nested as $n_key => $n_val ) {
					$flat[ $n_key ] = $n_val;
				}
				continue;
			}

			if ( is_string( $raw_value ) || is_int( $raw_value ) || is_float( $raw_value ) ) {
				$compiled = self::compile_value( (string) $raw_value );
				if ( '' !== $compiled ) {
					$flat[ $full_key ] = $compiled;
				}
			}
		}

		return $flat;
	}

	/**
	 * Resolve {tier.token} references into var(--neora-*) and sanitize CSS value.
	 */
	public static function compile_value( string $raw_value ): string {
		$trimmed = trim( $raw_value );
		if ( '' === $trimmed ) {
			return '';
		}

		$resolved = preg_replace_callback(
			'/\{(primitive|semantic|component)\.([a-zA-Z0-9._\-]+)\}/',
			static function ( array $matches ): string {
				$var_name = self::to_css_var_name( $matches[2] );
				return '' !== $var_name ? 'var(' . $var_name . ')' : '';
			},
			$trimmed
		);

		return self::sanitize_value( is_string( $resolved ) ? $resolved : '' );
	}

	/**
	 * Validate CSS declaration value against injection vectors.
	 */
	public static function sanitize_value( string $value ): string {
		$clean = trim( $value );
		if ( '' === $clean ) {
			return '';
		}

		if ( 1 === preg_match( '/[\x00-\x1F\x7F;\{\}]/', $clean ) ) {
			return '';
		}

		if ( 1 === preg_match( '/<\/?style|<\/?script|expression\s*\(|javascript:|vbscript:|data:text\/html|-moz-binding|@import|\/\*|\*\//i', $clean ) ) {
			return '';
		}

		if ( 1 === preg_match( '/url\s*\(/i', $clean ) ) {
			if ( 1 !== preg_match( '/^url\(\s*["\']?(https:\/\/|\/)[^"\'\(\)]+["\']?\s*\)$/i', $clean ) ) {
				return '';
			}
		}

		$double_quotes = substr_count( $clean, '"' );
		$single_quotes = substr_count( $clean, "'" );
		if ( 0 !== $double_quotes % 2 || 0 !== $single_quotes % 2 ) {
			return '';
		}

		$open_parens  = substr_count( $clean, '(' );
		$close_parens = substr_count( $clean, ')' );
		if ( $open_parens !== $close_parens ) {
			return '';
		}

		return $clean;
	}

	/**
	 * Sanitize a CSS breakpoint length (e.g. '48rem', '768px').
	 */
	public static function sanitize_breakpoint_value( string $value ): string {
		$clean = strtolower( trim( $value ) );
		if ( 1 === preg_match( '/^[0-9]+(?:\.[0-9]+)?(?:rem|em|px)$/', $clean ) ) {
			return $clean;
		}
		return '';
	}
}
