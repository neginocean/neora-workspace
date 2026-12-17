<?php
/**
 * Neora Studio — Editorial Customer Reviews Summary, Carousel & Native Composer.
 *
 * Displays live WooCommerce product ratings, reviewer avatars, review quotes,
 * and a toggleable native WooCommerce review submission form (zero mock reviews).
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$product_id      = (int) ( $neora_args['product_id'] ?? 0 );
$product_title   = (string) ( $neora_args['product_title'] ?? '' );
$ratings_enabled = ! empty( $neora_args['ratings_enabled'] );
$reviews_allowed = ! empty( $neora_args['reviews_allowed'] );
$average_rating  = (float) ( $neora_args['average_rating'] ?? 0.0 );
$review_count    = (int) ( $neora_args['review_count'] ?? 0 );
$reviews         = is_array( $neora_args['reviews'] ?? null ) ? $neora_args['reviews'] : [];

if ( ! $ratings_enabled && ! $reviews_allowed && empty( $reviews ) ) {
	return;
}

$has_reviews = ! empty( $reviews );
$filled_avg  = (int) round( $average_rating );
?>
<section id="ns-product-reviews" class="ns-section ns-product-reviews" aria-labelledby="ns-product-reviews-heading" data-neora-reviews="1">
	<div class="ns-container">
		<h2 id="ns-product-reviews-heading" class="ns-sr-only"><?php esc_html_e( 'Customer Reviews', 'neora-studio' ); ?></h2>

		<div class="ns-reviews-strip ns-glass-panel">
			<div class="ns-reviews-strip__score">
				<?php if ( $has_reviews && count( $reviews ) > 1 ) : ?>
					<div class="ns-reviews-strip__nav">
						<button
							type="button"
							class="ns-circle-nav"
							data-neora-review-prev="1"
							aria-label="<?php esc_attr_e( 'Previous review', 'neora-studio' ); ?>"
						>
							<span class="ns-dir-arrow" aria-hidden="true">←</span>
						</button>
						<button
							type="button"
							class="ns-circle-nav"
							data-neora-review-next="1"
							aria-label="<?php esc_attr_e( 'Next review', 'neora-studio' ); ?>"
						>
							<span class="ns-dir-arrow" aria-hidden="true">→</span>
						</button>
					</div>
				<?php endif; ?>

				<div class="ns-reviews-strip__metric">
					<strong class="ns-reviews-strip__avg">
						<?php echo esc_html( $review_count > 0 ? number_format_i18n( $average_rating, 1 ) : '0.0' ); ?>
					</strong>
					<div class="ns-rating-stars" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: average star rating. */ __( 'Average rating %s out of 5', 'neora-studio' ), number_format_i18n( $average_rating, 1 ) ) ); ?>">
						<?php for ( $star = 1; $star <= 5; $star++ ) : ?>
							<span class="ns-rating-star<?php echo $star <= $filled_avg ? ' is-filled' : ''; ?>" aria-hidden="true">★</span>
						<?php endfor; ?>
					</div>
				</div>
			</div>

			<div class="ns-reviews-strip__avatars">
				<?php if ( $has_reviews ) : ?>
					<div class="ns-avatar-stack" role="group" aria-label="<?php esc_attr_e( 'Recent reviewers', 'neora-studio' ); ?>">
						<?php foreach ( array_slice( $reviews, 0, 5 ) as $idx => $rev ) : ?>
							<button
								type="button"
								class="ns-avatar-stack__btn<?php echo 0 === $idx ? ' is-active' : ''; ?>"
								data-neora-review-dot="<?php echo esc_attr( (string) $idx ); ?>"
								aria-pressed="<?php echo 0 === $idx ? 'true' : 'false'; ?>"
								aria-label="<?php echo esc_attr( (string) ( $rev['author'] ?? '' ) ); ?>"
							>
								<?php if ( ! empty( $rev['avatar_url'] ) ) : ?>
									<img src="<?php echo esc_url( (string) $rev['avatar_url'] ); ?>" alt="" loading="lazy" decoding="async" />
								<?php else : ?>
									<span class="ns-avatar-stack__initial" aria-hidden="true">
										<?php echo esc_html( function_exists( 'mb_substr' ) ? mb_substr( (string) $rev['author'], 0, 1 ) : substr( (string) $rev['author'], 0, 1 ) ); ?>
									</span>
								<?php endif; ?>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<p class="ns-reviews-strip__count">
					<?php
					if ( $review_count > 0 ) {
						echo esc_html(
							sprintf(
								/* translators: %d: total customer review count. */
								_n( '%d verified product review', '%d verified product reviews', $review_count, 'neora-studio' ),
								$review_count
							)
						);
					} else {
						esc_html_e( 'No customer reviews yet.', 'neora-studio' );
					}
					?>
				</p>

				<?php if ( $reviews_allowed ) : ?>
					<button
						type="button"
						class="ns-reviews-strip__compose-btn"
						data-neora-review-toggle="1"
						aria-expanded="false"
						aria-controls="ns-review-form-panel-<?php echo esc_attr( (string) $product_id ); ?>"
					>
						<?php esc_html_e( 'Write a Review', 'neora-studio' ); ?>
					</button>
				<?php endif; ?>
			</div>

			<div class="ns-reviews-strip__quotes">
				<?php if ( $has_reviews ) : ?>
					<?php foreach ( $reviews as $idx => $rev ) : ?>
						<blockquote
							class="ns-review-quote<?php echo 0 === $idx ? ' is-active' : ''; ?>"
							data-neora-review-slide="<?php echo esc_attr( (string) $idx ); ?>"
							<?php echo 0 === $idx ? '' : 'hidden'; ?>
						>
							<header class="ns-review-quote__head">
								<strong class="ns-review-quote__author"><?php echo esc_html( (string) ( $rev['author'] ?? '' ) ); ?></strong>
								<?php if ( ! empty( $rev['verified'] ) ) : ?>
									<span class="ns-review-quote__badge"><?php esc_html_e( 'Verified Owner', 'neora-studio' ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $rev['date'] ) ) : ?>
									<time class="ns-review-quote__date"><?php echo esc_html( (string) $rev['date'] ); ?></time>
								<?php endif; ?>
							</header>
							<p class="ns-review-quote__body"><?php echo esc_html( (string) ( $rev['content'] ?? '' ) ); ?></p>
						</blockquote>
					<?php endforeach; ?>
				<?php else : ?>
					<p class="ns-review-quote__empty">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: product title. */
								__( 'Be the first to share your experience with %s.', 'neora-studio' ),
								$product_title
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $reviews_allowed ) : ?>
			<div
				id="ns-review-form-panel-<?php echo esc_attr( (string) $product_id ); ?>"
				class="ns-review-composer ns-glass-panel"
				data-neora-review-panel="1"
				hidden
			>
				<?php
				if ( function_exists( 'comments_template' ) ) {
					comments_template();
				}
				?>
			</div>
		<?php endif; ?>
	</div>
</section>
