<?php
/**
 * Where the site is allowed to send data.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Document\Tree;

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
		foreach ( Tree::index( $nodes ) as $item ) {
			foreach ( $item['node']['attrs']['actions'] ?? array() as $action ) {
				if ( ! is_array( $action ) ) {
					continue;
				}
				foreach ( array( 'to', 'cc', 'bcc', 'replyTo' ) as $field ) {
					foreach ( preg_split( '/[\s,;]+/', strtolower( (string) ( $action[ $field ] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $address ) {
						if ( 'replyTo' !== $field && ! str_starts_with( $address, '{' ) ) {
							$out[] = $address;
						}
					}
				}
				if ( ! empty( $action['url'] ) ) {
					$out[] = strtolower( (string) $action['url'] );
				}
				if ( ! empty( $action['list'] ) ) {
					$out[] = strtolower( ( $action['type'] ?? '' ) . ':' . $action['list'] );
				}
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
