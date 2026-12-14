<?php
/**
 * Neora Studio — Phase 4 Classic Cart, Checkout & Order Confirmation Hooks.
 *
 * Preserves all native WooCommerce Classic Cart/Checkout hooks and gateway
 * payment_fields() DOM while framing pages in the Neora Studio design system.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_child_is_cart_or_checkout_request' ) ) {
	/**
	 * Determine whether the current frontend request is WooCommerce Cart, Checkout, or Order Received.
	 */
	function neora_child_is_cart_or_checkout_request(): bool {
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return false;
		}
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return false;
		}
		$is_cart     = function_exists( 'is_cart' ) && is_cart();
		$is_checkout = function_exists( 'is_checkout' ) && is_checkout();
		return $is_cart || $is_checkout;
	}
}

if ( ! function_exists( 'neora_child_get_commerce_page_hero_args' ) ) {
	/**
	 * Build editorial page-hero arguments for Cart, Checkout, Order Pay, and Order Received views.
	 *
	 * @return array<string, string>
	 */
	function neora_child_get_commerce_page_hero_args(): array {
		$shop_id  = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$shop_url = ( $shop_id > 0 && function_exists( 'get_permalink' ) )
			? (string) get_permalink( $shop_id )
			: ( function_exists( 'home_url' ) ? (string) home_url( '/shop/' ) : '/shop/' );
		$cart_url = function_exists( 'wc_get_cart_url' )
			? (string) wc_get_cart_url()
			: ( function_exists( 'home_url' ) ? (string) home_url( '/cart/' ) : '/cart/' );

		$is_order_received = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' );
		$is_order_pay      = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );

		if ( $is_order_received ) {
			return [
				'eyebrow'    => __( 'ORDER CONFIRMATION', 'neora-studio' ),
				'title'      => __( 'Thank you for your order.', 'neora-studio' ),
				'copy'       => __( 'Your order summary, payment status, and available deliverables are confirmed below.', 'neora-studio' ),
				'back_label' => __( 'Explore Store', 'neora-studio' ),
				'back_href'  => $shop_url,
				'meta_label' => __( 'Client Portal Synced', 'neora-studio' ),
			];
		}

		if ( $is_order_pay ) {
			return [
				'eyebrow'    => __( 'PAYMENT', 'neora-studio' ),
				'title'      => __( 'Complete Your Payment', 'neora-studio' ),
				'copy'       => __( 'Review your order details and select a payment method to finalize this order.', 'neora-studio' ),
				'back_label' => __( 'Return to Store', 'neora-studio' ),
				'back_href'  => $shop_url,
				'meta_label' => '',
			];
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return [
				'eyebrow'    => __( 'CHECKOUT', 'neora-studio' ),
				'title'      => __( 'Complete Your Order', 'neora-studio' ),
				'copy'       => __( 'Confirm your contact details, review selected offerings, and complete payment.', 'neora-studio' ),
				'back_label' => __( 'Return to Bag', 'neora-studio' ),
				'back_href'  => $cart_url,
				'meta_label' => __( 'Classic WooCommerce Checkout', 'neora-studio' ),
			];
		}

		$item_count = 0;
		if ( function_exists( 'WC' ) && WC()->cart ) {
			$item_count = (int) WC()->cart->get_cart_contents_count();
		}

		return [
			'eyebrow'    => __( 'SHOPPING BAG', 'neora-studio' ),
			'title'      => __( 'Your Bag', 'neora-studio' ),
			'copy'       => __( 'Adjust quantities, apply promo codes, and review your subtotal before checkout.', 'neora-studio' ),
			'back_label' => __( 'Continue Exploring', 'neora-studio' ),
			'back_href'  => $shop_url,
			'meta_label' => sprintf(
				/* translators: %d: number of items in cart. */
				_n( '%d Item', '%d Items', $item_count, 'neora-studio' ),
				$item_count
			),
		];
	}
}

if ( ! function_exists( 'neora_child_filter_checkout_body_class' ) ) {
	/**
	 * Append helper body class on Classic Cart & Checkout pages.
	 *
	 * @param array<int, string> $classes Body CSS classes.
	 * @return array<int, string>
	 */
	function neora_child_filter_checkout_body_class( array $classes ): array {
		if ( neora_child_is_cart_or_checkout_request() ) {
			$classes[] = 'ns-commerce-checkout-active';
		}
		return $classes;
	}
}

if ( ! function_exists( 'neora_child_filter_checkout_frontend_config' ) ) {
	/**
	 * Append Cart & Checkout i18n strings onto NeoraThemeConfig['commerce'].
	 *
	 * @param array<string, mixed> $config Parent theme frontend configuration.
	 * @return array<string, mixed>
	 */
	function neora_child_filter_checkout_frontend_config( array $config ): array {
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return $config;
		}
		if ( ! isset( $config['commerce'] ) || ! is_array( $config['commerce'] ) ) {
			return $config;
		}

		$config['commerce']['checkoutI18n'] = [
			'qtyDecrease'   => __( 'Decrease quantity', 'neora-studio' ),
			'qtyIncrease'   => __( 'Increase quantity', 'neora-studio' ),
			'paymentMethod' => __( 'Selected payment method:', 'neora-studio' ),
		];

		return $config;
	}
}

if ( ! function_exists( 'neora_child_request_checkout_assets' ) ) {
	/**
	 * Request Cart & Checkout CSS/JS strictly on Classic Cart/Checkout/Thank-You routes.
	 */
	function neora_child_request_checkout_assets( object $assets ): void {
		if ( ! neora_child_is_cart_or_checkout_request() ) {
			return;
		}

		if ( method_exists( $assets, 'request_style' ) ) {
			$assets->request_style(
				'neora-child-checkout',
				'src/components/checkout.css',
				[ 'neora-child-styles' ],
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}

		if ( method_exists( $assets, 'request_script' ) ) {
			$assets->request_script(
				'neora-child-checkout',
				'src/components/checkout.js',
				[ 'neora-theme-main', 'neora-child-mini-cart' ],
				true,
				'defer',
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}
	}
}

add_filter( 'body_class', 'neora_child_filter_checkout_body_class', 20 );
add_filter( 'neora_theme_frontend_config', 'neora_child_filter_checkout_frontend_config', 30 );
add_action( 'neora_theme_enqueue_assets', 'neora_child_request_checkout_assets', 18 );
