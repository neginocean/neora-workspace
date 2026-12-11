<?php
/**
 * Neora Studio — Site Header Override.
 *
 * Preserves parent theme navigation hooks ([data-neora-header], [data-neora-nav-toggle],
 * [data-neora-nav]) while applying Neora Studio glassmorphic styling, bounded logo sizing,
 * and automatic studio/account route fallbacks.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ns_site_name  = (string) get_bloginfo( 'name', 'display' );
$ns_home_url   = home_url( '/' );
$ns_has_logo   = function_exists( 'has_custom_logo' ) && has_custom_logo();

$ns_page_url = static function ( string $template, string $fallback ): string {
	return function_exists( 'neora_child_get_page_url_by_template' )
		? neora_child_get_page_url_by_template( $template, $fallback )
		: home_url( $fallback );
};

$ns_account_url = function_exists( 'neora_account_url' )
	? (string) neora_account_url()
	: $ns_page_url( 'page-templates/template-neora-account.php', '/account/' );

$ns_contact_url = $ns_page_url( 'page-templates/template-neora-contact.php', '/contact/' );

$ns_fallback_links = [
	[
		'label'  => __( 'Work', 'neora-studio' ),
		'url'    => $ns_page_url( 'page-templates/template-neora-portfolio.php', '/portfolio/' ),
		'active' => is_page_template( 'page-templates/template-neora-portfolio.php' ) || is_page_template( 'page-templates/template-neora-project.php' ),
	],
	[
		'label'  => __( 'Services', 'neora-studio' ),
		'url'    => $ns_page_url( 'page-templates/template-neora-services.php', '/services/' ),
		'active' => is_page_template( 'page-templates/template-neora-services.php' ),
	],
	[
		'label'  => __( 'About', 'neora-studio' ),
		'url'    => $ns_page_url( 'page-templates/template-neora-about.php', '/about/' ),
		'active' => is_page_template( 'page-templates/template-neora-about.php' ),
	],
	[
		'label'  => __( 'Insights', 'neora-studio' ),
		'url'    => $ns_page_url( 'page-templates/template-neora-insights.php', '/insights/' ),
		'active' => is_page_template( 'page-templates/template-neora-insights.php' ) || is_home() || is_singular( 'post' ) || is_archive(),
	],
	[
		'label'  => __( 'Contact', 'neora-studio' ),
		'url'    => $ns_contact_url,
		'active' => is_page_template( 'page-templates/template-neora-contact.php' ),
	],
];

$ns_is_logged_in = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
?>
<header class="neora-site-header ns-header" data-neora-header="1">
	<div class="ns-container ns-header__inner">
		<div class="neora-brand ns-brand">
			<?php if ( $ns_has_logo ) : ?>
				<?php the_custom_logo(); ?>
			<?php else : ?>
				<a class="neora-brand__link ns-brand__link" href="<?php echo esc_url( $ns_home_url ); ?>" rel="home">
					<span class="ns-brand__mark" aria-hidden="true"></span>
					<span class="ns-brand__text"><?php echo esc_html( '' !== $ns_site_name ? $ns_site_name : 'Neora Studio' ); ?></span>
				</a>
			<?php endif; ?>
		</div>

		<nav
			id="neora-primary-nav"
			class="neora-nav ns-nav"
			data-neora-nav="1"
			aria-label="<?php esc_attr_e( 'Primary Navigation', 'neora-studio' ); ?>"
		>
			<?php
			if ( has_nav_menu( 'primary' ) ) {
				wp_nav_menu(
					[
						'theme_location' => 'primary',
						'menu_class'     => 'neora-nav__list ns-nav__list',
						'container'      => false,
						'fallback_cb'    => false,
						'depth'          => 2,
					]
				);
			} else {
				?>
				<ul class="neora-nav__list ns-nav__list">
					<?php foreach ( $ns_fallback_links as $ns_item ) : ?>
						<li class="menu-item<?php echo $ns_item['active'] ? ' current-menu-item' : ''; ?>">
							<a href="<?php echo esc_url( $ns_item['url'] ); ?>"<?php echo $ns_item['active'] ? ' aria-current="page"' : ''; ?>>
								<?php echo esc_html( $ns_item['label'] ); ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php
			}
			?>

			<div class="ns-nav__mobile-actions">
				<a class="ns-header__account" href="<?php echo esc_url( $ns_account_url ); ?>">
					<?php echo esc_html( $ns_is_logged_in ? __( 'Client Portal', 'neora-studio' ) : __( 'Account', 'neora-studio' ) ); ?>
				</a>
				<a class="ns-button ns-button--dark ns-header__cta" href="<?php echo esc_url( $ns_contact_url ); ?>">
					<?php esc_html_e( 'Start a Project', 'neora-studio' ); ?>
					<span aria-hidden="true">↗</span>
				</a>
			</div>
		</nav>

		<div class="ns-header__actions">
			<a class="ns-header__account" href="<?php echo esc_url( $ns_account_url ); ?>">
				<?php echo esc_html( $ns_is_logged_in ? __( 'Client Portal', 'neora-studio' ) : __( 'Account', 'neora-studio' ) ); ?>
			</a>
			<a class="ns-button ns-button--dark ns-header__cta" href="<?php echo esc_url( $ns_contact_url ); ?>">
				<span><?php esc_html_e( 'Start a Project', 'neora-studio' ); ?></span>
				<span aria-hidden="true">↗</span>
			</a>
		</div>

		<button
			type="button"
			class="neora-nav-toggle ns-nav-toggle"
			data-neora-nav-toggle="1"
			aria-expanded="false"
			aria-controls="neora-primary-nav"
			aria-label="<?php esc_attr_e( 'Toggle navigation menu', 'neora-studio' ); ?>"
		>
			<span class="ns-nav-toggle__lines" aria-hidden="true"></span>
			<span class="neora-nav-toggle__label"><?php esc_html_e( 'Menu', 'neora-studio' ); ?></span>
		</button>
	</div>
</header>
