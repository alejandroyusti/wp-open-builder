<?php
/**
 * Icon.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$linked = ! empty( $a['link']['url'] );
$tag    = $linked ? 'a' : 'span';
$icon   = $el->icon( $a['icon'], $a['label'] );
echo '' === $icon ? '' : "<$tag" . $el->attrs( $linked ? $el->link( $a['link'] ) : array() ) . '>' . $icon . "</$tag>";
