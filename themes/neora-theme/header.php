<?php
/**
 * Neora Theme — Document Header.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="neora-site" data-neora-site="1">
	<a class="neora-skip-link" href="#primary"><?php esc_html_e( 'Skip to content', 'neora-theme' ); ?></a>
	<?php neora_theme_render_template( 'template-parts/site-header', [], '', true ); ?>



























	