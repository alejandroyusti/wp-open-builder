<?php
/**
 * Converts documents from older formats.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Document;

/**
 * Each step receives the nodes of one version and returns those of the next.
 */
final class Migrations {

	/**
	 * Steps by the version they start from.
	 *
	 * @return array<int, callable(array): array>
	 */
	private static function steps(): array {
		$steps = array(
			// Version 0 is only used by the tests: it kept the text of the button in "label".
			0 => static fn( array $nodes ): array => Tree::map(
				$nodes,
				static function ( array $node ): array {
					if ( 'wob/button' === $node['type'] && isset( $node['attrs']['label'] ) && ! isset( $node['attrs']['text'] ) ) {
						$node['attrs']['text'] = $node['attrs']['label'];
						unset( $node['attrs']['label'] );
					}
					return $node;
				}
			),
		);
		/**
		 * Adds conversions, for elements of other plugins.
		 *
		 * @param array $steps Functions by the version they start from.
		 */
		return (array) apply_filters( 'wob_migrations', $steps ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Runs the steps that are missing.
	 *
	 * @param array $nodes Nodes.
	 * @param int   $from  Version of the nodes.
	 */
	public static function run( array $nodes, int $from ): array {
		$steps = self::steps();
		for ( $version = $from; $version < Store::FORMAT; $version++ ) {
			if ( isset( $steps[ $version ] ) ) {
				$nodes = $steps[ $version ]( $nodes );
			}
		}
		return $nodes;
	}
}
