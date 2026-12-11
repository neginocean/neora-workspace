<?php
/**
 * Neora Studio — closing call to action.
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

$eyebrow = (string) ( $neora_args['eyebrow'] ?? __( 'HAVE SOMETHING IN MIND?', 'neora-studio' ) );
$title   = (string) ( $neora_args['title'] ?? __( "Let's make<br><em>something matter.</em>", 'neora-studio' ) );
$copy    = (string) ( $neora_args['copy'] ?? __( "Tell us what you're imagining. We'll help you turn it into something real.", 'neora-studio' ) );
$cta     = (string) ( $neora_args['cta_label'] ?? __( 'Start a conversation', 'neora-studio' ) );
$href    = (string) ( $neora_args['cta_href'] ?? $contact_url );
?>
<section class="ns-final-cta" id="contact">
	<div class="ns-final-cta__orb" aria-hidden="true"></div>
	<div class="ns-final-cta__inner ns-container">
		<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php echo esc_html( $eyebrow ); ?></p>
		<h2><?php echo wp_kses( $title, [ 'em' => [], 'br' => [] ] ); ?></h2>
		<p><?php echo esc_html( $copy ); ?></p>
		<a class="ns-button ns-button--light" href="<?php echo esc_url( $href ); ?>">
			<?php echo esc_html( $cta ); ?> <span aria-hidden="true">↗</span>
		</a>
	</div>
</section>
