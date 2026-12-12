<?php
/**
 * Neora Studio — Search Results Template.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

global $wp_query;

$ns_search_term = function_exists( 'get_search_query' ) ? wp_strip_all_tags( (string) get_search_query() ) : '';
$ns_found_count = $wp_query instanceof WP_Query ? (int) $wp_query->found_posts : 0;
$ns_hero_title  = '' !== $ns_search_term
	? sprintf(
		/* translators: %s: search query. */
		__( 'Results for “%s”', 'neora-studio' ),
		esc_html( $ns_search_term )
	)
	: __( 'Search the studio.', 'neora-studio' );
?>
<main id="primary" class="ns-home ns-subpage ns-page-search" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => __( 'SEARCH RESULTS', 'neora-studio' ),
			'title'      => $ns_hero_title,
			'copy'       => __( 'Browse matching services, portfolio case studies, and studio notes.', 'neora-studio' ),
			'meta_label' => sprintf(
				/* translators: %d: matching search result count. */
				__( '%02d RESULTS', 'neora-studio' ),
				$ns_found_count
			),
		]
	);
	?>

	<section class="ns-section ns-search-results">
		<div class="ns-container">
			<div class="ns-search-results__bar">
				<?php get_search_form(); ?>
			</div>

			<?php if ( have_posts() ) : ?>
				<div class="ns-insights-grid">
					<?php
					while ( have_posts() ) :
						the_post();
						$ns_pid       = (int) get_the_ID();
						$ns_post_type = function_exists( 'get_post_type' ) ? (string) get_post_type( $ns_pid ) : 'post';
						$ns_type_obj  = function_exists( 'get_post_type_object' ) ? get_post_type_object( $ns_post_type ) : null;
						$ns_category  = ( is_object( $ns_type_obj ) && ! empty( $ns_type_obj->labels->singular_name ) )
							? (string) $ns_type_obj->labels->singular_name
							: __( 'Insights', 'neora-studio' );
						$ns_img_id    = function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $ns_pid ) : 0;
						$ns_img_url   = function_exists( 'get_the_post_thumbnail_url' ) ? get_the_post_thumbnail_url( $ns_pid, 'medium_large' ) : '';

						echo neora_theme_render_component(
							'child/article-card',
							[
								'title'     => (string) get_the_title(),
								'excerpt'   => wp_trim_words( wp_strip_all_tags( (string) get_the_excerpt() ), 24, '…' ),
								'category'  => $ns_category,
								'date'      => (string) get_the_date(),
								'read_time' => neora_child_estimate_reading_time( $ns_pid ),
								'href'      => (string) get_permalink(),
								'image_id'  => $ns_img_id,
								'image_url' => is_string( $ns_img_url ) ? $ns_img_url : '',
							]
						);
					endwhile;
					?>
				</div>

				<?php
				$ns_total_pages = $wp_query instanceof WP_Query ? (int) $wp_query->max_num_pages : 1;
				if ( $ns_total_pages > 1 ) :
					$ns_paged     = max( 1, (int) get_query_var( 'paged' ) );
					$ns_is_rtl    = function_exists( 'is_rtl' ) && is_rtl();
					$ns_prev_icon = $ns_is_rtl ? '→' : '←';
					$ns_next_icon = $ns_is_rtl ? '←' : '→';
					?>
					<nav class="ns-pagination" aria-label="<?php esc_attr_e( 'Search pagination', 'neora-studio' ); ?>">
						<?php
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
					<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'NO MATCHES', 'neora-studio' ); ?></p>
					<h2 class="ns-heading"><?php esc_html_e( 'No matching results found.', 'neora-studio' ); ?></h2>
					<p class="ns-section-heading__copy">
						<?php esc_html_e( 'Try another keyword or explore our Services, Selected Work, and Insights.', 'neora-studio' ); ?>
					</p>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
get_footer();
