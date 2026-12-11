<?php
/**
 * Neora Theme — Semantic Site Header Partial.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_site_name = (string) get_bloginfo( 'name', 'display' );
?>
<header class="neora-site-header" data-neora-header="1">
	<div class="neora-container neora-site-header__inner">
		<div class="neora-brand">
			<?php if ( function_exists( 'has_custom_logo' ) && has_custom_logo() ) : ?>
				<?php the_custom_logo(); ?>
			<?php else : ?>
				<a class="neora-brand__link" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
					<?php echo esc_html( $neora_site_name ); ?>
				</a>
			<?php endif; ?>
		</div>

		<div class="neora-site-header__tools">
			<button
				type="button"
				class="neora-theme-toggle"
				data-neora-theme-toggle="1"
				aria-pressed="false"
				aria-label="<?php esc_attr_e( 'Switch to dark mode', 'neora-theme' ); ?>"
			>
				<span class="neora-theme-toggle__icon" aria-hidden="true">◐</span>
				<span class="neora-theme-toggle__label" data-neora-theme-label="1"><?php esc_html_e( 'Dark', 'neora-theme' ); ?></span>
			</button>

			<button
				type="button"
				class="neora-nav-toggle"
				data-neora-nav-toggle="1"
				aria-expanded="false"
				aria-controls="neora-primary-nav"
			>
				<span class="neora-nav-toggle__label"><?php esc_html_e( 'Menu', 'neora-theme' ); ?></span>
			</button>
		</div>

		<nav
			id="neora-primary-nav"
			class="neora-nav"
			data-neora-nav="1"
			aria-label="<?php esc_attr_e( 'Primary Navigation', 'neora-theme' ); ?>"
		>
			<?php
			if ( has_nav_menu( 'primary' ) ) {
				wp_nav_menu(
					[
						'theme_location' => 'primary',
						'menu_class'     => 'neora-nav__list',
						'container'      => false,
						'fallback_cb'    => false,
						'depth'          => 2,
					]
				);
			}
			?>
		</nav>
	</div>
</header>
