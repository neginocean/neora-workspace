<?php
/**
 * Neora Theme — Empty State Partial.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="neora-empty-state" aria-labelledby="neora-empty-title">
	<h1 id="neora-empty-title" class="neora-empty-state__title">
		<?php esc_html_e( 'Nothing found', 'neora-theme' ); ?>
	</h1>
	<p class="neora-empty-state__description">
		<?php esc_html_e( 'It seems we cannot find what you are looking for. Try another search.', 'neora-theme' ); ?>
	</p>
	<?php
	if ( function_exists( 'is_search' ) && is_search() ) {
		get_search_form();
	}
	?>
</section>
