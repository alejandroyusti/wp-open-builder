<?php
/**
 * Reads HTML into a small tree.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

/**
 * Built on the HTML API of WordPress, which follows the same rules as a browser.
 */
final class Html {

	/** Text of the <style> tags. */
	public string $css = '';

	/** Whether something could not be read to the end. */
	public bool $incomplete = false;

	/**
	 * Reads a fragment or a whole page.
	 *
	 * @param string $html HTML.
	 * @return array Tags and texts. A tag has tag, attrs, classes, path, before, siblings and children.
	 */
	public function read( string $html ): array {
		$whole     = (bool) preg_match( '/<(!doctype|html|body)[\s>]/i', $html );
		$processor = $whole ? \WP_HTML_Processor::create_full_parser( $html ) : \WP_HTML_Processor::create_fragment( $html );
		if ( ! $processor ) {
			$this->incomplete = true;
			return array();
		}
		$root  = array( 'children' => array() );
		$stack = array( &$root );
		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();
			$name = $processor->get_tag();
			if ( '#text' === $type ) {
				$stack[ count( $stack ) - 1 ]['children'][] = array(
					'tag'  => '#text',
					'text' => $processor->get_modifiable_text(),
				);
				continue;
			}
			if ( '#tag' !== $type || in_array( $name, array( 'HTML', 'HEAD', 'BODY' ), true ) ) {
				continue;
			}
			if ( $processor->is_tag_closer() ) {
				if ( count( $stack ) > 1 ) {
					array_pop( $stack );
				}
				continue;
			}
			if ( 'STYLE' === $name ) {
				$this->css .= "\n" . $processor->get_modifiable_text();
				continue;
			}
			$attrs = array();
			foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
				$value               = $processor->get_attribute( $attribute );
				$attrs[ $attribute ] = true === $value ? '' : (string) $value;
			}
			$tag = array(
				'tag'      => strtolower( (string) $name ),
				'attrs'    => $attrs,
				'classes'  => preg_split( '/\s+/', $attrs['class'] ?? '', -1, PREG_SPLIT_NO_EMPTY ) ?: array(),
				'svg'      => 'html' !== $processor->get_namespace(),
				'text'     => in_array( $name, array( 'SCRIPT', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOSCRIPT' ), true ) ? $processor->get_modifiable_text() : '',
				'children' => array(),
			);

			$parent               = &$stack[ count( $stack ) - 1 ];
			$parent['children'][] = $tag;
			if ( $processor->expects_closer() ) {
				$stack[] = &$parent['children'][ count( $parent['children'] ) - 1 ];
			}
			unset( $parent );
		}
		unset( $stack );
		$this->incomplete = null !== $processor->get_last_error();
		return self::placed( (array) $root['children'], array() );
	}

	/**
	 * Tells each tag where it is, which is what selectors ask for.
	 *
	 * @param array $children Tags and texts.
	 * @param array $path     Ancestors, from the outside in.
	 */
	private static function placed( array $children, array $path ): array {
		$tags     = array_values( array_filter( $children, static fn( array $child ): bool => '#text' !== $child['tag'] ) );
		$siblings = count( $tags );
		$before   = array();
		foreach ( $children as &$child ) {
			if ( '#text' === $child['tag'] ) {
				continue;
			}
			$child['path']     = $path;
			$child['before']   = $before;
			$child['siblings'] = $siblings;
			$light             = array_diff_key( $child, array( 'children' => 1 ) );
			// Only what a selector needs, so the memory does not grow with every level.
			$light['before']   = array_map( static fn( array $sibling ): array => array( 'before' => array() ) + $sibling, $before );
			$child['children'] = self::placed( $child['children'], array_merge( $path, array( $light ) ) );
			$before[]          = $light;
		}
		return $children;
	}
}
