<?php
/**
 * Neora Core — Account Dashboard Tab Template.
 *
 * @var array<string, mixed>               $profile
 * @var array<int, array<string, mixed>>   $cards
 * @var array<int, array<string, string>>  $quick_actions
 * @var array<int, array<string, mixed>>   $notifications
 * @var array<int, array<string, string>>  $activity
 * @var string                             $notifications_url
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
?>
<div class="neora-account-section-stack">
	<div class="neora-account-welcome">
		<div>
			<h3 class="neora-account-subpanel__title"><?php echo esc_html( sprintf( __( 'Welcome back, %s', 'neora-core' ), (string) $profile['display_name'] ) ); ?></h3>
			<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Your personalized overview, recent activity, and quick actions.', 'neora-core' ); ?></p>
		</div>
		<?php
		echo ! empty( $profile['mobile_verified'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			? UiComponents::badge( __( 'Mobile Verified', 'neora-core' ), 'success' )
			: UiComponents::badge( __( 'Account Active', 'neora-core' ), 'primary' );
		?>
	</div>

	<div class="neora-account-stats">
		<?php
		foreach ( $cards as $neora_card ) :
			if ( ! is_array( $neora_card ) || empty( $neora_card['label'] ) ) {
				continue;
			}
			$neora_val_cls = 'neora-account-stat__value' . ( ! empty( $neora_card['ltr'] ) ? ' neora-ui-ltr neora-ui-nums' : '' );
			?>
			<div class="neora-account-stat">
				<span class="neora-account-stat__label"><?php echo esc_html( (string) $neora_card['label'] ); ?></span>
				<p class="<?php echo esc_attr( $neora_val_cls ); ?>"><?php echo esc_html( (string) ( $neora_card['value'] ?? '' ) ); ?></p>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Quick Actions', 'neora-core' ); ?></h3>
		</div>
		<div class="neora-account-actions">
			<?php
			foreach ( $quick_actions as $neora_qa ) {
				echo UiComponents::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					[
						'label'   => (string) $neora_qa['label'],
						'href'    => (string) $neora_qa['href'],
						'variant' => 'glass',
						'size'    => 'sm',
					]
				);
			}
			?>
		</div>
	</div>

	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Important Notifications', 'neora-core' ); ?></h3>
			<?php
			echo UiComponents::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				[
					'label'   => __( 'View All', 'neora-core' ),
					'href'    => $notifications_url,
					'variant' => 'ghost',
					'size'    => 'sm',
				]
			);
			?>
		</div>
		<?php if ( empty( $notifications ) ) : ?>
			<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'You have no unread alerts right now.', 'neora-core' ); ?></p>
		<?php else : ?>
			<div class="neora-account-list">
				<?php foreach ( $notifications as $neora_nt ) : ?>
					<div class="<?php echo esc_attr( 'neora-account-list-item' . ( empty( $neora_nt['read'] ) ? ' is-unread' : '' ) ); ?>">
						<div>
							<p class="neora-account-list-item__title"><?php echo esc_html( (string) $neora_nt['title'] ); ?></p>
							<p class="neora-account-list-item__meta"><?php echo esc_html( (string) $neora_nt['message'] ); ?></p>
						</div>
						<span class="neora-ui-ltr neora-account-list-item__meta"><?php echo esc_html( (string) $neora_nt['created_at'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<div class="neora-account-subpanel">
		<div class="neora-account-subpanel__head">
			<h3 class="neora-account-subpanel__title"><?php echo esc_html__( 'Recent Activity', 'neora-core' ); ?></h3>
		</div>
		<?php if ( empty( $activity ) ) : ?>
			<p class="neora-account-subpanel__desc"><?php echo esc_html__( 'Your recent account actions will appear here.', 'neora-core' ); ?></p>
		<?php else : ?>
			<div class="neora-account-list">
				<?php foreach ( $activity as $neora_act ) : ?>
					<div class="neora-account-list-item">
						<p class="neora-account-list-item__title"><?php echo esc_html( (string) $neora_act['description'] ); ?></p>
						<span class="neora-ui-ltr neora-account-list-item__meta"><?php echo esc_html( (string) $neora_act['at'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
