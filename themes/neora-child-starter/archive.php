<?php
/**
 * Neora Studio — Archive template.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_archive_title = function_exists( 'get_the_archive_title' ) ? wp_strip_all_tags( (string) get_the_archive_title() ) : __( 'Archive', 'neora-studio' );
$ns_archive_desc  = function_exists( 'get_the_archive_description' ) ? wp_strip_all_tags( (string) get_the_archive_description() ) : '';

neora_theme_render_template(
	'components/child/insights-archive',
	[
		'eyebrow' => __( 'ARCHIVE', 'neora-studio' ),
		'title'   => '' !== $ns_archive_title ? esc_html( $ns_archive_title ) : __( 'Insights.', 'neora-studio' ),
		'copy'    => '' !== $ns_archive_desc ? $ns_archive_desc : __( 'Filtered notes and articles from Neora Studio.', 'neora-studio' ),
	],
	'',
	true
);

get_footer();
