<?php
/**
 * Styles gathered while another format is read.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Import;

/**
 * Device, state, property: the same shape that elements save.
 */
final class Look {

	/** Properties that belong to the box and not to what is inside. */
	public const BOX = array( 'background', 'background-color', 'background-image', 'background-size', 'background-position', 'background-repeat', 'background-attachment', 'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border', 'border-style', 'border-width', 'border-color', 'border-radius', 'box-shadow', 'min-height', 'overflow' );

	/** The styles. */
	public array $styles = array();

	/**
	 * Starts with some styles for every device.
	 *
	 * @param array $base Property and value.
	 */
	public function __construct( array $base = array() ) {
		foreach ( $base as $property => $value ) {
			$this->set( $property, $value );
		}
	}

	/**
	 * Adds one property. An empty value is ignored.
	 *
	 * @param string $property Property.
	 * @param string $value    Value.
	 * @param string $device   Device.
	 * @param string $state    State.
	 */
	public function set( string $property, string $value, string $device = 'base', string $state = 'default' ): self {
		if ( '' !== trim( $value ) ) {
			$this->styles[ $device ][ $state ][ $property ] = trim( $value );
		}
		return $this;
	}

	/**
	 * Value of a property on computers.
	 *
	 * @param string $property Property.
	 * @param string $device   Device.
	 */
	public function get( string $property, string $device = 'base' ): string {
		return $this->styles[ $device ]['default'][ $property ] ?? '';
	}

	/**
	 * Adds the styles of another. What is already here wins.
	 *
	 * @param Look $other Other.
	 */
	public function under( Look $other ): self {
		foreach ( $other->styles as $device => $states ) {
			foreach ( $states as $state => $rules ) {
				$own = $this->styles[ $device ][ $state ] ?? array();
				// Ours go last, so "padding-top" wins over a "padding" that comes from below.
				$this->styles[ $device ][ $state ] = array_diff_key( $rules, $own ) + $own;
			}
		}
		return $this;
	}

	/**
	 * Takes some properties out into a new one.
	 *
	 * @param string[] $properties Names.
	 */
	public function take( array $properties ): Look {
		$out = new self();
		foreach ( $this->styles as $device => $states ) {
			foreach ( $states as $state => $rules ) {
				$found = array_intersect_key( $rules, array_flip( $properties ) );
				if ( $found ) {
					$out->styles[ $device ][ $state ]    = $found;
					$this->styles[ $device ][ $state ] = array_diff_key( $rules, $found );
				}
			}
		}
		return $out;
	}

	/**
	 * The styles without empty levels.
	 */
	public function all(): array {
		return array_filter( array_map( 'array_filter', $this->styles ) );
	}
}
