<?php
/**
 * Rating.
 *
 * @package WobExample
 *
 * @var \WPOpenBuilder\Elements\Element $el Element.
 * @var array                           $a  Its attributes, already checked against block.json.
 */

defined( 'ABSPATH' ) || exit;

$stars = min( 5, max( 0, (int) $a['stars'] ) );
/* translators: %d: number of stars. */
$label = sprintf( __( '%d out of 5 stars', 'wob-example' ), $stars );

// attrs() puts the classes, the id and the attributes that the person chose. editable() lets them write on the page.
echo '<div' . $el->attrs() . '><span class="example-stars" role="img" aria-label="' . esc_attr( $label ) . '">'
	. esc_html( str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) )
	. '</span> <span' . $el->editable( 'text' ) . '>' . $el->text( 'text' ) . '</span></div>';
