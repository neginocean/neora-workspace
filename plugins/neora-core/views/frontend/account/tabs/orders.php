<?php
/**
 * Neora Core — Orders & Payments Tab Template.
 *
 * @var array<string, mixed> $paginated
 * @var int                  $auto_order
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Modules\Account\CommerceAccountService;
use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_orders = is_array( $paginated['items'] ?? null ) ? $paginated['items'] : [];
$neora_counts = is_array( $paginated['counts'] ?? null ) ? $paginated['counts'] : [];

if ( empty( $neora_orders ) && empty( $neora_counts['all'] ) ) {
	echo UiComponents::empty_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		[
			'title'       => __( 'No orders yet', 'neora-core' ),
			'description' => __( 'Your recent orders will appear here once you place an order.', 'neora-core' ),
		]
	);
	return;
}

$neora_filters = [
	'all'       => __( 'All', 'neora-core' ),
	'active'    => __( 'Active / Processing', 'neora-core' ),
	'pending'   => __( 'Pending Payment', 'neora-core' ),
	'completed' => __( 'Completed', 'neora-core' ),
	'cancelled' => __( 'Cancelled / Refunded', 'neora-core' ),
];
$neora_has_more = (int) ( $paginated['page'] ?? 1 ) < (int) ( $paginated['pages'] ?? 0 );
?>
<div class="neora-orders-shell" data-neora-orders-page="1" data-neora-order-page="1"<?php echo $auto_order > 0 ? ' data-neora-auto-order="' . esc_attr( (string) $auto_order ) . '"' : ''; ?>>
	<div class="neora-orders-toolbar">
		<div class="neora-order-filters" role="tablist" aria-label="<?php echo esc_attr__( 'Orders & Payments', 'neora-core' ); ?>">
			<?php
			foreach ( $neora_filters as $neora_key => $neora_label ) :
				$neora_active = 'all' === $neora_key;
				?>
				<button type="button" role="tab" aria-selected="<?php echo $neora_active ? 'true' : 'false'; ?>" class="<?php echo esc_attr( 'neora-order-pill' . ( $neora_active ? ' is-active' : '' ) ); ?>" data-neora-order-filter="<?php echo esc_attr( $neora_key ); ?>">
					<span><?php echo esc_html( $neora_label ); ?></span>
					<span class="neora-order-pill__count neora-ui-nums" data-neora-order-count="<?php echo esc_attr( $neora_key ); ?>"><?php echo esc_html( (string) ( $neora_counts[ $neora_key ] ?? 0 ) ); ?></span>
				</button>
			<?php endforeach; ?>
		</div>
		<span class="neora-orders-total neora-ui-nums" data-neora-order-total="1"><?php echo esc_html( sprintf( __( '%d order(s)', 'neora-core' ), (int) ( $paginated['total'] ?? 0 ) ) ); ?></span>
	</div>

	<div class="neora-account-orders" data-neora-order-list="1">
		<?php
		foreach ( $neora_orders as $neora_order ) :
			$neora_preview     = isset( $neora_order['preview_items'] ) && is_array( $neora_order['preview_items'] ) ? $neora_order['preview_items'] : [];
			$neora_first_title = '';
			$neora_shown_qty   = 0;
			$neora_thumbs_html = '';
			foreach ( $neora_preview as $neora_idx => $neora_item ) {
				if ( 0 === $neora_idx ) {
					$neora_first_title = (string) ( $neora_item['name'] ?? '' );
				}
				$neora_shown_qty += (int) ( $neora_item['qty'] ?? 1 );
				$neora_img_url    = ! empty( $neora_item['image_url'] ) ? CommerceAccountService::sanitize_action_url( $neora_item['image_url'] ) : '';
				if ( '' !== $neora_img_url ) {
					$neora_thumbs_html .= '<span class="neora-order-thumb"><img src="' . esc_url( $neora_img_url ) . '" alt="" /></span>';
				} else {
					$neora_thumbs_html .= '<span class="neora-order-thumb neora-order-thumb--placeholder" aria-hidden="true">' . UiComponents::icon( 'package' ) . '</span>';
				}
			}
			$neora_total_qty = max( $neora_shown_qty, (int) ( $neora_order['item_count'] ?? 0 ) );
			$neora_extra_qty = max( 0, $neora_total_qty - $neora_shown_qty );
			if ( $neora_extra_qty > 0 ) {
				$neora_thumbs_html .= '<span class="neora-order-thumb neora-order-thumb--more neora-ui-nums">' . esc_html( sprintf( __( '+%d more', 'neora-core' ), $neora_extra_qty ) ) . '</span>';
			}
			$neora_qty_label    = $neora_total_qty > 0
				? ( 1 === $neora_total_qty ? sprintf( __( '%d item', 'neora-core' ), $neora_total_qty ) : sprintf( __( '%d items', 'neora-core' ), $neora_total_qty ) )
				: '';
			$neora_summary_line = '' !== $neora_first_title
				? $neora_first_title . ( '' !== $neora_qty_label ? ' · ' . $neora_qty_label : '' )
				: $neora_qty_label;
			?>
			<article class="neora-order-card neora-account-order" data-neora-order-card="<?php echo esc_attr( (string) $neora_order['id'] ); ?>">
				<div class="neora-order-card__head">
					<div class="neora-order-card__id-group">
						<p class="neora-account-order__id"><?php echo esc_html( sprintf( __( 'Order #%s', 'neora-core' ), (string) $neora_order['number'] ) ); ?></p>
						<?php if ( '' !== (string) ( $neora_order['date'] ?? '' ) || '' !== (string) ( $neora_order['payment_method'] ?? '' ) ) : ?>
							<p class="neora-account-order__meta">
								<?php if ( '' !== (string) ( $neora_order['date'] ?? '' ) ) : ?>
									<span class="neora-ui-ltr"><?php echo esc_html( (string) $neora_order['date'] ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== (string) ( $neora_order['date'] ?? '' ) && '' !== (string) ( $neora_order['payment_method'] ?? '' ) ) : ?>
									&middot;
								<?php endif; ?>
								<?php if ( '' !== (string) ( $neora_order['payment_method'] ?? '' ) ) : ?>
									<span><?php echo esc_html( (string) $neora_order['payment_method'] ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</div>
					<?php echo UiComponents::badge( (string) $neora_order['status_label'], (string) ( $neora_order['status_variant'] ?? 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<?php if ( '' !== $neora_thumbs_html || '' !== $neora_summary_line ) : ?>
					<div class="neora-order-card__body">
						<?php if ( '' !== $neora_thumbs_html ) : ?>
							<div class="neora-order-thumbs"><?php echo $neora_thumbs_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<?php endif; ?>
						<?php if ( '' !== $neora_summary_line ) : ?>
							<p class="neora-order-card__summary"><?php echo esc_html( $neora_summary_line ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<div class="neora-order-card__foot">
					<div class="neora-order-card__total">
						<span class="neora-order-card__total-label"><?php echo esc_html__( 'Total', 'neora-core' ); ?></span>
						<strong class="neora-ui-nums"><?php echo esc_html( (string) $neora_order['total_formatted'] ); ?></strong>
					</div>
					<div class="neora-order-card__actions">
						<?php
						if ( ! empty( $neora_order['can_pay'] ) && ! empty( $neora_order['pay_url'] ) ) {
							echo UiComponents::button( [ 'label' => __( 'Pay Now', 'neora-core' ), 'href' => (string) $neora_order['pay_url'], 'variant' => 'primary', 'size' => 'sm' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						echo UiComponents::button( [ 'label' => __( 'Details & Invoice', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm', 'attrs' => [ 'data-neora-order-view' => (string) $neora_order['id'] ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						if ( ! empty( $neora_order['can_reorder'] ) && ! empty( $neora_order['reorder_url'] ) ) {
							echo UiComponents::button( [ 'label' => __( 'Order Again', 'neora-core' ), 'href' => (string) $neora_order['reorder_url'], 'variant' => 'ghost', 'size' => 'sm' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						if ( ! empty( $neora_order['can_cancel'] ) ) {
							echo UiComponents::button( [ 'label' => __( 'Cancel Order', 'neora-core' ), 'variant' => 'danger', 'size' => 'sm', 'attrs' => [ 'data-neora-order-cancel' => (string) $neora_order['id'] ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						?>
					</div>
				</div>
			</article>
		<?php endforeach; ?>
	</div>

	<div class="neora-orders-pagination"<?php echo $neora_has_more ? '' : ' hidden="hidden"'; ?> data-neora-orders-more-wrap="1">
		<?php echo UiComponents::button( [ 'label' => __( 'Load More Orders', 'neora-core' ), 'variant' => 'glass', 'attrs' => [ 'data-neora-orders-load-more' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</div>
<?php
echo UiComponents::modal( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	[
		'id'   => 'neora-order-detail-modal',
		'size' => 'lg',
		'body' => '<div class="neora-invoice-printable" data-neora-order-detail-body="1"></div>',
	]
);

$neora_confirm_body = '<p class="neora-account-subpanel__desc" data-neora-confirm-message="1"></p>'
	. '<div class="neora-account-actions neora-confirm-modal__actions">'
	. UiComponents::button( [ 'type' => 'button', 'label' => __( 'Cancel', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm', 'attrs' => [ 'data-neora-modal-close' => '1' ] ] )
	. UiComponents::button( [ 'type' => 'button', 'label' => __( 'Confirm', 'neora-core' ), 'variant' => 'danger', 'size' => 'sm', 'attrs' => [ 'data-neora-confirm-accept' => '1' ] ] )
	. '</div>';

echo UiComponents::modal( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	[
		'id'    => 'neora-confirm-modal',
		'title' => __( 'Confirm Action', 'neora-core' ),
		'body'  => $neora_confirm_body,
	]
);
