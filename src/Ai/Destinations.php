<?php
/**
 * Where the site is allowed to send data.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

/**
 * A destination is known when a person saved it or approved it.
 */
final class Destinations {

	private const OPTION = 'wob_destinations';

	/**
	 * Known destinations.
	 *
	 * @return string[]
	 */
	public static function known(): array {
		return array_merge( array( strtolower( (string) get_option( 'admin_email' ) ) ), (array) get_option( self::OPTION, array() ) );
	}

	/**
	 * Destinations inside the forms of a document.
	 *
	 * @param array $nodes Nodes.
	 * @return string[] Email addresses, and the origin of each webhook.
	 */
	public static function in( array $nodes ): array {
		$out = array();
		// One by one and not by id: before saving, the ids may be missing or repeated.
		foreach ( $nodes as $node ) {
			$out = array_merge( $out, self::in( $node['children'] ?? array() ) );
			if ( 'wob/form' !== $node['type'] ) {
				continue;
			}
			$form = $node['attrs'];
			foreach ( preg_split( '/[\s,;]+/', strtolower( (string) ( $form['email'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $address ) {
				$out[] = $address;
			}
			if ( ! empty( $form['webhook'] ) ) {
				$out[] = strtolower( (string) $form['webhook'] );
			}
			if ( ! empty( $form['provider'] ) ) {
				$out[] = strtolower( $form['provider'] . ':' . ( $form['list'] ?? '' ) );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Accepts destinations. Only after a person saved or approved them.
	 *
	 * @param string[] $destinations Destinations.
	 */
	public static function trust( array $destinations ): void {
		$new = array_diff( $destinations, self::known() );
		if ( $new ) {
			update_option( self::OPTION, array_slice( array_merge( (array) get_option( self::OPTION, array() ), array_values( $new ) ), -500 ), false );
		}
	}

	/**
	 * Forgets one.
	 *
	 * @param string $destination Destination.
	 */
	public static function forget( string $destination ): void {
		update_option( self::OPTION, array_values( array_diff( (array) get_option( self::OPTION, array() ), array( $destination ) ) ), false );
	}
}
