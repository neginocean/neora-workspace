<?php
/**
 * Neora Studio — Styled Search Form Template.
 *
 * Used by WordPress `get_search_form()` inside the header search modal,
 * search results page, 404 page, and empty archive states.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ns_input_id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'ns-search-field-' ) : 'ns-search-field';
$ns_query    = function_exists( 'get_search_query' ) ? (string) get_search_query() : '';
?>
<form role="search" method="get" class="search-form ns-search-form" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<label class="ns-sr-only" for="<?php echo esc_attr( $ns_input_id ); ?>">
		<?php esc_html_e( 'Search for:', 'neora-studio' ); ?>
	</label>
	<div class="ns-search-form__field">
		<span class="ns-search-form__icon" aria-hidden="true">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
		</span>
		<input
			id="<?php echo esc_attr( $ns_input_id ); ?>"
			type="search"
			class="search-field ns-search-form__input"
			placeholder="<?php echo esc_attr__( 'Search services, work, and insights…', 'neora-studio' ); ?>"
			value="<?php echo esc_attr( $ns_query ); ?>"
			name="s"
			autocomplete="off"
			data-ns-search-input="1"
		/>
		<button type="submit" class="search-submit ns-search-form__submit">
			<span><?php esc_html_e( 'Search', 'neora-studio' ); ?></span>
			<span class="ns-dir-arrow" aria-hidden="true">→</span>
		</button>
	</div>
</form>
