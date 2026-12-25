<?php
/**
 * Heading.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$level = (int) $a['level'];
$tag   = $level >= 1 && $level <= 6 ? "h$level" : 'p';
if ( ! empty( $a['link']['url'] ) ) {
	echo "<$tag" . $el->attrs() . '><a' . $el::write( $el->link( $a['link'] ) ) . $el->editable( 'text' ) . '>' . $el->rich( 'text' ) . "</a></$tag>";
} else {
	echo "<$tag" . $el->attrs() . $el->editable( 'text' ) . '>' . $el->rich( 'text' ) . "</$tag>";
}
