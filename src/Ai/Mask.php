<?php
/**
 * Hides secrets and personal data.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

/**
 * Used in what the AI reads and in the activity record.
 */
final class Mask {

	/**
	 * Whether a name says that its value is secret.
	 *
	 * @param string $name Name.
	 */
	public static function is_secret( string $name ): bool {
		return (bool) preg_match( '/pass|secret|token|api_?key|authorization|credential|private/i', $name );
	}

	/**
	 * Hides the values whose name says that they are secret, and shortens the long ones.
	 *
	 * @param mixed $input Data.
	 */
	public static function input( mixed $input ): mixed {
		if ( ! is_array( $input ) ) {
			return is_string( $input ) && strlen( $input ) > 2000 ? mb_substr( $input, 0, 2000 ) . '…' : $input;
		}
		foreach ( $input as $key => $value ) {
			$input[ $key ] = is_scalar( $value ) && self::is_secret( (string) $key ) ? '•••' : self::input( $value );
		}
		return $input;
	}

	/**
	 * Hides emails, phone numbers and card numbers inside a text.
	 *
	 * @param string $text Text.
	 */
	public static function personal( string $text ): string {
		$text = (string) preg_replace( '/([a-z0-9])[a-z0-9._%+-]*@([a-z0-9.-]+\.[a-z]{2,})/i', '$1•••@$2', $text );
		return (string) preg_replace_callback(
			'/\+?\d[\d\s().-]{7,}\d/',
			static fn( array $found ): string => preg_match( '/^\d{4}-\d{2}-\d{2}/', $found[0] ) ? $found[0] : '•••' . substr( (string) preg_replace( '/\D/', '', $found[0] ), -2 ),
			$text
		);
	}
}
