<?php
/**
 * Neora Theme — Brand-Neutral WooCommerce Compatibility Bridge.
 *
 * Activates only when WooCommerce is active. Provides optional filterable
 * removal of default WooCommerce stylesheets and clean <main> fallback wrappers
 * without imposing child-theme visual styles or altering account portals.
 *
 * @package NeoraTheme\Integration
 */

declare(strict_types=1);

namespace NeoraTheme\Integration;

final class WooCommerceCompat {

	private bool $booted = false;

	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) || function_exists( 'WC' );
	}

	public function boot(): void {
		if ( $this->booted || ! self::is_woocommerce_active() ) {
			return;
		}
		$this->booted = true;

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'woocommerce_enqueue_styles', [ $this, 'filter_enqueue_styles' ], 10, 1 );
		}

		if ( function_exists( 'add_action' ) ) {
			add_action( 'wp', [ $this, 'configure_wrappers' ], 10 );
		}
	}

	/**
	 * Allow child themes to selectively dequeue WooCommerce default CSS.
	 *
	 * @param array<string, mixed> $styles Registered WooCommerce styles.
	 * @return array<string, mixed>
	 */
	public function filter_enqueue_styles( array $styles ): array {
		$dequeue = function_exists( 'apply_filters' )
			&& (bool) apply_filters( 'neora_theme_dequeue_woocommerce_styles', false, $styles );

		return $dequeue ? [] : $styles;
	}

	/**
	 * Replace WooCommerce's default #container wrapper with Neora's semantic <main>
	 * unless disabled via filter.
	 */
	public function configure_wrappers(): void {
		$use_wrappers = function_exists( 'apply_filters' )
			? (bool) apply_filters( 'neora_theme_use_woocommerce_wrappers', true )
			: true;

		if ( ! $use_wrappers ) {
			return;
		}

		if ( function_exists( 'remove_action' ) ) {
			remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
			remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
		}

		if ( function_exists( 'add_action' ) ) {
			add_action( 'woocommerce_before_main_content', [ $this, 'render_wrapper_start' ], 10 );
			add_action( 'woocommerce_after_main_content', [ $this, 'render_wrapper_end' ], 10 );
		}
	}

	public function render_wrapper_start(): void {
		echo '<main id="primary" class="neora-main neora-container" tabindex="-1">';
	}

	public function render_wrapper_end(): void {
		echo '</main>';
	}
}
