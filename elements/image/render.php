<?php
/**
 * Image.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$linked  = ! empty( $a['link']['url'] );
$wrapped = $linked || $a['lightbox'] || '' !== $a['caption'];
$image   = $el->image( $a['image'] ?? array(), $wrapped ? array() : $el->attr_list() );
if ( '' === $image || ! $wrapped ) {
	echo $image;
	return;
}
if ( $linked ) {
	$image = '<a' . $el::write( $el->link( $a['link'] ) ) . '>' . $image . '</a>';
} elseif ( $a['lightbox'] ) {
	$image = $el->zoom( $image, $a['image'] );
}
echo '<figure' . $el->attrs() . '>' . $image;
if ( '' !== $a['caption'] ) {
	echo '<figcaption' . $el->editable( 'caption' ) . '>' . $el->rich( 'caption' ) . '</figcaption>';
}
echo '</figure>';
