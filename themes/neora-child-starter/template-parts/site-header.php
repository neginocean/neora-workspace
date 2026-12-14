<?php
/**
 * Neora Studio — Site Header Override.
 *
 * Preserves parent theme navigation hooks ([data-neora-header], [data-neora-nav-toggle],
 * [data-neora-nav]) while applying Neora Studio glassmorphic styling, bounded logo sizing,
 * bilingual Polylang switcher integration, submenu depth support, and responsive mobile drawer.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ns_site_name = (string) get_bloginfo( 'name', 'display' );
$ns_home_url  = home_url( '/' );
$ns_has_logo  = function_exists( 'has_custom_logo' ) && has_custom_logo();

$ns_page_url = static function ( string $template, string $fallback ): string {
	return function_exists( 'neora_child_get_page_url_by_template' )
		? neora_child_get_page_url_by_template( $template, $fallback )
		: home_url( $fallback );
};

$ns_account_url = function_exists( 'neora_account_url' )
	? (string) neora_account_url()
	: $ns_page_url( 'page-templates/template-neora-account.php', '/account/' );

$ns_contact_url    = $ns_page_url( 'page-templates/template-neora-contact.php', '/contact/' );
$ns_is_account_cur = is_page_template( 'page-templates/template-neora-account.php' );

$ns_fallback_links = [
	[
		'label'  => __( 'Work', 'neora-studio' ),
		'url'    => $ns_page_url( 'page-templates/template-neora-portfolio.php', '/portfolio/' ),
		'active' => is_page_template( 'page-templates/template-neora-portfolio.php' ) || is_page_template( 'page-templates/template-neora-project.php' ) || is_post_type_archive( 'neora_portfolio' ) || is_singular( 'neora_portfolio' ),
	],
	[
		'label'  => __( 'Services', 'neora-studio' ),
		'url'    => $ns_page_url( 'page-templates/template-neora-services.php', '/services/' ),
		'active' => is_page_template( 'page-templates/template-neora-services.php' ) || is_post_type_archive( 'service' ) || is_singular( 'service' ),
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
$ns_has_wc       = function_exists( 'neora_child_is_woocommerce_active' ) && neora_child_is_woocommerce_active();
$ns_cart_url     = $ns_has_wc && function_exists( 'wc_get_cart_url' ) ? (string) wc_get_cart_url() : home_url( '/cart/' );

$ns_languages = [];
if ( function_exists( 'pll_the_languages' ) ) {
	$raw_langs = pll_the_languages(
		[
			'raw'           => 1,
			'hide_if_empty' => 0,
		]
	);
	if ( is_array( $raw_langs ) ) {
		foreach ( $raw_langs as $lang_item ) {
			if ( ! is_array( $lang_item ) || empty( $lang_item['url'] ) || empty( $lang_item['slug'] ) ) {
				continue;
			}
			$ns_languages[] = [
				'slug'       => (string) $lang_item['slug'],
				'name'       => (string) ( $lang_item['name'] ?? strtoupper( (string) $lang_item['slug'] ) ),
				'url'        => (string) $lang_item['url'],
				'locale'     => (string) ( $lang_item['locale'] ?? $lang_item['slug'] ),
				'current'    => ! empty( $lang_item['current_lang'] ),
			];
		}
	}
}
$ns_has_lang_switch = count( $ns_languages ) > 1;
?>
<header class="neora-site-header ns-header" data-neora-header="1">
	<div class="ns-container ns-header__inner">
		<div class="neora-brand ns-brand">
			<?php if ( $ns_has_logo ) : ?>
				<?php the_custom_logo(); ?>
			<?php else : ?>
				<a class="neora-brand__link ns-brand__link" href="<?php echo esc_url( $ns_home_url ); ?>" rel="home">
					<span class="ns-brand__mark" aria-hidden="true"></span>
					<span class="ns-brand__text"><?php echo esc_html( '' !== $ns_site_name ? $ns_site_name : __( 'Neora Studio', 'neora-studio' ) ); ?></span>
				</a>
			<?php endif; ?>
		</div>

		<div class="ns-nav-backdrop" data-ns-nav-backdrop="1" hidden="hidden" aria-hidden="true"></div>

		<nav
			id="neora-primary-nav"
			class="neora-nav ns-nav"
			data-neora-nav="1"
			aria-label="<?php esc_attr_e( 'Primary Navigation', 'neora-studio' ); ?>"
		>
			<div class="ns-nav__mobile-head">
				<span class="ns-nav__mobile-title"><?php esc_html_e( 'Navigation', 'neora-studio' ); ?></span>
				<button
					type="button"
					class="ns-nav__mobile-close"
					data-neora-nav-close="1"
					aria-controls="neora-primary-nav"
					aria-label="<?php esc_attr_e( 'Close navigation menu', 'neora-studio' ); ?>"
				>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
				</button>
			</div>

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
				<div class="ns-nav__mobile-tools">
					<button
						type="button"
						class="ns-search-trigger ns-search-trigger--labeled"
						data-ns-search-open="1"
						aria-haspopup="dialog"
						aria-expanded="false"
						aria-controls="ns-search-modal"
						aria-label="<?php esc_attr_e( 'Open search', 'neora-studio' ); ?>"
					>
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
						<span><?php esc_html_e( 'Search', 'neora-studio' ); ?></span>
					</button>

					<button
						type="button"
						class="ns-theme-toggle"
						data-neora-theme-toggle="1"
						aria-pressed="false"
						aria-label="<?php esc_attr_e( 'Switch to dark mode', 'neora-studio' ); ?>"
					>
						<span class="ns-theme-toggle__icon ns-theme-toggle__icon--moon" aria-hidden="true">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
						</span>
						<span class="ns-theme-toggle__icon ns-theme-toggle__icon--sun" aria-hidden="true">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
						</span>
						<span class="ns-theme-toggle__label" data-neora-theme-label="1"><?php esc_html_e( 'Dark', 'neora-studio' ); ?></span>
					</button>

					<?php if ( $ns_has_lang_switch ) : ?>
						<div class="ns-lang-switch" role="group" aria-label="<?php esc_attr_e( 'Language switcher', 'neora-studio' ); ?>">
							<?php foreach ( $ns_languages as $ns_lang ) : ?>
								<a
									class="ns-lang-switch__item<?php echo $ns_lang['current'] ? ' is-current' : ''; ?>"
									href="<?php echo esc_url( $ns_lang['url'] ); ?>"
									hreflang="<?php echo esc_attr( $ns_lang['locale'] ); ?>"
									lang="<?php echo esc_attr( $ns_lang['locale'] ); ?>"
									aria-label="<?php echo esc_attr( $ns_lang['name'] ); ?>"
									<?php echo $ns_lang['current'] ? 'aria-current="true"' : ''; ?>
								>
									<?php echo esc_html( 'fa' === strtolower( $ns_lang['slug'] ) ? 'فا' : strtoupper( $ns_lang['slug'] ) ); ?>
								</a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<div class="ns-nav__mobile-links">
					<?php if ( $ns_has_wc ) : ?>
						<a
							class="ns-cart-trigger"
							href="<?php echo esc_url( $ns_cart_url ); ?>"
							data-neora-cart-trigger="1"
							aria-controls="neora-mini-cart-drawer"
							aria-expanded="false"
							aria-label="<?php esc_attr_e( 'Open shopping bag', 'neora-studio' ); ?>"
						>
							<span class="ns-cart-trigger__label"><?php esc_html_e( 'Bag', 'neora-studio' ); ?></span>
							<span class="ns-cart-trigger__count" data-neora-cart-count="1">0</span>
						</a>
					<?php endif; ?>
					<a class="ns-header__account<?php echo $ns_is_account_cur ? ' is-active' : ''; ?>" href="<?php echo esc_url( $ns_account_url ); ?>"<?php echo $ns_is_account_cur ? ' aria-current="page"' : ''; ?>>
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
						<span><?php echo esc_html( $ns_is_logged_in ? __( 'Client Portal', 'neora-studio' ) : __( 'Account', 'neora-studio' ) ); ?></span>
					</a>
					<a class="ns-button ns-button--dark ns-header__cta" href="<?php echo esc_url( $ns_contact_url ); ?>">
						<span><?php esc_html_e( 'Start a Project', 'neora-studio' ); ?></span>
						<span aria-hidden="true">↗</span>
					</a>
				</div>
			</div>
		</nav>

		<div class="ns-header__actions">
			<button
				type="button"
				class="ns-search-trigger"
				data-ns-search-open="1"
				aria-haspopup="dialog"
				aria-expanded="false"
				aria-controls="ns-search-modal"
				aria-label="<?php esc_attr_e( 'Open search', 'neora-studio' ); ?>"
			>
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
				<span class="ns-sr-only"><?php esc_html_e( 'Search', 'neora-studio' ); ?></span>
			</button>

			<button
				type="button"
				class="ns-theme-toggle"
				data-neora-theme-toggle="1"
				aria-pressed="false"
				aria-label="<?php esc_attr_e( 'Switch to dark mode', 'neora-studio' ); ?>"
			>
				<span class="ns-theme-toggle__icon ns-theme-toggle__icon--moon" aria-hidden="true">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
				</span>
				<span class="ns-theme-toggle__icon ns-theme-toggle__icon--sun" aria-hidden="true">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
				</span>
				<span class="ns-theme-toggle__label ns-sr-only" data-neora-theme-label="1"><?php esc_html_e( 'Dark', 'neora-studio' ); ?></span>
			</button>

			<?php if ( $ns_has_lang_switch ) : ?>
				<div class="ns-lang-switch" role="group" aria-label="<?php esc_attr_e( 'Language switcher', 'neora-studio' ); ?>">
					<?php foreach ( $ns_languages as $ns_lang ) : ?>
						<a
							class="ns-lang-switch__item<?php echo $ns_lang['current'] ? ' is-current' : ''; ?>"
							href="<?php echo esc_url( $ns_lang['url'] ); ?>"
							hreflang="<?php echo esc_attr( $ns_lang['locale'] ); ?>"
							lang="<?php echo esc_attr( $ns_lang['locale'] ); ?>"
							aria-label="<?php echo esc_attr( $ns_lang['name'] ); ?>"
							<?php echo $ns_lang['current'] ? 'aria-current="true"' : ''; ?>
						>
							<?php echo esc_html( 'fa' === strtolower( $ns_lang['slug'] ) ? 'فا' : strtoupper( $ns_lang['slug'] ) ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( $ns_has_wc ) : ?>
				<a
					class="ns-cart-trigger"
					href="<?php echo esc_url( $ns_cart_url ); ?>"
					data-neora-cart-trigger="1"
					aria-controls="neora-mini-cart-drawer"
					aria-expanded="false"
					aria-label="<?php esc_attr_e( 'Open shopping bag', 'neora-studio' ); ?>"
				>
					<span class="ns-cart-trigger__label"><?php esc_html_e( 'Bag', 'neora-studio' ); ?></span>
					<span class="ns-cart-trigger__count" data-neora-cart-count="1">0</span>
				</a>
			<?php endif; ?>

			<a class="ns-header__account<?php echo $ns_is_account_cur ? ' is-active' : ''; ?>" href="<?php echo esc_url( $ns_account_url ); ?>"<?php echo $ns_is_account_cur ? ' aria-current="page"' : ''; ?>>
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
				<span><?php echo esc_html( $ns_is_logged_in ? __( 'Client Portal', 'neora-studio' ) : __( 'Account', 'neora-studio' ) ); ?></span>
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
