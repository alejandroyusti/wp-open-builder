<?php
/**
 * Which document uses which shared piece.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Document;

use WPOpenBuilder\Install;

/**
 * Lets a change in a class or component refresh only the pages that use it.
 */
final class Usage {

	/**
	 * Everything a document uses.
	 *
	 * @param array $nodes Nodes.
	 * @return array<string, string[]> References by kind.
	 */
	public static function of( array $nodes ): array {
		$uses = array(
			'element'   => array(),
			'class'     => array(),
			'component' => array(),
			'variable'  => array(),
		);
		foreach ( Tree::index( $nodes ) as $item ) {
			$node              = $item['node'];
			$uses['element'][] = $node['type'];
			$uses['class']     = array_merge( $uses['class'], $node['attrs']['classes'] ?? array() );
			if ( 'wob/component' === $node['type'] && ! empty( $node['attrs']['ref'] ) ) {
				$uses['component'][] = $node['attrs']['ref'];
			}
			$styles = wp_json_encode( array_intersect_key( $node['attrs'], array_flip( array( 'styles', 'parts', 'css' ) ) ) );
			if ( preg_match_all( '/var\(\s*--wob-([a-z0-9-]+)/', (string) $styles, $found ) ) {
				$uses['variable'] = array_merge( $uses['variable'], $found[1] );
			}
		}
		return array_map( static fn( array $refs ): array => array_values( array_unique( $refs ) ), $uses );
	}

	/**
	 * Updates the record of one document.
	 *
	 * @param int   $id    Document id.
	 * @param array $nodes Nodes.
	 */
	public static function refresh( int $id, array $nodes ): void {
		global $wpdb;
		self::forget( $id );
		foreach ( self::of( $nodes ) as $kind => $refs ) {
			foreach ( $refs as $ref ) {
				$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					Install::table( 'usage' ),
					array(
						'doc_id' => $id,
						'kind'   => $kind,
						'ref'    => substr( $ref, 0, 100 ),
					)
				);
			}
		}
	}

	/**
	 * Removes a document from the record.
	 *
	 * @param int $id Document id.
	 */
	public static function forget( int $id ): void {
		global $wpdb;
		$wpdb->delete( Install::table( 'usage' ), array( 'doc_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Documents that use something.
	 *
	 * @param string $kind Kind.
	 * @param string $ref  Reference.
	 * @return int[]
	 */
	public static function documents( string $kind, string $ref ): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT doc_id FROM %i WHERE kind = %s AND ref = %s', Install::table( 'usage' ), $kind, $ref ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
	}
}
