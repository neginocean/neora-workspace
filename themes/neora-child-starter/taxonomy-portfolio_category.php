<?php
/**
 * Neora Studio — Portfolio Category Taxonomy Archive (`portfolio_category`).
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_term      = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
$ns_term_slug = ( is_object( $ns_term ) && isset( $ns_term->slug ) ) ? sanitize_key( (string) $ns_term->slug ) : '';
$ns_term_name = ( is_object( $ns_term ) && isset( $ns_term->name ) ) ? (string) $ns_term->name : __( 'Portfolio', 'neora-studio' );
$ns_term_desc = function_exists( 'term_description' ) ? wp_strip_all_tags( (string) term_description() ) : '';

echo neora_theme_render_component(
	'child/portfolio-archive',
	[
		'eyebrow'     => __( 'PORTFOLIO CATEGORY', 'neora-studio' ),
		'title'       => esc_html( $ns_term_name ) . '<span class="ns-heading__period">.</span>',
		'copy'        => '' !== $ns_term_desc
			? $ns_term_desc
			: __( 'Selected work and case studies within this discipline.', 'neora-studio' ),
		'active_term' => $ns_term_slug,
	]
);

get_footer();
