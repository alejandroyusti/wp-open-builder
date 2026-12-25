<?php
/**
 * Cleans and checks elements before they are stored.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Styles\Css;
use WPOpenBuilder\Styles\Motion;

/**
 * Nothing disappears in silence: every change is reported in $issues with a stable code.
 */
final class Sanitizer {

	/** Formatting allowed inside a text. */
	public const INLINE = array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
			'title'  => true,
		),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'u'      => array(),
		's'      => array(),
		'small'  => array(),
		'sub'    => array(),
		'sup'    => array(),
		'mark'   => array(),
		'code'   => array(),
		'br'     => array(),
		'span'   => array(
			'class' => true,
			'style' => true,
			'lang'  => true,
		),
	);

	/** Attributes that every element accepts, besides its own. */
	public const COMMON = array( 'classes', 'styles', 'parts', 'label', 'css', 'cssClass', 'attributes', 'hide', 'animation', 'effects', 'dynamic', 'conditions', 'interactions', 'extensions' );

	/**
	 * Cleans a whole tree.
	 *
	 * @param array $nodes  Nodes from outside.
	 * @param array $issues Receives what was changed or dropped.
	 * @param bool  $strict Whether to drop unknown attributes, for content written by an AI.
	 * @param int   $depth  Current depth.
	 * @return array
	 */
	public static function nodes( array $nodes, array &$issues = array(), bool $strict = false, int $depth = 0 ): array {
		$out = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || ! is_string( $node['type'] ?? null ) || $depth > 40 ) {
				$issues[] = self::issue( 'invalid_element', '', $depth > 40 ? 'depth' : '' );
				continue;
			}
			$id    = is_string( $node['id'] ?? null ) ? $node['id'] : '';
			$attrs = is_array( $node['attrs'] ?? null ) ? $node['attrs'] : array();

			if ( Tree::FOREIGN === $node['type'] ) {
				$raw = (string) ( $attrs['raw'] ?? '' );
				if ( $strict || ! current_user_can( 'unfiltered_html' ) ) {
					$raw = self::html( $raw );
				}
				if ( $strict && preg_match( '#' . Registry::pattern() . '#', $raw ) ) {
					// Our own elements have to come in as such, where every value is checked. Cleaning can join the name of one, so it goes first.
					$issues[] = self::issue( 'hidden_element', $id );
					continue;
				}
				$out[] = array(
					'type'     => Tree::FOREIGN,
					'id'       => $id,
					'attrs'    => array(
						'name' => (string) ( $attrs['name'] ?? '' ),
						'raw'  => $raw,
					),
					'children' => array(),
				);
				continue;
			}
			if ( ! Registry::has( $node['type'] ) ) {
				$issues[] = self::issue( 'unknown_element', $id, $node['type'] );
				continue;
			}
			$children = is_array( $node['children'] ?? null ) ? $node['children'] : array();
			if ( $children && empty( Registry::get( $node['type'] )['wob']['container'] ) ) {
				$issues[] = self::issue( 'children_not_allowed', $id, $node['type'] );
				$children = array();
			}
			$out[] = array(
				'type'     => $node['type'],
				'id'       => $id,
				'attrs'    => self::attrs( $node['type'], $attrs, $issues, $strict, $id ),
				'children' => self::nodes( $children, $issues, $strict, $depth + 1 ),
			);
		}
		return $out;
	}

	/**
	 * HTML that cannot do anything. The code goes too, not only its tags, or it would be read as text.
	 *
	 * @param string $html HTML.
	 */
	public static function html( string $html ): string {
		$out   = '';
		$at    = 0;
		$lower = strtolower( $html );
		// One expression for all of it gives up with a long text.
		while ( preg_match( '#<(script|style)\b#', $lower, $open, PREG_OFFSET_CAPTURE, $at ) ) {
			$close = strpos( $lower, '</' . $open[1][0], $open[0][1] );
			$end   = false === $close ? false : strpos( $lower, '>', $close );
			if ( false === $end ) {
				break;
			}
			$out .= substr( $html, $at, $open[0][1] - $at );
			$at   = $end + 1;
		}
		return wp_kses_post( $out . substr( $html, $at ) );
	}

	/**
	 * Cleans the attributes of one element.
	 *
	 * @param string $type   Block name.
	 * @param array  $attrs  Attributes.
	 * @param array  $issues Receives the changes.
	 * @param bool   $strict Whether to drop unknown attributes.
	 * @param string $id     Element id, for the messages.
	 * @return array
	 */
	public static function attrs( string $type, array $attrs, array &$issues = array(), bool $strict = false, string $id = '' ): array {
		$definition = Registry::get( $type );
		$controls   = Registry::controls( $type );
		$out        = array();
		foreach ( $attrs as $name => $value ) {
			$name = (string) $name;
			if ( in_array( $name, self::COMMON, true ) ) {
				$clean = self::common( $name, $value, $issues );
			} elseif ( isset( $controls[ $name ] ) ) {
				$clean = self::control( $controls[ $name ], $value, $strict );
			} elseif ( isset( $definition['attributes'][ $name ] ) ) {
				$clean = rest_sanitize_value_from_schema( $value, $definition['attributes'][ $name ] );
				$clean = is_wp_error( $clean ) ? null : map_deep( $clean, static fn( $leaf ) => is_string( $leaf ) ? sanitize_text_field( $leaf ) : $leaf );
			} else {
				$issues[] = self::issue( 'unknown_attribute', $id, $name );
				if ( ! $strict ) {
					$out[ $name ] = $value;
				}
				continue;
			}
			if ( null === $clean ) {
				$issues[] = self::issue( 'invalid_value', $id, $name );
				continue;
			}
			if ( is_string( $value ) && is_string( $clean ) && '' === $clean && '' !== trim( $value ) ) {
				$issues[] = self::issue( 'emptied_value', $id, $name );
			}
			$out[ $name ] = $clean;
		}
		return $out;
	}

	/**
	 * Cleans the value of one control.
	 *
	 * @param array $control Control.
	 * @param mixed $value   Value.
	 * @param bool  $strict  Whether to filter HTML even if the user could write any.
	 * @return mixed Clean value, or null if it does not fit.
	 */
	public static function control( array $control, mixed $value, bool $strict = false ): mixed {
		$text = is_scalar( $value ) ? (string) $value : null;
		switch ( $control['type'] ) {
			case 'richtext':
				if ( null === $text ) {
					return null;
				}
				return empty( $control['block'] ) ? wp_kses( $text, self::INLINE ) : self::html( $text );
			case 'html':
				if ( null === $text ) {
					return null;
				}
				return ! $strict && current_user_can( 'unfiltered_html' ) ? $text : self::html( $text );
			case 'textarea':
				return null === $text ? null : sanitize_textarea_field( $text );
			case 'number':
				if ( ! is_numeric( $value ) ) {
					return null;
				}
				$number = $value + 0;
				return min( $control['max'] ?? $number, max( $control['min'] ?? $number, $number ) );
			case 'toggle':
				return is_scalar( $value ) ? rest_sanitize_boolean( is_float( $value ) ? (int) $value : $value ) : null;
			case 'select':
				return null !== $text && array_key_exists( $text, $control['options'] ) ? ( is_int( $value ) ? $value : $text ) : null;
			case 'url':
				return null === $text ? null : esc_url_raw( $text );
			case 'link':
				$link = is_array( $value ) ? $value : array( 'url' => $text );
				return array_filter(
					array(
						'url'      => esc_url_raw( trim( (string) ( $link['url'] ?? '' ) ) ),
						'newTab'   => ! empty( $link['newTab'] ),
						'nofollow' => ! empty( $link['nofollow'] ),
					)
				);
			case 'image':
				return self::image( $value );
			case 'gallery':
				return is_array( $value ) ? array_values( array_filter( array_map( array( self::class, 'image' ), $value ) ) ) : null;
			case 'icon':
				return null !== $text && ( '' === $text || Icons::exists( $text ) ) ? $text : null;
			case 'overrides':
				// The render only takes the content attributes of each element, and escapes them.
				return is_array( $value ) ? map_deep( $value, static fn( $leaf ) => is_string( $leaf ) ? wp_kses_post( $leaf ) : ( is_scalar( $leaf ) ? $leaf : '' ) ) : null;
			case 'provider':
			case 'component':
			case 'element':
			case 'taxonomy':
			case 'post_type':
				return null === $text ? null : sanitize_key( $text );
			case 'color':
				return Css::value( $value );
			case 'post':
			case 'menu':
				return is_numeric( $value ) ? absint( $value ) : null;
			case 'items':
				if ( ! is_array( $value ) ) {
					return null;
				}
				$fields = array_column( $control['fields'], null, 'name' );
				$rows   = array();
				foreach ( array_slice( array_values( $value ), 0, 500 ) as $row ) {
					$clean = array();
					foreach ( is_array( $row ) ? $row : array() as $name => $cell ) {
						if ( isset( $fields[ $name ] ) ) {
							$clean[ $name ] = self::control( $fields[ $name ], $cell, $strict );
						}
					}
					$rows[] = array_filter( $clean, static fn( $cell ): bool => null !== $cell );
				}
				return $rows;
			case 'query':
				return is_array( $value ) ? Query::clean( $value ) : null;
			default:
				return null === $text ? null : sanitize_text_field( $text );
		}
	}

	/**
	 * Cleans an image.
	 *
	 * @param mixed $value Value.
	 */
	public static function image( mixed $value ): ?array {
		if ( is_string( $value ) ) {
			$value = array( 'url' => $value );
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$out = array(
			'id'     => absint( $value['id'] ?? 0 ),
			'url'    => esc_url_raw( (string) ( $value['url'] ?? '' ) ),
			'width'  => absint( $value['width'] ?? 0 ),
			'height' => absint( $value['height'] ?? 0 ),
		);
		$out = array_filter( $out );
		if ( isset( $value['alt'] ) ) {
			$out['alt'] = sanitize_text_field( (string) $value['alt'] );
		}
		return $out;
	}

	/**
	 * Cleans the attributes shared by every element.
	 *
	 * @param string $name   Attribute.
	 * @param mixed  $value  Value.
	 * @param array  $issues Receives the changes.
	 */
	private static function common( string $name, mixed $value, array &$issues ): mixed {
		if ( in_array( $name, array( 'label', 'cssClass', 'css' ), true ) ) {
			if ( ! is_string( $value ) ) {
				return null;
			}
			if ( 'css' === $name ) {
				$css = Css::custom( $value );
				return '' === $css && '' !== trim( $value ) ? null : $css;
			}
			return 'label' === $name
				? sanitize_text_field( $value )
				: implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $value ) ?: array() ) ) );
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		switch ( $name ) {
			case 'classes':
				return array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $value, 'is_string' ) ) ) ) );
			case 'styles':
				return Css::styles( $value, $issues );
			case 'parts':
				$parts = array();
				foreach ( $value as $part => $styles ) {
					$parts[ sanitize_key( (string) $part ) ] = Css::styles( $styles, $issues );
				}
				return array_filter( $parts );
			case 'hide':
				return array_values( array_intersect( array( 'base', 'tablet', 'mobile' ), $value ) );
			case 'attributes':
				$out = array();
				foreach ( $value as $attribute => $text ) {
					if ( self::is_attribute( (string) $attribute ) && is_scalar( $text ) ) {
						$out[ strtolower( (string) $attribute ) ] = sanitize_text_field( (string) $text );
					} else {
						$issues[] = self::issue( 'attribute_not_allowed', '', (string) $attribute );
					}
				}
				return $out;
			case 'animation':
				$entrance = (string) ( $value['name'] ?? '' );
				return isset( Motion::ENTRANCES[ $entrance ] ) ? array(
					'name'  => $entrance,
					'delay' => min( 60, absint( $value['delay'] ?? 0 ) ),
				) : array();
			case 'effects':
				$out = array();
				foreach ( array( 'parallax', 'rotate', 'scale' ) as $effect ) {
					if ( ! empty( $value[ $effect ] ) && is_numeric( $value[ $effect ] ) ) {
						$out[ $effect ] = (int) $value[ $effect ];
					}
				}
				if ( ! empty( $value['fade'] ) ) {
					$out['fade'] = true;
				}
				return $out;
			case 'dynamic':
				return Dynamic::clean( $value );
			case 'conditions':
				return Conditions::clean( $value );
			case 'interactions':
				return Interactions::clean( $value );
			default:
				// Data of other plugins is kept as it is. It is never printed.
				return $value;
		}
	}

	/**
	 * Whether a person or an AI can set this HTML attribute.
	 *
	 * @param string $name Attribute.
	 */
	public static function is_attribute( string $name ): bool {
		return (bool) preg_match( '/^(id|title|role|lang|dir|tabindex|rel|itemprop|itemscope|itemtype|(aria|data)-[a-z0-9-]+)$/i', $name )
			&& ! str_starts_with( strtolower( $name ), 'data-wob' )
			// WordPress runs these as instructions.
			&& ! str_starts_with( strtolower( $name ), 'data-wp' );
	}

	/**
	 * One warning.
	 *
	 * @param string $code   Stable code.
	 * @param string $id     Element id.
	 * @param string $detail What it was.
	 */
	public static function issue( string $code, string $id, string $detail = '' ): array {
		return array_filter(
			array(
				'code'    => $code,
				'element' => $id,
				'detail'  => $detail,
			)
		);
	}
}
