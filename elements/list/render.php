<?php
/**
 * List.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$items = '';
$icons = false;
foreach ( $a['items'] ?? array() as $i => $item ) {
	$icon   = $a['ordered'] ? '' : $el->icon( $item['icon'] ?? $a['icon'] );
	$icons  = $icons || '' !== $icon;
	$text   = '<span' . $el->editable( "items.$i.text" ) . '>' . $el->rich_text( $item['text'] ?? '' ) . '</span>';
	$items .= '<li>' . $icon . ( empty( $item['link']['url'] ) ? $text : '<a' . $el::write( $el->link( $item['link'] ) ) . '>' . $text . '</a>' ) . '</li>';
}
$tag = $a['ordered'] ? 'ol' : 'ul';
echo '' === $items ? '' : "<$tag" . $el->attrs( array( 'class' => $icons || $a['ordered'] ? '' : 'is-plain' ) ) . '>' . $items . "</$tag>";
