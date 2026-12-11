<?php
/**
 * Neora Theme — Core User Account Surface Template.
 *
 * Child themes may override this file at `components/core/account.php`.
 *
 * @package NeoraTheme\Integration
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_dir       = isset( $neora_args['direction'] ) && 'rtl' === $neora_args['direction'] ? 'rtl' : 'ltr';
$neora_logged_in = ! empty( $neora_args['logged_in'] );
$neora_guest     = isset( $neora_args['guest_mode'] ) ? (string) $neora_args['guest_mode'] : 'none';

if ( ! $neora_logged_in ) :
	if ( 'auth' === $neora_guest && ! empty( $neora_args['auth_model'] ) && is_array( $neora_args['auth_model'] ) ) {
		neora_theme_render_template( 'components/core/auth', $neora_args['auth_model'], '', true );
	} else {
		?>
		<section class="neora-card neora-account-guest" dir="<?php echo esc_attr( $neora_dir ); ?>">
			<h2 class="neora-card__title"><?php esc_html_e( 'Sign in required', 'neora-theme' ); ?></h2>
			<p class="neora-card__body"><?php esc_html_e( 'Please sign in to access your account dashboard.', 'neora-theme' ); ?></p>
		</section>
		<?php
	}
	return;
endif;

$neora_tabs       = isset( $neora_args['tabs'] ) && is_array( $neora_args['tabs'] ) ? $neora_args['tabs'] : [];
$neora_active_tab = isset( $neora_args['active_tab'] ) ? (string) $neora_args['active_tab'] : 'dashboard';
$neora_tab_title  = isset( $neora_args['tab_title'] ) ? (string) $neora_args['tab_title'] : '';
$neora_tab_sub    = isset( $neora_args['tab_subtitle'] ) ? (string) $neora_args['tab_subtitle'] : '';
$neora_profile    = isset( $neora_args['profile'] ) && is_array( $neora_args['profile'] ) ? $neora_args['profile'] : [];
$neora_logout_url = isset( $neora_args['logout_url'] ) ? (string) $neora_args['logout_url'] : '';
?>
<section class="neora-account" dir="<?php echo esc_attr( $neora_dir ); ?>" data-neora-account-surface="1">
	<aside class="neora-card neora-account__sidebar" aria-label="<?php esc_attr_e( 'Account Navigation', 'neora-theme' ); ?>">
		<div class="neora-account__identity">
			<strong class="neora-account__name"><?php echo esc_html( (string) ( $neora_profile['display_name'] ?? '' ) ); ?></strong>
			<?php if ( ! empty( $neora_profile['email'] ) ) : ?>
				<span class="neora-account__meta"><?php echo esc_html( (string) $neora_profile['email'] ); ?></span>
			<?php endif; ?>
		</div>

		<nav class="neora-account__nav">
			<ul class="neora-account__nav-list">
				<?php foreach ( $neora_tabs as $neora_slug => $neora_tab ) : ?>
					<?php
					if ( ! is_array( $neora_tab ) ) {
						continue;
					}
					$neora_is_active = (string) $neora_slug === $neora_active_tab;
					$neora_tab_url   = isset( $neora_tab['url'] ) ? (string) $neora_tab['url'] : '';
					$neora_tab_lbl   = isset( $neora_tab['label'] ) ? (string) $neora_tab['label'] : (string) $neora_slug;
					?>
					<li class="neora-account__nav-item">
						<a
							class="neora-account__nav-link<?php echo $neora_is_active ? ' is-active' : ''; ?>"
							href="<?php echo esc_url( $neora_tab_url ); ?>"
							<?php echo $neora_is_active ? 'aria-current="page"' : ''; ?>
						><?php echo esc_html( $neora_tab_lbl ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>

		<?php if ( '' !== $neora_logout_url ) : ?>
			<div class="neora-account__logout">
				<?php
				neora_theme_render_component(
					'primitives/button',
					[
						'label'   => __( 'Log out', 'neora-theme' ),
						'href'    => $neora_logout_url,
						'variant' => 'secondary',
						'size'    => 'sm',
					],
					true
				);
				?>
			</div>
		<?php endif; ?>
	</aside>

	<div class="neora-card neora-account__main">
		<?php if ( '' !== $neora_tab_title ) : ?>
			<header class="neora-account__header">
				<h1 class="neora-heading neora-heading--2xl"><?php echo esc_html( $neora_tab_title ); ?></h1>
				<?php if ( '' !== $neora_tab_sub ) : ?>
					<p class="neora-card__body"><?php echo esc_html( $neora_tab_sub ); ?></p>
				<?php endif; ?>
			</header>
		<?php endif; ?>

		<?php
		neora_theme_render_template(
			'components/core/account-tab',
			[
				'active_tab' => $neora_active_tab,
				'tab_data'   => isset( $neora_args['tab_data'] ) && is_array( $neora_args['tab_data'] ) ? $neora_args['tab_data'] : [],
				'profile'    => $neora_profile,
			],
			'',
			true
		);
		?>
	</div>
</section>
