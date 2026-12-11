<?php
/**
 * Template Name: Neora Studio — Project Details
 * Template Post Type: page
 *
 * Delegates to the shared `child/project-single` component.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_post_id = 0;
$ns_content = '';
if ( have_posts() ) {
	the_post();
	$ns_post_id = (int) get_the_ID();
	ob_start();
	the_content();
	$ns_content = (string) ob_get_clean();
}

echo neora_theme_render_component(
	'child/project-single',
	[
		'post_id'      => $ns_post_id,
		'content_html' => $ns_content,
	]
);

get_footer();
