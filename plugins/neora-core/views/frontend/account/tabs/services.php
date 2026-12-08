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
		?>
		<div class="neora-account-list-item">
			<div>
				<p class="neora-account-list-item__title"><?php echo esc_html( (string) $neora_it['title'] ); ?></p>
				<p class="neora-account-list-item__meta"><?php echo esc_html( (string) $neora_it['type'] . ( ! empty( $neora_it['subtitle'] ) ? ' · ' . (string) $neora_it['subtitle'] : '' ) ); ?></p>
			</div>
			<?php
			echo '' !== $neora_safe_href // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				? UiComponents::button(
					[
						'label'   => (string) ( $neora_it['action_label'] ?? __( 'Open', 'neora-core' ) ),
						'href'    => $neora_safe_href,
						'variant' => 'glass',
						'size'    => 'sm',
					]
				)
				: UiComponents::badge( (string) ( $neora_it['status'] ?? '' ), 'primary' );
			?>
		</div>
	<?php endforeach; ?>
</div>
