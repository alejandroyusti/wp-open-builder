<?php
/**
 * Gallery.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$items = '';
foreach ( $a['images'] ?? array() as $image ) {
	$html   = $el->image( $image );
	$items .= '' === $html ? '' : '<li>' . ( $a['lightbox'] ? $el->zoom( $html, $image ) : $html ) . '</li>';
}
echo '' === $items ? '' : '<ul' . $el->attrs( array( 'style' => '1/1' === $a['ratio'] ? null : '--wob-ratio:' . $a['ratio'] ) ) . '>' . $items . '</ul>';
