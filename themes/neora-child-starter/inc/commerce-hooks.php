<?php
/**
 * Neora Studio — Phase 1 WooCommerce Mini-Cart & Store API Hooks.
 *
 * Activates only when WooCommerce is active. Preserves non-commerce pages,
 * existing [neora_account] sections, and default WooCommerce archive/checkout
 * styling until subsequent phases introduce dedicated overrides.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_child_is_woocommerce_active' ) ) {
	/**
	 * Check whether WooCommerce is active without hard-coupling.
	 */
	function neora_child_is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) || function_exists( 'WC' );
	}
}

if ( ! function_exists( 'neora_child_get_mini_cart_urls' ) ) {
	/**
	 * Resolve WooCommerce Cart, Checkout, Shop, and Store API URLs safely.
	 *
	 * @return array{storeCartUrl: string, cartUrl: string, checkoutUrl: string, shopUrl: string}
	 */
	function neora_child_get_mini_cart_urls(): array {
		$store_cart_url = function_exists( 'rest_url' )
			? (string) rest_url( 'wc/store/v1/cart' )
			: ( function_exists( 'home_url' ) ? (string) home_url( '/wp-json/wc/store/v1/cart' ) : '/wp-json/wc/store/v1/cart' );

		$cart_url = function_exists( 'wc_get_cart_url' )
			? (string) wc_get_cart_url()
			: ( function_exists( 'home_url' ) ? (string) home_url( '/cart/' ) : '/cart/' );

		$checkout_url = function_exists( 'wc_get_checkout_url' )
			? (string) wc_get_checkout_url()
			: ( function_exists( 'home_url' ) ? (string) home_url( '/checkout/' ) : '/checkout/' );

		$shop_id  = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$shop_url = ( $shop_id > 0 && function_exists( 'get_permalink' ) )
			? (string) get_permalink( $shop_id )
			: ( function_exists( 'home_url' ) ? (string) home_url( '/shop/' ) : '/shop/' );

		return [
			'storeCartUrl' => esc_url_raw( $store_cart_url ),
			'cartUrl'      => esc_url_raw( $cart_url ),
			'checkoutUrl'  => esc_url_raw( $checkout_url ),
			'shopUrl'      => esc_url_raw( '' !== $shop_url ? $shop_url : '/shop/' ),
		];
	}
}

if ( ! function_exists( 'neora_child_filter_commerce_frontend_config' ) ) {
	/**
	 * Expose minimal Store API & localized mini-cart strings via NeoraThemeConfig.
	 *
	 * @param array<string, mixed> $config Parent theme frontend configuration.
	 * @return array<string, mixed>
	 */
	function neora_child_filter_commerce_frontend_config( array $config ): array {
		if ( ! neora_child_is_woocommerce_active() ) {
			return $config;
		}

		$urls = neora_child_get_mini_cart_urls();

		$config['commerce'] = [
			'storeCartUrl' => $urls['storeCartUrl'],
			'nonce'        => function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( 'wc_store_api' ) : '',
			'cartUrl'      => $urls['cartUrl'],
			'checkoutUrl'  => $urls['checkoutUrl'],
			'shopUrl'      => $urls['shopUrl'],
			'i18n'         => [
				'emptyTitle'   => __( 'Your bag is empty.', 'neora-studio' ),
				'emptyCopy'    => __( 'Explore studio services, UI kits, and digital resources.', 'neora-studio' ),
				'browseShop'   => __( 'Explore Store', 'neora-studio' ),
				'removeItem'   => __( 'Remove item', 'neora-studio' ),
				'decreaseQty'  => __( 'Decrease quantity', 'neora-studio' ),
				'increaseQty'  => __( 'Increase quantity', 'neora-studio' ),
				'loading'      => __( 'Updating your bag…', 'neora-studio' ),
				'error'        => __( 'Could not update your bag. Please open the Cart page.', 'neora-studio' ),
				'itemsUpdated' => __( 'Shopping bag updated.', 'neora-studio' ),
			],
		];

		return $config;
	}
}

if ( ! function_exists( 'neora_child_request_mini_cart_assets' ) ) {
	/**
	 * Request conditional mini-cart CSS and Store API JS when WooCommerce is active.
	 */
	function neora_child_request_mini_cart_assets( object $assets ): void {
		if ( ! neora_child_is_woocommerce_active() ) {
			return;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		if ( method_exists( $assets, 'request_style' ) ) {
			$assets->request_style(
				'neora-child-commerce-notices',
				'src/components/commerce-notices.css',
				[ 'neora-child-styles' ],
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);

			$assets->request_style(
				'neora-child-mini-cart',
				'src/components/mini-cart.css',
				[ 'neora-child-styles' ],
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}

		if ( method_exists( $assets, 'request_script' ) ) {
			$assets->request_script(
				'neora-child-mini-cart',
				'src/components/mini-cart.js',
				[ 'neora-theme-main' ],
				true,
				'defer',
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}
	}
}

if ( ! function_exists( 'neora_child_render_mini_cart_drawer' ) ) {
	/**
	 * Render the slide-over mini-cart drawer in wp_footer when WooCommerce is active.
	 */
	function neora_child_render_mini_cart_drawer(): void {
		if ( ! neora_child_is_woocommerce_active() ) {
			return;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		if ( ! function_exists( 'neora_theme_render_component' ) ) {
			return;
		}

		$urls = neora_child_get_mini_cart_urls();

		echo neora_theme_render_component( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Component template escapes its own output.
			'child/mini-cart-drawer',
			[
				'cart_url'     => $urls['cartUrl'],
				'checkout_url' => $urls['checkoutUrl'],
				'shop_url'     => $urls['shopUrl'],
			]
		);
	}
}

add_filter( 'neora_theme_frontend_config', 'neora_child_filter_commerce_frontend_config', 10 );
add_action( 'neora_theme_enqueue_assets', 'neora_child_request_mini_cart_assets', 10 );
add_action( 'wp_footer', 'neora_child_render_mini_cart_drawer', 20 );
