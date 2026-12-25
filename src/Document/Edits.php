<?php
/**
 * Small changes over a tree of elements.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Document;

use WPOpenBuilder\Ai\Translator;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Elements\Sanitizer;
use WPOpenBuilder\Styles\Compiler;
use WPOpenBuilder\Styles\Css;

/**
 * Pure functions: they receive nodes and return nodes. If one change fails, none is applied.
 */
final class Edits {

	/**
	 * Applies a list of changes.
	 *
	 * @param array $nodes   Nodes.
	 * @param array $changes Changes.
	 * @param bool  $strict  Whether the content is filtered as written by an AI.
	 * @param array $issues  Receives warnings.
	 * @param array $touched Receives the ids that were created or changed.
	 * @return array|\WP_Error
	 */
	public static function apply( array $nodes, array $changes, bool $strict, array &$issues = array(), array &$touched = array() ): array|\WP_Error {
		foreach ( array_values( $changes ) as $i => $change ) {
			$nodes = self::one( $nodes, $change, $strict, $issues, $touched );
			if ( is_wp_error( $nodes ) ) {
				$nodes->add_data( array( 'status' => 400, 'change' => $i ) );
				return new \WP_Error( $nodes->get_error_code(), sprintf( 'Change %d: %s', $i, $nodes->get_error_message() ), $nodes->get_error_data() );
			}
		}
		$touched = array_values( array_unique( $touched ) );
		return $nodes;
	}

	/**
	 * Applies one change.
	 *
	 * @param array $nodes   Nodes.
	 * @param array $change  Change.
	 * @param bool  $strict  Whether to filter as an AI.
	 * @param array $issues  Receives warnings.
	 * @param array $touched Receives ids.
	 * @return array|\WP_Error
	 */
	private static function one( array $nodes, array $change, bool $strict, array &$issues, array &$touched ): array|\WP_Error {
		$action = (string) ( $change['do'] ?? '' );
		$id     = (string) ( $change['id'] ?? '' );
		$node   = '' === $id ? null : Tree::find( $nodes, $id );
		if ( ! $node ) {
			if ( 'insert' !== $action ) {
				return new \WP_Error( 'element_not_found', "There is no element with id \"$id\"." );
			}
			$node = array( 'type' => '' );
		}

		switch ( $action ) {
			case 'insert':
				$new = self::incoming( $nodes, $change, $strict, $issues );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$touched = array_merge( $touched, array_map( 'strval', array_keys( Tree::index( $new ) ) ) );
				return self::insert( $nodes, $new, $change );

			case 'replace':
				$new = self::incoming( $nodes, $change, $strict, $issues );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$touched = array_merge( $touched, array_map( 'strval', array_keys( Tree::index( $new ) ) ) );
				$place   = Tree::index( $nodes )[ $id ];
				$nodes   = self::remove( $nodes, $id );
				return self::insert(
					$nodes,
					$new,
					array(
						'parent'   => $place['parent'],
						'position' => $place['position'],
					)
				);

			case 'set':
				if ( Tree::FOREIGN === $node['type'] ) {
					return new \WP_Error( 'foreign_element', 'This block belongs to another plugin. It can be moved, removed or replaced, not edited.' );
				}
				$given   = is_array( $change['attrs'] ?? null ) ? $change['attrs'] : array();
				$removed = array_keys( array_filter( $given, 'is_null' ) );
				$clean   = Sanitizer::attrs( $node['type'], array_filter( $given, static fn( $value ): bool => null !== $value ), $issues, $strict, $id );
				$touched[] = $id;
				return self::update( $nodes, $id, static fn( array $attrs ): array => array_diff_key( array_merge( $attrs, $clean ), array_flip( $removed ) ) );

			case 'style':
				$device = (string) ( $change['device'] ?? 'base' );
				$state  = (string) ( $change['state'] ?? 'default' );
				$part   = sanitize_key( (string) ( $change['part'] ?? '' ) );
				if ( ! in_array( $device, Compiler::DEVICES, true ) || ! isset( Compiler::STATES[ $state ] ) ) {
					return new \WP_Error( 'unknown_device_or_state', 'Devices: ' . implode( ', ', Compiler::DEVICES ) . '. States: ' . implode( ', ', array_keys( Compiler::STATES ) ) . '.' );
				}
				if ( '' !== $part && ! isset( Registry::get( $node['type'] )['wob']['parts'][ $part ] ) ) {
					return new \WP_Error( 'unknown_part', 'Parts of this element: ' . implode( ', ', array_keys( Registry::get( $node['type'] )['wob']['parts'] ?? array() ) ) . '.' );
				}
				$rules = array();
				foreach ( is_array( $change['rules'] ?? null ) ? $change['rules'] : array() as $property => $value ) {
					$clean = null === $value || '' === $value ? '' : ( Css::is_property( (string) $property ) ? Css::value( $value ) : null );
					if ( null === $clean ) {
						$issues[] = Sanitizer::issue( 'invalid_style', $id, "$property: " . ( is_scalar( $value ) ? $value : '' ) );
						continue;
					}
					$rules[ $property ] = $clean;
				}
				$touched[] = $id;
				return self::update(
					$nodes,
					$id,
					static function ( array $attrs ) use ( $device, $state, $part, $rules ): array {
						$styles = '' === $part ? ( $attrs['styles'] ?? array() ) : ( $attrs['parts'][ $part ] ?? array() );
						$merged = array_filter( array_merge( $styles[ $device ][ $state ] ?? array(), $rules ), static fn( string $value ): bool => '' !== $value );
						$styles[ $device ][ $state ] = $merged;
						if ( '' === $part ) {
							$attrs['styles'] = $styles;
						} else {
							$attrs['parts'][ $part ] = $styles;
						}
						return Tree::without_empty( $attrs );
					}
				);

			case 'class':
				$touched[] = $id;
				return self::update(
					$nodes,
					$id,
					static function ( array $attrs ) use ( $change ): array {
						$classes          = array_merge( $attrs['classes'] ?? array(), array_map( 'sanitize_key', (array) ( $change['add'] ?? array() ) ) );
						$attrs['classes'] = array_values( array_unique( array_diff( $classes, (array) ( $change['remove'] ?? array() ) ) ) );
						return $attrs;
					}
				);

			case 'move':
				if ( '' !== (string) ( $change['parent'] ?? '' ) && Tree::find( array( $node ), (string) $change['parent'] ) ) {
					return new \WP_Error( 'invalid_move', 'An element cannot move inside itself.' );
				}
				$touched[] = $id;
				return self::insert( self::remove( $nodes, $id ), array( $node ), $change );

			case 'remove':
				return self::remove( $nodes, $id );

			case 'duplicate':
				$used    = array_fill_keys( array_keys( Tree::index( $nodes ) ), true );
				$copy    = Tree::with_ids( array( $node ), $used, true );
				$place   = Tree::index( $nodes )[ $id ];
				$touched = array_merge( $touched, array_map( 'strval', array_keys( Tree::index( $copy ) ) ) );
				return self::insert(
					$nodes,
					$copy,
					array(
						'parent'   => $place['parent'],
						'position' => $place['position'] + 1,
					)
				);
		}
		return new \WP_Error( 'unknown_change', 'Changes: insert, replace, set, style, class, move, remove, duplicate.' );
	}

	/**
	 * Elements that a change brings, as HTML or as nodes.
	 *
	 * @param array $nodes  Current nodes.
	 * @param array $change Change.
	 * @param bool  $strict Whether to filter as an AI.
	 * @param array $issues Receives warnings.
	 * @return array|\WP_Error
	 */
	private static function incoming( array $nodes, array $change, bool $strict, array &$issues ): array|\WP_Error {
		if ( isset( $change['html'] ) ) {
			$new = Translator::translate( (string) $change['html'], (string) ( $change['css'] ?? '' ), $issues );
		} else {
			$new = is_array( $change['elements'] ?? null ) ? $change['elements'] : array();
		}
		$new = Sanitizer::nodes( $new, $issues, $strict );
		if ( ! $new ) {
			return new \WP_Error( 'nothing_to_insert', 'Send "html" with "css", or "elements". Nothing valid was found.' );
		}
		$used = array_fill_keys( array_keys( Tree::index( $nodes ) ), true );
		return Tree::with_ids( $new, $used );
	}

	/**
	 * Puts nodes in a place.
	 *
	 * @param array $nodes Nodes.
	 * @param array $added Nodes to add.
	 * @param array $place Has parent and position, or before, or after.
	 * @return array|\WP_Error
	 */
	private static function insert( array $nodes, array $added, array $place ): array|\WP_Error {
		foreach ( array( 'before' => 0, 'after' => 1 ) as $side => $offset ) {
			if ( ! empty( $place[ $side ] ) ) {
				$sibling = Tree::index( $nodes )[ (string) $place[ $side ] ] ?? null;
				if ( ! $sibling ) {
					return new \WP_Error( 'element_not_found', 'There is no element with id "' . $place[ $side ] . '".' );
				}
				$place = array(
					'parent'   => $sibling['parent'],
					'position' => $sibling['position'] + $offset,
				);
				break;
			}
		}
		$parent   = (string) ( $place['parent'] ?? '' );
		$position = $place['position'] ?? null;
		if ( '' === $parent ) {
			array_splice( $nodes, self::position( $position, count( $nodes ) ), 0, $added );
			return $nodes;
		}
		$target = Tree::find( $nodes, $parent );
		if ( ! $target ) {
			return new \WP_Error( 'element_not_found', "There is no element with id \"$parent\"." );
		}
		if ( empty( Registry::get( $target['type'] )['wob']['container'] ) ) {
			return new \WP_Error( 'children_not_allowed', "The element \"$parent\" cannot have elements inside." );
		}
		return self::replace_children(
			$nodes,
			$parent,
			static function ( array $children ) use ( $added, $position ): array {
				array_splice( $children, self::position( $position, count( $children ) ), 0, $added );
				return $children;
			}
		);
	}

	/**
	 * A position inside the limits. Nothing or a negative number means at the end.
	 *
	 * @param mixed $position Position.
	 * @param int   $count    How many there are.
	 */
	private static function position( mixed $position, int $count ): int {
		return is_numeric( $position ) && $position >= 0 ? min( (int) $position, $count ) : $count;
	}

	/**
	 * Changes the attributes of one element.
	 *
	 * @param array    $nodes Nodes.
	 * @param string   $id    Id.
	 * @param \Closure $fn    Receives and returns attributes.
	 */
	private static function update( array $nodes, string $id, \Closure $fn ): array {
		return Tree::map(
			$nodes,
			static function ( array $node ) use ( $id, $fn ): array {
				if ( $node['id'] === $id ) {
					$node['attrs'] = $fn( $node['attrs'] );
				}
				return $node;
			}
		);
	}

	/**
	 * Changes the children of one element.
	 *
	 * @param array    $nodes Nodes.
	 * @param string   $id    Id.
	 * @param \Closure $fn    Receives and returns children.
	 */
	private static function replace_children( array $nodes, string $id, \Closure $fn ): array {
		return Tree::map(
			$nodes,
			static function ( array $node ) use ( $id, $fn ): array {
				if ( $node['id'] === $id ) {
					$node['children'] = $fn( $node['children'] );
				}
				return $node;
			}
		);
	}

	/**
	 * Removes an element.
	 *
	 * @param array  $nodes Nodes.
	 * @param string $id    Id.
	 */
	private static function remove( array $nodes, string $id ): array {
		return Tree::map( $nodes, static fn( array $node ): ?array => $node['id'] === $id ? null : $node );
	}
}
