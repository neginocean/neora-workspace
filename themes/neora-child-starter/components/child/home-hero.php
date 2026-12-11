<?php
/**
 * Neora Studio — immersive homepage hero.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$contact_url = function_exists( 'neora_child_get_page_url_by_template' )
	? neora_child_get_page_url_by_template( 'page-templates/template-neora-contact.php', '/contact/' )
	: home_url( '/contact/' );

$eyebrow        = (string) ( $neora_args['eyebrow'] ?? __( 'INDEPENDENT DIGITAL DESIGN STUDIO', 'neora-studio' ) );
$title          = (string) ( $neora_args['title'] ?? __( 'We make the digital feel <em>extraordinary.</em>', 'neora-studio' ) );
$copy           = (string) ( $neora_args['copy'] ?? __( 'A creative studio shaping distinctive brands and digital experiences through thoughtful design and precise technology.', 'neora-studio' ) );
$primary        = (string) ( $neora_args['primary_label'] ?? __( 'Start a project', 'neora-studio' ) );
$primary_href   = (string) ( $neora_args['primary_href'] ?? $contact_url );
$secondary      = (string) ( $neora_args['secondary_label'] ?? __( 'Explore our work', 'neora-studio' ) );
$secondary_href = (string) ( $neora_args['secondary_href'] ?? '#work' );
?>
<section class="ns-hero" aria-labelledby="ns-hero-title">
	<div class="ns-hero__grid" aria-hidden="true"></div>
	<div class="ns-hero__orb-wrap" aria-hidden="true">
		<div class="ns-orb">
			<div class="ns-orb__core"></div>
			<div class="ns-orb__ring ns-orb__ring--one"></div>
			<div class="ns-orb__ring ns-orb__ring--two"></div>
			<div class="ns-orb__shine"></div>
		</div>
		<span class="ns-orb-caption ns-orb-caption--top"><?php esc_html_e( 'DESIGN WITH INTENTION', 'neora-studio' ); ?></span>
		<span class="ns-orb-caption ns-orb-caption--bottom"><?php esc_html_e( "BUILT FOR WHAT'S NEXT", 'neora-studio' ); ?>&nbsp; ↗</span>
	</div>
	<div class="ns-container ns-hero__content">
		<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php echo esc_html( $eyebrow ); ?></p>
		<h1 id="ns-hero-title" class="ns-display"><?php echo wp_kses( $title, [ 'em' => [], 'br' => [] ] ); ?></h1>
		<p class="ns-hero__copy"><?php echo esc_html( $copy ); ?></p>
		<div class="ns-actions">
			<a class="ns-button ns-button--dark" href="<?php echo esc_url( $primary_href ); ?>"><?php echo esc_html( $primary ); ?><span aria-hidden="true">↗</span></a>
			<a class="ns-text-link" href="<?php echo esc_url( $secondary_href ); ?>"><?php echo esc_html( $secondary ); ?><span aria-hidden="true">↓</span></a>
		</div>
	</div>
	<div class="ns-hero__foot ns-container">
		<span><?php esc_html_e( 'SCROLL TO EXPLORE', 'neora-studio' ); ?></span>
		<span class="ns-hero__line"></span>
		<span>35° 41' N&nbsp; / &nbsp;51° 25' E</span>
	</div>
</section>
