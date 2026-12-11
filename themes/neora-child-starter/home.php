<?php
/**
 * Neora Studio — Blog / Posts index template.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

neora_theme_render_template(
	'components/child/insights-archive',
	[
		'eyebrow' => __( 'INSIGHTS & NOTES', 'neora-studio' ),
		'title'   => __( 'Thoughts on design,<br><em>craft and code.</em>', 'neora-studio' ),
		'copy'    => __( 'Essays, process notes, and technical reflections written by the studio.', 'neora-studio' ),
	],
	'',
	true
);

get_footer();
