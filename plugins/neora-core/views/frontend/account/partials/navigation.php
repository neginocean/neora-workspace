<?php
/**
 * Neora Core — Modular Grouped Account Navigation Partial.
 *
 * @var array<string, array<string, mixed>> $tabs
 * @var string                              $active_tab
 * @var string                              $logout_url
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_group_labels = [
	'overview' => '',
	'commerce' => __( 'Orders & Purchases', 'neora-core' ),
	'account'  => __( 'Account', 'neora-core' ),
	'system'   => __( 'Preferences & Help', 'neora-core' ),
	'custom'   => __( 'More', 'neora-core' ),
];
$neora_grouped = [];
$neora_seq     = 0;
foreach ( $tabs as $neora_slug => $neora_tab ) {
	$neora_group                     = isset( $neora_tab['group'] ) && isset( $neora_group_labels[ (string) $neora_tab['group'] ] )
		? (string) $neora_tab['group']
		: 'custom';
	$neora_grouped[ $neora_group ][] = [
		'slug'     => $neora_slug,
		'tab'      => $neora_tab,
		'priority' => isset( $neora_tab['priority'] ) && is_numeric( $neora_tab['priority'] ) ? (int) $neora_tab['priority'] : 50,
		'order'    => $neora_seq++,
	];
}
foreach ( $neora_grouped as &$neora_group_items ) {
	usort(
		$neora_group_items,
		static function ( array $a, array $b ): int {
			if ( $a['priority'] === $b['priority'] ) {
				return $a['order'] <=> $b['order'];
			}
			return $a['priority'] <=> $b['priority'];
		}
	);
}
unset( $neora_group_items );
?>
<nav class="neora-ui-nav" aria-label="<?php echo esc_attr__( 'Account panel', 'neora-core' ); ?>">
	<?php
	foreach ( array_keys( $neora_group_labels ) as $neora_group_key ) :
		if ( empty( $neora_grouped[ $neora_group_key ] ) ) {
			continue;
		}
		$neora_items = $neora_grouped[ $neora_group_key ];
		?>
		<div class="neora-ui-nav__group" data-neora-nav-group="<?php echo esc_attr( $neora_group_key ); ?>">
			<?php if ( ! empty( $neora_group_labels[ $neora_group_key ] ) ) : ?>
				<span class="neora-ui-nav__group-label"><?php echo esc_html( $neora_group_labels[ $neora_group_key ] ); ?></span>
			<?php endif; ?>
			<?php
			foreach ( $neora_items as $neora_entry ) :
				$neora_slug      = (string) $neora_entry['slug'];
				$neora_tab       = $neora_entry['tab'];
				$neora_is_active = $neora_slug === $active_tab;
				$neora_cls       = 'neora-ui-nav__item' . ( $neora_is_active ? ' is-active' : '' );
				$neora_icon      = (string) ( $neora_tab['icon'] ?? 'grid' );
				$neora_tab_url   = (string) ( $neora_tab['url'] ?? '' );
				?>
				<a
					href="<?php echo esc_url( $neora_tab_url ); ?>"
					class="<?php echo esc_attr( $neora_cls ); ?>"
					data-neora-nav-item="<?php echo esc_attr( $neora_slug ); ?>"
					<?php echo $neora_is_active ? 'aria-current="page"' : ''; ?>
				>
					<span class="neora-ui-nav__item-start">
						<?php echo UiComponents::icon( $neora_icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( (string) $neora_tab['label'] ); ?></span>
					</span>
					<?php if ( ! empty( $neora_tab['badge'] ) ) : ?>
						<span class="neora-account-nav__badge"<?php echo ! empty( $neora_tab['badge_key'] ) ? ' data-neora-nav-badge="' . esc_attr( (string) $neora_tab['badge_key'] ) . '"' : ''; ?>><?php echo esc_html( (string) $neora_tab['badge'] ); ?></span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endforeach; ?>

	<?php if ( '' !== $logout_url ) : ?>
		<div class="neora-ui-nav__footer">
			<a href="<?php echo esc_url( $logout_url ); ?>" class="neora-ui-nav__item neora-ui-nav__item--logout">
				<span class="neora-ui-nav__item-start">
					<?php echo UiComponents::icon( 'logout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html__( 'Sign Out', 'neora-core' ); ?></span>
				</span>
			</a>
		</div>
	<?php endif; ?>
</nav>
