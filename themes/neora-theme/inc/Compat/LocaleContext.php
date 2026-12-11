<?php
/**
 * Neora Theme — Locale & RTL/LTR Context Resolver.
 *
 * Resolves document text direction and active language metadata with seamless
 * support for WordPress core, Polylang, and optional Neora Core integration.
 *
 * @package NeoraTheme\Compat
 */

declare(strict_types=1);

namespace NeoraTheme\Compat;

final class LocaleContext {

	/**
	 * Determine whether the active locale uses RTL layout.
	 */
	public function is_rtl(): bool {
		$is_rtl = false;

		if ( function_exists( 'neora_is_rtl' ) ) {
			$is_rtl = (bool) neora_is_rtl();
		} elseif ( function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language( 'OBJECT' );
			if ( is_object( $lang ) && isset( $lang->is_rtl ) ) {
				$is_rtl = (bool) $lang->is_rtl;
			}
		} elseif ( function_exists( 'is_rtl' ) ) {
			$is_rtl = (bool) is_rtl();
		} else {
			$locale = $this->locale();
			$prefix = strtolower( substr( trim( $locale ), 0, 2 ) );
			$is_rtl = in_array( $prefix, [ 'fa', 'ar', 'he', 'ur' ], true );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$is_rtl = (bool) apply_filters( 'neora_theme_is_rtl', $is_rtl );
		}

		return $is_rtl;
	}

	/**
	 * Return the normalized layout direction ('rtl' or 'ltr').
	 */
	public function direction(): string {
		return $this->is_rtl() ? 'rtl' : 'ltr';
	}

	/**
	 * Return the active WordPress or Polylang locale code.
	 */
	public function locale(): string {
		if ( function_exists( 'neora_current_lang' ) ) {
			$core_locale = (string) neora_current_lang( 'locale' );
			if ( '' !== $core_locale ) {
				return $core_locale;
			}
		}

		if ( function_exists( 'pll_current_language' ) ) {
			$pll_locale = pll_current_language( 'locale' );
			if ( is_string( $pll_locale ) && '' !== $pll_locale ) {
				return $pll_locale;
			}
		}

		return function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
	}

	/**
	 * Return the short language slug (e.g. 'fa' or 'en').
	 */
	public function lang_slug(): string {
		if ( function_exists( 'neora_current_lang' ) ) {
			$core_slug = (string) neora_current_lang( 'slug' );
			if ( '' !== $core_slug ) {
				return $core_slug;
			}
		}

		if ( function_exists( 'pll_current_language' ) ) {
			$pll_slug = pll_current_language( 'slug' );
			if ( is_string( $pll_slug ) && '' !== $pll_slug ) {
				return $pll_slug;
			}
		}

		$locale = $this->locale();
		$parts  = explode( '_', str_replace( '-', '_', $locale ) );
		return strtolower( $parts[0] ? $parts[0] : 'en' );
	}

	/**
	 * Ensure the HTML document language_attributes string carries accurate dir and data-neora-dir.
	 */
	public function filter_language_attributes( string $output ): string {
		$dir = $this->direction();

		if ( 1 === preg_match( '/\bdir="(?:ltr|rtl)"/i', $output ) ) {
			$output = (string) preg_replace( '/\bdir="(?:ltr|rtl)"/i', 'dir="' . esc_attr( $dir ) . '"', $output );
		} else {
			$output = trim( $output ) . ' dir="' . esc_attr( $dir ) . '"';
		}

		if ( false === strpos( $output, 'data-neora-dir=' ) ) {
			$output .= ' data-neora-dir="' . esc_attr( $dir ) . '"';
		}

		return trim( $output );
	}

	/**
	 * Export locale context array for frontend JS configuration.
	 *
	 * @return array{isRtl: bool, dir: string, locale: string, lang: string}
	 */
	public function to_array(): array {
		return [
			'isRtl'  => $this->is_rtl(),
			'dir'    => $this->direction(),
			'locale' => $this->locale(),
			'lang'   => $this->lang_slug(),
		];
	}
}
