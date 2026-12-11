<?php
/**
 * Neora Studio — Site Footer Override.
 *
 * Minimal editorial footer aligned with the Neora Studio design tokens,
 * supporting WordPress 'footer' menu plus editable contact metadata.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ns_site_name = (string) get_bloginfo( 'name', 'display' );
$ns_tagline   = (string) get_bloginfo( 'description', 'display' );
$ns_has_logo  = function_exists( 'has_custom_logo' ) && has_custom_logo();

$ns_page_url = static function ( string $template, string $fallback ): string {
	return function_exists( 'neora_child_get_page_url_by_template' )
		? neora_child_get_page_url_by_template( $template, $fallback )
		: home_url( $fallback );
};

$ns_account_url = function_exists( 'neora_account_url' )
	? (string) neora_account_url()
	: $ns_page_url( 'page-templates/template-neora-account.php', '/account/' );

$ns_contact = function_exists( 'neora_child_get_contact_info' )
	? neora_child_get_contact_info()
	: [
		'email'    => (string) get_option( 'admin_email', 'hello@neorastudio.ir' ),
		'location' => __( 'Tehran · Working Worldwide', 'neora-studio' ),
		'socials'  => [],
	];
?>
<footer class="neora-site-footer ns-footer" data-neora-footer="1">
	<div class="ns-container">
		<div class="ns-footer__grid">
			<div class="ns-footer__brand">
				<div class="neora-brand ns-brand">
					<?php if ( $ns_has_logo ) : ?>
						<?php the_custom_logo(); ?>
					<?php else : ?>
						<a class="neora-brand__link ns-brand__link" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
							<span class="ns-brand__mark" aria-hidden="true"></span>
							<span class="ns-brand__text"><?php echo esc_html( '' !== $ns_site_name ? $ns_site_name : __( 'Neora Studio', 'neora-studio' ) ); ?></span>
						</a>
					<?php endif; ?>
				</div>
				<p class="ns-footer__summary">
					<?php
					echo esc_html(
						'' !== $ns_tagline
							? $ns_tagline
							: __( 'Design-first digital studio crafting thoughtful web architecture, brand identity, and long-term product evolution.', 'neora-studio' )
					);
					?>
				</p>
			</div>

			<div class="ns-footer__col">
				<p class="ns-footer__label"><?php esc_html_e( 'STUDIO', 'neora-studio' ); ?></p>
				<?php if ( has_nav_menu( 'footer' ) ) : ?>
					<nav class="neora-footer-nav ns-footer__nav" aria-label="<?php esc_attr_e( 'Footer Navigation', 'neora-studio' ); ?>">
						<?php
						wp_nav_menu(
							[
								'theme_location' => 'footer',
								'menu_class'     => 'ns-footer__list',
								'container'      => false,
								'fallback_cb'    => false,
								'depth'          => 1,
							]
						);
						?>
					</nav>
				<?php else : ?>
					<ul class="ns-footer__list">
						<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'neora-studio' ); ?></a></li>
						<li><a href="<?php echo esc_url( $ns_page_url( 'page-templates/template-neora-portfolio.php', '/portfolio/' ) ); ?>"><?php esc_html_e( 'Selected Work', 'neora-studio' ); ?></a></li>
						<li><a href="<?php echo esc_url( $ns_page_url( 'page-templates/template-neora-services.php', '/services/' ) ); ?>"><?php esc_html_e( 'Services', 'neora-studio' ); ?></a></li>
						<li><a href="<?php echo esc_url( $ns_page_url( 'page-templates/template-neora-about.php', '/about/' ) ); ?>"><?php esc_html_e( 'About Studio', 'neora-studio' ); ?></a></li>
					</ul>
				<?php endif; ?>
			</div>

			<div class="ns-footer__col">
				<p class="ns-footer__label"><?php esc_html_e( 'RESOURCES', 'neora-studio' ); ?></p>
				<ul class="ns-footer__list">
					<li><a href="<?php echo esc_url( $ns_page_url( 'page-templates/template-neora-insights.php', '/insights/' ) ); ?>"><?php esc_html_e( 'Insights & Notes', 'neora-studio' ); ?></a></li>
					<li><a href="<?php echo esc_url( $ns_page_url( 'page-templates/template-neora-contact.php', '/contact/' ) ); ?>"><?php esc_html_e( 'Start a Project', 'neora-studio' ); ?></a></li>
					<li><a href="<?php echo esc_url( $ns_account_url ); ?>"><?php esc_html_e( 'Client Portal', 'neora-studio' ); ?></a></li>
				</ul>
			</div>

			<div class="ns-footer__col">
				<p class="ns-footer__label"><?php esc_html_e( 'CONTACT', 'neora-studio' ); ?></p>
				<ul class="ns-footer__list">
					<?php if ( ! empty( $ns_contact['email'] ) ) : ?>
						<li>
							<a href="mailto:<?php echo esc_attr( sanitize_email( (string) $ns_contact['email'] ) ); ?>">
								<?php echo esc_html( (string) $ns_contact['email'] ); ?>
							</a>
						</li>
					<?php endif; ?>
					<?php if ( ! empty( $ns_contact['location'] ) ) : ?>
						<li class="ns-footer__meta"><?php echo esc_html( (string) $ns_contact['location'] ); ?></li>
					<?php endif; ?>
					<?php
					if ( ! empty( $ns_contact['socials'] ) && is_array( $ns_contact['socials'] ) ) :
						foreach ( $ns_contact['socials'] as $ns_social_label => $ns_social_url ) :
							?>
							<li>
								<a href="<?php echo esc_url( (string) $ns_social_url ); ?>" target="_blank" rel="noopener noreferrer">
									<?php echo esc_html( (string) $ns_social_label ); ?> <span class="ns-dir-arrow" aria-hidden="true">↗</span>
								</a>
							</li>
							<?php
						endforeach;
					endif;
					?>
				</ul>
			</div>
		</div>

		<div class="ns-footer__bottom">
			<p class="neora-site-footer__copyright ns-footer__copy">
				<?php
				printf(
					/* translators: 1: current year, 2: site name. */
					esc_html__( '© %1$s %2$s. All rights reserved.', 'neora-studio' ),
					esc_html( gmdate( 'Y' ) ),
					esc_html( '' !== $ns_site_name ? $ns_site_name : __( 'Neora Studio', 'neora-studio' ) )
				);
				?>
			</p>
			<a class="ns-footer__top" href="#primary">
				<?php esc_html_e( 'Back to top', 'neora-studio' ); ?> <span aria-hidden="true">↑</span>
			</a>
		</div>
	</div>
</footer>
