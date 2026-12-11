<?php
/**
 * Neora Theme — Semantic Site Footer Partial.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_site_name = (string) get_bloginfo( 'name', 'display' );
?>
<footer class="neora-site-footer" data-neora-footer="1">
	<div class="neora-container neora-site-footer__inner">
		<?php if ( has_nav_menu( 'footer' ) ) : ?>
			<nav class="neora-footer-nav" aria-label="<?php esc_attr_e( 'Footer Navigation', 'neora-theme' ); ?>">
				<?php
				wp_nav_menu(
					[
						'theme_location' => 'footer',
						'menu_class'     => 'neora-footer-nav__list',
						'container'      => false,
						'fallback_cb'    => false,
						'depth'          => 1,
					]
				);
				?>
			</nav>
		<?php endif; ?>

		<p class="neora-site-footer__copyright">
			<?php
			printf(
				/* translators: 1: current year, 2: site name. */
				esc_html__( '© %1$s %2$s', 'neora-theme' ),
				esc_html( gmdate( 'Y' ) ),
				esc_html( $neora_site_name )
			);
			?>
		</p>
	</div>
</footer>
