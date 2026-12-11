<?php
/**
 * Neora Studio — Services Post Type Archive Template (`service`).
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
	'child/services-archive',
	[
		'eyebrow' => __( 'SERVICES & CAPABILITIES', 'neora-studio' ),
		'title'   => __( 'From first thought<br>to <em>the finer details.</em>', 'neora-studio' ),
		'copy'    => '' !== $ns_archive_desc
			? $ns_archive_desc
			: __( 'Tailored digital engineering, visual identity systems, and ongoing technical stewardship built for longevity.', 'neora-studio' ),
	]
);

get_footer();
