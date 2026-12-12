<?php
/**
 * Neora Studio — shared Insights archive renderer.
 *
 * Used by Insights page template, WordPress blog index (`home.php`), and
 * category/tag archives (`archive.php`) so all article listings stay unified.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ns_eyebrow  = (string) ( $neora_args['eyebrow'] ?? __( 'INSIGHTS & NOTES', 'neora-studio' ) );
$ns_title    = (string) ( $neora_args['title'] ?? __( 'Thoughts on design,<br><em>craft and code.</em>', 'neora-studio' ) );
$ns_copy     = (string) ( $neora_args['copy'] ?? __( 'Essays, process notes, and technical reflections written by the studio.', 'neora-studio' ) );
$ns_query    = ( $neora_args['query'] ?? null ) instanceof WP_Query ? $neora_args['query'] : null;
$ns_base_url = (string) ( $neora_args['base_url'] ?? '' );

if ( null === $ns_query ) {
	global $wp_query;
	$ns_query = $wp_query;
}

$ns_categories = function_exists( 'get_categories' ) ? get_categories( [ 'hide_empty' => true ] ) : [];
$ns_active_cat = '';
if ( function_exists( 'is_category' ) && is_category() ) {
	$ns_queried = get_queried_object();
	if ( is_object( $ns_queried ) && ! empty( $ns_queried->slug ) ) {
		$ns_active_cat = (string) $ns_queried->slug;
	}
} elseif ( isset( $_GET['topic'] ) && is_scalar( $_GET['topic'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$ns_active_cat = sanitize_key( (string) wp_unslash( $_GET['topic'] ) );
}

$ns_post_count = $ns_query instanceof WP_Query ? (int) $ns_query->found_posts : 0;
?>
<main id="primary" class="ns-home ns-subpage ns-page-insights" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => $ns_eyebrow,
			'title'      => $ns_title,
			'copy'       => $ns_copy,
			'meta_label' => sprintf(
				/* translators: %d: article count. */
				__( '%02d ARTICLES', 'neora-studio' ),
				$ns_post_count
			),
		]
	);
	?>

	<section class="ns-section ns-insights-archive">
		<div class="ns-container">
			<?php if ( is_array( $ns_categories ) && count( $ns_categories ) > 1 ) : ?>
				<?php
				$ns_all_url = '' !== $ns_base_url
					? $ns_base_url
					: neora_child_get_page_url_by_template( 'page-templates/template-neora-insights.php', '/insights/' );
				?>
				<nav class="ns-filter-bar" aria-label="<?php esc_attr_e( 'Filter articles by topic', 'neora-studio' ); ?>">
					<a class="ns-filter-btn<?php echo '' === $ns_active_cat ? ' is-active' : ''; ?>" href="<?php echo esc_url( $ns_all_url ); ?>">
						<?php esc_html_e( 'All Notes', 'neora-studio' ); ?>
					</a>
					<?php foreach ( $ns_categories as $ns_cat ) : ?>
						<?php
						$ns_slug      = (string) $ns_cat->slug;
						$ns_is_active = ( $ns_slug === $ns_active_cat );
						$ns_cat_href  = '' !== $ns_base_url
							? add_query_arg( 'topic', $ns_slug, $ns_base_url )
							: get_category_link( (int) $ns_cat->term_id );
						?>
						<a class="ns-filter-btn<?php echo $ns_is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( (string) $ns_cat_href ); ?>">
							<?php echo esc_html( (string) $ns_cat->name ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php if ( $ns_query instanceof WP_Query && $ns_query->have_posts() ) : ?>
				<div class="ns-insights-grid">
					<?php
					while ( $ns_query->have_posts() ) :
						$ns_query->the_post();
						$ns_pid   = (int) get_the_ID();
						$ns_cats  = get_the_category( $ns_pid );
						$ns_cname = ( is_array( $ns_cats ) && ! empty( $ns_cats[0]->name ) ) ? (string) $ns_cats[0]->name : __( 'Insights', 'neora-studio' );
						$ns_img    = get_the_post_thumbnail_url( $ns_pid, 'medium_large' );
						$ns_img_id = function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $ns_pid ) : 0;

						echo neora_theme_render_component(
							'child/article-card',
							[
								'title'     => (string) get_the_title(),
								'excerpt'   => wp_trim_words( wp_strip_all_tags( (string) get_the_excerpt() ), 24, '…' ),
								'category'  => $ns_cname,
								'date'      => (string) get_the_date(),
								'read_time' => neora_child_estimate_reading_time( $ns_pid ),
								'href'      => (string) get_permalink(),
								'image_id'  => $ns_img_id,
								'image_url' => is_string( $ns_img ) ? $ns_img : '',
							]
						);
					endwhile;
					wp_reset_postdata();
					?>
				</div>

				<?php
				$ns_total_pages = (int) $ns_query->max_num_pages;
				if ( $ns_total_pages > 1 ) :
					$ns_paged = max( 1, (int) $ns_query->get( 'paged' ) );
					?>
					<nav class="ns-pagination" aria-label="<?php esc_attr_e( 'Article pagination', 'neora-studio' ); ?>">
						<?php
						$ns_is_rtl    = function_exists( 'is_rtl' ) && is_rtl();
						$ns_prev_icon = $ns_is_rtl ? '→' : '←';
						$ns_next_icon = $ns_is_rtl ? '←' : '→';
						echo wp_kses_post(
							(string) paginate_links(
								[
									'total'     => $ns_total_pages,
									'current'   => $ns_paged,
									'prev_text' => $ns_prev_icon . ' ' . __( 'Previous', 'neora-studio' ),
									'next_text' => __( 'Next', 'neora-studio' ) . ' ' . $ns_next_icon,
								]
							)
						);
						?>
					</nav>
				<?php endif; ?>
			<?php else : ?>
				<div class="ns-glass-panel ns-empty-insights">
					<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'COMING SOON', 'neora-studio' ); ?></p>
					<h2 class="ns-heading"><?php esc_html_e( 'No articles published yet.', 'neora-studio' ); ?></h2>
					<p class="ns-section-heading__copy">
						<?php esc_html_e( 'Studio notes and essays published under Posts in WordPress will appear here automatically.', 'neora-studio' ); ?>
					</p>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
