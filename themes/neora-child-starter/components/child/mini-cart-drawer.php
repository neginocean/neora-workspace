<?php
/**
 * Neora Studio — Accessible Store API Mini-Cart Slide-Over Drawer.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cart_url     = (string) ( $neora_args['cart_url'] ?? home_url( '/cart/' ) );
$checkout_url = (string) ( $neora_args['checkout_url'] ?? home_url( '/checkout/' ) );
$shop_url     = (string) ( $neora_args['shop_url'] ?? home_url( '/shop/' ) );
?>
<div
	id="neora-mini-cart-drawer"
	class="ns-mini-cart"
	role="dialog"
	aria-modal="true"
	aria-labelledby="neora-mini-cart-title"
	aria-hidden="true"
	data-neora-mini-cart="1"
	hidden
>
	<div class="ns-mini-cart__backdrop" data-neora-mini-cart-close="1"></div>
	<div class="ns-mini-cart__panel" role="document" data-neora-mini-cart-panel="1" tabindex="-1">
		<header class="ns-mini-cart__header">
			<div>
				<p class="ns-eyebrow ns-mini-cart__eyebrow">
					<span class="ns-eyebrow__dot" aria-hidden="true"></span>
					<?php esc_html_e( 'SHOPPING BAG', 'neora-studio' ); ?>
				</p>
				<h2 id="neora-mini-cart-title" class="ns-mini-cart__title">
					<?php esc_html_e( 'Your Bag', 'neora-studio' ); ?>
				</h2>
			</div>
			<button
				type="button"
				class="ns-mini-cart__close"
				data-neora-mini-cart-close="1"
				aria-label="<?php esc_attr_e( 'Close shopping bag', 'neora-studio' ); ?>"
			>&times;</button>
		</header>

		<p class="ns-sr-only" role="status" aria-live="polite" data-neora-mini-cart-status="1"></p>
		<div class="ns-mini-cart__notice" data-neora-mini-cart-notice="1" hidden></div>

		<div class="ns-mini-cart__body" data-neora-mini-cart-body="1">
			<div class="ns-mini-cart__empty" data-neora-mini-cart-empty="1">
				<p class="ns-mini-cart__empty-title"><?php esc_html_e( 'Your bag is empty.', 'neora-studio' ); ?></p>
				<p class="ns-mini-cart__empty-copy"><?php esc_html_e( 'Explore studio services, UI kits, and digital resources.', 'neora-studio' ); ?></p>
				<a class="ns-button ns-button--dark ns-mini-cart__browse" href="<?php echo esc_url( $shop_url ); ?>">
					<span><?php esc_html_e( 'Explore Store', 'neora-studio' ); ?></span>
					<span aria-hidden="true">↗</span>
				</a>
			</div>
			<ul class="ns-mini-cart__items" data-neora-mini-cart-items="1" hidden></ul>
		</div>

		<footer class="ns-mini-cart__footer" data-neora-mini-cart-footer="1" hidden>
			<div class="ns-mini-cart__totals">
				<span class="ns-mini-cart__totals-label"><?php esc_html_e( 'Subtotal', 'neora-studio' ); ?></span>
				<strong class="ns-mini-cart__totals-value" data-neora-mini-cart-subtotal="1"></strong>
			</div>
			<div class="ns-mini-cart__actions">
				<a class="ns-button ns-button--dark ns-mini-cart__checkout" href="<?php echo esc_url( $checkout_url ); ?>">
					<span><?php esc_html_e( 'Proceed to Checkout', 'neora-studio' ); ?></span>
					<span aria-hidden="true">↗</span>
				</a>
				<a class="ns-text-link ns-mini-cart__view-cart" href="<?php echo esc_url( $cart_url ); ?>">
					<?php esc_html_e( 'View Full Bag', 'neora-studio' ); ?>
					<span aria-hidden="true">↗</span>
				</a>
			</div>
		</footer>
	</div>
</div>
