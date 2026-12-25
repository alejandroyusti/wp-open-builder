<?php
/**
 * Actions of an AI that wait for a person.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

use WPOpenBuilder\Install;
use WPOpenBuilder\Operations\Context;
use WPOpenBuilder\Operations\Runner;

/**
 * What is approved is the exact action, with its data. It runs once and WordPress runs it, not the AI.
 */
final class Approvals {

	private const DAYS = 3;

	/**
	 * Leaves an action waiting.
	 *
	 * @param string     $name       Operation.
	 * @param array      $input      Input.
	 * @param Connection $connection Connection.
	 * @param string     $reason     Why it needs a person.
	 * @return array Answer for the AI.
	 */
	public static function request( string $name, array $input, Connection $connection, string $reason ): array {
		global $wpdb;
		$table = Install::table( 'approvals' );
		$json  = (string) wp_json_encode( $input );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE connection_id = %d AND operation = %s AND input = %s AND status = 'pending' AND expires > %s", $table, $connection->id, $name, $json, current_time( 'mysql', true ) ) );
		if ( ! $id ) {
			$wpdb->insert(
				$table,
				array(
					'connection_id' => $connection->id,
					'user_id'       => $connection->user_id,
					'operation'     => $name,
					'input'         => $json,
					'summary'       => Runner::summary( (array) Runner::get( $name ), $input ),
					'reason'        => $reason,
					'status'        => 'pending',
					'created'       => current_time( 'mysql', true ),
					'expires'       => gmdate( 'Y-m-d H:i:s', time() + self::DAYS * DAY_IN_SECONDS ),
					'result'        => '',
				)
			);
			$id = (int) $wpdb->insert_id;
		}
		// phpcs:enable
		return array(
			'status'      => 'approval_required',
			'approval_id' => $id,
			'reason'      => $reason,
			'message'     => 'Nothing was changed. A person has to approve this exact action in WordPress. Give them the link and check the result later with approval-status.',
			'review_url'  => admin_url( 'admin.php?page=wob-ai&tab=approvals' ),
		);
	}

	/**
	 * How many are waiting.
	 */
	public static function count_pending(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending' AND expires > %s", Install::table( 'approvals' ), current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The latest ones, waiting first.
	 */
	public static function all(): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.*, c.name AS connection, c.level FROM %i p LEFT JOIN %i c ON c.id = p.connection_id ORDER BY p.status = 'pending' DESC, p.id DESC LIMIT 100",
				Install::table( 'approvals' ),
				Install::table( 'connections' )
			),
			ARRAY_A
		);
		return array_map(
			static fn( array $row ): array => array(
				'id'         => (int) $row['id'],
				'operation'  => $row['operation'],
				'label'      => Runner::get( $row['operation'] )['label'] ?? $row['operation'],
				'summary'    => $row['summary'],
				'reason'     => $row['reason'],
				'status'     => self::state( $row ),
				'created'    => $row['created'],
				'expires'    => $row['expires'],
				'connection' => (string) $row['connection'],
				'level'      => (string) $row['level'],
				'input'      => json_decode( $row['input'], true ),
				'decided_by' => $row['decided_by'] ? ( get_userdata( (int) $row['decided_by'] )->display_name ?? '' ) : '',
				'result'     => json_decode( $row['result'], true ),
			),
			$rows
		);
	}

	/**
	 * State, taking the expiry into account.
	 *
	 * @param array $row Row.
	 */
	private static function state( array $row ): string {
		return 'pending' === $row['status'] && $row['expires'] <= current_time( 'mysql', true ) ? 'expired' : $row['status'];
	}

	/**
	 * State of one action, for the connection that asked for it.
	 *
	 * @param int $id            Id.
	 * @param int $connection_id Connection.
	 * @return array|\WP_Error
	 */
	public static function status( int $id, int $connection_id ): array|\WP_Error {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND connection_id = %d', Install::table( 'approvals' ), $id, $connection_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			return new \WP_Error( 'not_found', __( 'There is no such request from this connection.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		return array(
			'approval_id' => $id,
			'status'      => self::state( $row ),
			'result'      => (array) json_decode( $row['result'], true ),
		);
	}

	/**
	 * Approves or rejects. The operation that calls this is only for people.
	 *
	 * @param int  $id      Id.
	 * @param bool $approve Decision.
	 * @return array|\WP_Error
	 */
	public static function decide( int $id, bool $approve ): array|\WP_Error {
		global $wpdb;
		$table = Install::table( 'approvals' );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row || ! Runner::get( $row['operation'] ) ) {
			return new \WP_Error( 'not_found', __( 'That request does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		$definition = (array) Runner::get( $row['operation'] );
		$input      = (array) json_decode( $row['input'], true );
		if ( $approve && ! $definition['can']( $input ) ) {
			return new \WP_Error( 'not_allowed', __( 'Your user could not do this either, so it cannot approve it.', 'wp-open-builder' ), array( 'status' => 403 ) );
		}
		$connection = Connection::find( (int) $row['connection_id'] );
		if ( $approve && ( ! $connection || 'revoked' === $connection->status ) ) {
			return new \WP_Error( 'connection_revoked', __( 'The connection that asked for this was revoked.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		if ( $approve && ( ! $connection->is_active() || Shields::is_paused() ) ) {
			return new \WP_Error( 'connection_paused', __( 'The connection that asked for this is paused or expired. Resume it before approving.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		// Only one attempt can take a request that is still waiting.
		$taken = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE %i SET status = %s, decided = %s, decided_by = %d WHERE id = %d AND status = 'pending' AND expires > %s",
				$table,
				$approve ? 'approved' : 'rejected',
				current_time( 'mysql', true ),
				get_current_user_id(),
				$id,
				current_time( 'mysql', true )
			)
		);
		if ( ! $taken ) {
			return new \WP_Error( 'already_decided', __( 'This request was already decided, or it expired.', 'wp-open-builder' ), array( 'status' => 409 ) );
		}
		if ( ! $approve ) {
			return array( 'status' => 'rejected' );
		}
		$new = isset( $definition['destinations'] ) ? $definition['destinations']( $input ) : array();
		// The context keeps the connection, so the content is still filtered as written by an AI.
		$result = Runner::execute( $row['operation'], $input, new Context( $connection ) );
		$failed = is_wp_error( $result );
		if ( ! $failed ) {
			Destinations::trust( $new );
		}
		$answer = $failed ? array( 'error' => $result->get_error_message() ) : $result;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'status' => $failed ? 'failed' : 'done',
				'result' => (string) wp_json_encode( $answer ),
			),
			array( 'id' => $id )
		);
		return array(
			'status' => $failed ? 'failed' : 'done',
			'result' => $answer,
		);
	}
}
