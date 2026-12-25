<?php
/**
 * Html.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$html = $el->html( 'html' );
echo '' === trim( $html ) ? '' : '<div' . $el->attrs() . '>' . $html . '</div>';
