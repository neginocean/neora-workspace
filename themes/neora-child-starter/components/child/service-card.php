<?php
/** Neora Studio — service card. */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }
$number = (string) ( $neora_args['number'] ?? '01' );
$title = (string) ( $neora_args['title'] ?? '' );
$copy = (string) ( $neora_args['copy'] ?? '' );
$items = is_array( $neora_args['items'] ?? null ) ? $neora_args['items'] : [];
?>
<article class="ns-service">
  <div class="ns-service__top"><span><?php echo esc_html( $number ); ?></span><span aria-hidden="true">↗</span></div>
  <h3><?php echo esc_html( $title ); ?></h3>
  <p><?php echo esc_html( $copy ); ?></p>
  <?php if ( $items ) : ?><ul><?php foreach ( $items as $item ) : ?><li><?php echo esc_html( (string) $item ); ?></li><?php endforeach; ?></ul><?php endif; ?>
</article>
