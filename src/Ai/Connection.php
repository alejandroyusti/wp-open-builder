<?php
/**
 * One AI connected to the site.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Install;

/**
 * The level never gives more than what the WordPress user of the connection can already do.
 */
final class Connection {

	public const LEVELS = array(
		'read'    => 1,
		'draft'   => 2,
		'publish' => 3,
		'admin'   => 4,
	);

	/** How long a connection stays cautious after reading text of strangers. */
	private const CAUTIOUS = 30 * MINUTE_IN_SECONDS;

	/** Connection of this request, or null if a person is acting. */
	private static ?self $current = null;

	/**
	 * Creates the object from a row.
	 *
	 * @param int    $id             Id. 0 for an application password that nobody registered.
	 * @param int    $user_id        WordPress user.
	 * @param string $name           Name.
	 * @param string $kind           oauth or password.
	 * @param string $level          Level.
	 * @param string $status         active, paused or revoked.
	 * @param string $expires        Expiry date, or empty.
	 * @param string $cautious_until Until when it is cautious, or empty.
	 */
	private function __construct(
		public readonly int $id,
		public readonly int $user_id,
		public readonly string $name,
		public readonly string $kind,
		public readonly string $level,
		public readonly string $status,
		public readonly string $expires,
		public string $cautious_until,
	) {}

	/**
	 * Connection of this request.
	 */
	public static function current(): ?self {
		return self::$current;
	}

	/**
	 * Sets who is acting.
	 *
	 * @param self|null $connection Connection.
	 */
	public static function set_current( ?self $connection ): void {
		self::$current = $connection;
	}

	/**
	 * Finds a connection.
	 *
	 * @param int $id Id.
	 */
	public static function find( int $id ): ?self {
		return self::one( 'id = %d', $id );
	}

	/**
	 * Finds the connection of an application password.
	 *
	 * @param string $uuid Identifier of the password.
	 */
	public static function of_password( string $uuid ): ?self {
		return self::one( "kind = 'password' AND client_id = %s", $uuid );
	}

	/**
	 * What an application password can do if nobody chose a level for it: only read.
	 *
	 * @param int $user_id User.
	 */
	public static function unregistered( int $user_id ): self {
		return new self( 0, $user_id, 'application password', 'password', 'read', 'active', '', '' );
	}

	/**
	 * Reads one row.
	 *
	 * @param string     $where Condition with one placeholder.
	 * @param int|string $value Value.
	 */
	private static function one( string $where, int|string $value ): ?self {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE $where ORDER BY id DESC LIMIT 1", Install::table( 'connections' ), $value ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? new self( (int) $row['id'], (int) $row['user_id'], $row['name'], $row['kind'], $row['level'], $row['status'], (string) $row['expires'], (string) $row['cautious_until'] ) : null;
	}

	/**
	 * Creates a connection.
	 *
	 * @param int    $user_id   User that authorizes.
	 * @param string $client_id Client, or identifier of the password.
	 * @param string $name      Name.
	 * @param string $kind      oauth or password.
	 * @param string $level     Level.
	 * @param int    $days      Days until it expires. 0 for never.
	 */
	public static function create( int $user_id, string $client_id, string $name, string $kind, string $level, int $days ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Install::table( 'connections' ),
			array(
				'user_id'   => $user_id,
				'client_id' => $client_id,
				'name'      => $name,
				'kind'      => $kind,
				'level'     => isset( self::LEVELS[ $level ] ) ? $level : 'read',
				'status'    => 'active',
				'created'   => current_time( 'mysql', true ),
				'expires'   => $days ? gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) : null,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Connections for the screen: all of them, or those of one user.
	 *
	 * @param int $user_id User. 0 for all.
	 */
	public static function all( int $user_id = 0 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %d IN ( 0, user_id ) ORDER BY id DESC LIMIT 200', Install::table( 'connections' ), $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map(
			static fn( array $row ): array => array(
				'id'        => (int) $row['id'],
				'name'      => $row['name'],
				'user'      => get_userdata( (int) $row['user_id'] )->display_name ?? '',
				'kind'      => $row['kind'],
				'level'     => $row['level'],
				'status'    => $row['expires'] && $row['expires'] < current_time( 'mysql', true ) ? 'expired' : $row['status'],
				'created'   => $row['created'],
				'expires'   => $row['expires'],
				'last_used' => $row['last_used'],
				'cautious'  => $row['cautious_until'] && $row['cautious_until'] > current_time( 'mysql', true ),
			),
			$rows
		);
	}

	/**
	 * Changes a row.
	 *
	 * @param int   $id     Id.
	 * @param array $values Columns.
	 */
	public static function update( int $id, array $values ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'connections' ), $values, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether it can work now.
	 */
	public function is_active(): bool {
		return 'active' === $this->status && ! $this->is_expired();
	}

	/**
	 * Whether its time ended.
	 */
	public function is_expired(): bool {
		return '' !== $this->expires && $this->expires <= current_time( 'mysql', true );
	}

	/**
	 * Notes that it was used, at most once per minute.
	 */
	public function touch(): void {
		global $wpdb;
		if ( $this->id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_used = %s WHERE id = %d AND ( last_used IS NULL OR last_used < %s )', Install::table( 'connections' ), current_time( 'mysql', true ), $this->id, gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Ends a connection for good.
	 */
	public function revoke(): void {
		global $wpdb;
		self::update( $this->id, array( 'status' => 'revoked' ) );
		Tokens::revoke_all( $this->id );
		if ( 'password' === $this->kind ) {
			$uuid = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT client_id FROM %i WHERE id = %d', Install::table( 'connections' ), $this->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			\WP_Application_Passwords::delete_application_password( $this->user_id, $uuid );
		}
	}

	/**
	 * Ends the connections of a deleted user.
	 *
	 * @param int $user_id User.
	 */
	public static function forget_user( int $user_id ): void {
		global $wpdb;
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d', Install::table( 'connections' ), $user_id ) ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::find( (int) $id )?->revoke();
		}
	}

	/**
	 * Whether it reaches a level.
	 *
	 * @param string $level Level.
	 */
	public function reaches( string $level ): bool {
		return self::LEVELS[ $this->level ] >= ( self::LEVELS[ $level ] ?? PHP_INT_MAX );
	}

	/**
	 * Whether it read text of strangers a short while ago.
	 */
	public function is_cautious(): bool {
		return '' !== $this->cautious_until && $this->cautious_until > current_time( 'mysql', true );
	}

	/**
	 * Starts, or extends, the cautious time.
	 */
	public function become_cautious(): void {
		$this->cautious_until = gmdate( 'Y-m-d H:i:s', time() + self::CAUTIOUS );
		self::update( $this->id, array( 'cautious_until' => $this->cautious_until ) );
	}
}
