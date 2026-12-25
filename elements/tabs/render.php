<?php
/**
 * Tabs.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

if ( ! $el->nodes ) {
	return;
}
$tabs  = '';
$panel = '';
foreach ( $el->nodes as $i => $node ) {
	$tabs .= '<button' . $el::write(
		array(
			'type'          => 'button',
			'role'          => 'tab',
			'id'            => 'tab-' . $node['id'],
			'aria-controls' => 'panel-' . $node['id'],
			'aria-selected' => 0 === $i ? 'true' : 'false',
			'tabindex'      => 0 === $i ? null : '-1',
			'data-wob-show' => $el->editing() ? $node['id'] : null,
		)
	) . '>' . $el->icon( $node['attrs']['icon'] ?? '' ) . $el->rich_text( $node['attrs']['title'] ?? '' ) . '</button>';
	$panel .= $el->draw( array( $node ), array( 'hidden' => 0 !== $i ) );
}
echo '<div' . $el->attrs( array( 'class' => $a['vertical'] ? 'is-vertical' : '' ) ) . '><div role="tablist"' . ( $a['vertical'] ? ' aria-orientation="vertical"' : '' ) . '>' . $tabs . '</div>' . $panel . '</div>';
