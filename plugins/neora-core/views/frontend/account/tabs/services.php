<?php
/**
 * Neora Core — My Services & Content Tab Template.
 *
 * @var array<int, array<string, mixed>> $items
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Modules\Account\CommerceAccountService;
use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}

if ( empty( $items ) ) {
	echo UiComponents::empty_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		[
			'title'       => __( 'No active services yet', 'neora-core' ),
			'description' => __( 'Your purchased courses, subscriptions, bookings, and digital downloads will appear here.', 'neora-core' ),
		]
	);
	return;
}
?>
<div class="neora-account-list">
	<?php
	foreach ( $items as $neora_it ) :
		$neora_safe_href = ! empty( $neora_it['action_url'] )
			? CommerceAccountService::sanitize_action_url( (string) $neora_it['action_url'] )
			: '';
		$neora_status  = trim( (string) ( $neora_it['status'] ?? '' ) );
		$neora_variant = (string) ( $neora_it['status_variant'] ?? 'primary' );
		?>
		<div class="neora-account-list-item">
			<div>
				<p class="neora-account-list-item__title"><?php echo esc_html( (string) $neora_it['title'] ); ?></p>
				<p class="neora-account-list-item__meta"><?php echo esc_html( (string) $neora_it['type'] . ( ! empty( $neora_it['subtitle'] ) ? ' · ' . (string) $neora_it['subtitle'] : '' ) ); ?></p>
			</div>
			<div class="neora-account-order__end">
				<?php
				if ( '' !== $neora_status ) {
					echo UiComponents::badge( $neora_status, $neora_variant ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				if ( '' !== $neora_safe_href ) {
					echo UiComponents::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						[
							'label'   => (string) ( $neora_it['action_label'] ?? __( 'Open', 'neora-core' ) ),
							'href'    => $neora_safe_href,
							'variant' => 'glass',
							'size'    => 'sm',
						]
					);
				}
				?>
			</div>
		</div>
	<?php endforeach; ?>
</div>
