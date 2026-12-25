<?php
/**
 * Post content.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$html = \WPOpenBuilder\Site\Templates::entry_content( $el->editing() );
echo '' === $html ? '' : '<div' . $el->attrs() . '>' . $html . '</div>';
