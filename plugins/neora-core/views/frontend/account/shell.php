<?php
/**
 * Neora Core — Account Panel Shell Template.
 *
 * @var string                              $root_attrs
 * @var string                              $default_theme
 * @var string                              $active_tab
 * @var string                              $tab_title
 * @var string                              $tab_subtitle
 * @var string                              $main_body
 * @var array<string, mixed>                $profile
 * @var string                              $monogram
 * @var string                              $brand_name
 * @var array<string, array<string, mixed>> $tabs
 * @var string                              $logout_url
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
?>
<div <?php echo $root_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-neora-account="1" data-neora-default-theme="<?php echo esc_attr( $default_theme ); ?>" data-neora-active-tab="<?php echo esc_attr( $active_tab ); ?>">
	<div class="neora-ui-ambient">
		<div class="neora-ui-shell">
			<?php require __DIR__ . '/partials/mobile-topbar.php'; ?>

			<div class="neora-ui-drawer__backdrop neora-account-drawer-backdrop" data-neora-drawer-backdrop="1" hidden="hidden"></div>
			<aside id="neora-account-drawer" class="neora-ui-card neora-ui-card--compact neora-account-sidebar neora-ui-drawer neora-account-drawer" data-neora-drawer="1" aria-label="<?php echo esc_attr__( 'Account panel', 'neora-core' ); ?>">
				<div class="neora-ui-drawer__header">
					<span class="neora-ui-drawer__title"><?php echo esc_html( $brand_name ); ?></span>
					<button type="button" class="neora-ui-btn neora-ui-btn--ghost neora-ui-drawer__close" data-neora-drawer-close="1" aria-label="<?php echo esc_attr__( 'Close navigation menu', 'neora-core' ); ?>">
						<?php echo UiComponents::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
				</div>
				<?php require __DIR__ . '/partials/user-summary.php'; ?>
				<?php require __DIR__ . '/partials/navigation.php'; ?>
			</aside>

			<section class="neora-ui-card neora-ui-card--elevated neora-account-main">
				<header class="neora-ui-card__header">
					<div>
						<h2 class="neora-ui-card__title"><?php echo esc_html( $tab_title ); ?></h2>
						<p class="neora-ui-card__subtitle"><?php echo esc_html( $tab_subtitle ); ?></p>
					</div>
				</header>
				<div class="neora-ui-card__body">
					<?php echo $main_body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</section>
		</div>
	</div>
</div>
