<?php
/**
 * Template Name: Neora Blank Canvas
 *
 * Full-width uncluttered composition template ideal for custom client
 * landing experiences or standalone account portals.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="neora-main neora-canvas-main" tabindex="-1">
	<?php
	while ( have_posts() ) :
		the_post();
		the_content();
	endwhile;
	?>
</main>
<?php
get_footer();
