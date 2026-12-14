<?php
/**
 * Neora Core — Conditional Commerce, Addresses & Services Integration.
 *
 * Dynamically activates Orders, Addresses, and My Services & Content sections
 * ONLY when WooCommerce or registered LMS/booking/subscription providers exist.
 *
 * @package NeoraStudio\NeoraCore\Modules\Account
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Account;

use NeoraStudio\NeoraCore\Modules\WooCommerce\WooCommerceBridgeModule;
use WP_Error;

final class CommerceAccountService {

	public function is_commerce_available(): bool {
		return WooCommerceBridgeModule::is_woocommerce_active() && function_exists( 'wc_get_orders' );
	}

	public function is_addresses_available( int $user_id = 0 ): bool {
		$available = WooCommerceBridgeModule::is_woocommerce_active();

		if ( function_exists( 'apply_filters' ) ) {
			$available = (bool) apply_filters( 'neora_account_addresses_enabled', $available, $user_id );
		}

		return $available;
	}

	public function is_services_available( int $user_id = 0 ): bool {
		$has_wc_downloads     = function_exists( 'wc_get_customer_available_downloads' );
		$has_wc_subscriptions = function_exists( 'wcs_get_users_subscriptions' );
		$has_filter           = function_exists( 'has_filter' ) && has_filter( 'neora_account_service_items' );

		$enabled = $has_wc_downloads || $has_wc_subscriptions || $has_filter;

		if ( function_exists( 'apply_filters' ) ) {
			$enabled = (bool) apply_filters( 'neora_account_services_enabled', $enabled, $user_id );
		}

		return $enabled;
	}

	/**
	 * Fetch WooCommerce orders belonging to the customer.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function get_orders( int $user_id, int $limit = 15 ): array {
		$limit     = max( 1, min( 50, $limit ) );
		$paginated = $this->get_orders_paginated( $user_id, 'all', 1, $limit );
		return $paginated['items'];
	}

	/**
	 * Return accurate total count of customer orders without slicing UI limits.
	 */
	public function get_order_count( int $user_id ): int {
		if ( ! $this->is_commerce_available() || $user_id <= 0 ) {
			return 0;
		}

		$excluded_statuses = [ 'checkout-draft', 'wc-checkout-draft', 'auto-draft', 'draft', 'trash' ];
		$query_args        = [
			'customer_id' => $user_id,
			'limit'       => 1,
			'paginate'    => true,
			'return'      => 'ids',
		];

		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$allowed_statuses = [];
			foreach ( array_keys( (array) wc_get_order_statuses() ) as $status_key ) {
				$clean_key = (string) $status_key;
				if ( ! in_array( $clean_key, $excluded_statuses, true ) ) {
					$allowed_statuses[] = $clean_key;
				}
			}
			if ( ! empty( $allowed_statuses ) ) {
				$query_args['status'] = $allowed_statuses;
			}
		}

		$result = wc_get_orders( $query_args );
		if ( is_object( $result ) && isset( $result->total ) ) {
			return max( 0, (int) $result->total );
		}

		if ( is_array( $result ) ) {
			$paginated = $this->get_orders_paginated( $user_id, 'all', 1, 1 );
			return (int) $paginated['counts']['all'];
		}

		return 0;
	}

	/**
	 * Strictly verify that `$user_id` owns `$order_id` (suitable for REST permission_callback).
	 */
	public function can_access_order( int $user_id, int $order_id ): bool|WP_Error {
		if ( $user_id <= 0 || $order_id <= 0 ) {
			return new WP_Error(
				'neora_order_forbidden',
				__( 'You do not have permission to view this order.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( ! $this->is_commerce_available() || ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error(
				'neora_commerce_unavailable',
				__( 'Orders are unavailable on this site.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! is_object( $order ) ) {
			return new WP_Error(
				'neora_order_not_found',
				__( 'Order not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$customer_id    = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
		$allow_admin    = function_exists( 'apply_filters' )
			&& function_exists( 'user_can' )
			&& user_can( $user_id, 'manage_options' )
			&& (bool) apply_filters( 'neora_account_admin_view_any_order', false, $user_id, $order_id );

		if ( ! $allow_admin && ( $customer_id <= 0 || $customer_id !== $user_id ) ) {
			return new WP_Error(
				'neora_order_forbidden',
				__( 'You do not have permission to view this order.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Fetch paginated, status-filtered customer orders with category counts.
	 *
	 * @return array{
	 *     items: list<array<string, mixed>>,
	 *     total: int,
	 *     page: int,
	 *     per_page: int,
	 *     pages: int,
	 *     filter: string,
	 *     counts: array{all: int, active: int, pending: int, completed: int, cancelled: int}
	 * }
	 */
	public function get_orders_paginated( int $user_id, string $filter = 'all', int $page = 1, int $per_page = 10 ): array {
		$empty_counts = [
			'all'       => 0,
			'active'    => 0,
			'pending'   => 0,
			'completed' => 0,
			'cancelled' => 0,
		];
		$filter       = in_array( $filter, [ 'all', 'active', 'pending', 'completed', 'cancelled' ], true ) ? $filter : 'all';
		$page         = max( 1, $page );
		$per_page     = max( 1, min( 50, $per_page ) );

		if ( ! $this->is_commerce_available() || $user_id <= 0 ) {
			return [
				'items'    => [],
				'total'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
				'pages'    => 0,
				'filter'   => $filter,
				'counts'   => $empty_counts,
			];
		}

		$excluded_statuses = [ 'checkout-draft', 'wc-checkout-draft', 'auto-draft', 'draft', 'trash' ];
		$max_fetch         = function_exists( 'apply_filters' )
			? max( 50, min( 500, (int) apply_filters( 'neora_account_orders_max_fetch', 200, $user_id ) ) )
			: 200;

		$query_args = [
			'customer_id' => $user_id,
			'limit'       => $max_fetch,
			'orderby'     => 'date',
			'order'       => 'DESC',
		];

		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$allowed_statuses = [];
			foreach ( array_keys( (array) wc_get_order_statuses() ) as $status_key ) {
				$clean_key = (string) $status_key;
				if ( ! in_array( $clean_key, $excluded_statuses, true ) ) {
					$allowed_statuses[] = $clean_key;
				}
			}
			if ( ! empty( $allowed_statuses ) ) {
				$query_args['status'] = $allowed_statuses;
			}
		}

		$orders   = wc_get_orders( $query_args );
		$counts   = $empty_counts;
		$filtered = [];

		foreach ( (array) $orders as $order ) {
			if ( ! is_object( $order ) ) {
				continue;
			}
			if ( method_exists( $order, 'get_customer_id' ) && (int) $order->get_customer_id() !== $user_id ) {
				continue;
			}
			$raw_status = method_exists( $order, 'get_status' )
				? self::normalize_order_status( $order->get_status() )
				: '';
			if ( in_array( $raw_status, [ 'checkout-draft', 'auto-draft', 'draft', 'trash' ], true ) ) {
				continue;
			}

			$bucket = $this->map_status_to_filter_bucket( $raw_status );
			++$counts['all'];
			if ( isset( $counts[ $bucket ] ) ) {
				++$counts[ $bucket ];
			}

			if ( 'all' === $filter || $bucket === $filter ) {
				$filtered[] = $order;
			}
		}

		$total  = count( $filtered );
		$pages  = $total > 0 ? (int) ceil( $total / $per_page ) : 0;
		$offset = ( $page - 1 ) * $per_page;
		$slice  = $offset < $total ? array_slice( $filtered, $offset, $per_page ) : [];
		$items  = [];

		foreach ( $slice as $order ) {
			$items[] = $this->format_order_summary( $order );
		}

		return [
			'items'    => $items,
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => $pages,
			'filter'   => $filter,
			'counts'   => $counts,
		];
	}

	/**
	 * Cancel an eligible customer order after strict ownership and status checks.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function cancel_order( int $user_id, int $order_id ): array|WP_Error {
		if ( $user_id <= 0 || $order_id <= 0 ) {
			return new WP_Error(
				'neora_order_forbidden',
				__( 'You do not have permission to view this order.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( ! $this->is_commerce_available() || ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error(
				'neora_commerce_unavailable',
				__( 'Orders are unavailable on this site.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! is_object( $order ) ) {
			return new WP_Error(
				'neora_order_not_found',
				__( 'Order not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$customer_id = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
		if ( $customer_id <= 0 || $customer_id !== $user_id ) {
			return new WP_Error(
				'neora_order_forbidden',
				__( 'You do not have permission to view this order.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( ! $this->can_cancel_order( $order ) ) {
			return new WP_Error(
				'neora_order_not_cancellable',
				__( 'This order can no longer be cancelled.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( method_exists( $order, 'update_status' ) ) {
			$order->update_status( 'cancelled', __( 'Order cancelled by customer.', 'neora-core' ), true );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'woocommerce_cancelled_order', $order_id );
		}

		return $this->format_order_summary( $order );
	}

	/**
	 * Fetch detailed order invoice and refund breakdown after verifying ownership.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_order_detail( int $user_id, int $order_id ): array|WP_Error {
		if ( $user_id <= 0 || $order_id <= 0 ) {
			return new WP_Error(
				'neora_order_forbidden',
				__( 'You do not have permission to view this order.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( ! $this->is_commerce_available() || ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error(
				'neora_commerce_unavailable',
				__( 'Orders are unavailable on this site.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! is_object( $order ) ) {
			return new WP_Error(
				'neora_order_not_found',
				__( 'Order not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$customer_id = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
		$allow_admin = function_exists( 'apply_filters' )
			&& function_exists( 'user_can' )
			&& user_can( $user_id, 'manage_options' )
			&& (bool) apply_filters( 'neora_account_admin_view_any_order', false, $user_id, $order_id );

		if ( ! $allow_admin && ( $customer_id <= 0 || $customer_id !== $user_id ) ) {
			return new WP_Error(
				'neora_order_forbidden',
				__( 'You do not have permission to view this order.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$summary      = $this->format_order_summary( $order );
		$items        = [];
		$computed_sub = 0.0;

		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( (array) $order->get_items() as $item ) {
				if ( ! is_object( $item ) ) {
					continue;
				}
				$raw_total     = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
				$raw_subtotal  = method_exists( $item, 'get_subtotal' ) ? (float) $item->get_subtotal() : $raw_total;
				$computed_sub += $raw_subtotal;

				$product     = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
				$sku         = ( is_object( $product ) && method_exists( $product, 'get_sku' ) )
					? self::sanitize_text( (string) $product->get_sku(), 80 )
					: '';
				$product_url = '';
				if ( is_object( $product ) && method_exists( $product, 'get_permalink' ) ) {
					$visible = ! method_exists( $product, 'is_visible' ) || (bool) $product->is_visible();
					if ( $visible ) {
						$product_url = self::sanitize_action_url( $product->get_permalink() );
					}
				}
				$image_url = $this->resolve_product_image_url( $product );

				$items[] = [
					'name'               => method_exists( $item, 'get_name' ) ? self::sanitize_text( (string) $item->get_name(), 255 ) : '',
					'qty'                => method_exists( $item, 'get_quantity' ) ? max( 1, (int) $item->get_quantity() ) : 1,
					'sku'                => $sku,
					'variation'          => $this->extract_item_variation( $item ),
					'product_url'        => $product_url,
					'image_url'          => $image_url,
					'subtotal'           => $raw_subtotal,
					'subtotal_formatted' => $this->format_order_money( $raw_subtotal, $order ),
					'total'              => $raw_total,
					'total_formatted'    => $this->format_order_money( $raw_total, $order ),
				];
			}
		}

		$subtotal_val = method_exists( $order, 'get_subtotal' ) ? (float) $order->get_subtotal() : $computed_sub;
		$discount_val = method_exists( $order, 'get_discount_total' ) ? (float) $order->get_discount_total() : 0.0;
		$shipping_val = method_exists( $order, 'get_shipping_total' ) ? (float) $order->get_shipping_total() : 0.0;
		$tax_val      = method_exists( $order, 'get_total_tax' ) ? (float) $order->get_total_tax() : 0.0;

		$coupon_codes = [];
		if ( method_exists( $order, 'get_coupon_codes' ) ) {
			foreach ( (array) $order->get_coupon_codes() as $code ) {
				$clean_code = self::sanitize_text( $code, 64 );
				if ( '' !== $clean_code ) {
					$coupon_codes[] = $clean_code;
				}
			}
		}

		$refunds        = [];
		$refunded_total = method_exists( $order, 'get_total_refunded' ) ? (float) $order->get_total_refunded() : 0.0;
		if ( method_exists( $order, 'get_refunds' ) ) {
			foreach ( (array) $order->get_refunds() as $refund ) {
				if ( ! is_object( $refund ) ) {
					continue;
				}
				$r_amount  = method_exists( $refund, 'get_amount' ) ? (float) $refund->get_amount() : 0.0;
				$r_date    = method_exists( $refund, 'get_date_created' ) ? $refund->get_date_created() : null;
				$refunds[] = [
					'amount'           => $r_amount,
					'amount_formatted' => $this->format_order_money( $r_amount, $order ),
					'reason'           => method_exists( $refund, 'get_reason' ) ? self::sanitize_text( (string) $refund->get_reason(), 255 ) : '',
					'date'             => $this->format_wc_datetime( $r_date ),
				];
			}
		}

		$customer_notes = [];
		if ( method_exists( $order, 'get_customer_order_notes' ) ) {
			foreach ( (array) $order->get_customer_order_notes() as $note ) {
				if ( ! is_object( $note ) ) {
					continue;
				}
				$content = self::sanitize_text( (string) ( $note->comment_content ?? '' ), 500 );
				if ( '' === $content ) {
					continue;
				}
				$customer_notes[] = [
					'content' => $content,
					'date'    => substr( (string) ( $note->comment_date ?? '' ), 0, 16 ),
				];
			}
		}

		$downloads = [];
		if ( method_exists( $order, 'get_downloadable_items' ) ) {
			foreach ( (array) $order->get_downloadable_items() as $dl ) {
				if ( ! is_array( $dl ) ) {
					continue;
				}
				$safe_url = self::sanitize_action_url( $dl['download_url'] ?? '' );
				if ( '' === $safe_url ) {
					continue;
				}
				$downloads[] = [
					'name'      => self::sanitize_text( (string) ( $dl['download_name'] ?? $dl['product_name'] ?? __( 'Downloadable File', 'neora-core' ) ), 180 ),
					'product'   => self::sanitize_text( (string) ( $dl['product_name'] ?? '' ), 180 ),
					'remaining' => isset( $dl['downloads_remaining'] ) && '' !== (string) $dl['downloads_remaining']
						? (string) $dl['downloads_remaining']
						: __( 'Unlimited', 'neora-core' ),
					'expires'   => ! empty( $dl['access_expires'] ) ? self::sanitize_text( (string) $dl['access_expires'], 40 ) : '',
					'url'       => $safe_url,
				];
			}
		}

		$summary['brand_name']         = neora_branding_service()->get_display_brand_name();
		$summary['items']              = $items;
		$summary['subtotal']           = $subtotal_val;
		$summary['subtotal_formatted'] = $this->format_order_money( $subtotal_val, $order );
		$summary['discount_total']     = $discount_val;
		$summary['discount_formatted'] = $this->format_order_money( $discount_val, $order );
		$summary['coupon_codes']       = $coupon_codes;
		$summary['shipping_total']     = $shipping_val;
		$summary['shipping_formatted'] = $this->format_order_money( $shipping_val, $order );
		$summary['shipping_method']    = method_exists( $order, 'get_shipping_method' ) ? self::sanitize_text( (string) $order->get_shipping_method(), 180 ) : '';
		$summary['tax_total']          = $tax_val;
		$summary['tax_formatted']      = $this->format_order_money( $tax_val, $order );
		$summary['billing_address']    = $this->format_order_address( $order, 'billing' );
		$summary['shipping_address']   = $this->format_order_address( $order, 'shipping' );
		$summary['customer_email']     = method_exists( $order, 'get_billing_email' ) ? sanitize_email( (string) $order->get_billing_email() ) : '';
		$summary['customer_phone']     = method_exists( $order, 'get_billing_phone' ) ? self::sanitize_text( (string) $order->get_billing_phone(), 32 ) : '';
		$summary['status_timeline']    = $this->build_order_timeline( (string) ( $summary['status'] ?? 'pending' ) );
		$summary['customer_notes']     = $customer_notes;
		$summary['tracking']           = $this->extract_tracking_items( $order, $user_id );
		$summary['downloads']          = $downloads;
		$summary['refunds']            = $refunds;
		$summary['refund_summary']     = $refunded_total > 0
			? sprintf(
				/* translators: %s: refunded amount */
				__( 'Total refunded: %s', 'neora-core' ),
				$this->format_order_money( $refunded_total, $order )
			)
			: '';

		return $summary;
	}

	/**
	 * Read billing & shipping addresses from user meta.
	 *
	 * @return array{billing: array<string, string>, shipping: array<string, string>}
	 */
	public function get_addresses( int $user_id ): array {
		return [
			'billing'  => $this->read_address_group( $user_id, 'billing' ),
			'shipping' => $this->read_address_group( $user_id, 'shipping' ),
		];
	}

	/**
	 * Persist billing or shipping address fields.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, string>|WP_Error
	 */
	public function save_address( int $user_id, string $type, array $input ): array|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'neora_address_unauthorized',
				__( 'Please log in to manage addresses.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		if ( ! in_array( $type, [ 'billing', 'shipping' ], true ) ) {
			return new WP_Error(
				'neora_address_type_invalid',
				__( 'Invalid address type.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$fields = $this->get_address_field_keys( $type );
		$saved  = [];

		foreach ( $fields as $field ) {
			$raw_val = $input[ $field ] ?? '';
			if ( 'email' === $field ) {
				$trimmed_email = is_scalar( $raw_val ) ? trim( (string) $raw_val ) : '';
				$clean_email   = function_exists( 'sanitize_email' ) ? sanitize_email( $trimmed_email ) : $trimmed_email;
				$clean_email   = substr( $clean_email, 0, 254 );

				if ( '' !== $trimmed_email ) {
					$valid_email = '' !== $clean_email
						&& false !== filter_var( $clean_email, FILTER_VALIDATE_EMAIL )
						&& ( ! function_exists( 'is_email' ) || false !== is_email( $clean_email ) );
					if ( ! $valid_email ) {
						return new WP_Error(
							'neora_address_invalid_email',
							__( 'Please enter a valid email address.', 'neora-core' ),
							[ 'status' => 400 ]
						);
					}
				}
				$saved[ $field ] = $clean_email;
			} elseif ( 'country' === $field ) {
				$country = strtoupper( self::sanitize_text( $raw_val, 64 ) );
				if ( '' !== $country && 1 !== preg_match( '/^[A-Z]{2}$/', $country ) ) {
					return new WP_Error(
						'neora_address_invalid_country',
						__( 'Please select a valid 2-letter country code.', 'neora-core' ),
						[ 'status' => 400 ]
					);
				}
				$saved[ $field ] = $country;
			} else {
				$max_len         = in_array( $field, [ 'postcode', 'phone' ], true ) ? 32 : 255;
				$saved[ $field ] = self::sanitize_text( $raw_val, $max_len );
			}
		}

		if ( function_exists( 'update_user_meta' ) ) {
			foreach ( $saved as $field => $clean ) {
				update_user_meta( $user_id, $type . '_' . $field, $clean );
			}
		}

		return $saved;
	}

	/**
	 * Collect active user services: digital downloads, subscriptions, LMS/booking extensions.
	 *
	 * @return list<array{type: string, title: string, subtitle: string, status: string, status_variant?: string, action_label?: string, action_url?: string}>
	 */
	public function get_services_and_content( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return [];
		}

		$items = [];

		if ( function_exists( 'wc_get_customer_available_downloads' ) ) {
			$downloads = wc_get_customer_available_downloads( $user_id );
			foreach ( (array) $downloads as $dl ) {
				if ( ! is_array( $dl ) ) {
					continue;
				}
				$dl_parts     = [];
				$product_name = self::sanitize_text( $dl['product_name'] ?? '', 140 );
				if ( '' !== $product_name ) {
					$dl_parts[] = $product_name;
				}
				if ( isset( $dl['downloads_remaining'] ) && '' !== (string) $dl['downloads_remaining'] ) {
					$remaining = (string) $dl['downloads_remaining'];
					if ( is_numeric( $remaining ) ) {
						$dl_parts[] = sprintf(
							/* translators: %d: remaining download attempts */
							__( '%d remaining', 'neora-core' ),
							(int) $remaining
						);
					} else {
						$dl_parts[] = self::sanitize_text( $remaining, 60 );
					}
				}
				if ( ! empty( $dl['access_expires'] ) ) {
					$expires_str = substr( self::sanitize_text( (string) $dl['access_expires'], 40 ), 0, 10 );
					if ( '' !== $expires_str && 'never' !== strtolower( $expires_str ) ) {
						$dl_parts[] = sprintf(
							/* translators: %s: download expiration date */
							__( 'Expires %s', 'neora-core' ),
							$expires_str
						);
					}
				}
				$items[] = [
					'type'           => __( 'Digital Product', 'neora-core' ),
					'title'          => (string) ( $dl['download_name'] ?? $dl['product_name'] ?? __( 'Downloadable File', 'neora-core' ) ),
					'subtitle'       => implode( ' · ', array_filter( $dl_parts, static fn( string $p ): bool => '' !== $p ) ),
					'status'         => __( 'Available', 'neora-core' ),
					'status_variant' => 'success',
					'action_label'   => __( 'Download', 'neora-core' ),
					'action_url'     => self::sanitize_action_url( $dl['download_url'] ?? '' ),
				];
			}
		}

		if ( function_exists( 'wcs_get_users_subscriptions' ) ) {
			$subs = wcs_get_users_subscriptions( $user_id );
			foreach ( (array) $subs as $sub ) {
				if ( ! is_object( $sub ) ) {
					continue;
				}
				$sub_id       = method_exists( $sub, 'get_id' ) ? (int) $sub->get_id() : 0;
				$raw_status   = method_exists( $sub, 'get_status' ) ? (string) $sub->get_status() : 'active';
				$clean_status = self::normalize_order_status( $raw_status );
				$plan_names   = [];
				if ( method_exists( $sub, 'get_items' ) ) {
					foreach ( (array) $sub->get_items() as $sub_item ) {
						if ( is_object( $sub_item ) && method_exists( $sub_item, 'get_name' ) ) {
							$item_name = self::sanitize_text( (string) $sub_item->get_name(), 120 );
							if ( '' !== $item_name ) {
								$plan_names[] = $item_name;
							}
						}
					}
				}
				$sub_title = ! empty( $plan_names )
					? sprintf( '%s (#%d)', implode( ', ', array_slice( $plan_names, 0, 2 ) ), $sub_id )
					: sprintf(
						/* translators: %d: subscription ID */
						__( 'Subscription #%d', 'neora-core' ),
						$sub_id
					);

				$sub_meta = [];
				$period   = method_exists( $sub, 'get_billing_period' ) ? self::sanitize_text( (string) $sub->get_billing_period(), 40 ) : '';
				$interval = method_exists( $sub, 'get_billing_interval' ) ? max( 1, (int) $sub->get_billing_interval() ) : 1;
				if ( '' !== $period ) {
					$sub_meta[] = $interval > 1 ? $interval . ' ' . $period : $period;
				}
				if ( method_exists( $sub, 'get_formatted_order_total' ) ) {
					$formatted_total = trim( html_entity_decode( strip_tags( (string) $sub->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ) );
					if ( '' !== $formatted_total ) {
						$sub_meta[] = $formatted_total;
					}
				}
				if ( method_exists( $sub, 'get_date' ) ) {
					$next_payment = trim( (string) $sub->get_date( 'next_payment' ) );
					if ( '' !== $next_payment && ! str_starts_with( $next_payment, '0000' ) ) {
						$sub_meta[] = sprintf(
							/* translators: %s: next billing date */
							__( 'Next billing: %s', 'neora-core' ),
							substr( $next_payment, 0, 10 )
						);
					}
				}

				$sub_variant = match ( $clean_status ) {
					'active'                                  => 'success',
					'on-hold', 'pending', 'pending-cancel'      => 'warning',
					'cancelled', 'expired', 'switched'         => 'danger',
					default                                   => 'primary',
				};

				$sub_entry = [
					'type'           => __( 'Subscription', 'neora-core' ),
					'title'          => $sub_title,
					'subtitle'       => implode( ' · ', $sub_meta ),
					'status'         => function_exists( 'wcs_get_subscription_status_name' ) ? (string) wcs_get_subscription_status_name( $raw_status ) : $raw_status,
					'status_variant' => $sub_variant,
				];
				if ( method_exists( $sub, 'get_view_order_url' ) ) {
					$sub_url = self::sanitize_action_url( $sub->get_view_order_url() );
					if ( '' !== $sub_url ) {
						$sub_entry['action_label'] = __( 'View Order', 'neora-core' );
						$sub_entry['action_url']   = $sub_url;
					}
				}
				$items[] = $sub_entry;
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$ext = apply_filters( 'neora_account_service_items', $items, $user_id );
			if ( is_array( $ext ) ) {
				$items = array_values( $ext );
			}
		}

		$allowed_variants = [ 'primary', 'success', 'warning', 'danger', 'neutral' ];
		$normalized       = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = self::sanitize_text( $item['title'] ?? '', 180 );
			if ( '' === $title ) {
				continue;
			}
			$raw_variant = isset( $item['status_variant'] ) && is_scalar( $item['status_variant'] )
				? strtolower( trim( (string) $item['status_variant'] ) )
				: 'primary';
			$clean_item = [
				'type'           => self::sanitize_text( $item['type'] ?? '', 80 ),
				'title'          => $title,
				'subtitle'       => self::sanitize_text( $item['subtitle'] ?? '', 255 ),
				'status'         => self::sanitize_text( $item['status'] ?? '', 80 ),
				'status_variant' => in_array( $raw_variant, $allowed_variants, true ) ? $raw_variant : 'primary',
			];
			$safe_url = self::sanitize_action_url( $item['action_url'] ?? '' );
			if ( '' !== $safe_url ) {
				$clean_item['action_url']   = $safe_url;
				$clean_item['action_label'] = self::sanitize_text( $item['action_label'] ?? __( 'Open', 'neora-core' ), 80 );
			} elseif ( isset( $item['action_label'] ) && is_scalar( $item['action_label'] ) ) {
				$clean_label = self::sanitize_text( $item['action_label'], 80 );
				if ( '' !== $clean_label ) {
					$clean_item['action_label'] = $clean_label;
				}
			}
			$normalized[] = $clean_item;
		}

		return $normalized;
	}

	/**
	 * Restrict service/download action URLs to explicit HTTP(S) or root-relative paths.
	 */
	public static function sanitize_action_url( mixed $url ): string {
		if ( ! is_scalar( $url ) ) {
			return '';
		}

		$raw = trim( (string) $url );
		if ( '' === $raw || strlen( $raw ) > 2048 || 1 === preg_match( '/[\x00-\x20\\\\<>"\'`]/', $raw ) ) {
			return '';
		}

		if ( str_starts_with( $raw, '/' ) && ! str_starts_with( $raw, '//' ) ) {
			if ( function_exists( 'esc_url_raw' ) ) {
				$cleaned_rel = esc_url_raw( $raw );
				return str_starts_with( $cleaned_rel, '/' ) ? $cleaned_rel : $raw;
			}
			return $raw;
		}

		if ( 1 !== preg_match( '#^https?://#i', $raw ) ) {
			return '';
		}

		$cleaned = function_exists( 'esc_url_raw' ) ? esc_url_raw( $raw, [ 'http', 'https' ] ) : $raw;
		if ( '' === $cleaned || 1 !== preg_match( '#^https?://#i', $cleaned ) ) {
			return '';
		}

		return false !== filter_var( $cleaned, FILTER_VALIDATE_URL ) ? $cleaned : '';
	}

	/**
	 * @return array<string, mixed>
	 */
	private function format_order_summary( object $order ): array {
		$id         = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		$number     = method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $id;
		$raw_status = method_exists( $order, 'get_status' ) ? (string) $order->get_status() : 'processing';
		$status     = self::normalize_order_status( $raw_status );
		if ( '' === $status ) {
			$status = 'processing';
		}
		$date = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		$raw  = method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0;

		$pay_url = '';
		$can_pay = method_exists( $order, 'needs_payment' ) && (bool) $order->needs_payment();
		if ( $can_pay && method_exists( $order, 'get_checkout_payment_url' ) ) {
			$pay_url = self::sanitize_action_url( $order->get_checkout_payment_url() );
		}
		if ( '' === $pay_url ) {
			$can_pay = false;
		}

		$can_cancel  = $this->can_cancel_order( $order );
		$reorder_url = $this->get_reorder_url( $order, $status, $id );
		$can_reorder = '' !== $reorder_url;

		$preview_items = [];
		$item_count    = 0;
		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( (array) $order->get_items() as $item ) {
				if ( ! is_object( $item ) ) {
					continue;
				}
				$qty         = method_exists( $item, 'get_quantity' ) ? max( 1, (int) $item->get_quantity() ) : 1;
				$item_count += $qty;

				if ( count( $preview_items ) < 3 ) {
					$product     = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
					$product_url = '';
					if ( is_object( $product ) && method_exists( $product, 'get_permalink' ) ) {
						$visible = ! method_exists( $product, 'is_visible' ) || (bool) $product->is_visible();
						if ( $visible ) {
							$product_url = self::sanitize_action_url( $product->get_permalink() );
						}
					}
					$preview_items[] = [
						'name'        => method_exists( $item, 'get_name' ) ? self::sanitize_text( (string) $item->get_name(), 120 ) : '',
						'qty'         => $qty,
						'image_url'   => $this->resolve_product_image_url( $product ),
						'product_url' => $product_url,
					];
				}
			}
		}

		return [
			'id'              => $id,
			'number'          => $number,
			'status'          => $status,
			'status_label'    => function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $raw_status ) : $raw_status,
			'status_variant'  => $this->get_status_variant( $status ),
			'date'            => $this->format_wc_datetime( $date ),
			'total'           => $raw,
			'total_formatted' => $this->format_order_money( $raw, $order ),
			'payment_method'  => method_exists( $order, 'get_payment_method_title' ) ? trim( (string) $order->get_payment_method_title() ) : '',
			'transaction_id'  => method_exists( $order, 'get_transaction_id' ) ? trim( (string) $order->get_transaction_id() ) : '',
			'item_count'      => $item_count,
			'preview_items'   => $preview_items,
			'can_pay'         => $can_pay,
			'pay_url'         => $pay_url,
			'can_cancel'      => $can_cancel,
			'can_reorder'     => $can_reorder,
			'reorder_url'     => $reorder_url,
		];
	}

	private function format_wc_datetime( mixed $date ): string {
		if ( ! is_object( $date ) ) {
			return '';
		}

		if ( function_exists( 'wc_format_datetime' ) ) {
			return trim( html_entity_decode( strip_tags( (string) wc_format_datetime( $date ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		return method_exists( $date, 'date_i18n' ) ? (string) $date->date_i18n( 'Y-m-d' ) : '';
	}

	private function map_status_to_filter_bucket( string $status ): string {
		return match ( $status ) {
			'pending', 'failed'     => 'pending',
			'completed'             => 'completed',
			'cancelled', 'refunded' => 'cancelled',
			default                 => 'active',
		};
	}

	private function get_status_variant( string $status ): string {
		return match ( $status ) {
			'completed'                      => 'success',
			'pending', 'on-hold'             => 'warning',
			'cancelled', 'refunded', 'failed' => 'danger',
			default                          => 'primary',
		};
	}

	private function can_cancel_order( object $order ): bool {
		$valid_statuses = [ 'pending', 'failed' ];
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'woocommerce_valid_order_statuses_for_cancel', $valid_statuses, $order );
			if ( is_array( $filtered ) ) {
				$valid_statuses = array_map(
					static fn( mixed $s ): string => self::normalize_order_status( $s ),
					$filtered
				);
			}
		}

		$status = method_exists( $order, 'get_status' )
			? self::normalize_order_status( $order->get_status() )
			: '';

		return '' !== $status && in_array( $status, $valid_statuses, true );
	}

	private static function normalize_order_status( mixed $status ): string {
		$clean = strtolower( trim( (string) $status ) );
		return str_starts_with( $clean, 'wc-' ) ? substr( $clean, 3 ) : $clean;
	}

	private function get_reorder_url( object $order, string $status, int $order_id ): string {
		if ( 'completed' !== $status || $order_id <= 0 ) {
			return '';
		}

		$cart_url = function_exists( 'wc_get_cart_url' ) ? (string) wc_get_cart_url() : '';
		if ( '' === $cart_url ) {
			return '';
		}

		$raw_url = function_exists( 'add_query_arg' )
			? (string) add_query_arg( 'order_again', $order_id, $cart_url )
			: $cart_url . ( str_contains( $cart_url, '?' ) ? '&' : '?' ) . 'order_again=' . $order_id;

		if ( function_exists( 'wp_nonce_url' ) ) {
			$raw_url = html_entity_decode( (string) wp_nonce_url( $raw_url, 'woocommerce-order_again' ), ENT_QUOTES, 'UTF-8' );
		}

		return self::sanitize_action_url( $raw_url );
	}

	private function resolve_product_image_url( mixed $product ): string {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_image_id' ) ) {
			return '';
		}

		$img_id = (int) $product->get_image_id();
		if ( $img_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			return self::sanitize_action_url( wp_get_attachment_image_url( $img_id, 'thumbnail' ) );
		}

		return '';
	}

	private function extract_item_variation( object $item ): string {
		if ( function_exists( 'wc_display_item_meta' ) ) {
			$raw   = wc_display_item_meta(
				$item,
				[
					'echo'      => false,
					'separator' => ' · ',
					'before'    => '',
					'after'     => '',
				]
			);
			$clean = trim( html_entity_decode( strip_tags( (string) $raw ), ENT_QUOTES, 'UTF-8' ) );
			$clean = preg_replace( '/\s+/u', ' ', $clean ) ?? '';
			return self::sanitize_text( $clean, 255 );
		}

		if ( method_exists( $item, 'get_formatted_meta_data' ) ) {
			$parts = [];
			foreach ( (array) $item->get_formatted_meta_data( '_', true ) as $meta ) {
				if ( is_object( $meta ) && isset( $meta->display_key, $meta->display_value ) ) {
					$k = trim( strip_tags( (string) $meta->display_key ) );
					$v = trim( strip_tags( (string) $meta->display_value ) );
					if ( '' !== $k && '' !== $v ) {
						$parts[] = $k . ': ' . $v;
					}
				}
			}
			return self::sanitize_text( implode( ' · ', $parts ), 255 );
		}

		return '';
	}

	private function format_order_address( object $order, string $type ): string {
		$formatted = '';
		if ( 'billing' === $type && method_exists( $order, 'get_formatted_billing_address' ) ) {
			$formatted = (string) $order->get_formatted_billing_address();
		} elseif ( 'shipping' === $type && method_exists( $order, 'get_formatted_shipping_address' ) ) {
			$formatted = (string) $order->get_formatted_shipping_address();
		}

		if ( '' !== trim( $formatted ) ) {
			$with_breaks = preg_replace( '#<br\s*/?>#i', ', ', $formatted ) ?? $formatted;
			$plain       = trim( html_entity_decode( strip_tags( $with_breaks ), ENT_QUOTES, 'UTF-8' ) );
			$plain       = preg_replace( '/\s*,\s*,+/u', ', ', $plain ) ?? $plain;
			return self::sanitize_text( trim( $plain, ", \t\n\r" ), 500 );
		}

		$getters = [
			'get_' . $type . '_first_name',
			'get_' . $type . '_last_name',
			'get_' . $type . '_address_1',
			'get_' . $type . '_address_2',
			'get_' . $type . '_city',
			'get_' . $type . '_state',
			'get_' . $type . '_postcode',
		];
		$parts   = [];
		foreach ( $getters as $method ) {
			if ( method_exists( $order, $method ) ) {
				$val = self::sanitize_text( (string) $order->{$method}(), 120 );
				if ( '' !== $val ) {
					$parts[] = $val;
				}
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * @return list<array{key: string, label: string, done: bool, active: bool, state: string}>
	 */
	private function build_order_timeline( string $status ): array {
		if ( in_array( $status, [ 'cancelled', 'refunded', 'failed' ], true ) ) {
			$terminal_label = match ( $status ) {
				'refunded' => __( 'Refunded', 'neora-core' ),
				'failed'   => __( 'Payment Failed', 'neora-core' ),
				default    => __( 'Cancelled', 'neora-core' ),
			};

			return [
				[
					'key'    => 'placed',
					'label'  => __( 'Order Placed', 'neora-core' ),
					'done'   => true,
					'active' => false,
					'state'  => 'done',
				],
				[
					'key'    => $status,
					'label'  => $terminal_label,
					'done'   => true,
					'active' => true,
					'state'  => 'danger',
				],
			];
		}

		$is_completed = 'completed' === $status;
		$is_on_hold   = 'on-hold' === $status;
		$is_pending   = 'pending' === $status;

		return [
			[
				'key'    => 'placed',
				'label'  => __( 'Order Placed', 'neora-core' ),
				'done'   => ! $is_pending,
				'active' => $is_pending,
				'state'  => $is_pending ? 'active' : 'done',
			],
			[
				'key'    => $is_on_hold ? 'on-hold' : 'processing',
				'label'  => $is_on_hold ? __( 'On Hold', 'neora-core' ) : __( 'Processing', 'neora-core' ),
				'done'   => $is_completed,
				'active' => ! $is_pending && ! $is_completed,
				'state'  => $is_completed ? 'done' : ( $is_pending ? 'upcoming' : 'active' ),
			],
			[
				'key'    => 'completed',
				'label'  => __( 'Completed', 'neora-core' ),
				'done'   => $is_completed,
				'active' => $is_completed,
				'state'  => $is_completed ? 'done' : 'upcoming',
			],
		];
	}

	/**
	 * @return list<array{label: string, code: string, url: string}>
	 */
	private function extract_tracking_items( object $order, int $user_id ): array {
		if ( ! function_exists( 'apply_filters' ) ) {
			return [];
		}

		$raw = apply_filters( 'neora_account_order_tracking', [], $order, $user_id );
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$items = [];
		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$label = self::sanitize_text( $entry['label'] ?? __( 'Track Shipment', 'neora-core' ), 180 );
			$code  = self::sanitize_text( $entry['code'] ?? '', 80 );
			$url   = self::sanitize_action_url( $entry['url'] ?? '' );
			if ( '' === $label && '' === $code && '' === $url ) {
				continue;
			}
			$items[] = [
				'label' => '' !== $label ? $label : __( 'Track Shipment', 'neora-core' ),
				'code'  => $code,
				'url'   => $url,
			];
		}

		return $items;
	}

	private function format_order_money( float $amount, object $order ): string {
		$currency = method_exists( $order, 'get_currency' ) ? strtoupper( (string) $order->get_currency() ) : 'IRT';
		if ( '' === $currency ) {
			$currency = 'IRT';
		}

		if ( in_array( $currency, [ 'IRT', 'IRR' ], true ) && function_exists( 'neora_format_price' ) ) {
			$whole_amount = is_finite( $amount ) && 0.0 !== round( $amount )
				? sprintf( '%.0F', round( $amount ) )
				: '0';

			return \neora_format_price( $whole_amount, $currency );
		}

		return function_exists( 'wc_price' )
			? trim( html_entity_decode( strip_tags( (string) wc_price( $amount, [ 'currency' => $currency ] ) ), ENT_QUOTES, 'UTF-8' ) )
			: number_format( $amount, 2 ) . ' ' . $currency;
	}

	/**
	 * @return array<string, string>
	 */
	private function read_address_group( int $user_id, string $type ): array {
		$out = [];
		foreach ( $this->get_address_field_keys( $type ) as $field ) {
			$val           = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, $type . '_' . $field, true ) : '';
			$out[ $field ] = is_scalar( $val ) ? trim( (string) $val ) : '';
		}

		return $out;
	}

	/**
	 * @return list<string>
	 */
	private function get_address_field_keys( string $type ): array {
		$base = [ 'first_name', 'last_name', 'company', 'country', 'state', 'city', 'address_1', 'address_2', 'postcode' ];
		if ( 'billing' === $type ) {
			$base[] = 'phone';
			$base[] = 'email';
		}

		return $base;
	}

	private static function sanitize_text( mixed $value, int $max_length = 255 ): string {
		$raw   = is_scalar( $value ) ? (string) $value : '';
		$clean = function_exists( 'sanitize_text_field' )
			? sanitize_text_field( $raw )
			: trim( strip_tags( $raw ) );
		$clean = preg_replace( '/[\x00-\x1F\x7F]/', '', $clean ) ?? '';

		if ( $max_length > 0 ) {
			if ( function_exists( 'mb_substr' ) ) {
				return trim( mb_substr( $clean, 0, $max_length, 'UTF-8' ) );
			}
			return trim( substr( $clean, 0, $max_length ) );
		}

		return trim( $clean );
	}
}
