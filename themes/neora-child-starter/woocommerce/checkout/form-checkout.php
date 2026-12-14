<?php
/**
 * Neora Studio — Classic WooCommerce Checkout Form Override.
 *
 * Preserves all Classic WooCommerce checkout hooks, nonces, billing/shipping
 * fields, WooCommerceBridgeModule mobile sync, and payment gateway payment_fields().
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_before_checkout_form', $checkout );

if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'neora-studio' ) ) );
	return;
}
?>
<form name="checkout" method="post" class="checkout woocommerce-checkout ns-checkout-form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'neora-studio' ); ?>">
	<div class="ns-checkout-layout" data-neora-checkout-layout="1">
		<div class="ns-checkout-details ns-glass-panel">
			<?php if ( $checkout->get_checkout_fields() ) : ?>
				<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

				<div class="col2-set ns-checkout-fields-grid" id="customer_details">
					<div class="col-1">
						<?php do_action( 'woocommerce_checkout_billing' ); ?>
					</div>

					<div class="col-2">
						<?php do_action( 'woocommerce_checkout_shipping' ); ?>
					</div>
				</div>

				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
			<?php endif; ?>
		</div>

		<div class="ns-checkout-sidebar">
			<?php
			ob_start();
			do_action( 'woocommerce_checkout_before_order_review_heading' );
			do_action( 'woocommerce_checkout_before_order_review' );
			?>
			<div id="order_review" class="woocommerce-checkout-review-order">
				<?php do_action( 'woocommerce_checkout_order_review' ); ?>
			</div>
			<?php
			do_action( 'woocommerce_checkout_after_order_review' );
			$order_review_html = (string) ob_get_clean();

			if ( function_exists( 'neora_theme_render_component' ) ) {
				echo neora_theme_render_component(
					'child/order-summary-panel',
					[
						'eyebrow'   => __( 'ORDER REVIEW', 'neora-studio' ),
						'title'     => __( 'Your Order & Payment', 'neora-studio' ),
						'body_html' => $order_review_html,
					]
				); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo $order_review_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
	</div>
</form>

<?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>
