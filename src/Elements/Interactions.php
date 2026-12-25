<?php
/**
 * What an element does when someone uses it.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

/**
 * A closed list of actions, so nobody can write code through here. assets/interactions.js runs them.
 */
final class Interactions {

	public const TRIGGERS = array( 'click', 'hover', 'enter', 'load', 'exit' );
	public const ACTIONS  = array( 'show', 'hide', 'toggle', 'add-class', 'remove-class', 'toggle-class', 'scroll-to', 'open-popup', 'close-popup' );

	/**
	 * Cleans the list.
	 *
	 * @param array $value Interactions.
	 */
	public static function clean( array $value ): array {
		$out = array();
		foreach ( array_slice( array_values( $value ), 0, 20 ) as $item ) {
			if ( ! is_array( $item ) || ! in_array( $item['on'] ?? '', self::TRIGGERS, true ) || ! in_array( $item['do'] ?? '', self::ACTIONS, true ) ) {
				continue;
			}
			$out[] = array_filter(
				array(
					'on'     => $item['on'],
					'do'     => $item['do'],
					'target' => sanitize_key( (string) ( $item['target'] ?? '' ) ),
					'class'  => sanitize_html_class( (string) ( $item['class'] ?? '' ) ),
					'delay'  => min( 60000, absint( $item['delay'] ?? 0 ) ),
				)
			);
		}
		return $out;
	}
}
