<?php
/**
 * Admin View: Neora Core Tabbed Settings Page Shell.
 *
 * Renders the branded header, tab strip, and delegates tab body rendering to the
 * active tab callback (built-in or third-party module integration).
 *
 * @var string $brand_name
 * @var string $settings_subtitle
 * @var string $brand_logo_url
 * @var string $brand_monogram
 * @var string $active_tab
 * @var array<string, array{title: string, description?: string, callback?: callable, wrap_card?: bool}> $tabs
 * @var array<string, \NeoraStudio\NeoraCore\Admin\Settings\SettingsTabInterface>|null $builtin_tabs
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_header_args = [
	'title'     => $brand_name . ' — ' . __( 'Settings', 'neora-core' ),
	'subtitle'  => $settings_subtitle ?? __( 'Manage branding, SMS gateway, and active module configurations.', 'neora-core' ),
	'logo_url'  => $brand_logo_url ?? '',
	'monogram'  => $brand_monogram ?? 'N',
	'brand_alt' => $brand_name,
	'badges'    => [],
	'action'    => [
		'label' => __( 'Modules Dashboard', 'neora-core' ),
		'url'   => admin_url( 'admin.php?page=neora-core' ),
	],
];
?>
<div class="wrap neora-admin-wrap">
	<?php
	$neora_header_view = NEORA_CORE_PATH . 'views/admin/partials/header.php';
	if ( is_file( $neora_header_view ) ) {
		require $neora_header_view;
	}
	?>

	<?php
	if ( function_exists( 'settings_errors' ) ) {
		settings_errors();
	}
	?>

	<nav class="neora-tabs" aria-label="<?php esc_attr_e( 'Settings Tabs', 'neora-core' ); ?>">
		<?php foreach ( $tabs as $tab_key => $tab ) : ?>
			<?php
			$tab_url   = add_query_arg(
				[
					'page' => 'neora-core-settings',
					'tab'  => $tab_key,
				],
				admin_url( 'admin.php' )
			);
			$is_active = ( $active_tab === $tab_key );
			?>
			<a
				href="<?php echo esc_url( $tab_url ); ?>"
				class="neora-tab <?php echo $is_active ? 'is-active' : ''; ?>"
				<?php echo $is_active ? 'aria-current="page"' : ''; ?>
			>
				<?php echo esc_html( (string) ( $tab['title'] ?? $tab_key ) ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<?php
	$neora_tab_def      = $tabs[ $active_tab ] ?? [];
	$neora_tab_callback = ( ! empty( $neora_tab_def['callback'] ) && is_callable( $neora_tab_def['callback'] ) )
		? $neora_tab_def['callback']
		: null;
	$neora_wrap_card    = array_key_exists( 'wrap_card', $neora_tab_def )
		? (bool) $neora_tab_def['wrap_card']
		: true;

	if ( null === $neora_tab_callback && isset( $builtin_tabs[ $active_tab ] ) ) {
		$neora_tab_callback = [ $builtin_tabs[ $active_tab ], 'render' ];
		$neora_wrap_card    = false;
	}
	?>

	<?php if ( null !== $neora_tab_callback ) : ?>
		<?php if ( $neora_wrap_card ) : ?>
			<div class="neora-card">
				<?php call_user_func( $neora_tab_callback, $active_tab ); ?>
			</div>
		<?php else : ?>
			<?php call_user_func( $neora_tab_callback, $active_tab ); ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
