<?php
/**
 * Neora Theme — CSS Token Compiler.
 *
 * Compiles primitive, semantic, component, directional, and responsive design
 * tokens into a deterministic CSS custom property stylesheet scoped inside
 * @layer neora.tokens.
 *
 * @package NeoraTheme\DesignSystem
 */

declare(strict_types=1);

namespace NeoraTheme\DesignSystem;

final class TokenCompiler {
	/**
	 * Default breakpoints used when omitted in token manifests.
	 *
	 * @var array<string, string>
	 */
	private const DEFAULT_BREAKPOINTS = [
		'sm' => '40rem',
		'md' => '48rem',
		'lg' => '64rem',
		'xl' => '80rem',
	];

	/**
	 * Compile normalized token structure into CSS wrapped in @layer neora.tokens.
	 *
	 * @param array<string, mixed> $tokens Merged design token schema.
	 */
	public function compile( array $tokens ): string {
		$root_vars = $this->collect_base_tokens( $tokens );
		$blocks    = [];

		if ( ! empty( $root_vars ) ) {
			$blocks[] = $this->format_rule_block( ':root', $root_vars, "	" );
		}

		$directions = isset( $tokens['directions'] ) && is_array( $tokens['directions'] )
			? $tokens['directions']
			: [];

		foreach ( [ 'ltr', 'rtl' ] as $dir ) {
			if ( empty( $directions[ $dir ] ) || ! is_array( $directions[ $dir ] ) ) {
				continue;
			}
			$dir_vars = TokenSanitizer::flatten_token_map( $directions[ $dir ] );
			if ( ! empty( $dir_vars ) ) {
				$blocks[] = $this->format_rule_block( ':root[dir="' . $dir . '"]', $dir_vars, "	" );
			}
		}

		$themes = isset( $tokens['themes'] ) && is_array( $tokens['themes'] )
			? $tokens['themes']
			: [];

		if ( ! empty( $themes['dark'] ) && is_array( $themes['dark'] ) ) {
			$dark_vars = TokenSanitizer::flatten_token_map( $themes['dark'] );
			if ( ! empty( $dark_vars ) ) {
				$blocks[]      = $this->format_rule_block( ':root[data-neora-theme="dark"]', $dark_vars, "	" );
				$media_inner   = $this->format_rule_block( ':root:not([data-neora-theme="light"])', $dark_vars, "		" );
				$blocks[]      = "	@media (prefers-color-scheme: dark) {\n" . $media_inner . "\n	}";
			}
		}

		$breakpoints = $this->resolve_breakpoints( $tokens );
		$responsive  = isset( $tokens['responsive'] ) && is_array( $tokens['responsive'] )
			? $tokens['responsive']
			: [];

		foreach ( $responsive as $bp_key => $bp_tokens ) {
			if ( ! is_string( $bp_key ) || ! is_array( $bp_tokens ) ) {
				continue;
			}

			$clean_bp = TokenSanitizer::sanitize_key( $bp_key );
			if ( '' === $clean_bp || empty( $breakpoints[ $clean_bp ] ) ) {
				continue;
			}

			$bp_vars = TokenSanitizer::flatten_token_map( $bp_tokens );
			if ( empty( $bp_vars ) ) {
				continue;
			}

			$inner    = $this->format_rule_block( ':root', $bp_vars, "		" );
			$blocks[] = "	@media (width >= " . $breakpoints[ $clean_bp ] . ") {
" . $inner . "
	}";
		}

		if ( empty( $blocks ) ) {
			return '';
		}

		return "@layer neora.tokens {
" . implode( "
", $blocks ) . "
}";
	}

	/**
	 * Collect merged base CSS custom properties in cascade tier order.
	 *
	 * @param array<string, mixed> $tokens    Merged design token schema.
	 * @param string               $direction Active direction ('ltr' or 'rtl').
	 * @return array<string, string>
	 */
	public function collect_flat_map( array $tokens, string $direction = 'ltr' ): array {
		$merged = $this->collect_base_tokens( $tokens );

		$dir = 'rtl' === $direction ? 'rtl' : 'ltr';
		if ( isset( $tokens['directions'][ $dir ] ) && is_array( $tokens['directions'][ $dir ] ) ) {
			foreach ( TokenSanitizer::flatten_token_map( $tokens['directions'][ $dir ] ) as $key => $val ) {
				$merged[ $key ] = $val;
			}
		}

		return $merged;
	}

	/**
	 * Resolve sanitized breakpoint definitions.
	 *
	 * @param array<string, mixed> $tokens Merged token schema.
	 * @return array<string, string>
	 */
	public function resolve_breakpoints( array $tokens ): array {
		$breakpoints = self::DEFAULT_BREAKPOINTS;

		if ( isset( $tokens['breakpoints'] ) && is_array( $tokens['breakpoints'] ) ) {
			foreach ( $tokens['breakpoints'] as $raw_key => $raw_val ) {
				if ( ! is_string( $raw_key ) || ! is_string( $raw_val ) ) {
					continue;
				}
				$clean_key = TokenSanitizer::sanitize_key( $raw_key );
				$clean_val = TokenSanitizer::sanitize_breakpoint_value( $raw_val );
				if ( '' !== $clean_key && '' !== $clean_val ) {
					$breakpoints[ $clean_key ] = $clean_val;
				}
			}
		}

		return $breakpoints;
	}

	/**
	 * Merge primitive -> semantic -> component maps into flat [ key => value ].
	 *
	 * @param array<string, mixed> $tokens Merged token schema.
	 * @return array<string, string>
	 */
	private function collect_base_tokens( array $tokens ): array {
		$collected = [];

		foreach ( [ 'primitive', 'semantic', 'component' ] as $tier ) {
			if ( empty( $tokens[ $tier ] ) || ! is_array( $tokens[ $tier ] ) ) {
				continue;
			}

			foreach ( TokenSanitizer::flatten_token_map( $tokens[ $tier ] ) as $key => $value ) {
				$collected[ $key ] = $value;
			}
		}

		return $collected;
	}

	/**
	 * Format a CSS selector block with normalized --neora-* custom properties.
	 *
	 * @param array<string, string> $vars Token key-value pairs.
	 */
	private function format_rule_block( string $selector, array $vars, string $indent ): string {
		$lines = [ $indent . $selector . ' {' ];

		foreach ( $vars as $key => $value ) {
			$css_var = TokenSanitizer::to_css_var_name( $key );
			if ( '' === $css_var || '' === $value ) {
				continue;
			}
			$lines[] = $indent . "	" . $css_var . ': ' . $value . ';';
		}

		$lines[] = $indent . '}';
		return implode( "
", $lines );
	}
}
