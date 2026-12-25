<?php
/**
 * Progress.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$value = min( 100, max( 0, (int) $a['value'] ) );
echo '<div' . $el->attrs() . '><span><span' . $el->editable( 'label' ) . '>' . $el->text( 'label' ) . '</span><span>' . (int) $value . '%</span></span>'
	. '<div class="wob-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $value . '" aria-label="' . esc_attr( $a['label'] ) . '"><i style="width:' . (int) $value . '%"></i></div></div>';
