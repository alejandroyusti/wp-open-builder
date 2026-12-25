<?php
/**
 * Breadcrumbs.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$items = \WPOpenBuilder\Site\Navigation::trail( '' === $a['home'] ? __( 'Home', 'wp-open-builder' ) : $a['home'] );
$html  = '';
$data  = array();
foreach ( $items as $i => $item ) {
	$last   = count( $items ) - 1 === $i;
	$html  .= '<li>' . ( $last ? '<span aria-current="page">' . esc_html( $item[0] ) . '</span>' : '<a href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . '</a>' ) . '</li>';
	$data[] = array(
		'@type'    => 'ListItem',
		'position' => $i + 1,
		'name'     => $item[0],
	) + ( $last ? array() : array( 'item' => $item[1] ) );
}
echo '<nav' . $el->attrs( array( 'aria-label' => __( 'Breadcrumbs', 'wp-open-builder' ) ) ) . '><ol>' . $html . '</ol>' . $el->json_ld(
	array(
		'@type'           => 'BreadcrumbList',
		'itemListElement' => $data,
	)
) . '</nav>';
