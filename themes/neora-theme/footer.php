<?php
/**
 * Neora Theme — Document Footer.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
	<?php neora_theme_render_template( 'template-parts/site-footer', [], '', true ); ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
