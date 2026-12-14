<?php
/**
 * Neora Studio — Reusable Commerce Order Summary Framing Panel.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$eyebrow   = (string) ( $neora_args['eyebrow'] ?? __( 'SUMMARY', 'neora-studio' ) );
$title     = (string) ( $neora_args['title'] ?? __( 'Order Summary', 'neora-studio' ) );
$body_html = (string) ( $neora_args['body_html'] ?? '' );
$note      = (string) ( $neora_args['note'] ?? __( 'Orders, downloadable files, and invoices remain accessible in your Client Portal.', 'neora-studio' ) );
?>
<aside class="ns-order-summary-panel ns-glass-panel" aria-label="<?php echo esc_attr( $title ); ?>">
	<div class="ns-order-summary-panel__head">
		<?php if ( '' !== $eyebrow ) : ?>
			<p class="ns-eyebrow"><span class="ns-eyebrow__dot" aria-hidden="true"></span><?php echo esc_html( $eyebrow ); ?></p>
		<?php endif; ?>
		<h2 class="ns-order-summary-panel__title"><?php echo esc_html( $title ); ?></h2>
	</div>

	<div class="ns-order-summary-panel__body">
		<?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Contains live WooCommerce cart/checkout hooks output. ?>
	</div>

	<?php if ( '' !== $note ) : ?>
		<p class="ns-order-summary-panel__note"><?php echo esc_html( $note ); ?></p>
	<?php endif; ?>
</aside>
