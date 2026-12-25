<?php
/**
 * Component.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$component = \WPOpenBuilder\Document\Store::by_ref( 'wob_component', $a['ref'] );
$html      = $component ? \WPOpenBuilder\Site\Frontend::component( $component, (array) ( $a['overrides'] ?? array() ), $el->fallback() ) : '';
echo '' === $html ? '' : '<div' . $el->attrs() . '>' . $html . '</div>';
