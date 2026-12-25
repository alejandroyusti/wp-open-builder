<?php
/**
 * Accordion item.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

echo '<details' . $el->attrs(
	array(
		'open' => $a['open'] || $el->editing(),
		'name' => $el->editing() || '' === $el->context( 'accordion' ) ? null : 'wob-' . $el->context( 'accordion' ),
	)
) . '><summary><span' . $el->editable( 'title' ) . '>' . $el->rich( 'title' ) . '</span>' . $el->icon( 'chevron-down' ) . '</summary><div class="wob-answer">' . $el->children() . '</div></details>';
