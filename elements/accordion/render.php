<?php
/**
 * Accordion.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$children = $el->children( array( 'accordion' => $a['single'] ? $el->id : '' ) );
if ( $a['faq'] && ! $el->editing() ) {
	$questions = array();
	foreach ( $el->nodes as $node ) {
		$questions[] = array(
			'@type'          => 'Question',
			'name'           => wp_strip_all_tags( $node['attrs']['title'] ?? '' ),
			'acceptedAnswer' => array(
				'@type' => 'Answer',
				'text'  => wp_strip_all_tags( $el->draw( $node['children'] ) ),
			),
		);
	}
	$children .= $el->json_ld(
		array(
			'@type'      => 'FAQPage',
			'mainEntity' => $questions,
		)
	);
}
echo '<div' . $el->attrs() . '>' . $children . '</div>';
