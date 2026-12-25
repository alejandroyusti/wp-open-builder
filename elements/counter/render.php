<?php
/**
 * Counter.
 *
 * @package WPOpenBuilder
 *
 * @var \WPOpenBuilder\Elements\Element $el
 * @var array $a
 */

$decimals = strlen( (string) strrchr( (string) $a['number'], '.' ) );
echo '<div' . $el->attrs() . '>' . $el->text( 'before' ) . '<span data-number="' . esc_attr( (string) $a['number'] ) . '">' . esc_html( number_format_i18n( (float) $a['number'], $decimals ? $decimals - 1 : 0 ) ) . '</span>' . $el->text( 'after' ) . '</div>';
