<?php
/**
 * Template Name: Neora Studio — Contact
 * Template Post Type: page
 *
 * Elegant inquiry form backed by WordPress admin-post + editable contact details.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_has_page_copy = false;
$ns_page_excerpt  = '';
if ( have_posts() ) {
	the_post();
	$ns_raw           = (string) get_the_content();
	$ns_has_page_copy = '' !== trim( wp_strip_all_tags( $ns_raw ) );
	$ns_page_excerpt  = has_excerpt() ? (string) get_the_excerpt() : '';
}

$ns_info = neora_child_get_contact_info();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$ns_status = isset( $_GET['contact_status'] ) && is_scalar( $_GET['contact_status'] ) ? sanitize_key( (string) wp_unslash( $_GET['contact_status'] ) ) : '';
$ns_notice = '';
$ns_is_err = false;
if ( 'sent' === $ns_status || 'mail_notice' === $ns_status ) {
	$ns_notice = __( 'Thank you — your note has been received. We will respond within two business days.', 'neora-studio' );
} elseif ( 'invalid' === $ns_status ) {
	$ns_notice = __( 'Please provide your name, a valid email address, and a brief note about your project.', 'neora-studio' );
	$ns_is_err = true;
} elseif ( 'nonce_error' === $ns_status ) {
	$ns_notice = __( 'Your session expired before submitting. Please try sending your message once more.', 'neora-studio' );
	$ns_is_err = true;
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-contact" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => __( 'START A CONVERSATION', 'neora-studio' ),
			'title'      => __( 'Let’s make something<br><em>that lasts.</em>', 'neora-studio' ),
			'copy'       => '' !== $ns_page_excerpt
				? $ns_page_excerpt
				: __( 'Share what you are building, your timeline, or a quick question — we read every note personally.', 'neora-studio' ),
			'meta_label' => __( 'DIRECT STUDIO LINE', 'neora-studio' ),
		]
	);
	?>

	<section class="ns-section ns-contact-section">
		<div class="ns-container ns-contact-grid">
			<div class="ns-glass-panel ns-contact-card">
				<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'PROJECT INQUIRY', 'neora-studio' ); ?></p>

				<?php if ( '' !== $ns_notice ) : ?>
					<div class="ns-form-notice<?php echo $ns_is_err ? ' is-error' : ' is-success'; ?>" role="status" aria-live="polite" data-ns-contact-status="1">
						<?php echo esc_html( $ns_notice ); ?>
					</div>
				<?php else : ?>
					<div class="ns-form-notice" role="status" aria-live="polite" data-ns-contact-status="1" hidden></div>
				<?php endif; ?>

				<form class="ns-contact-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ns-contact-form="1" novalidate>
					<input type="hidden" name="action" value="neora_child_contact" />
					<?php wp_nonce_field( 'neora_child_contact_submit', '_ns_contact_nonce' ); ?>

					<div class="ns-sr-only" aria-hidden="true">
						<label for="ns-company-website"><?php esc_html_e( 'Leave this field blank', 'neora-studio' ); ?></label>
						<input id="ns-company-website" type="text" name="company_website" tabindex="-1" autocomplete="off" value="" />
					</div>

					<div class="ns-form-row ns-form-row--two">
						<div class="ns-form-field">
							<label for="ns-name"><?php esc_html_e( 'Full name', 'neora-studio' ); ?> <span aria-hidden="true">*</span></label>
							<input id="ns-name" name="ns_name" type="text" autocomplete="name" required placeholder="<?php esc_attr_e( 'Your name', 'neora-studio' ); ?>" />
						</div>
						<div class="ns-form-field">
							<label for="ns-email"><?php esc_html_e( 'Email address', 'neora-studio' ); ?> <span aria-hidden="true">*</span></label>
							<input id="ns-email" name="ns_email" type="email" dir="ltr" autocomplete="email" required placeholder="you@company.com" />
						</div>
					</div>

					<div class="ns-form-row ns-form-row--two">
						<div class="ns-form-field">
							<label for="ns-org"><?php esc_html_e( 'Brand or organization', 'neora-studio' ); ?></label>
							<input id="ns-org" name="ns_org" type="text" autocomplete="organization" placeholder="<?php esc_attr_e( 'Optional', 'neora-studio' ); ?>" />
						</div>
						<div class="ns-form-field">
							<label for="ns-service"><?php esc_html_e( 'How can we help?', 'neora-studio' ); ?></label>
							<?php
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							$ns_requested_service = isset( $_GET['service'] ) && is_scalar( $_GET['service'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['service'] ) ) : '';
							$ns_service_options   = [
								__( 'Digital Experiences & Website', 'neora-studio' ),
								__( 'Brand Identity & Art Direction', 'neora-studio' ),
								__( 'E-commerce / LMS Platform', 'neora-studio' ),
								__( 'Ongoing Care & Optimization', 'neora-studio' ),
								__( 'General Inquiry', 'neora-studio' ),
							];
							if ( function_exists( 'neora_child_get_services' ) ) {
								$ns_srv_lookup = neora_child_get_services( 24 );
								if ( 'wp_cpt' === $ns_srv_lookup['source'] && ! empty( $ns_srv_lookup['items'] ) ) {
									$ns_cpt_titles = [];
									foreach ( $ns_srv_lookup['items'] as $ns_srv_entry ) {
										if ( ! empty( $ns_srv_entry['title'] ) ) {
											$ns_cpt_titles[] = (string) $ns_srv_entry['title'];
										}
									}
									if ( ! empty( $ns_cpt_titles ) ) {
										$ns_cpt_titles[]    = __( 'General Inquiry', 'neora-studio' );
										$ns_service_options = array_values( array_unique( $ns_cpt_titles ) );
									}
								}
							}
							?>
							<select id="ns-service" name="ns_service">
								<?php foreach ( $ns_service_options as $ns_opt_label ) : ?>
									<option value="<?php echo esc_attr( $ns_opt_label ); ?>"<?php echo selected( $ns_requested_service, $ns_opt_label, false ); ?>>
										<?php echo esc_html( $ns_opt_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>

					<div class="ns-form-field">
						<label for="ns-timeline"><?php esc_html_e( 'Target timeline', 'neora-studio' ); ?></label>
						<select id="ns-timeline" name="ns_timeline">
							<?php
							$ns_timelines = [
								__( 'Flexible / Exploring', 'neora-studio' ),
								__( 'Within 1–2 months', 'neora-studio' ),
								__( 'This quarter', 'neora-studio' ),
							];
							foreach ( $ns_timelines as $ns_timeline_opt ) :
								?>
								<option value="<?php echo esc_attr( $ns_timeline_opt ); ?>"><?php echo esc_html( $ns_timeline_opt ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="ns-form-field">
						<label for="ns-message"><?php esc_html_e( 'Tell us about your project', 'neora-studio' ); ?> <span aria-hidden="true">*</span></label>
						<textarea id="ns-message" name="ns_message" rows="5" required placeholder="<?php esc_attr_e( 'Goals, scope, links, or any context you would like to share…', 'neora-studio' ); ?>"></textarea>
					</div>

					<div class="ns-contact-form__foot">
						<button type="submit" class="ns-button ns-button--dark">
							<?php esc_html_e( 'Send message', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
						</button>
						<span class="ns-contact-form__promise"><?php echo esc_html( (string) ( $ns_info['response'] ?? '' ) ); ?></span>
					</div>
				</form>
			</div>

			<aside class="ns-contact-aside">
				<div class="ns-contact-info-block">
					<span class="ns-contact-info__label"><?php esc_html_e( 'DIRECT EMAIL', 'neora-studio' ); ?></span>
					<a class="ns-contact-info__value" href="mailto:<?php echo esc_attr( (string) ( $ns_info['email'] ?? '' ) ); ?>">
						<?php echo esc_html( (string) ( $ns_info['email'] ?? '' ) ); ?>
					</a>
				</div>

				<?php if ( ! empty( $ns_info['phone'] ) ) : ?>
					<div class="ns-contact-info-block">
						<span class="ns-contact-info__label"><?php esc_html_e( 'PHONE', 'neora-studio' ); ?></span>
						<span class="ns-contact-info__value"><?php echo esc_html( (string) $ns_info['phone'] ); ?></span>
					</div>
				<?php endif; ?>

				<div class="ns-contact-info-block">
					<span class="ns-contact-info__label"><?php esc_html_e( 'STUDIO BASE', 'neora-studio' ); ?></span>
					<span class="ns-contact-info__value"><?php echo esc_html( (string) ( $ns_info['location'] ?? '' ) ); ?></span>
				</div>

				<div class="ns-contact-info-block">
					<span class="ns-contact-info__label"><?php esc_html_e( 'HOURS', 'neora-studio' ); ?></span>
					<span class="ns-contact-info__text"><?php echo esc_html( (string) ( $ns_info['availability'] ?? '' ) ); ?></span>
				</div>

				<?php if ( ! empty( $ns_info['socials'] ) && is_array( $ns_info['socials'] ) ) : ?>
					<div class="ns-contact-info-block">
						<span class="ns-contact-info__label"><?php esc_html_e( 'ELSEWHERE', 'neora-studio' ); ?></span>
						<ul class="ns-social-links">
							<?php foreach ( $ns_info['socials'] as $ns_net => $ns_url ) : ?>
								<li>
									<a class="ns-text-link" href="<?php echo esc_url( (string) $ns_url ); ?>" target="_blank" rel="noopener noreferrer">
										<?php echo esc_html( (string) $ns_net ); ?> <span aria-hidden="true">↗</span>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>

				<?php if ( $ns_has_page_copy ) : ?>
					<div class="ns-contact-info-block ns-editorial-body">
						<?php the_content(); ?>
					</div>
				<?php endif; ?>
			</aside>
		</div>
	</section>
</main>
<?php
get_footer();
