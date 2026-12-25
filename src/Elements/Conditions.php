<?php
/**
 * When an element is shown.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Elements;

/**
 * Decided on the server: a hidden element never reaches the browser.
 */
final class Conditions {

	/**
	 * The kinds of condition and how each one is checked.
	 *
	 * @return array<string, callable(string): bool>
	 */
	public static function types(): array {
		$types = array(
			'logged_in'  => static fn( string $value ): bool => is_user_logged_in() === ( 'no' !== $value ),
			'role'       => static fn( string $value ): bool => in_array( $value, wp_get_current_user()->roles, true ),
			'date_from'  => static fn( string $value ): bool => current_datetime()->format( 'Y-m-d H:i' ) >= str_replace( 'T', ' ', $value ),
			'date_to'    => static fn( string $value ): bool => current_datetime()->format( 'Y-m-d H:i' ) <= str_replace( 'T', ' ', $value ),
			'weekday'    => static fn( string $value ): bool => in_array( current_datetime()->format( 'N' ), explode( ',', $value ), true ),
			'post_type'  => static fn( string $value ): bool => get_post_type() === $value,
			'has_term'   => static function ( string $value ): bool {
				[ $taxonomy, $term ] = array_pad( explode( ':', $value, 2 ), 2, '' );
				return taxonomy_exists( $taxonomy ) && has_term( $term, $taxonomy );
			},
			'has_image'  => static fn( string $value ): bool => has_post_thumbnail() === ( 'no' !== $value ),
			'front_page' => static fn( string $value ): bool => is_front_page() === ( 'no' !== $value ),
			'url_param'  => static function ( string $value ): bool {
				[ $name, $expected ] = array_pad( explode( '=', $value, 2 ), 2, '' );
				// phpcs:ignore WordPress.Security.NonceVerification
				$given = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : null;
				return null !== $given && ( '' === $expected || $given === $expected );
			},
			'locale'     => static fn( string $value ): bool => str_starts_with( determine_locale(), $value ),
		);
		/**
		 * Adds kinds of condition. Each one is a function that receives the value and answers yes or no.
		 *
		 * @param array $types Functions by name.
		 */
		return (array) apply_filters( 'wob_conditions', $types ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Whether the current visit meets the conditions.
	 *
	 * @param array $conditions Has "match" (all or any) and "rules".
	 */
	public static function pass( array $conditions ): bool {
		$rules = $conditions['rules'] ?? array();
		if ( ! $rules ) {
			return true;
		}
		$types = self::types();
		$any   = 'any' === ( $conditions['match'] ?? 'all' );
		foreach ( $rules as $rule ) {
			// A condition of a plugin that is gone hides the element: showing it could reveal something private.
			$met = isset( $types[ $rule['type'] ] ) && (bool) $types[ $rule['type'] ]( (string) ( $rule['value'] ?? '' ) ) !== ! empty( $rule['not'] );
			if ( $any === $met ) {
				return $any;
			}
		}
		return ! $any;
	}

	/**
	 * Cleans the conditions.
	 *
	 * @param array $value Conditions.
	 */
	public static function clean( array $value ): array {
		$rules = array();
		foreach ( array_slice( array_values( is_array( $value['rules'] ?? null ) ? $value['rules'] : array() ), 0, 30 ) as $rule ) {
			if ( is_array( $rule ) && is_string( $rule['type'] ?? null ) ) {
				$rules[] = array_filter(
					array(
						'type'  => sanitize_key( $rule['type'] ),
						'value' => sanitize_text_field( (string) ( $rule['value'] ?? '' ) ),
						'not'   => ! empty( $rule['not'] ),
					)
				);
			}
		}
		return $rules ? array(
			'match' => 'any' === ( $value['match'] ?? '' ) ? 'any' : 'all',
			'rules' => $rules,
		) : array();
	}
}
