<?php
/**
 * Container.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$tag      = in_array( $a['tag'], array( 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'ul', 'ol', 'li', 'figure', 'blockquote' ), true ) ? $a['tag'] : 'div';
$children = $el->children();
$extra    = array();
if ( ! empty( $a['link']['url'] ) && ! str_contains( $children, '<a ' ) ) {
	$tag   = 'a';
	$extra = $el->link( $a['link'] );
}
echo "<$tag" . $el->attrs( $extra ) . '>' . $children . "</$tag>";
