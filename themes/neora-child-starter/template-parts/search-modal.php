<?php
/**
 * Neora Studio — Global Header Search Modal Partial.
 *
 * Rendered via `wp_footer` outside `<header>` so sticky header `backdrop-filter`
 * never creates a containing block that clips the full-viewport modal.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ns_page_url = static function ( string $template, string $fallback ): string {
	return function_exists( 'neora_child_get_page_url_by_template' )
		? neora_child_get_page_url_by_template( $template, $fallback )
		: home_url( $fallback );
};

$ns_quick_links = [
	[
		'label' => __( 'Services', 'neora-studio' ),
		'url'   => $ns_page_url( 'page-templates/template-neora-services.php', '/services/' ),
	],
	[
		'label' => __( 'Work', 'neora-studio' ),
		'url'   => $ns_page_url( 'page-templates/template-neora-portfolio.php', '/portfolio/' ),
	],
	[
		'label' => __( 'Insights', 'neora-studio' ),
		'url'   => $ns_page_url( 'page-templates/template-neora-insights.php', '/insights/' ),
	],
	[
		'label' => __( 'Contact', 'neora-studio' ),
		'url'   => $ns_page_url( 'page-templates/template-neora-contact.php', '/contact/' ),
	],
];
?>
<div
	id="ns-search-modal"
	class="ns-search-modal"
	data-ns-search-modal="1"
	role="dialog"
	aria-modal="true"
	aria-labelledby="ns-search-modal-title"
	aria-hidden="true"
	hidden="hidden"
>
	<div class="ns-search-modal__backdrop" data-ns-search-close="1" aria-hidden="true"></div>
	<div class="ns-search-modal__dialog" role="document">
		<div class="ns-search-modal__head">
			<div class="ns-search-modal__title-wrap">
				<span class="ns-eyebrow ns-search-modal__eyebrow">
					<span class="ns-eyebrow__dot" aria-hidden="true"></span>
					<?php esc_html_e( 'SITE SEARCH', 'neora-studio' ); ?>
				</span>
				<h2 id="ns-search-modal-title" class="ns-search-modal__title">
					<?php esc_html_e( 'Find anything across the studio.', 'neora-studio' ); ?>
				</h2>
			</div>
			<button
				type="button"
				class="ns-search-modal__close"
				data-ns-search-close="1"
				aria-label="<?php esc_attr_e( 'Close search', 'neora-studio' ); ?>"
			>
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
			</button>
		</div>

		<div class="ns-search-modal__body">
			<?php get_search_form(); ?>
		</div>

		<div class="ns-search-modal__foot">
			<span class="ns-search-modal__quick-label"><?php esc_html_e( 'Quick destinations', 'neora-studio' ); ?></span>
			<div class="ns-search-modal__quick-links">
				<?php foreach ( $ns_quick_links as $ns_link ) : ?>
					<a class="ns-search-modal__chip" href="<?php echo esc_url( $ns_link['url'] ); ?>">
						<?php echo esc_html( $ns_link['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
</div>
