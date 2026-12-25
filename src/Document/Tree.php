<?php
/**
 * The tree of elements and how it becomes WordPress blocks.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Document;

use WPOpenBuilder\Elements\Registry;

/**
 * A node is: type, id, attrs and children. Blocks that are not ours are kept
 * byte for byte in a node of type "foreign".
 */
final class Tree {

	public const FOREIGN = 'foreign';

	/**
	 * Reads stored content.
	 *
	 * @param string $content Content with block comments.
	 * @return array List of nodes.
	 */
	public static function parse( string $content ): array {
		$scan  = new \WP_Block_Processor( $content );
		$root  = array( 'children' => array() );
		$stack = array( &$root );
		$seen  = array();
		// Position where the foreign content being skipped starts, and how deep it is.
		$raw_from  = null;
		$raw_depth = 0;
		$raw_name  = '';

		while ( $scan->next_token() ) {
			$span = $scan->get_span();
			if ( null === $span ) {
				continue;
			}
			$end = $span->start + $span->length;

			if ( null !== $raw_from ) {
				if ( ! $scan->is_html() ) {
					if ( $scan->opens_block() && 'void' !== $scan->get_delimiter_type() ) {
						++$raw_depth;
					} elseif ( 'closer' === $scan->get_delimiter_type() ) {
						--$raw_depth;
					}
				}
				if ( 0 === $raw_depth ) {
					self::append_foreign( $stack[ count( $stack ) - 1 ], substr( $content, $raw_from, $end - $raw_from ), $raw_name, $seen );
					$raw_from = null;
				}
				continue;
			}

			if ( $scan->is_html() ) {
				// Inside one of our elements this is the fallback, which is always rebuilt.
				if ( 1 === count( $stack ) && $scan->is_non_whitespace_html() ) {
					self::append_foreign( $stack[0], trim( substr( $content, $span->start, $span->length ) ), '', $seen );
				}
				continue;
			}

			$type = $scan->get_delimiter_type();
			if ( 'closer' === $type ) {
				if ( count( $stack ) > 1 ) {
					array_pop( $stack );
				}
				continue;
			}

			$name = (string) $scan->get_block_type();
			if ( ! Registry::has( $name ) ) {
				if ( 'void' === $type ) {
					self::append_foreign( $stack[ count( $stack ) - 1 ], substr( $content, $span->start, $span->length ), $name, $seen );
				} else {
					$raw_from  = $span->start;
					$raw_depth = 1;
					$raw_name  = $name;
				}
				continue;
			}

			$attrs = $scan->allocate_and_return_parsed_attributes() ?? array();
			$node  = array(
				'type'     => $name,
				'id'       => is_string( $attrs['id'] ?? null ) ? $attrs['id'] : '',
				'attrs'    => array_diff_key( $attrs, array( 'id' => 1 ) ),
				'children' => array(),
			);

			$parent               = &$stack[ count( $stack ) - 1 ];
			$parent['children'][] = $node;
			if ( 'void' !== $type ) {
				$stack[] = &$parent['children'][ count( $parent['children'] ) - 1 ];
			}
			unset( $parent );
		}
		if ( null !== $raw_from ) {
			self::append_foreign( $stack[ count( $stack ) - 1 ], substr( $content, $raw_from ), $raw_name, $seen );
		}
		unset( $stack );
		return $root['children'];
	}

	/**
	 * Adds content that is not ours without touching it.
	 *
	 * @param array  $parent_node Node that receives it.
	 * @param string $raw         Exact content.
	 * @param string $name        Block name, or empty for loose HTML.
	 * @param array  $seen        How many times each content has appeared, so ids stay stable and unique.
	 */
	private static function append_foreign( array &$parent_node, string $raw, string $name, array &$seen ): void {
		$hash                      = substr( md5( $raw ), 0, 8 );
		$seen[ $hash ]             = ( $seen[ $hash ] ?? 0 ) + 1;
		$parent_node['children'][] = array(
			'type'     => self::FOREIGN,
			'id'       => 'x' . $hash . ( $seen[ $hash ] > 1 ? '-' . $seen[ $hash ] : '' ),
			'attrs'    => array(
				'name' => $name,
				'raw'  => $raw,
			),
			'children' => array(),
		);
	}

	/**
	 * Writes the nodes as blocks with their readable fallback.
	 *
	 * @param array $nodes Nodes.
	 * @return string
	 */
	public static function serialize( array $nodes, bool $hidden = false ): string {
		$out = array();
		foreach ( $nodes as $node ) {
			if ( self::FOREIGN === $node['type'] ) {
				$out[] = $node['attrs']['raw'];
				continue;
			}
			$name  = $node['type'];
			$attrs = array( 'id' => $node['id'] ) + self::without_empty( $node['attrs'] );
			$json  = serialize_block_attributes( $attrs );
			// What only some people can see is not left written for everyone, and neither is what it has inside.
			$some  = $hidden || ! empty( $node['attrs']['conditions'] );
			$inner = self::serialize( $node['children'], $some );
			$inner = $some ? $inner : Fallback::wrap( $node, $inner );
			$out[] = '' === $inner
				? "<!-- wp:$name $json /-->"
				: "<!-- wp:$name $json -->\n$inner\n<!-- /wp:$name -->";
		}
		return implode( "\n\n", $out );
	}

	/**
	 * HTML that anyone can read, without what only some people see nor the data of the blocks.
	 *
	 * @param string $content Stored content.
	 */
	public static function readable( string $content ): string {
		if ( str_contains( $content, '"conditions"' ) ) {
			$content = self::serialize( self::map( self::parse( $content ), static fn( array $node ): ?array => empty( $node['attrs']['conditions'] ) ? $node : null ) );
		}
		return (string) preg_replace( '/<!--.*?-->/s', ' ', $content );
	}

	/**
	 * Drops empty objects and lists: PHP and JavaScript do not tell them apart.
	 *
	 * @param array $attrs Attributes.
	 * @return array
	 */
	public static function without_empty( array $attrs ): array {
		foreach ( $attrs as $key => $value ) {
			if ( is_array( $value ) && ! array_is_list( $value ) ) {
				$value = self::without_empty( $value );
			}
			if ( array() === $value || null === $value ) {
				unset( $attrs[ $key ] );
			} else {
				$attrs[ $key ] = $value;
			}
		}
		return $attrs;
	}

	/**
	 * Applies a function to every node, children first. Returning null removes the node.
	 *
	 * @param array    $nodes Nodes.
	 * @param callable $fn    Receives a node and returns a node or null.
	 * @return array
	 */
	public static function map( array $nodes, callable $fn ): array {
		$out = array();
		foreach ( $nodes as $node ) {
			$node['children'] = self::map( $node['children'], $fn );
			$node             = $fn( $node );
			if ( null !== $node ) {
				$out[] = $node;
			}
		}
		return $out;
	}

	/**
	 * All the nodes in reading order, indexed by id.
	 *
	 * @param array  $nodes  Nodes.
	 * @param string $parent_id Id of the parent.
	 * @return array Each item has the node, its parent id and its position.
	 */
	public static function index( array $nodes, string $parent_id = '' ): array {
		$out = array();
		foreach ( $nodes as $position => $node ) {
			$out[ $node['id'] ] = array(
				'node'     => $node,
				'parent'   => $parent_id,
				'position' => $position,
			);
			$out               += self::index( $node['children'], $node['id'] );
		}
		return $out;
	}

	/**
	 * Finds a node by id.
	 *
	 * @param array  $nodes Nodes.
	 * @param string $id    Id.
	 * @return array|null
	 */
	public static function find( array $nodes, string $id ): ?array {
		foreach ( $nodes as $node ) {
			if ( $node['id'] === $id ) {
				return $node;
			}
			$found = self::find( $node['children'], $id );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * A new element id.
	 */
	public static function new_id(): string {
		return chr( wp_rand( 97, 122 ) ) . substr( base_convert( bin2hex( random_bytes( 5 ) ), 16, 36 ), 0, 6 );
	}

	/**
	 * Gives a new id to every node that lacks one or repeats another.
	 *
	 * @param array $nodes Nodes.
	 * @param array $used  Ids already taken.
	 * @param bool  $all   Whether to replace every id, for copies.
	 * @return array
	 */
	public static function with_ids( array $nodes, array &$used = array(), bool $all = false ): array {
		foreach ( $nodes as &$node ) {
			$node += array(
				'id'       => '',
				'attrs'    => array(),
				'children' => array(),
			);
			if ( self::FOREIGN !== $node['type'] ) {
				while ( $all || ! preg_match( '/^[a-z][a-z0-9_-]{1,40}$/', $node['id'] ) || isset( $used[ $node['id'] ] ) ) {
					$node['id'] = self::new_id();
					if ( ! isset( $used[ $node['id'] ] ) ) {
						break;
					}
				}
			}
			$used[ $node['id'] ] = true;
			$node['children']    = self::with_ids( $node['children'], $used, $all );
		}
		return $nodes;
	}

	/**
	 * Copies nodes with new ids. What points from one to another, as a filter to its listing, points to the copy.
	 *
	 * @param array $nodes Nodes.
	 * @param array $used  Ids already taken.
	 */
	public static function copy( array $nodes, array &$used = array() ): array {
		$copies = self::with_ids( $nodes, $used, true );
		$ids    = array_combine( array_keys( self::index( $nodes ) ), array_keys( self::index( $copies ) ) );
		return self::map(
			$copies,
			static function ( array $node ) use ( $ids ): array {
				if ( isset( $node['attrs']['listing'] ) ) {
					$node['attrs']['listing'] = $ids[ $node['attrs']['listing'] ] ?? $node['attrs']['listing'];
				}
				foreach ( $node['attrs']['interactions'] ?? array() as $i => $interaction ) {
					if ( isset( $interaction['target'], $ids[ $interaction['target'] ] ) ) {
						$node['attrs']['interactions'][ $i ]['target'] = $ids[ $interaction['target'] ];
					}
				}
				return $node;
			}
		);
	}
}
