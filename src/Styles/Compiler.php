<?php
/**
 * Turns the styles of a document into one small style sheet.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Styles;

use WPOpenBuilder\Design\Classes;
use WPOpenBuilder\Document\Tree;
use WPOpenBuilder\Elements\Registry;
use WPOpenBuilder\Settings;

/**
 * The same rules live in editor/src/css.ts. tests/fixtures/styles.json checks both.
 */
final class Compiler {

	public const DEVICES = array( 'base', 'tablet', 'mobile' );

	public const STATES = array(
		'default' => '',
		'hover'   => ':hover',
		'focus'   => ':focus-visible',
		'active'  => ':active',
		'current' => ':is([aria-current],[aria-selected="true"],[open])',
	);

	/**
	 * Rules by device for one selector.
	 *
	 * @param string $selector Selector.
	 * @param array  $styles   Styles by device and state.
	 * @param array  $rules    Receives the rules, by device.
	 */
	public static function add( string $selector, array $styles, array &$rules ): void {
		foreach ( self::DEVICES as $device ) {
			foreach ( self::STATES as $state => $suffix ) {
				$body = '';
				foreach ( $styles[ $device ][ $state ] ?? array() as $property => $value ) {
					// Checked again: content can also be written outside the builder.
					$value = Css::is_property( (string) $property ) ? Css::value( $value ) : null;
					$body .= null === $value ? '' : $property . ':' . $value . ';';
				}
				if ( '' !== $body ) {
					$rules[ $device ][] = $selector . $suffix . '{' . rtrim( $body, ';' ) . '}';
				}
			}
		}
	}

	/**
	 * Rules of one element or class: its own, those of its parts and its custom CSS.
	 *
	 * @param string $selector Selector.
	 * @param array  $attrs    Attributes with styles, parts, hide, css, animation and effects.
	 * @param array  $parts    Selector of each part.
	 * @param array  $rules    Receives the rules, by device.
	 */
	public static function add_all( string $selector, array $attrs, array $parts, array &$rules ): void {
		self::add( $selector, $attrs['styles'] ?? array(), $rules );
		foreach ( $attrs['parts'] ?? array() as $part => $styles ) {
			if ( isset( $parts[ $part ] ) && is_array( $styles ) ) {
				self::add( $selector . ' ' . $parts[ $part ], $styles, $rules );
			}
		}
		foreach ( $attrs['hide'] ?? array() as $device ) {
			$rules[ 'only-' . $device ][] = $selector . '{display:none!important}';
		}
		$motion = Motion::css( $selector, $attrs );
		if ( '' !== $motion ) {
			$rules['motion'][] = $motion;
		}
		if ( ! empty( $attrs['css'] ) ) {
			$rules['custom'][] = str_replace( 'selector', $selector, Css::custom( $attrs['css'] ) );
		}
	}

	/**
	 * Joins the rules in the order that makes the smallest device win.
	 *
	 * @param array $rules Rules by device.
	 */
	public static function join( array $rules ): string {
		$points = Settings::get( 'breakpoints' );
		$tablet = (int) $points['tablet'];
		$mobile = (int) $points['mobile'];
		$media  = array(
			'base'        => '',
			'tablet'      => "(max-width:{$tablet}px)",
			'mobile'      => "(max-width:{$mobile}px)",
			'only-base'   => '(min-width:' . ( $tablet + 1 ) . 'px)',
			'only-tablet' => '(min-width:' . ( $mobile + 1 ) . "px) and (max-width:{$tablet}px)",
			'only-mobile' => "(max-width:{$mobile}px)",
			'motion'      => '(prefers-reduced-motion:no-preference)',
			'custom'      => '',
		);
		$css    = '';
		foreach ( $media as $key => $query ) {
			if ( empty( $rules[ $key ] ) ) {
				continue;
			}
			$body = implode( '', $rules[ $key ] );
			$css .= '' === $query ? $body : "@media $query{" . $body . '}';
		}
		return $css;
	}

	/**
	 * Style sheet of a document: base styles of the elements it uses, its shared classes and its own styles.
	 *
	 * @param array $nodes Nodes.
	 */
	public static function document( array $nodes ): string {
		$base    = array();
		$classes = array();
		$own     = array();
		foreach ( Tree::index( $nodes ) as $id => $item ) {
			$node       = $item['node'];
			$definition = Registry::get( $node['type'] );
			if ( ! $definition ) {
				continue;
			}
			$base[ $node['type'] ] = Registry::base_css( $node['type'] );
			foreach ( $node['attrs']['classes'] ?? array() as $class ) {
				$classes[ $class ] = array_merge( $classes[ $class ] ?? array(), $definition['wob']['parts'] ?? array() );
			}
			self::add_all( self::selector( (string) $id ), $node['attrs'], $definition['wob']['parts'] ?? array(), $own );
		}

		$shared = array();
		foreach ( Classes::all() as $class ) {
			if ( isset( $classes[ $class['id'] ] ) ) {
				self::add_all( self::class_selector( $class['id'] ), $class, $classes[ $class['id'] ], $shared );
			}
		}
		// Shared and own styles have the same weight, so the order decides: own ones come last.
		return implode( '', $base ) . self::join( $shared ) . self::join( $own );
	}

	/**
	 * Selector of an element.
	 *
	 * @param string $id Element id.
	 */
	public static function selector( string $id ): string {
		return '.wob .wob-' . $id;
	}

	/**
	 * Selector of a shared class.
	 *
	 * @param string $id Class id.
	 */
	public static function class_selector( string $id ): string {
		return '.wob .wob-c-' . $id;
	}
}
