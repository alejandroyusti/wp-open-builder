<?php
/**
 * Tab.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

echo '<div' . $el->attrs(
	array(
		'id'              => 'panel-' . $el->id,
		'role'            => 'tabpanel',
		'aria-labelledby' => 'tab-' . $el->id,
		'tabindex'        => '0',
		'hidden'          => $el->context( 'hidden' ) ? 'until-found' : null,
	)
) . '>' . $el->children( array( 'hidden' => false ) ) . '</div>';
