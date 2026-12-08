<?php
/**
 * Neora Core — Notifications Tab Template.
 *
 * @var array<int, array<string, mixed>> $items
 * @var array<string, bool>              $prefs
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_pref_defs = [
	'sms_security'  => [ __( 'SMS Security Alerts', 'neora-core' ), __( 'Receive SMS notifications for login and mobile verification updates.', 'neora-core' ) ],
	'sms_orders'    => [ __( 'SMS Order & Service Updates', 'neora-core' ), __( 'Receive order and booking status changes via SMS.', 'neora-core' ) ],
	'email_updates' => [ __( 'Email Account Alerts', 'neora-core' ), __( 'Receive important account and support ticket replies by email.', 'neora-core' ) ],
	'email_digest'  => [ __( 'Product & Platform Announcements', 'neora-core' ), __( 'Occasional platform news and service announcements.', 'neora-core' ) ],
];
?>
<div class="neora-account-section-stack">
	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Notification Inbox', 'neora-core' ); ?></h3>
			<?php
			if ( ! empty( $items ) ) {
				echo UiComponents::button( [ 'label' => __( 'Mark All Read', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm', 'attrs' => [ 'data-neora-notif-read' => 'all' ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
		<?php if ( empty( $items ) ) : ?>
			<?php
			echo UiComponents::empty_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				[
					'title'       => __( 'All caught up', 'neora-core' ),
					'description' => __( 'Important security, order, and support alerts will appear here.', 'neora-core' ),
				]
			);
			?>
		<?php else : ?>
			<div class="neora-account-list">
				<?php
				foreach ( $items as $neora_nt ) :
					$neora_is_unread = empty( $neora_nt['read'] );
					?>
					<div class="<?php echo esc_attr( 'neora-account-list-item' . ( $neora_is_unread ? ' is-unread' : '' ) ); ?>">
						<div>
							<p class="neora-account-list-item__title"><?php echo esc_html( (string) $neora_nt['title'] ); ?></p>
							<p class="neora-account-list-item__meta">
								<?php echo esc_html( (string) $neora_nt['message'] ); ?> &middot;
								<span class="neora-ui-ltr"><?php echo esc_html( (string) $neora_nt['created_at'] ); ?></span>
							</p>
						</div>
						<?php
						if ( $neora_is_unread ) {
							echo UiComponents::button( [ 'label' => __( 'Mark Read', 'neora-core' ), 'variant' => 'ghost', 'size' => 'sm', 'attrs' => [ 'data-neora-notif-read' => (string) $neora_nt['id'] ] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Communication Preferences', 'neora-core' ); ?></h3>
		</div>
		<form class="neora-auth-form" data-neora-notif-prefs-form="1">
			<div class="neora-account-list">
				<?php
				foreach ( $neora_pref_defs as $neora_key => $neora_copy ) {
					echo UiComponents::switch_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						[
							'id'          => 'neora-notif-pref-' . $neora_key,
							'name'        => $neora_key,
							'label'       => $neora_copy[0],
							'description' => $neora_copy[1],
							'checked'     => ! empty( $prefs[ $neora_key ] ),
						]
					);
				}
				?>
			</div>
			<div data-neora-notif-prefs-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
			<div><?php echo UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Preferences', 'neora-core' ), 'variant' => 'primary' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</form>
	</div>
</div>
