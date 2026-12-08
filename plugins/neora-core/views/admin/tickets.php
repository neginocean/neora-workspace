<?php
/**
 * Neora Core — Integrated Admin Support Desk & Messaging Center.
 *
 * @var string                $page_title
 * @var string                $brand_logo_url
 * @var string                $brand_monogram
 * @var array<string, string> $categories
 * @var array<string, string> $priorities
 * @var array<string, string> $statuses
 * @var array<string, int>    $inbox_stats
 * @var int                   $initial_ticket_id
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_header_args = [
	'title'     => $page_title,
	'subtitle'  => __( 'View full user tickets, inspect attachments, reply directly, and review complete audit logs.', 'neora-core' ),
	'logo_url'  => $brand_logo_url ?? '',
	'monogram'  => $brand_monogram ?? 'N',
	'brand_alt' => $page_title,
	'badges'    => [
		[
			'label'   => sprintf(
				/* translators: %d: open tickets count */
				__( '%d Open', 'neora-core' ),
				(int) ( $inbox_stats['open'] ?? 0 )
			),
			'variant' => 'primary',
		],
		[
			'label'   => sprintf(
				/* translators: %d: total tickets count */
				__( '%d Total', 'neora-core' ),
				(int) ( $inbox_stats['all'] ?? 0 )
			),
			'variant' => 'neutral',
		],
	],
	'action'    => [
		'label' => __( 'Back to Dashboard', 'neora-core' ),
		'url'   => admin_url( 'admin.php?page=neora-core' ),
	],
];
?>
<div class="wrap neora-admin-wrap" id="neora-admin-support-desk" data-initial-ticket="<?php echo esc_attr( (string) ( $initial_ticket_id ?? 0 ) ); ?>">
	<?php
	$neora_header_view = NEORA_CORE_PATH . 'views/admin/partials/header.php';
	if ( is_file( $neora_header_view ) ) {
		require $neora_header_view;
	}
	?>

	<div class="neora-card neora-ticket-toolbar-card">
		<div class="neora-ticket-desk-toolbar">
			<div class="neora-ticket-status-tabs" role="tablist">
				<button type="button" class="neora-ticket-status-tab is-active" data-desk-status="all">
					<?php esc_html_e( 'All', 'neora-core' ); ?>
					<span class="neora-ticket-status-tab__count" data-desk-count="all"><?php echo esc_html( (string) ( $inbox_stats['all'] ?? 0 ) ); ?></span>
				</button>
				<?php foreach ( $statuses as $st_key => $st_label ) : ?>
					<button type="button" class="neora-ticket-status-tab" data-desk-status="<?php echo esc_attr( $st_key ); ?>">
						<?php echo esc_html( $st_label ); ?>
						<span class="neora-ticket-status-tab__count" data-desk-count="<?php echo esc_attr( $st_key ); ?>"><?php echo esc_html( (string) ( $inbox_stats[ $st_key ] ?? 0 ) ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>

			<div class="neora-ticket-desk-filters">
				<select class="regular-text" data-desk-filter-category="1" aria-label="<?php esc_attr_e( 'Department', 'neora-core' ); ?>">
					<option value=""><?php esc_html_e( 'All Departments', 'neora-core' ); ?></option>
					<?php foreach ( $categories as $cat_key => $cat_label ) : ?>
						<option value="<?php echo esc_attr( $cat_key ); ?>"><?php echo esc_html( $cat_label ); ?></option>
					<?php endforeach; ?>
				</select>

				<select class="regular-text" data-desk-filter-priority="1" aria-label="<?php esc_attr_e( 'Priority', 'neora-core' ); ?>">
					<option value=""><?php esc_html_e( 'All Priorities', 'neora-core' ); ?></option>
					<?php foreach ( $priorities as $pri_key => $pri_label ) : ?>
						<option value="<?php echo esc_attr( $pri_key ); ?>"><?php echo esc_html( $pri_label ); ?></option>
					<?php endforeach; ?>
				</select>

				<input type="search" class="regular-text" data-desk-search="1" placeholder="<?php esc_attr_e( 'Search subject, #ID, customer...', 'neora-core' ); ?>" aria-label="<?php esc_attr_e( 'Search tickets', 'neora-core' ); ?>" />
			</div>
		</div>
	</div>

	<div class="neora-ticket-desk-grid">
		<div class="neora-card neora-ticket-queue-card">
			<div class="neora-ticket-queue-list" data-desk-queue="1"></div>
			<div class="neora-ticket-queue-more" data-desk-more-wrap="1" hidden="hidden">
				<button type="button" class="neora-btn neora-btn--secondary" data-desk-load-more="1">
					<?php esc_html_e( 'Load More', 'neora-core' ); ?>
				</button>
			</div>
		</div>

		<div class="neora-card neora-ticket-detail-card" data-desk-detail="1">
			<div class="neora-ticket-desk-empty">
				<p><?php esc_html_e( 'Select a ticket from the queue to view full details, attachments, messaging thread, and audit history.', 'neora-core' ); ?></p>
			</div>
		</div>
	</div>
</div>
