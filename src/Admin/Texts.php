<?php
/**
 * Texts of the editor and of the screens, translated.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Admin;

/**
 * The list is written by "npm run build" from the source code, so WordPress can translate it as any other text.
 */
final class Texts {

	/**
	 * Translations by original text. Only those that are different.
	 */
	public static function all(): object {
		$texts = (array) include dirname( \WPOpenBuilder\FILE ) . '/languages/editor-texts.php';
		return (object) array_filter( $texts, static fn( string $translated, string $original ): bool => $translated !== $original, ARRAY_FILTER_USE_BOTH );
	}
}
