<?php
/**
 * Neora Studio — Phase 5 Account Portal Enrichment & WooCommerce Endpoint Alignment.
 *
 * Aligns WooCommerce My Account endpoint links with the existing [neora_account]
 * portal without replacing Core's 9-tab structure or creating duplicate sections.
 * Also surfaces purchased simple/variable service & recurring package offerings
 * cleanly inside My Services & Content independently of paid subscription plugins
 * and LMS integrations.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_child_get_account_portal_page_id' ) ) {
	/**
	 * Locate the published page assigned the Neora Studio Account template, if any.
	 */
	function neora_child_get_account_portal_page_id(): int {
		static $cached = null;
		if ( is_int( $cached ) ) {
			return $cached;
		}

		$cached = 0;
		if ( function_exists( 'get_pages' ) ) {
			$pages = get_pages(
				[
					'meta_key'    => '_wp_page_template',
					'meta_value'  => 'page-templates/template-neora-account.php',
					'number'      => 1,
					'post_status' => 'publish',
				]
			);
			if ( is_array( $pages ) && ! empty( $pages[0] ) && isset( $pages[0]->ID ) ) {
				$cached = (int) $pages[0]->ID;
			}
		}

		if ( $cached <= 0 && function_exists( 'wc_get_page_id' ) && function_exists( 'get_post' ) ) {
			$wc_acc_id = (int) wc_get_page_id( 'myaccount' );
			if ( $wc_acc_id > 0 ) {
				$wc_post = get_post( $wc_acc_id );
				if ( is_object( $wc_post ) && isset( $wc_post->post_content ) && is_string( $wc_post->post_content ) ) {
					if (
						( function_exists( 'has_shortcode' ) && ( has_shortcode( $wc_post->post_content, 'neora_account' ) || has_shortcode( $wc_post->post_content, 'neora_user_panel' ) ) )
						|| str_contains( $wc_post->post_content, '[neora_account' )
					) {
						$cached = $wc_acc_id;
					}
				}
			}
		}

		return $cached;
	}
}

if ( ! function_exists( 'neora_child_filter_account_url' ) ) {
	/**
	 * Resolve `neora_account_url()` to the published Neora Account template page when present.
	 */
	function neora_child_filter_account_url( string $url ): string {
		$portal_id = neora_child_get_account_portal_page_id();
		if ( $portal_id > 0 && function_exists( 'get_permalink' ) ) {
			$permalink = get_permalink( $portal_id );
			if ( is_string( $permalink ) && '' !== trim( $permalink ) ) {
				return $permalink;
			}
		}
		return $url;
	}
}

if ( ! function_exists( 'neora_child_get_wc_endpoint_tab_map' ) ) {
	/**
	 * Map WooCommerce My Account endpoints to existing [neora_account] tabs.
	 *
	 * Checkout endpoints (order-pay, order-received) and auth/session endpoints
	 * (customer-logout, lost-password) are intentionally excluded.
	 *
	 * @return array<string, string>
	 */
	function neora_child_get_wc_endpoint_tab_map(): array {
		return [
			'orders'            => 'orders',
			'view-order'        => 'orders',
			'downloads'         => 'services',
			'subscriptions'     => 'services',
			'view-subscription' => 'services',
			'edit-address'      => 'addresses',
			'edit-account'      => 'profile',
		];
	}
}

if ( ! function_exists( 'neora_child_is_portal_managing_wc_endpoints' ) ) {
	/**
	 * Determine whether WooCommerce account endpoint URLs should route to [neora_account].
	 */
	function neora_child_is_portal_managing_wc_endpoints(): bool {
		if ( ! function_exists( 'neora_account_url' ) ) {
			return false;
		}
		$has_portal = neora_child_get_account_portal_page_id() > 0;
		if ( ! $has_portal && function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-neora-account.php' ) ) {
			$has_portal = true;
		}
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'neora_child_align_wc_account_endpoints', $has_portal );
		}
		return $has_portal;
	}
}

if ( ! function_exists( 'neora_child_build_portal_endpoint_url' ) ) {
	/**
	 * Build the `[neora_account]` URL corresponding to a WooCommerce account endpoint.
	 */
	function neora_child_build_portal_endpoint_url( string $endpoint, string $value = '' ): string {
		$map = neora_child_get_wc_endpoint_tab_map();
		if ( ! isset( $map[ $endpoint ] ) || ! function_exists( 'neora_account_url' ) ) {
			return '';
		}

		$portal = (string) neora_account_url();
		if ( '' === trim( $portal ) ) {
			return '';
		}

		$args = [ 'neora_tab' => $map[ $endpoint ] ];
		if ( 'view-order' === $endpoint && absint( $value ) > 0 ) {
			$args['neora_order'] = absint( $value );
		}

		return function_exists( 'add_query_arg' )
			? (string) add_query_arg( $args, $portal )
			: $portal;
	}
}

if ( ! function_exists( 'neora_child_filter_wc_endpoint_url' ) ) {
	/**
	 * Route mapped WooCommerce My Account endpoint URLs directly into `[neora_account]`.
	 */
	function neora_child_filter_wc_endpoint_url( string $url, string $endpoint, string $value = '', string $permalink = '' ): string {
		if ( ! neora_child_is_portal_managing_wc_endpoints() ) {
			return $url;
		}

		$mapped = neora_child_build_portal_endpoint_url( $endpoint, $value );
		return '' !== $mapped ? $mapped : $url;
	}
}

if ( ! function_exists( 'neora_child_maybe_redirect_wc_account_endpoint' ) ) {
	/**
	 * Canonicalize direct hits to mapped WooCommerce account endpoints onto `[neora_account]` tabs.
	 */
	function neora_child_maybe_redirect_wc_account_endpoint(): void {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return;
		}
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! neora_child_is_portal_managing_wc_endpoints() ) {
			return;
		}

		foreach ( array_keys( neora_child_get_wc_endpoint_tab_map() ) as $endpoint ) {
			if ( ! is_wc_endpoint_url( $endpoint ) ) {
				continue;
			}
			$val    = function_exists( 'get_query_var' ) ? (string) get_query_var( $endpoint, '' ) : '';
			$target = neora_child_build_portal_endpoint_url( $endpoint, $val );
			if ( '' !== $target && function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $target, 302 );
				exit;
			}
			break;
		}
	}
}

if ( ! function_exists( 'neora_child_enrich_account_service_items' ) ) {
	/**
	 * Surface purchased simple/variable service & recurring package products inside
	 * `[neora_account]` -> `My Services & Content` without duplicating downloads,
	 * WC Subscriptions, or external LMS/course items.
	 *
	 * @param array<int, array<string, mixed>> $items Existing service items.
	 * @param int                              $user_id Customer user ID.
	 * @return array<int, array<string, mixed>>
	 */
	function neora_child_enrich_account_service_items( array $items, int $user_id ): array {
		if ( $user_id <= 0 || ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return $items;
		}
		if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'neora_child_resolve_product_archetype' ) ) {
			return $items;
		}

		$existing_titles = [];
		foreach ( $items as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['title'] ) ) {
				$existing_titles[] = strtolower( trim( (string) $entry['title'] ) );
			}
			if ( is_array( $entry ) && ! empty( $entry['subtitle'] ) ) {
				$existing_titles[] = strtolower( trim( (string) $entry['subtitle'] ) );
			}
		}

		$orders = wc_get_orders(
			[
				'customer_id' => $user_id,
				'status'      => [ 'completed', 'processing', 'on-hold' ],
				'limit'       => 20,
				'orderby'     => 'date',
				'order'       => 'DESC',
			]
		);

		$seen_products = [];
		foreach ( (array) $orders as $order ) {
			if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
				continue;
			}
			$order_id     = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
			$order_number = method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order_id;
			$order_status = method_exists( $order, 'get_status' ) ? strtolower( (string) $order->get_status() ) : 'processing';
			$order_date   = '';
			if ( method_exists( $order, 'get_date_created' ) && is_object( $order->get_date_created() ) && function_exists( 'wc_format_datetime' ) ) {
				$order_date = trim( wp_strip_all_tags( (string) wc_format_datetime( $order->get_date_created() ) ) );
			}

			foreach ( (array) $order->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_product' ) ) {
					continue;
				}
				$product = $item->get_product();
				if ( ! is_object( $product ) ) {
					continue;
				}

				$product_type = method_exists( $product, 'get_type' ) ? (string) $product->get_type() : 'simple';
				if ( in_array( $product_type, [ 'subscription', 'variable-subscription', 'subscription_variation' ], true ) ) {
					// Already handled natively by WooCommerce Subscriptions when active.
					continue;
				}
				if ( method_exists( $product, 'is_downloadable' ) && $product->is_downloadable() ) {
					// Downloadable products surface directly with download links via wc_get_customer_available_downloads().
					continue;
				}

				$archetype = neora_child_resolve_product_archetype( $product );
				if ( ! in_array( $archetype, [ 'service', 'subscription', 'package' ], true ) ) {
					continue;
				}
				// Physical-only packages are tracked in Orders unless virtual.
				if ( 'package' === $archetype && method_exists( $product, 'is_virtual' ) && ! $product->is_virtual() ) {
					continue;
				}

				$product_id = method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0;
				$item_name  = method_exists( $item, 'get_name' ) ? trim( (string) $item->get_name() ) : '';
				if ( '' === $item_name ) {
					continue;
				}

				$dedupe_key = $product_id > 0 ? 'p:' . $product_id : 'n:' . strtolower( $item_name );
				if ( isset( $seen_products[ $dedupe_key ] ) ) {
					continue;
				}
				$lower_name = strtolower( $item_name );
				$already_listed = false;
				foreach ( $existing_titles as $existing_str ) {
					if ( '' !== $existing_str && str_contains( $existing_str, $lower_name ) ) {
						$already_listed = true;
						break;
					}
				}
				if ( $already_listed ) {
					continue;
				}
				$seen_products[ $dedupe_key ] = true;

				$type_label = function_exists( 'neora_child_get_archetype_label' )
					? neora_child_get_archetype_label( $archetype )
					: __( 'Studio Service', 'neora-studio' );

				$subtitle_parts = [
					sprintf(
						/* translators: %s: order number. */
						__( 'Order #%s', 'neora-studio' ),
						$order_number
					),
				];
				if ( '' !== $order_date ) {
					$subtitle_parts[] = $order_date;
				}

				$is_active      = in_array( $order_status, [ 'completed', 'processing' ], true );
				$status_label   = 'completed' === $order_status
					? __( 'Active', 'neora-studio' )
					: ( 'processing' === $order_status ? __( 'In Progress', 'neora-studio' ) : __( 'Pending', 'neora-studio' ) );
				$status_variant = 'completed' === $order_status ? 'success' : ( $is_active ? 'primary' : 'warning' );

				$action_url = '';
				if ( $order_id > 0 && function_exists( 'neora_account_url' ) && function_exists( 'add_query_arg' ) ) {
					$action_url = (string) add_query_arg(
						[
							'neora_tab'   => 'orders',
							'neora_order' => $order_id,
						],
						(string) neora_account_url()
					);
				}

				$items[] = [
					'type'           => $type_label,
					'title'          => $item_name,
					'subtitle'       => implode( ' · ', $subtitle_parts ),
					'status'         => $status_label,
					'status_variant' => $status_variant,
					'action_label'   => __( 'View Order', 'neora-studio' ),
					'action_url'     => $action_url,
				];
			}
		}

		return $items;
	}
}

if ( ! function_exists( 'neora_child_is_account_portal_request' ) ) {
	/**
	 * Determine whether the current frontend request renders `[neora_account]`.
	 */
	function neora_child_is_account_portal_request(): bool {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return false;
		}
		if ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-neora-account.php' ) ) {
			return true;
		}
		$post = function_exists( 'get_post' ) ? get_post() : null;
		if ( is_object( $post ) && isset( $post->post_content ) && is_string( $post->post_content ) ) {
			if (
				( function_exists( 'has_shortcode' ) && ( has_shortcode( $post->post_content, 'neora_account' ) || has_shortcode( $post->post_content, 'neora_user_panel' ) ) )
				|| str_contains( $post->post_content, '[neora_account' )
			) {
				return true;
			}
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() && neora_child_is_portal_managing_wc_endpoints() ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'neora_child_request_account_assets' ) ) {
	/**
	 * Request light/dark & RTL harmonization styles strictly on the Account portal page.
	 */
	function neora_child_request_account_assets( object $assets ): void {
		if ( ! neora_child_is_account_portal_request() ) {
			return;
		}
		if ( method_exists( $assets, 'request_style' ) ) {
			$assets->request_style(
				'neora-child-account',
				'src/components/account.css',
				[ 'neora-child-styles' ],
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}
	}
}

add_filter( 'neora_account_url', 'neora_child_filter_account_url', 10 );
add_filter( 'woocommerce_get_endpoint_url', 'neora_child_filter_wc_endpoint_url', 15, 4 );
add_action( 'template_redirect', 'neora_child_maybe_redirect_wc_account_endpoint', 15 );
add_filter( 'neora_account_service_items', 'neora_child_enrich_account_service_items', 20, 2 );
add_action( 'neora_theme_enqueue_assets', 'neora_child_request_account_assets', 19 );
