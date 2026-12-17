<?php
/**
 * Neora Child Starter — client identity, reusable components and page composition.
 *
 * @package NeoraChildStarter
 */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! defined( 'NEORA_CHILD_VERSION' ) ) { define( 'NEORA_CHILD_VERSION', '0.2.0' ); }
if ( ! defined( 'NEORA_CHILD_DIR' ) ) { define( 'NEORA_CHILD_DIR', get_stylesheet_directory() ); }
if ( ! defined( 'NEORA_CHILD_URI' ) ) { define( 'NEORA_CHILD_URI', get_stylesheet_directory_uri() ); }

$neora_child_data_file = NEORA_CHILD_DIR . '/inc/studio-data.php';
if ( is_readable( $neora_child_data_file ) ) {
	require_once $neora_child_data_file;
}

$neora_child_commerce_file = NEORA_CHILD_DIR . '/inc/commerce-hooks.php';
if ( is_readable( $neora_child_commerce_file ) ) {
	require_once $neora_child_commerce_file;
}

$neora_child_catalog_file = NEORA_CHILD_DIR . '/inc/commerce-catalog.php';
if ( is_readable( $neora_child_catalog_file ) ) {
	require_once $neora_child_catalog_file;
}

$neora_child_product_file = NEORA_CHILD_DIR . '/inc/commerce-product.php';
if ( is_readable( $neora_child_product_file ) ) {
	require_once $neora_child_product_file;
}

$neora_child_checkout_file = NEORA_CHILD_DIR . '/inc/commerce-checkout.php';
if ( is_readable( $neora_child_checkout_file ) ) {
	require_once $neora_child_checkout_file;
}

$neora_child_account_file = NEORA_CHILD_DIR . '/inc/commerce-account.php';
if ( is_readable( $neora_child_account_file ) ) {
	require_once $neora_child_account_file;
}

if ( ! function_exists( 'neora_child_setup_textdomain' ) ) {
	function neora_child_setup_textdomain(): void {
		if ( function_exists( 'load_child_theme_textdomain' ) ) {
			load_child_theme_textdomain( 'neora-studio', NEORA_CHILD_DIR . '/languages' );
		}
	}
}

if ( ! function_exists( 'neora_child_sync_polylang_textdomain' ) ) {
	function neora_child_sync_polylang_textdomain(): void {
		if ( ! function_exists( 'did_action' ) || did_action( 'after_setup_theme' ) <= 0 ) {
			return;
		}
		if ( function_exists( 'unload_textdomain' ) ) {
			unload_textdomain( 'neora-studio' );
		}
		neora_child_setup_textdomain();
	}
}

if ( ! function_exists( 'neora_child_register_components' ) ) {
	function neora_child_register_components( object $registry ): void {
		if ( ! method_exists( $registry, 'register' ) ) { return; }
		$components = [
			'child/home-hero'         => 'home-hero',
			'child/page-hero'         => 'page-hero',
			'child/section-heading'   => 'section-heading',
			'child/project-card'      => 'project-card',
			'child/service-card'      => 'service-card',
			'child/service-detail'    => 'service-detail',
			'child/services-archive'  => 'services-archive',
			'child/portfolio-archive' => 'portfolio-archive',
			'child/project-single'    => 'project-single',
			'child/article-card'      => 'article-card',
			'child/feature-item'      => 'feature-item',
			'child/process-step'      => 'process-step',
			'child/final-cta'         => 'final-cta',
			'child/cta-banner'          => 'cta-banner',
			'child/mini-cart-drawer'    => 'mini-cart-drawer',
			'child/product-card'         => 'product-card',
			'child/commerce-filter-bar'  => 'commerce-filter-bar',
			'child/product-hero'         => 'product-hero',
			'child/product-intro'        => 'product-intro',
			'child/product-info-bento'   => 'product-info-bento',
			'child/product-reviews'      => 'product-reviews',
			'child/product-sticky-bar'   => 'product-sticky-bar',
			'child/pricing-tiers'        => 'pricing-tiers',
			'child/product-deliverables' => 'product-deliverables',
			'child/order-summary-panel'  => 'order-summary-panel',
		];
		foreach ( $components as $slug => $file ) {
			$registry->register(
				$slug,
				[
					'template' => 'components/child/' . $file,
					'defaults' => [],
				]
			);
		}
	}
}

if ( ! function_exists( 'neora_child_allow_shortcodes' ) ) {
	function neora_child_allow_shortcodes( array $allowed ): array {
		foreach ( [
			'child/home-hero',
			'child/page-hero',
			'child/section-heading',
			'child/project-card',
			'child/service-card',
			'child/service-detail',
			'child/services-archive',
			'child/portfolio-archive',
			'child/project-single',
			'child/article-card',
			'child/feature-item',
			'child/process-step',
			'child/final-cta',
			'child/cta-banner',
			'child/product-card',
			'child/commerce-filter-bar',
			'child/product-hero',
			'child/product-intro',
			'child/product-info-bento',
			'child/product-reviews',
			'child/product-sticky-bar',
			'child/pricing-tiers',
			'child/product-deliverables',
			'child/order-summary-panel',
		] as $slug ) {
			if ( ! in_array( $slug, $allowed, true ) ) { $allowed[] = $slug; }
		}
		return $allowed;
	}
}

if ( ! function_exists( 'neora_child_enqueue_assets' ) ) {
	function neora_child_enqueue_assets(): void {
		$manifest_path = NEORA_CHILD_DIR . '/dist/.vite/manifest.json';
		$manifest      = is_readable( $manifest_path ) ? json_decode( (string) file_get_contents( $manifest_path ), true ) : [];
		if ( ! is_array( $manifest ) ) { $manifest = []; }

		$css_rel = isset( $manifest['src/styles/main.css']['file'] ) ? (string) $manifest['src/styles/main.css']['file'] : '';
		if ( '' === $css_rel ) {
			$css_files = glob( NEORA_CHILD_DIR . '/dist/css/styles-*.css' );
			if ( is_array( $css_files ) && ! empty( $css_files[0] ) ) {
				$css_rel = 'css/' . basename( (string) $css_files[0] );
			}
		}
		if ( '' !== $css_rel ) {
			$path = NEORA_CHILD_DIR . '/dist/' . ltrim( $css_rel, '/' );
			wp_enqueue_style(
				'neora-child-styles',
				NEORA_CHILD_URI . '/dist/' . ltrim( $css_rel, '/' ),
				[],
				is_readable( $path ) ? (string) filemtime( $path ) : NEORA_CHILD_VERSION
			);
		}

		$js_rel = isset( $manifest['src/main.js']['file'] ) ? (string) $manifest['src/main.js']['file'] : '';
		if ( '' === $js_rel ) {
			$js_files = glob( NEORA_CHILD_DIR . '/dist/js/main-*.js' );
			if ( is_array( $js_files ) && ! empty( $js_files[0] ) ) {
				$js_rel = 'js/' . basename( (string) $js_files[0] );
			}
		}
		if ( '' !== $js_rel ) {
			$path = NEORA_CHILD_DIR . '/dist/' . ltrim( $js_rel, '/' );
			wp_enqueue_script(
				'neora-child-main',
				NEORA_CHILD_URI . '/dist/' . ltrim( $js_rel, '/' ),
				[],
				is_readable( $path ) ? (string) filemtime( $path ) : NEORA_CHILD_VERSION,
				[
					'in_footer' => true,
					'strategy'  => 'defer',
				]
			);
			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					'neora-child-main',
					'NeoraChildConfig',
					[
						'isRtl' => function_exists( 'is_rtl' ) ? is_rtl() : false,
						'i18n'  => [
							/* translators: %d: number of visible portfolio items. */
							'itemsShown'             => __( '%d items shown', 'neora-studio' ),
							/* translators: %d: single visible portfolio item. */
							'singleItemShown'        => __( '%d item shown', 'neora-studio' ),
							'contactValidationError' => __( 'Please complete your name, a valid email address, and your message.', 'neora-studio' ),
						],
					]
				);
			}
		}
	}
}

if ( ! function_exists( 'neora_child_preload_rtl_font' ) ) {
	/**
	 * Preload self-hosted Vazirmatn WOFF2 across the child theme to prevent FOUT.
	 */
	function neora_child_preload_rtl_font(): void {
		$fonts = glob( NEORA_CHILD_DIR . '/dist/assets/Vazirmatn*.woff2' );
		if ( ! is_array( $fonts ) || empty( $fonts[0] ) ) {
			return;
		}
		$font_url = NEORA_CHILD_URI . '/dist/assets/' . basename( (string) $fonts[0] );
		echo '<link rel="preload" as="font" type="font/woff2" href="' . esc_url( $font_url ) . '" crossorigin="anonymous" />' . "\n";
	}
}

if ( ! function_exists( 'neora_child_render_search_modal' ) ) {
	/**
	 * Output the accessible search popup modal outside the sticky header.
	 */
	function neora_child_render_search_modal(): void {
		if ( function_exists( 'neora_theme_render_template' ) ) {
			neora_theme_render_template( 'template-parts/search-modal', [], '', true );
			return;
		}
		$modal_file = NEORA_CHILD_DIR . '/template-parts/search-modal.php';
		if ( is_readable( $modal_file ) ) {
			include $modal_file;
		}
	}
}

if ( ! function_exists( 'neora_child_filter_core_design_tokens' ) ) {
	/**
	 * Align Neora Core's inline `.neora-ui` typography tokens with the child theme font.
	 *
	 * @param array<string, string> $tokens Resolved Core design tokens.
	 * @return array<string, string>
	 */
	function neora_child_filter_core_design_tokens( array $tokens ): array {
		$font                           = '"Neora Vazirmatn", "Vazirmatn", Tahoma, sans-serif';
		$tokens['--neora-font-sans']    = $font;
		$tokens['--neora-font-heading'] = $font;
		return $tokens;
	}
}

add_action( 'after_setup_theme', 'neora_child_setup_textdomain', 12 );
add_action( 'pll_language_defined', 'neora_child_sync_polylang_textdomain', 10 );
add_action( 'neora_theme_register_components', 'neora_child_register_components', 10 );
add_filter( 'neora_theme_shortcode_allowed_components', 'neora_child_allow_shortcodes', 10 );
add_action( 'wp_enqueue_scripts', 'neora_child_enqueue_assets', 30 );
add_action( 'wp_head', 'neora_child_preload_rtl_font', 3 );
add_action( 'wp_footer', 'neora_child_render_search_modal', 20 );
add_filter( 'neora_core_frontend_design_tokens', 'neora_child_filter_core_design_tokens', 10 );
