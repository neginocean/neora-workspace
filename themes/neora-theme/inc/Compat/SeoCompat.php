<?php
/**
 * Neora Theme — SEO Plugin Compatibility Layer.
 *
 * Prevents duplicate title, meta description, canonical, and OpenGraph markup
 * when Yoast SEO, Rank Math, SEOPress, All in One SEO, or The SEO Framework
 * is active, while offering clean fallback metadata when none is installed.
 *
 * @package NeoraTheme\Compat
 */

declare(strict_types=1);

namespace NeoraTheme\Compat;

final class SeoCompat {

	/**
	 * Detect whether a dedicated SEO plugin manages document metadata.
	 */
	public function has_seo_plugin(): bool {
		$detected = defined( 'WPSEO_VERSION' )
			|| defined( 'RANK_MATH_VERSION' )
			|| defined( 'SEOPRESS_VERSION' )
			|| defined( 'AIOSEO_VERSION' )
			|| defined( 'THE_SEO_FRAMEWORK_VERSION' );

		if ( function_exists( 'apply_filters' ) ) {
			$detected = (bool) apply_filters( 'neora_theme_has_seo_plugin', $detected );
		}

		return $detected;
	}

	/**
	 * Determine whether the theme should output a basic meta description fallback.
	 */
	public function should_emit_meta_description(): bool {
		$emit = ! $this->has_seo_plugin();

		if ( function_exists( 'apply_filters' ) ) {
			$emit = (bool) apply_filters( 'neora_theme_emit_meta_description', $emit );
		}

		return $emit;
	}

	/**
	 * Resolve fallback meta description text for singular posts or site front/home.
	 */
	public function get_fallback_meta_description(): string {
		if ( ! $this->should_emit_meta_description() ) {
			return '';
		}

		$description = '';
		if ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_queried_object' ) ) {
			$post = get_queried_object();
			if ( is_object( $post ) && ! empty( $post->post_excerpt ) ) {
				$description = (string) $post->post_excerpt;
			} elseif ( is_object( $post ) && ! empty( $post->post_content ) ) {
				$raw         = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) $post->post_content ) : strip_tags( (string) $post->post_content );
				$description = function_exists( 'wp_trim_words' ) ? wp_trim_words( $raw, 28, '...' ) : substr( trim( $raw ), 0, 160 );
			}
		}

		if ( '' === trim( $description ) && function_exists( 'get_bloginfo' ) ) {
			$description = (string) get_bloginfo( 'description', 'display' );
		}

		$description = trim( preg_replace( '/\s+/', ' ', $description ) ?? '' );

		if ( function_exists( 'apply_filters' ) ) {
			$description = (string) apply_filters( 'neora_theme_fallback_meta_description', $description );
		}

		return trim( $description );
	}

	/**
	 * Output a safe meta description tag when no SEO plugin is present.
	 */
	public function render_meta_description(): void {
		$description = $this->get_fallback_meta_description();
		if ( '' === $description ) {
			return;
		}

		echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
	}
}
