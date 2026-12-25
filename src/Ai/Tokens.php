<?php
/**
 * Credentials of the connections.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Install;

/**
 * Only the fingerprint of each one is stored, so a copy of the database does not let anyone in.
 */
final class Tokens {

	/** Start of every access credential, so that scanners of leaked secrets recognize it. */
	public const PREFIX = 'wobat_';

	/**
	 * Fingerprint of an identifier.
	 *
	 * @param string $id Identifier.
	 */
	private static function hash( string $id ): string {
		return hash_hmac( 'sha256', $id, wp_salt( 'auth' ) );
	}

	/**
	 * Stores one.
	 *
	 * @param string $id            Identifier.
	 * @param string $kind          code, access or refresh.
	 * @param int    $connection_id Connection.
	 * @param int    $expires       Unix time.
	 */
	public static function store( string $id, string $kind, int $connection_id, int $expires ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Install::table( 'tokens' ),
			array(
				'hash'          => self::hash( $id ),
				'kind'          => $kind,
				'connection_id' => $connection_id,
				'expires'       => gmdate( 'Y-m-d H:i:s', $expires ),
			)
		);
	}

	/**
	 * Row of one, or null.
	 *
	 * @param string $id   Identifier.
	 * @param string $kind Kind.
	 */
	public static function find( string $id, string $kind ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT connection_id, expires, revoked FROM %i WHERE hash = %s AND kind = %s', Install::table( 'tokens' ), self::hash( $id ), $kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $row : null;
	}

	/**
	 * Connection of an access credential, or 0 if it does not exist, expired or was revoked.
	 *
	 * @param string $token Credential, with or without its prefix.
	 */
	public static function connection_of( string $token ): int {
		$row = self::find( str_starts_with( $token, self::PREFIX ) ? substr( $token, strlen( self::PREFIX ) ) : $token, 'access' );
		return $row && ! $row['revoked'] && $row['expires'] > current_time( 'mysql', true ) ? (int) $row['connection_id'] : 0;
	}

	/**
	 * Uses up one. Only the first attempt gets true.
	 *
	 * @param string $id   Identifier.
	 * @param string $kind Kind.
	 */
	public static function revoke( string $id, string $kind ): bool {
		global $wpdb;
		return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET revoked = %d WHERE hash = %s AND kind = %s AND revoked = 0', Install::table( 'tokens' ), time(), self::hash( $id ), $kind ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Uses up every credential of a connection.
	 *
	 * @param int $connection_id Connection.
	 */
	public static function revoke_all( int $connection_id ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'tokens' ), array( 'revoked' => 1 ), array( 'connection_id' => $connection_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes the expired ones.
	 */
	public static function clean(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires < %s', Install::table( 'tokens' ), gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
