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
