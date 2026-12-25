<?php
/**
 * Who did what, and how to undo it.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Mask;
use WPOpenBuilder\Install;

/**
 * Only adds rows. No operation can edit or delete them; old ones expire.
 */
final class Activity {

	private const DAYS = 90;

	/**
	 * Writes a row.
	 *
	 * @param string          $name    Operation.
	 * @param array           $input   Input.
	 * @param Context         $context Who asked.
	 * @param array|\WP_Error $result  Result.
	 * @param string          $summary Plain words.
	 * @return int Row id.
	 */
	public static function write( string $name, array $input, Context $context, array|\WP_Error $result, string $summary ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Install::table( 'activity' ),
			array(
				'created'       => current_time( 'mysql', true ),
				'user_id'       => get_current_user_id(),
				'connection_id' => $context->connection->id ?? 0,
				'operation'     => $name,
				'status'        => is_wp_error( $result ) ? 'failed' : 'done',
				'summary'       => is_wp_error( $result ) ? $summary . ' · ' . $result->get_error_message() : $summary,
				'input'         => substr( (string) wp_json_encode( Mask::input( $input ) ), 0, 20000 ),
				'undo_data'     => $context->undo ? (string) wp_json_encode( $context->undo ) : '',
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * The latest rows.
	 *
	 * @param int $connection Only of this connection. 0 for all.
	 * @param int $page       Page.
	 */
	public static function latest( int $connection = 0, int $page = 1 ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.id, a.created, a.user_id, a.connection_id, a.operation, a.status, a.summary, a.input, a.undone, a.undo_data != "" AS can_undo, c.name AS connection
				FROM %i a LEFT JOIN %i c ON c.id = a.connection_id WHERE (%d = 0 OR a.connection_id = %d) ORDER BY a.id DESC LIMIT 50 OFFSET %d',
				Install::table( 'activity' ),
				Install::table( 'connections' ),
				$connection,
				$connection,
				50 * ( max( 1, $page ) - 1 )
			),
			ARRAY_A
		);
		// phpcs:enable
		foreach ( $rows as &$row ) {
			$row['id']         = (int) $row['id'];
			$row['can_undo']   = (bool) $row['can_undo'] && ! $row['undone'];
			$row['user']       = get_userdata( (int) $row['user_id'] )->display_name ?? '';
			$row['connection'] = (string) $row['connection'];
		}
		return $rows;
	}

	/**
	 * Undoes a row.
	 *
	 * @param int  $id    Row.
	 * @param bool $force Whether to undo it even if there were later changes.
	 * @return array|\WP_Error
	 */
	public static function undo( int $id, bool $force ): array|\WP_Error {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT undo_data, undone FROM %i WHERE id = %d', Install::table( 'activity' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row || '' === $row['undo_data'] ) {
			return new \WP_Error( 'cannot_undo', __( 'This change has no way back.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		if ( $row['undone'] ) {
			return new \WP_Error( 'already_undone', __( 'It was already undone.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$done = Undo::apply( (array) json_decode( $row['undo_data'], true ), $force );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$wpdb->update( Install::table( 'activity' ), array( 'undone' => current_time( 'mysql', true ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array( 'undone' => $id );
	}

	/**
	 * Operation of a row, to check who can undo it.
	 *
	 * @param int $id Row.
	 */
	public static function row( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT operation, connection_id, user_id, summary, input, undo_data FROM %i WHERE id = %d', Install::table( 'activity' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $row : null;
	}

	/**
	 * Deletes old rows.
	 */
	public static function clean(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s', Install::table( 'activity' ), gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
