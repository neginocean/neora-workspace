<?php
/**
 * Neora Studio — subpage editorial header.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$eyebrow    = (string) ( $neora_args['eyebrow'] ?? '' );
$title      = (string) ( $neora_args['title'] ?? '' );
$copy       = (string) ( $neora_args['copy'] ?? '' );
$back_label = (string) ( $neora_args['back_label'] ?? '' );
$back_href  = (string) ( $neora_args['back_href'] ?? '' );
$meta_label = (string) ( $neora_args['meta_label'] ?? '' );
?>
<header class="ns-page-hero">
	<div class="ns-hero__grid ns-page-hero__grid" aria-hidden="true"></div>
	<div class="ns-page-hero__glow" aria-hidden="true"></div>
	<div class="ns-container ns-page-hero__inner">
		<?php if ( '' !== $back_label && '' !== $back_href ) : ?>
			<a class="ns-back-link" href="<?php echo esc_url( $back_href ); ?>">
				<span aria-hidden="true">←</span>
				<span><?php echo esc_html( $back_label ); ?></span>
			</a>
		<?php endif; ?>

		<?php if ( '' !== $eyebrow ) : ?>
			<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php echo esc_html( $eyebrow ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $title ) : ?>
			<h1 class="ns-page-hero__title ns-display"><?php echo wp_kses( $title, [ 'em' => [], 'br' => [] ] ); ?></h1>
		<?php endif; ?>

		<?php if ( '' !== $copy || '' !== $meta_label ) : ?>
			<div class="ns-page-hero__row">
				<?php if ( '' !== $copy ) : ?>
					<p class="ns-page-hero__copy"><?php echo esc_html( $copy ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $meta_label ) : ?>
					<span class="ns-page-hero__meta"><?php echo esc_html( $meta_label ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</header>
