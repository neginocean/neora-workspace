<?php
/**
 * Neora Studio — Portfolio Project Card Component.
 *
 * Uses Neora Core portfolio cover-image metadata (`cover_id` / `cover_fit`),
 * maintains consistent ratios, and links cleanly to the project detail page.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$title      = (string) ( $neora_args['title'] ?? __( 'Project', 'neora-studio' ) );
$category   = (string) ( $neora_args['category'] ?? __( 'Digital experience', 'neora-studio' ) );
$number     = (string) ( $neora_args['number'] ?? '01' );
$style      = sanitize_html_class( (string) ( $neora_args['visual'] ?? 'aurora' ) );
$href       = (string) ( $neora_args['href'] ?? '#work' );
$filter_key = sanitize_key( (string) ( $neora_args['filter_key'] ?? '' ) );
$cover_id   = (int) ( $neora_args['cover_id'] ?? 0 );
$image_url  = (string) ( $neora_args['image_url'] ?? '' );
$cover_fit  = sanitize_key( (string) ( $neora_args['cover_fit'] ?? 'auto' ) );
if ( ! in_array( $cover_fit, [ 'auto', 'cover', 'contain' ], true ) ) {
	$cover_fit = 'auto';
}
$year      = (string) ( $neora_args['year'] ?? '' );
$is_study  = ! empty( $neora_args['is_study'] );
$has_media = $cover_id > 0 || '' !== $image_url;

$data_attr = '' !== $filter_key ? ' data-ns-project-card="1" data-category="' . esc_attr( $filter_key ) . '"' : '';

$visual_classes = [
	'ns-project__visual',
	'ns-project__visual--' . ( '' !== $style ? $style : 'aurora' ),
];
if ( $has_media ) {
	$visual_classes[] = 'ns-project__visual--media';
	$visual_classes[] = 'ns-media-fit';
	$visual_classes[] = 'ns-media-fit--' . $cover_fit;
} elseif ( ! $is_study ) {
	$visual_classes[] = 'ns-project__visual--editorial';
}
?>
<a class="ns-project" href="<?php echo esc_url( $href ); ?>"<?php echo $data_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above when present. ?>>
	<div class="<?php echo esc_attr( implode( ' ', $visual_classes ) ); ?>">
		<span class="ns-project__number">
			<?php
			echo esc_html(
				'' !== $year
					? sprintf( '%s / %s', $number, $year )
					: sprintf(
						/* translators: %s: project index number. */
						__( '%s / SELECTED WORK', 'neora-studio' ),
						$number
					)
			);
			?>
		</span>

		<?php if ( $cover_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
			<?php
			echo wp_get_attachment_image(
				$cover_id,
				'large',
				false,
				[
					'class'    => 'ns-project__img',
					'loading'  => 'lazy',
					'decoding' => 'async',
					'sizes'    => '(max-width: 640px) 100vw, (max-width: 1120px) 50vw, 42vw',
					'alt'      => $title,
				]
			);
			?>
		<?php elseif ( '' !== $image_url ) : ?>
			<img class="ns-project__img" src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" decoding="async" />
		<?php elseif ( $is_study ) : ?>
			<div class="ns-project-art" aria-hidden="true">
				<?php if ( 'atelier' === $style ) : ?>
					<div class="ns-art-atelier"><span><?php esc_html_e( 'ATELIER', 'neora-studio' ); ?></span><i></i><b><?php echo wp_kses( __( 'Objects<br>of meaning.', 'neora-studio' ), [ 'br' => [] ] ); ?></b></div>
				<?php elseif ( 'commerce' === $style ) : ?>
					<div class="ns-art-commerce"><span><?php esc_html_e( 'FORM / FUNCTION', 'neora-studio' ); ?></span><b><?php echo wp_kses( __( 'Less,<br>but better.', 'neora-studio' ), [ 'br' => [] ] ); ?></b><i></i><small><?php esc_html_e( 'COLLECTION 01', 'neora-studio' ); ?>&nbsp; <span class="ns-dir-arrow" aria-hidden="true">↗</span></small></div>
				<?php else : ?>
					<div class="ns-art-aurora"><i></i><b><?php echo wp_kses( __( 'Beyond<br>the ordinary.', 'neora-studio' ), [ 'br' => [] ] ); ?></b><span><?php esc_html_e( 'AN IMMERSIVE DIGITAL WORLD', 'neora-studio' ); ?></span></div>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<div class="ns-project-monogram" aria-hidden="true">
				<span class="ns-project-monogram__cat"><?php echo esc_html( $category ); ?></span>
				<strong class="ns-project-monogram__title"><?php echo esc_html( $title ); ?></strong>
			</div>
		<?php endif; ?>

		<span class="ns-project__arrow" aria-hidden="true">↗</span>
	</div>
	<div class="ns-project__meta">
		<div>
			<h3><?php echo esc_html( $title ); ?></h3>
			<p><?php echo esc_html( $category ); ?></p>
		</div>
		<span class="ns-project__view"><?php esc_html_e( 'VIEW PROJECT', 'neora-studio' ); ?>&nbsp; <span class="ns-dir-arrow" aria-hidden="true">↗</span></span>
	</div>
</a>
