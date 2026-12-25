<?php
/**
 * The icon library: Lucide, ISC license.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

/**
 * Icons are written inside the page, so the visitor downloads only the ones used.
 */
final class Icons {

	/**
	 * Drawing of every icon by name.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		static $icons = null;
		// PHP keeps this file in memory between requests, so it is cheap to load.
		$icons ??= (array) include dirname( \WPOpenBuilder\FILE ) . '/dist/icons.php';
		return $icons;
	}

	/**
	 * Whether an icon exists.
	 *
	 * @param string $name Name.
	 */
	public static function exists( string $name ): bool {
		return isset( self::all()[ $name ] );
	}

	/**
	 * Our icon closest to one of another library, or an empty string.
	 *
	 * @param string $name Ours, a class of Font Awesome such as "fas fa-phone", or a code of the fonts of Divi such as "&#xe010;||divi||400".
	 */
	public static function closest( string $name ): string {
		if ( self::exists( $name ) ) {
			return $name;
		}
		static $other = null;
		$other      ??= (array) include __DIR__ . '/icons-other.php';
		if ( preg_match( '/^&(?:#x([0-9a-f]+)|#(\d+)|amp|lt|gt|quot);?(.*)$/i', $name, $code ) || preg_match( '/^(.)(?:\|\|(.*))?$/u', $name, $char ) ) {
			$number = $code ? ( '' !== $code[1] ? strtolower( $code[1] ) : dechex( '' !== $code[2] ? (int) $code[2] : mb_ord( html_entity_decode( substr( $name, 0, (int) strpos( $name . ';', ';' ) + 1 ) ) ) ) ) : dechex( (int) mb_ord( $char[1] ) );
			return $other['codes'][ ( str_contains( $name, '||fa' ) ? 'f' : 'd' ) . $number ] ?? '';
		}
		foreach ( array_reverse( preg_split( '/\s+/', trim( $name ) ) ?: array() ) as $part ) {
			$part = (string) preg_replace( '/^(fa|icon|eicon|lucide)-/', '', strtolower( $part ) );
			$part = (string) preg_replace( '/-(o|alt|solid)$/', '', $found = $part );
			foreach ( array( $found, $part ) as $try ) {
				$own = $other['names'][ $try ] ?? $try;
				if ( self::exists( $own ) ) {
					return $own;
				}
			}
		}
		return '';
	}

	/**
	 * SVG of an icon, or an empty string.
	 *
	 * @param string $name  Name.
	 * @param string $label Text for screen readers.
	 */
	public static function svg( string $name, string $label = '' ): string {
		$drawing = self::all()[ $name ] ?? '';
		if ( '' === $drawing ) {
			return '';
		}
		return '<svg class="wob-svg" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
			. ( '' === $label ? ' aria-hidden="true"' : ' role="img" aria-label="' . esc_attr( $label ) . '"' )
			. '>' . $drawing . '</svg>';
	}
}
