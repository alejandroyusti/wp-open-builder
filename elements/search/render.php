<?php
/**
 * Search.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$placeholder = '' === $a['placeholder'] ? __( 'Search', 'wp-open-builder' ) : $a['placeholder'];
echo '<form' . $el->attrs(
	array(
		'role'   => 'search',
		'method' => 'get',
		'action' => home_url( '/' ),
	)
) . '><input type="search" name="s" value="' . esc_attr( get_search_query( false ) ) . '" placeholder="' . esc_attr( $placeholder ) . '" aria-label="' . esc_attr( $placeholder ) . '">'
	. ( '' === $a['type'] ? '' : '<input type="hidden" name="post_type" value="' . esc_attr( $a['type'] ) . '">' )
	. '<button aria-label="' . esc_attr__( 'Search', 'wp-open-builder' ) . '">' . ( '' === $a['button'] ? $el->icon( 'search' ) : $el->text( 'button' ) ) . '</button></form>';
