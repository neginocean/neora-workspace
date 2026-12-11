<?php
/**
 * Neora Studio — Portfolio Post Type Archive Template (`neora_portfolio`).
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_archive_desc = function_exists( 'get_the_archive_description' ) ? wp_strip_all_tags( (string) get_the_archive_description() ) : '';

echo neora_theme_render_component(
	'child/portfolio-archive',
	[
		'eyebrow' => __( 'PORTFOLIO', 'neora-studio' ),
		'title'   => __( 'Selected work &<br><em>creative directions.</em>', 'neora-studio' ),
		'copy'    => '' !== $ns_archive_desc
			? $ns_archive_desc
			: __( 'An evolving archive of digital platforms, brand systems, and studio direction studies.', 'neora-studio' ),
	]
);

get_footer();
