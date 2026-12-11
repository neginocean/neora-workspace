<?php
/**
 * Neora Theme — Archive Post Entry Card Partial.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'neora-card neora-entry-card' ); ?>>
	<header class="neora-entry-card__header">
		<h2 class="neora-card__title">
			<a class="neora-entry-card__link" href="<?php echo esc_url( (string) get_permalink() ); ?>" rel="bookmark">
				<?php the_title(); ?>
			</a>
		</h2>
	</header>
	<div class="neora-card__body">
		<?php the_excerpt(); ?>
	</div>
</article>
