<?php
/**
 * Button.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$link  = ! empty( $a['link']['url'] );
$tag   = $link ? 'a' : 'button';
$icon  = '' === $a['icon'] ? '' : $el->icon( $a['icon'] );
$label = '<span' . $el->editable( 'text' ) . '>' . $el->rich( 'text' ) . '</span>';
echo "<$tag" . $el->attrs( ( $link ? $el->link( $a['link'] ) : array( 'type' => 'button' ) ) + array( 'class' => $a['plain'] ? 'is-plain' : '' ) ) . '>'
	. ( $a['iconAfter'] ? $label . $icon : $icon . $label ) . "</$tag>";
