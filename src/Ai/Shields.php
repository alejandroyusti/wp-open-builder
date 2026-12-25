<?php
/**
 * Decides whether an AI can do something, needs a person, or cannot do it at all.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

/**
 * It assumes that the AI may have been deceived. That is why it looks at the action, never at the reasons.
 */
final class Shields {

	/** Writes per minute before a connection is paused. */
	private const WRITES_PER_MINUTE = 60;

	/**
	 * Whether every AI connection is paused.
	 */
	public static function is_paused(): bool {
		return (bool) get_option( 'wob_ai_paused' );
	}

	/**
	 * Whether a person is acting: signed in through the browser, not with a credential nor from the console.
	 */
	public static function is_person(): bool {
		return null === Connection::current() && is_user_logged_in() && ! ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * First check: is this connection allowed to use this operation?
	 *
	 * @param array $definition Operation.
	 * @param array $input      Input.
	 * @return true|\WP_Error
	 */
	public static function check( array $definition, array $input ): true|\WP_Error {
		if ( $definition['person'] && ! self::is_person() ) {
			return self::deny( 'person_only', __( 'Only a person can do this, from the WordPress dashboard.', 'wp-open-builder' ) );
		}
		$connection = Connection::current();
		if ( ! $connection ) {
			return true;
		}
		if ( self::is_paused() || ! $connection->is_active() ) {
			return self::deny( 'connection_paused', __( 'This connection is paused, expired or revoked. A person has to review it in WordPress, under AI, Connections.', 'wp-open-builder' ) );
		}
		$level = self::level( $definition, $input );
		if ( ! $connection->reaches( $level ) ) {
			return self::deny(
				'level_too_low',
				sprintf(
					/* translators: 1: level of the connection, 2: level needed. */
					__( 'This connection has the "%1$s" level and this needs "%2$s". It cannot raise its own level: a person has to connect again and choose another one.', 'wp-open-builder' ),
					$connection->level,
					$level
				)
			);
		}
		return true;
	}

	/**
	 * Level that an operation needs for this input.
	 *
	 * @param array $definition Operation.
	 * @param array $input      Input.
	 */
	public static function level( array $definition, array $input ): string {
		return is_callable( $definition['level'] ) ? $definition['level']( $input ) : $definition['level'];
	}

	/**
	 * Second check: does a person have to approve it?
	 *
	 * @param array      $definition Operation.
	 * @param array      $input      Input.
	 * @param Connection $connection Connection.
	 * @return string Reason, or an empty string.
	 */
	public static function needs_approval( array $definition, array $input, Connection $connection ): string {
		$sensitive = is_callable( $definition['sensitive'] ) ? $definition['sensitive']( $input ) : $definition['sensitive'];
		if ( $sensitive ) {
			return 'sensitive';
		}
		if ( isset( $definition['destinations'] ) && array_diff( $definition['destinations']( $input ), Destinations::known() ) ) {
			return 'new_destination';
		}
		if ( $connection->is_cautious() && in_array( self::level( $definition, $input ), array( 'publish', 'admin' ), true ) ) {
			return 'cautious';
		}
		return '';
	}

	/**
	 * Third check: is it going too fast? If so, the connection is paused and the administrator is told.
	 *
	 * @param Connection $connection Connection.
	 * @return true|\WP_Error
	 */
	public static function limit( Connection $connection ): true|\WP_Error {
		$key   = 'wob_rate_' . $connection->id . '_' . floor( time() / MINUTE_IN_SECONDS );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 2 * MINUTE_IN_SECONDS );
		if ( $count <= self::WRITES_PER_MINUTE ) {
			return true;
		}
		if ( $connection->id ) {
			Connection::update( $connection->id, array( 'status' => 'paused' ) );
			Notices::connection_paused( $connection );
		}
		return self::deny( 'too_many_changes', __( 'Too many changes in one minute. The connection was paused and a person has to resume it.', 'wp-open-builder' ), 429 );
	}

	/**
	 * A refusal.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private static function deny( string $code, string $message, int $status = 403 ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
