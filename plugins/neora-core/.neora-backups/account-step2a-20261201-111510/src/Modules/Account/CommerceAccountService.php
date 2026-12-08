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
		if ( ! $this->is_commerce_available() || $user_id <= 0 ) {
			return [];
		}

		$limit = max( 1, min( 50, $limit ) );

		$excluded_statuses = [ 'checkout-draft', 'wc-checkout-draft', 'auto-draft', 'draft', 'trash' ];
		$query_args        = [
			'customer_id' => $user_id,
			'limit'       => $limit,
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

		$orders = wc_get_orders( $query_args );

		$list = [];
		foreach ( (array) $orders as $order ) {
			if ( ! is_object( $order ) ) {
				continue;
			}
			if ( method_exists( $order, 'get_customer_id' ) && (int) $order->get_customer_id() !== $user_id ) {
				continue;
			}
			$raw_status = method_exists( $order, 'get_status' ) ? strtolower( trim( (string) $order->get_status() ) ) : '';
			if ( in_array( $raw_status, $excluded_statuses, true ) ) {
				continue;
			}
			$list[] = $this->format_order_summary( $order );
		}

		return $list;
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
		$is_admin    = function_exists( 'user_can' ) && user_can( $user_id, 'manage_options' );

		if ( ! $is_admin && ( $customer_id <= 0 || $customer_id !== $user_id ) ) {
			return new WP_Error(
				'neora_order_forbidden',
				__( 'You do not have permission to view this order.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$summary = $this->format_order_summary( $order );
		$items   = [];

		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( (array) $order->get_items() as $item ) {
				if ( ! is_object( $item ) ) {
					continue;
				}
				$raw_total = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
				$items[]   = [
					'name'            => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
					'qty'             => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1,
					'total'           => $raw_total,
					'total_formatted' => $this->format_order_money( $raw_total, $order ),
				];
			}
		}

		$refunds        = [];
		$refunded_total = method_exists( $order, 'get_total_refunded' ) ? (float) $order->get_total_refunded() : 0.0;
		if ( method_exists( $order, 'get_refunds' ) ) {
			foreach ( (array) $order->get_refunds() as $refund ) {
				if ( ! is_object( $refund ) ) {
					continue;
				}
				$refunds[] = [
					'amount' => method_exists( $refund, 'get_amount' ) ? (float) $refund->get_amount() : 0.0,
					'reason' => method_exists( $refund, 'get_reason' ) ? (string) $refund->get_reason() : '',
				];
			}
		}

		$summary['brand_name']     = neora_branding_service()->get_display_brand_name();
		$summary['payment_method'] = method_exists( $order, 'get_payment_method_title' ) ? (string) $order->get_payment_method_title() : '';
		$summary['transaction_id'] = method_exists( $order, 'get_transaction_id' ) ? (string) $order->get_transaction_id() : '';
		$summary['items']          = $items;
		$summary['refunds']        = $refunds;
		$summary['refund_summary'] = $refunded_total > 0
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
				$saved[ $field ] = 1 === preg_match( '/^[A-Z]{2}$/', $country ) ? $country : substr( $country, 0, 32 );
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
	 * @return list<array{type: string, title: string, subtitle: string, status: string, action_label?: string, action_url?: string}>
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
				$items[] = [
					'type'         => __( 'Digital Product', 'neora-core' ),
					'title'        => (string) ( $dl['download_name'] ?? $dl['product_name'] ?? __( 'Downloadable File', 'neora-core' ) ),
					'subtitle'     => (string) ( $dl['product_name'] ?? '' ),
					'status'       => __( 'Available', 'neora-core' ),
					'action_label' => __( 'Download', 'neora-core' ),
					'action_url'   => self::sanitize_action_url( $dl['download_url'] ?? '' ),
				];
			}
		}

		if ( function_exists( 'wcs_get_users_subscriptions' ) ) {
			$subs = wcs_get_users_subscriptions( $user_id );
			foreach ( (array) $subs as $sub ) {
				if ( ! is_object( $sub ) ) {
					continue;
				}
				$sub_id  = method_exists( $sub, 'get_id' ) ? (int) $sub->get_id() : 0;
				$status  = method_exists( $sub, 'get_status' ) ? (string) $sub->get_status() : 'active';
				$items[] = [
					'type'     => __( 'Subscription', 'neora-core' ),
					'title'    => sprintf(
						/* translators: %d: subscription ID */
						__( 'Subscription #%d', 'neora-core' ),
						$sub_id
					),
					'subtitle' => method_exists( $sub, 'get_billing_period' ) ? (string) $sub->get_billing_period() : '',
					'status'   => function_exists( 'wcs_get_subscription_status_name' ) ? (string) wcs_get_subscription_status_name( $status ) : $status,
				];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$ext = apply_filters( 'neora_account_service_items', $items, $user_id );
			if ( is_array( $ext ) ) {
				$items = array_values( $ext );
			}
		}

		$normalized = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = self::sanitize_text( $item['title'] ?? '', 180 );
			if ( '' === $title ) {
				continue;
			}
			$clean_item = [
				'type'     => self::sanitize_text( $item['type'] ?? '', 80 ),
				'title'    => $title,
				'subtitle' => self::sanitize_text( $item['subtitle'] ?? '', 255 ),
				'status'   => self::sanitize_text( $item['status'] ?? '', 80 ),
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
		$id     = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		$number = method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $id;
		$status = method_exists( $order, 'get_status' ) ? (string) $order->get_status() : 'processing';
		$date   = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		$raw    = method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0;

		$formatted_date = '';
		if ( is_object( $date ) ) {
			if ( function_exists( 'wc_format_datetime' ) ) {
				$formatted_date = trim( html_entity_decode( strip_tags( (string) wc_format_datetime( $date ) ), ENT_QUOTES, 'UTF-8' ) );
			} elseif ( method_exists( $date, 'date_i18n' ) ) {
				$formatted_date = (string) $date->date_i18n( 'Y-m-d' );
			}
		}

		return [
			'id'              => $id,
			'number'          => $number,
			'status'          => $status,
			'status_label'    => function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status ) : $status,
			'date'            => $formatted_date,
			'total'           => $raw,
			'total_formatted' => $this->format_order_money( $raw, $order ),
			'payment_method'  => method_exists( $order, 'get_payment_method_title' ) ? trim( (string) $order->get_payment_method_title() ) : '',
			'transaction_id'  => method_exists( $order, 'get_transaction_id' ) ? trim( (string) $order->get_transaction_id() ) : '',
		];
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
