<?php
/** Neora Studio — philosophy / differentiator item. */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }
$number = (string) ( $neora_args['number'] ?? '01' );
$title = (string) ( $neora_args['title'] ?? '' );
$copy = (string) ( $neora_args['copy'] ?? '' );
?>
<article class="ns-feature-item"><span class="ns-feature-item__number"><?php echo esc_html( $number ); ?></span><div><h3><?php echo esc_html( $title ); ?></h3><p><?php echo esc_html( $copy ); ?></p></div><span class="ns-feature-item__mark" aria-hidden="true">✳</span></article>
