<?php
/**
 * Checks CSS written by people and by AI.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Styles;

/**
 * Accepts real CSS names and values, and rejects whatever could leave its rule.
 */
final class Css {

	/**
	 * Whether the name can be used as a property.
	 *
	 * @param string $name Property.
	 */
	public static function is_property( string $name ): bool {
		return (bool) preg_match( '/^(--[a-zA-Z0-9_-]+|-?[a-z]+(-[a-z0-9]+)*)$/', $name )
			&& ! in_array( $name, array( 'behavior', '-moz-binding' ), true );
	}

	/**
	 * Returns the value if it is safe, or null.
	 *
	 * @param mixed $value Value.
	 */
	public static function value( mixed $value ): ?string {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		if ( '' === $value || strlen( $value ) > 2000 || preg_match( '/[{}<>;\\\\\x00-\x1f]|\/\*|expression\s*\(|javascript\s*:|vbscript\s*:|@import/i', self::without_data_images( $value ) ) ) {
			return null;
		}
		// Unbalanced quotes or parentheses would swallow the rules that follow.
		$plain = preg_replace( '/"[^"]*"|\'[^\']*\'/', '', $value );
		if ( null === $plain || preg_match( '/["\']/', $plain ) || substr_count( $plain, '(' ) !== substr_count( $plain, ')' ) ) {
			return null;
		}
		if ( preg_match_all( '/url\(\s*["\']?([^"\')]*)/i', $value, $urls ) ) {
			foreach ( $urls[1] as $url ) {
				if ( ! preg_match( '#^(https?://|/(?!/)|\#|data:image/(png|jpe?g|gif|webp|avif);base64,)#i', $url ) ) {
					return null;
				}
			}
		}
		return $value;
	}

	/**
	 * Removes embedded images before looking for forbidden characters, because they contain ";".
	 *
	 * @param string $value Value.
	 */
	private static function without_data_images( string $value ): string {
		return (string) preg_replace( '#data:image/(png|jpe?g|gif|webp|avif);base64,[a-z0-9+/=]+#i', '', $value );
	}

	/**
	 * Keeps the valid part of a style tree: device, state, property.
	 *
	 * @param mixed $styles Styles.
	 * @param array $issues Receives what was dropped.
	 * @return array
	 */
	public static function styles( mixed $styles, array &$issues = array() ): array {
		$out = array();
		if ( ! is_array( $styles ) ) {
			return $out;
		}
		foreach ( $styles as $device => $states ) {
			if ( ! in_array( $device, Compiler::DEVICES, true ) || ! is_array( $states ) ) {
				$issues[] = array(
					'code'   => 'unknown_device',
					'detail' => (string) $device,
				);
				continue;
			}
			foreach ( $states as $state => $rules ) {
				if ( ! isset( Compiler::STATES[ $state ] ) || ! is_array( $rules ) ) {
					$issues[] = array(
						'code'   => 'unknown_state',
						'detail' => (string) $state,
					);
					continue;
				}
				foreach ( $rules as $property => $value ) {
					$clean = self::is_property( (string) $property ) ? self::value( $value ) : null;
					if ( null === $clean ) {
						$issues[] = array(
							'code'   => 'invalid_style',
							'detail' => $property . ': ' . ( is_scalar( $value ) ? substr( (string) $value, 0, 100 ) : '…' ),
						);
						continue;
					}
					$out[ $device ][ $state ][ $property ] = $clean;
				}
			}
		}
		return $out;
	}

	/**
	 * Cleans a whole piece of custom CSS. Returns an empty string if it cannot be trusted to stay in place.
	 *
	 * @param string $css CSS.
	 */
	public static function custom( string $css ): string {
		$css = trim( (string) preg_replace( '#/\*.*?\*/#s', '', $css ) );
		if ( substr_count( $css, '{' ) !== substr_count( $css, '}' ) || preg_match( '/<|\\\\|expression\s*\(|javascript\s*:|@import|@charset|-moz-binding|behavior\s*:/i', $css ) ) {
			return '';
		}
		$depth = 0;
		foreach ( str_split( $css ) as $char ) {
			$depth += '{' === $char ? 1 : ( '}' === $char ? -1 : 0 );
			if ( $depth < 0 ) {
				return '';
			}
		}
		return $css;
	}
}
