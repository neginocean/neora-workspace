<?php
/**
 * Template Name: Neora Studio — Account
 * Template Post Type: page
 *
 * Unified Neora Core user account portal & authentication page styled inside
 * the Neora Studio light/soft-blue design language.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();


$ns_logged_in  = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
$ns_curr_user  = $ns_logged_in && function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
$ns_name       = $ns_curr_user && ! empty( $ns_curr_user->display_name ) ? (string) $ns_curr_user->display_name : '';
$ns_raw_content = '';
if ( have_posts() ) {
	the_post();
	$ns_raw_content = (string) get_the_content();
}

$ns_has_core_shortcode = false;
foreach ( [ 'neora_account', 'neora_user_panel', 'neora_auth', 'neora_auth_panel', 'woocommerce_my_account' ] as $ns_tag ) {
	if ( function_exists( 'has_shortcode' ) && has_shortcode( $ns_raw_content, $ns_tag ) ) {
		$ns_has_core_shortcode = true;
		break;
	}
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-account" tabindex="-1">
	<section class="ns-section ns-account-band">
		<div class="ns-container">
			<div class="ns-account-shell" data-neora-account-shell="1">
				<?php if ( $ns_has_core_shortcode ) : ?>
					<div class="ns-editorial-body">
						<?php the_content(); ?>
					</div>
				<?php elseif ( function_exists( 'neora_render_account_panel' ) ) : ?>
					<?php echo neora_render_account_panel(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by Neora Core UserPanelModule. ?>
				<?php elseif ( function_exists( 'shortcode_exists' ) && shortcode_exists( 'neora_account' ) ) : ?>
					<?php echo do_shortcode( '[neora_account]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php elseif ( function_exists( 'shortcode_exists' ) && shortcode_exists( 'neora_user_panel' ) ) : ?>
					<?php echo do_shortcode( '[neora_user_panel]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php elseif ( $ns_logged_in ) : ?>
					<div class="ns-account-fallback">
						<h2 class="ns-heading"><?php esc_html_e( 'Account Overview', 'neora-studio' ); ?></h2>
						<p>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: display name. */
									__( 'Signed in as %s.', 'neora-studio' ),
									'' !== $ns_name ? $ns_name : __( 'Member', 'neora-studio' )
								)
							);
							?>
						</p>
						<div class="ns-actions">
							<a class="ns-button ns-button--dark" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">
								<?php esc_html_e( 'Log out', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
							</a>
						</div>
					</div>
				<?php else : ?>
					<div class="ns-account-fallback">
						<h2 class="ns-heading"><?php esc_html_e( 'Sign in to continue.', 'neora-studio' ); ?></h2>
						<div class="ns-wp-login-wrap">
							<?php wp_login_form( [ 'redirect' => get_permalink() ?: home_url( '/' ) ] ); ?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! $ns_has_core_shortcode && '' !== trim( wp_strip_all_tags( $ns_raw_content ) ) ) : ?>
				<div class="ns-editorial-body ns-editorial-body--spaced">
					<?php the_content(); ?>
				</div>
			<?php endif; ?>
		</div>
	</section>
</main>
<?php
get_footer();
