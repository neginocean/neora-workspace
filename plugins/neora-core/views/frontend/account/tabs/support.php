<?php
/**
 * Neora Core — Support Tab Template.
 *
 * Mobile-first hierarchy: Ticket Inbox & Filters first, New Support Ticket composer below.
 *
 * @var array<string, string> $categories
 * @var array<string, string> $priorities
 * @var array<string, string> $statuses
 * @var bool                  $is_staff
 * @var array<string, mixed>  $paginated
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_my_tickets = is_array( $paginated['items'] ?? null ) ? $paginated['items'] : [];
$neora_counts     = is_array( $paginated['counts'] ?? null ) ? $paginated['counts'] : [ 'all' => count( $neora_my_tickets ), 'open' => 0, 'answered' => 0, 'closed' => 0 ];
$neora_has_more   = (int) ( $paginated['page'] ?? 1 ) < (int) ( $paginated['pages'] ?? 0 );
?>
<div class="neora-account-section-stack">
	<div class="neora-account-subpanel" data-neora-tickets-panel="1" data-neora-tickets-page="<?php echo esc_attr( (string) ( $paginated['page'] ?? 1 ) ); ?>" data-neora-tickets-scope="mine" data-neora-tickets-status="all">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'My Support Tickets', 'neora-core' ); ?></h3>
			<div class="neora-account-actions">
				<?php if ( $is_staff ) : ?>
					<div class="neora-ticket-scope-tabs" data-neora-ticket-scope-tabs="1">
						<button type="button" class="neora-order-pill is-active" data-neora-ticket-scope="mine"><?php echo esc_html__( 'My Tickets', 'neora-core' ); ?></button>
						<button type="button" class="neora-order-pill" data-neora-ticket-scope="all"><?php echo esc_html__( 'Support Desk (All Tickets)', 'neora-core' ); ?></button>
					</div>
				<?php endif; ?>
				<a href="#neora-support-compose" class="neora-ui-btn neora-ui-btn--primary neora-ui-btn--sm" data-neora-ticket-compose-jump="1">
					<?php echo UiComponents::icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html__( 'New Ticket', 'neora-core' ); ?></span>
				</a>
			</div>
		</div>

		<div class="neora-orders-toolbar">
			<div class="neora-order-filters" role="tablist" aria-label="<?php echo esc_attr__( 'Ticket status', 'neora-core' ); ?>" data-neora-ticket-status-filters="1">
				<button type="button" role="tab" aria-selected="true" class="neora-order-pill is-active" data-neora-ticket-filter-status="all">
					<span><?php echo esc_html__( 'All', 'neora-core' ); ?></span>
					<span class="neora-order-pill__count neora-ui-nums" data-neora-ticket-count="all"><?php echo esc_html( (string) ( $neora_counts['all'] ?? 0 ) ); ?></span>
				</button>
				<?php foreach ( $statuses as $neora_st_key => $neora_st_label ) : ?>
					<button type="button" role="tab" aria-selected="false" class="neora-order-pill" data-neora-ticket-filter-status="<?php echo esc_attr( $neora_st_key ); ?>">
						<span><?php echo esc_html( $neora_st_label ); ?></span>
						<span class="neora-order-pill__count neora-ui-nums" data-neora-ticket-count="<?php echo esc_attr( $neora_st_key ); ?>"><?php echo esc_html( (string) ( $neora_counts[ $neora_st_key ] ?? 0 ) ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
			<div class="neora-ticket-filter-controls">
				<select class="neora-ui-select neora-ticket-filter-select" data-neora-ticket-filter-cat="1" aria-label="<?php echo esc_attr__( 'Filter by department', 'neora-core' ); ?>">
					<option value=""><?php echo esc_html__( 'All Departments', 'neora-core' ); ?></option>
					<?php foreach ( $categories as $neora_k => $neora_lbl ) : ?>
						<option value="<?php echo esc_attr( $neora_k ); ?>"><?php echo esc_html( $neora_lbl ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" class="neora-ui-input neora-ticket-filter-search" data-neora-ticket-search="1" placeholder="<?php echo esc_attr__( 'Search tickets...', 'neora-core' ); ?>" aria-label="<?php echo esc_attr__( 'Search tickets', 'neora-core' ); ?>" />
			</div>
		</div>

		<div data-neora-tickets-empty="1"<?php echo empty( $neora_my_tickets ) ? '' : ' hidden="hidden"'; ?>>
			<?php
			echo UiComponents::empty_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				[
					'title'       => __( 'No support tickets yet', 'neora-core' ),
					'description' => __( 'Need help? Submit a ticket below and our support team will respond.', 'neora-core' ),
				]
			);
			?>
		</div>

		<div class="neora-account-list" data-neora-ticket-list="1"<?php echo empty( $neora_my_tickets ) ? ' hidden="hidden"' : ''; ?>>
			<?php
			foreach ( $neora_my_tickets as $neora_tk ) :
				$neora_badge_var = 'closed' === $neora_tk['status'] ? 'neutral' : ( 'answered' === $neora_tk['status'] ? 'success' : 'primary' );
				$neora_att_badge = ! empty( $neora_tk['attachment_count'] )
					? ' · ' . sprintf( __( '%d file(s)', 'neora-core' ), (int) $neora_tk['attachment_count'] )
					: '';
				?>
				<div class="neora-account-list-item" data-neora-ticket-row="<?php echo esc_attr( (string) $neora_tk['id'] ); ?>">
					<div>
						<p class="neora-account-list-item__title">#<?php echo esc_html( (string) $neora_tk['id'] ); ?> &mdash; <?php echo esc_html( (string) $neora_tk['subject'] ); ?></p>
						<p class="neora-account-list-item__meta">
							<?php echo esc_html( (string) $neora_tk['category_label'] . ' · ' . (string) $neora_tk['priority_label'] . $neora_att_badge ); ?> &middot;
							<span class="neora-ui-ltr"><?php echo esc_html( (string) $neora_tk['date'] ); ?></span>
						</p>
					</div>
					<div class="neora-account-order__end">
						<span class="<?php echo esc_attr( 'neora-ui-badge neora-ui-badge--' . $neora_badge_var ); ?>" data-neora-ticket-status-badge="<?php echo esc_attr( (string) $neora_tk['id'] ); ?>"><?php echo esc_html( (string) $neora_tk['status_label'] ); ?></span>
						<?php echo UiComponents::button( [ 'label' => __( 'View Thread', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm', 'attrs' => [ 'data-neora-ticket-open' => (string) $neora_tk['id'] ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="neora-orders-pagination"<?php echo $neora_has_more ? '' : ' hidden="hidden"'; ?> data-neora-tickets-more-wrap="1">
			<?php echo UiComponents::button( [ 'label' => __( 'Load More Tickets', 'neora-core' ), 'variant' => 'glass', 'attrs' => [ 'data-neora-tickets-load-more' => '1' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	</div>

	<div id="neora-support-compose" class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'New Support Ticket', 'neora-core' ); ?></h3>
		</div>
		<form class="neora-auth-form" data-neora-ticket-form="1" enctype="multipart/form-data" novalidate="novalidate">
			<div class="neora-account-form-grid">
				<div class="neora-ui-field neora-account-form-grid__full">
					<label class="neora-ui-label" for="neora-ticket-subject"><?php echo esc_html__( 'Subject', 'neora-core' ); ?></label>
					<input type="text" id="neora-ticket-subject" name="subject" class="neora-ui-input" required="required" />
				</div>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-ticket-cat"><?php echo esc_html__( 'Department', 'neora-core' ); ?></label>
					<select id="neora-ticket-cat" name="category" class="neora-ui-select">
						<?php foreach ( $categories as $neora_k => $neora_lbl ) : ?>
							<option value="<?php echo esc_attr( $neora_k ); ?>"><?php echo esc_html( $neora_lbl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="neora-ui-field">
					<label class="neora-ui-label" for="neora-ticket-pri"><?php echo esc_html__( 'Priority', 'neora-core' ); ?></label>
					<select id="neora-ticket-pri" name="priority" class="neora-ui-select">
						<?php foreach ( $priorities as $neora_k => $neora_lbl ) : ?>
							<option value="<?php echo esc_attr( $neora_k ); ?>"<?php echo 'normal' === $neora_k ? ' selected="selected"' : ''; ?>><?php echo esc_html( $neora_lbl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="neora-ui-field neora-account-form-grid__full">
					<label class="neora-ui-label" for="neora-ticket-msg"><?php echo esc_html__( 'Message', 'neora-core' ); ?></label>
					<textarea id="neora-ticket-msg" name="message" class="neora-ui-textarea" required="required"></textarea>
				</div>
				<div class="neora-account-form-grid__full">
					<?php
					echo UiComponents::file_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						[
							'id'           => 'neora-ticket-attachments',
							'name'         => 'attachments[]',
							'label'        => __( 'Attach Files (Optional)', 'neora-core' ),
							'button_label' => __( 'Attach Files', 'neora-core' ),
							'placeholder'  => __( 'No files selected', 'neora-core' ),
							'accept'       => '.jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.zip',
							'multiple'     => true,
							'hint'         => __( 'Up to 3 files (JPG, PNG, WebP, GIF, PDF, TXT, CSV, ZIP · max 5 MB each) to help explain your issue.', 'neora-core' ),
							'attrs'        => [ 'data-neora-ticket-files-input' => '1' ],
						]
					);
					?>
					<div class="neora-ticket-file-chips" data-neora-ticket-files="1" hidden="hidden"></div>
				</div>
			</div>
			<div data-neora-ticket-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
			<div><?php echo UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Submit Ticket', 'neora-core' ), 'variant' => 'primary' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</form>
	</div>
</div>
<?php
echo UiComponents::modal( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	[
		'id'   => 'neora-ticket-detail-modal',
		'size' => 'lg',
		'body' => '<div data-neora-ticket-detail-body="1"></div>',
	]
);
