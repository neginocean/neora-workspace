<?php
/**
 * Neora Studio — Classic WooCommerce Order Confirmation Override.
 *
 * Preserves all WooCommerce gateway thankyou hooks while surfacing links
 * back to the existing Neora Client Portal ([neora_account]) and Store.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$portal_url = function_exists( 'neora_account_url' )
	? (string) neora_account_url()
	: ( function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : home_url( '/account/' ) );

$shop_url = function_exists( 'wc_get_page_permalink' )
	? (string) wc_get_page_permalink( 'shop' )
	: home_url( '/shop/' );

$order_portal_url    = $portal_url;
$downloads_portal_url = '';
if ( isset( $order ) && is_object( $order ) && method_exists( $order, 'get_id' ) && (int) $order->get_id() > 0 ) {
	$order_id         = (int) $order->get_id();
	$order_portal_url = add_query_arg(
		[
			'neora_tab'   => 'orders',
			'neora_order' => $order_id,
		],
		$portal_url
	);
	$has_downloads = method_exists( $order, 'has_downloadable_item' ) && (bool) $order->has_downloadable_item();
	if ( ! $has_downloads && method_exists( $order, 'get_downloadable_items' ) ) {
		$has_downloads = ! empty( $order->get_downloadable_items() );
	}
	if ( $has_downloads ) {
		$downloads_portal_url = add_query_arg( 'neora_tab', 'services', $portal_url );
	}
}
?>
<div class="woocommerce-order ns-thankyou-wrap">
	<?php if ( $order ) : ?>
		<?php do_action( 'woocommerce_before_thankyou', $order->get_id() ); ?>
		<div class="ns-thankyou-panel ns-glass-panel">
			<?php if ( $order->has_status( 'failed' ) ) : ?>
				<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed">
					<?php esc_html_e( 'Unfortunately your order cannot be processed as the originating payment method has declined your transaction. Please attempt your purchase again.', 'neora-studio' ); ?>
				</p>
				<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed-actions ns-thankyou-actions">
					<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>" class="button pay ns-button ns-button--dark">
						<?php esc_html_e( 'Pay Again', 'neora-studio' ); ?>
					</a>
					<?php if ( is_user_logged_in() ) : ?>
						<a href="<?php echo esc_url( $order_portal_url ); ?>" class="button pay ns-button ns-button--ghost">
							<?php esc_html_e( 'Client Portal', 'neora-studio' ); ?>
						</a>
					<?php endif; ?>
				</p>
			<?php else : ?>
				<p class="ns-eyebrow"><span class="ns-eyebrow__dot" aria-hidden="true"></span><?php esc_html_e( 'CONFIRMED', 'neora-studio' ); ?></p>
				<h2 class="ns-heading woocommerce-notice woocommerce-notice--success woocommerce-thankyou-order-received">
					<?php echo wp_kses_post( apply_filters( 'woocommerce_thankyou_order_received_text', esc_html__( 'Thank you. Your order has been received.', 'neora-studio' ), $order ) ); ?>
				</h2>
				<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details ns-thankyou-overview">
					<li class="woocommerce-order-overview__order order">
						<span><?php esc_html_e( 'Order number', 'neora-studio' ); ?></span>
						<strong><?php echo esc_html( $order->get_order_number() ); ?></strong>
					</li>
					<li class="woocommerce-order-overview__date date">
						<span><?php esc_html_e( 'Date', 'neora-studio' ); ?></span>
						<strong><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></strong>
					</li>
					<?php if ( is_user_logged_in() && $order->get_user_id() === get_current_user_id() && $order->get_billing_email() ) : ?>
						<li class="woocommerce-order-overview__email email">
							<span><?php esc_html_e( 'Email', 'neora-studio' ); ?></span>
							<strong><?php echo esc_html( $order->get_billing_email() ); ?></strong>
						</li>
					<?php endif; ?>
					<li class="woocommerce-order-overview__total total">
						<span><?php esc_html_e( 'Total', 'neora-studio' ); ?></span>
						<strong><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong>
					</li>
					<?php if ( $order->get_payment_method_title() ) : ?>
						<li class="woocommerce-order-overview__payment-method method">
							<span><?php esc_html_e( 'Payment method', 'neora-studio' ); ?></span>
							<strong><?php echo wp_kses_post( $order->get_payment_method_title() ); ?></strong>
						</li>
					<?php endif; ?>
				</ul>
				<div class="ns-thankyou-actions">
					<a class="ns-button ns-button--dark" href="<?php echo esc_url( $order_portal_url ); ?>">
						<span><?php esc_html_e( 'Open Client Portal', 'neora-studio' ); ?></span>
						<span class="ns-dir-arrow" aria-hidden="true">↗</span>
					</a>
					<?php if ( '' !== $downloads_portal_url ) : ?>
						<a class="ns-button ns-button--ghost" href="<?php echo esc_url( $downloads_portal_url ); ?>">
							<span><?php esc_html_e( 'Access Downloads', 'neora-studio' ); ?></span>
						</a>
					<?php endif; ?>
					<a class="ns-button ns-button--ghost" href="<?php echo esc_url( $shop_url ); ?>">
						<span><?php esc_html_e( 'Explore Store', 'neora-studio' ); ?></span>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<div class="ns-thankyou-details">
			<?php do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() ); ?>
			<?php do_action( 'woocommerce_thankyou', $order->get_id() ); ?>
		</div>
	<?php else : ?>
		<div class="ns-thankyou-panel ns-glass-panel">
			<p class="woocommerce-notice woocommerce-notice--success woocommerce-thankyou-order-received">
				<?php echo wp_kses_post( apply_filters( 'woocommerce_thankyou_order_received_text', esc_html__( 'Thank you. Your order has been received.', 'neora-studio' ), null ) ); ?>
			</p>
		</div>
	<?php endif; ?>
</div>
