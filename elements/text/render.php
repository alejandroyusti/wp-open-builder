<?php
/**
 * Text.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

echo '<div' . $el->attrs() . $el->editable( 'text' ) . '>' . wp_kses_post( $a['text'] ) . '</div>';
