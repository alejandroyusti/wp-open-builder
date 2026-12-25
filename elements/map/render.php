<?php
/**
 * Map.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

if ( '' === $a['address'] ) {
	return;
}
$url = add_query_arg(
	array(
		'q'      => rawurlencode( $a['address'] ),
		'z'      => (int) $a['zoom'],
		'output' => 'embed',
	),
	'https://www.google.com/maps'
);
if ( ! $a['ask'] && ! $el->editing() ) {
	echo '<iframe' . $el->attrs(
		array(
			'src'     => $url,
			'title'   => $a['address'],
			'loading' => 'lazy',
		)
	) . '></iframe>';
	return;
}
$el->script( 'embed' );
echo '<a' . $el->attrs(
	array(
		'href'           => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $a['address'] ),
		'data-wob-embed' => $url,
	)
) . '><span>' . $el->icon( 'map-pin' ) . esc_html( $a['address'] ) . '<br><small>' . esc_html__( 'Show the map. It connects to Google.', 'wp-open-builder' ) . '</small></span></a>';
