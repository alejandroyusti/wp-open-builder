<?php
/**
 * Shortcode.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$html = do_shortcode( shortcode_unautop( wp_kses_post( $a['code'] ) ) );
echo '' === trim( $html ) ? '' : '<div' . $el->attrs() . '>' . $html . '</div>';
