<?php
/**
 * Template Name: Neora Studio — Portfolio
 * Template Post Type: page
 *
 * Delegates to the shared `child/portfolio-archive` component while
 * preserving editable page content and excerpt.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_page_excerpt = '';
$ns_intro_html   = '';
if ( have_posts() ) {
	the_post();
	$ns_page_excerpt = has_excerpt() ? (string) get_the_excerpt() : '';
	ob_start();
	the_content();
	$ns_content = (string) ob_get_clean();
	if ( '' !== trim( wp_strip_all_tags( $ns_content ) ) ) {
		$ns_intro_html = $ns_content;
	}
}

echo neora_theme_render_component(
	'child/portfolio-archive',
	[
		'eyebrow'    => __( 'PORTFOLIO', 'neora-studio' ),
		'title'      => __( 'Selected work &<br><em>creative directions.</em>', 'neora-studio' ),
		'copy'       => '' !== $ns_page_excerpt
			? $ns_page_excerpt
			: __( 'An evolving archive of digital platforms, brand systems, and studio direction studies.', 'neora-studio' ),
		'intro_html' => $ns_intro_html,
	]
);

get_footer();
