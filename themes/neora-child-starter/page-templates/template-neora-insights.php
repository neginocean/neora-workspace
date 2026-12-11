<?php
/**
 * Template Name: Neora Studio — Insights
 * Template Post Type: page
 *
 * Editorial article archive driven directly from published WordPress Posts.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_excerpt = '';
$ns_url     = '';
if ( have_posts() ) {
	the_post();
	$ns_excerpt = has_excerpt() ? (string) get_the_excerpt() : '';
	$ns_url     = (string) get_permalink();
}

$ns_paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$ns_topic = isset( $_GET['topic'] ) && is_scalar( $_GET['topic'] ) ? sanitize_key( (string) wp_unslash( $_GET['topic'] ) ) : '';

$ns_q_args = [
	'post_type'      => 'post',
	'post_status'    => 'publish',
	'posts_per_page' => 9,
	'paged'          => $ns_paged,
];
if ( '' !== $ns_topic ) {
	$ns_q_args['category_name'] = $ns_topic;
}

$ns_posts_query = new WP_Query( $ns_q_args );

neora_theme_render_template(
	'components/child/insights-archive',
	[
		'eyebrow'  => __( 'INSIGHTS & NOTES', 'neora-studio' ),
		'title'    => __( 'Thoughts on design,<br><em>craft and code.</em>', 'neora-studio' ),
		'copy'     => '' !== $ns_excerpt ? $ns_excerpt : __( 'Essays, process notes, and technical reflections written by the studio.', 'neora-studio' ),
		'query'    => $ns_posts_query,
		'base_url' => $ns_url,
	],
	'',
	true
);

get_footer();
