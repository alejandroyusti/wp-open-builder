<?php
/**
 * Carousel.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$tools = '';
if ( $a['arrows'] ) {
	$tools .= '<button type="button" class="wob-arrow" data-move="-1" aria-label="' . esc_attr__( 'Previous', 'wp-open-builder' ) . '">' . $el->icon( 'chevron-left' ) . '</button>';
}
if ( $a['dots'] ) {
	$tools .= '<span class="wob-dots">';
	foreach ( $el->nodes as $i => $node ) {
		/* translators: %d: number of the slide. */
		$tools .= '<button type="button" class="wob-dot" aria-label="' . esc_attr( sprintf( __( 'Go to slide %d', 'wp-open-builder' ), $i + 1 ) ) . '"' . ( 0 === $i ? ' aria-current="true"' : '' ) . '></button>';
	}
	$tools .= '</span>';
}
if ( $a['arrows'] ) {
	$tools .= '<button type="button" class="wob-arrow" data-move="1" aria-label="' . esc_attr__( 'Next', 'wp-open-builder' ) . '">' . $el->icon( 'chevron-right' ) . '</button>';
}
echo '<div' . $el->attrs(
	array(
		'role'                 => 'region',
		'aria-roledescription' => 'carousel',
		'aria-label'           => $a['attributes']['aria-label'] ?? __( 'Slides', 'wp-open-builder' ),
		'data-autoplay'        => $a['autoplay'] ? (string) $a['autoplay'] : null,
	)
) . '><div class="wob-track" tabindex="0">' . $el->children() . '</div>' . ( '' === $tools ? '' : '<div class="wob-carousel-tools">' . $tools . '</div>' ) . '</div>';
