<?php
/**
 * Operations about connections, approvals and activity.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Approvals;
use WPOpenBuilder\Ai\Connection;
use WPOpenBuilder\Ai\Destinations;
use WPOpenBuilder\Settings;

/**
 * Those that decide something are only for people.
 */
final class Assistants {

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$admin = static fn(): bool => current_user_can( 'manage_options' );
		$id    = array( 'type' => 'integer' );

		Runner::add(
			'activity-list',
			array(
				'label'       => __( 'Activity', 'wp-open-builder' ),
				'description' => 'Latest changes, with an id to undo each one. An AI only sees its own.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array(
					'connection' => $id,
					'page'       => $id,
				),
				'can'         => static fn(): bool => null !== Connection::current() || current_user_can( 'manage_options' ),
				'run'         => static fn( array $input, Context $context ): array => array( 'activity' => Activity::latest( $context->connection ? max( 1, $context->connection->id ) : (int) ( $input['connection'] ?? 0 ), (int) ( $input['page'] ?? 1 ) ) ),
			)
		);
		Runner::add(
			'activity-undo',
			array(
				'label'       => __( 'Undo a change', 'wp-open-builder' ),
				'description' => 'Undoes one change by its activity_id. An AI can only undo its own changes. If there were later changes it answers with a conflict; use force only if the person accepts losing them.',
				'level'       => static fn( array $input ): string => Runner::level_of_row( (int) ( $input['id'] ?? 0 ) ),
				'tool'        => true,
				'input'       => array(
					'id'    => $id,
					'force' => array( 'type' => 'boolean' ),
				),
				'required'    => array( 'id' ),
				'sensitive'   => static fn( array $input ): bool => ! empty( $input['force'] ),
				'can'         => static function ( array $input ): bool {
					$row = Activity::row( (int) $input['id'] );
					return $row && ( Connection::current() ? Connection::current()->id === (int) $row['connection_id'] : current_user_can( 'manage_options' ) || get_current_user_id() === (int) $row['user_id'] );
				},
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					return $context->dry_run ? array() : Activity::undo( (int) $input['id'], ! empty( $input['force'] ) );
				},
				/* translators: %d: number of the change. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Undo change %d', 'wp-open-builder' ), $input['id'] ),
			)
		);
		Runner::add(
			'approval-status',
			array(
				'label'       => __( 'State of a request', 'wp-open-builder' ),
				'description' => 'Tells whether a person already approved an action that you asked for, and its result.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array( 'approval_id' => $id ),
				'required'    => array( 'approval_id' ),
				'can'         => static fn(): bool => null !== Connection::current(),
				'run'         => static fn( array $input, Context $context ): array|\WP_Error => Approvals::status( (int) $input['approval_id'], $context->connection->id ?? 0 ),
			)
		);
		Runner::add(
			'approval-list',
			array(
				'label'       => __( 'Requests waiting for a person', 'wp-open-builder' ),
				'description' => 'Actions that wait for approval.',
				'level'       => 'read',
				'person'      => true,
				'can'         => $admin,
				'run'         => static fn(): array => array( 'approvals' => Approvals::all() ),
			)
		);
		Runner::add(
			'approval-decide',
			array(
				'label'       => __( 'Approve or reject a request', 'wp-open-builder' ),
				'description' => 'Decides about an action that an AI asked for.',
				'level'       => 'admin',
				'person'      => true,
				'input'       => array(
					'id'      => $id,
					'approve' => array( 'type' => 'boolean' ),
				),
				'required'    => array( 'id', 'approve' ),
				'can'         => $admin,
				'run'         => static fn( array $input ): array|\WP_Error => Approvals::decide( (int) $input['id'], $input['approve'] ),
				/* translators: %d: number of the request. */
				'summary'     => static fn( array $input ): string => sprintf( empty( $input['approve'] ) ? __( 'Reject request %d', 'wp-open-builder' ) : __( 'Approve request %d', 'wp-open-builder' ), $input['id'] ),
			)
		);
		Runner::add(
			'connection-list',
			array(
				'label'       => __( 'AI connections', 'wp-open-builder' ),
				'description' => 'Connections and their level.',
				'level'       => 'admin',
				'person'      => true,
				'writes'      => false,
				'can'         => $admin,
				'run'         => static fn(): array => array(
					'connections'  => Connection::all(),
					'paused'       => \WPOpenBuilder\Ai\Shields::is_paused(),
					'destinations' => Destinations::known(),
				),
			)
		);
		Runner::add(
			'connection-update',
			array(
				'label'       => __( 'Pause, resume or revoke a connection', 'wp-open-builder' ),
				'description' => 'Changes the state of a connection.',
				'level'       => 'admin',
				'person'      => true,
				'input'       => array(
					'id'     => $id,
					'status' => array(
						'type' => 'string',
						'enum' => array( 'active', 'paused', 'revoked' ),
					),
				),
				'required'    => array( 'id', 'status' ),
				'can'         => $admin,
				'run'         => static function ( array $input ): array|\WP_Error {
					$connection = Connection::find( (int) $input['id'] );
					if ( ! $connection || 'revoked' === $connection->status ) {
						return new \WP_Error( 'connection_revoked', __( 'A revoked connection cannot come back. Connect again.', 'wp-open-builder' ), array( 'status' => 400 ) );
					}
					Connection::update( $connection->id, array( 'status' => $input['status'] ) );
					if ( 'revoked' === $input['status'] ) {
						\WPOpenBuilder\Ai\Tokens::revoke_all( $connection->id );
					}
					return array( 'connections' => Connection::all() );
				},
			)
		);
		Runner::add(
			'ai-pause',
			array(
				'label'       => __( 'Pause every AI', 'wp-open-builder' ),
				'description' => 'Stops every connection at once, or lets them work again.',
				'level'       => 'admin',
				'person'      => true,
				'input'       => array( 'paused' => array( 'type' => 'boolean' ) ),
				'required'    => array( 'paused' ),
				'can'         => $admin,
				'run'         => static function ( array $input ): array {
					update_option( 'wob_ai_paused', $input['paused'] ? '1' : '', true );
					return array( 'paused' => $input['paused'] );
				},
			)
		);
		Runner::add(
			'destination-remove',
			array(
				'label'       => __( 'Forget a destination', 'wp-open-builder' ),
				'description' => 'Removes an email or address from the ones that an AI can use without asking.',
				'level'       => 'admin',
				'person'      => true,
				'input'       => array( 'destination' => array( 'type' => 'string' ) ),
				'required'    => array( 'destination' ),
				'can'         => $admin,
				'run'         => static function ( array $input ): array {
					Destinations::forget( $input['destination'] );
					return array( 'destinations' => Destinations::known() );
				},
			)
		);
		Runner::add(
			'capability-list',
			array(
				'label'       => __( 'Abilities of other plugins', 'wp-open-builder' ),
				'description' => 'Abilities of other plugins and whether an AI can use them.',
				'level'       => 'admin',
				'person'      => true,
				'writes'      => false,
				'can'         => $admin,
				'run'         => static fn(): array => array( 'capabilities' => Foreign::all() ),
			)
		);
		Runner::add(
			'capability-enable',
			array(
				'label'       => __( 'Allow abilities of other plugins', 'wp-open-builder' ),
				'description' => 'Chooses which abilities of other plugins an AI can use.',
				'level'       => 'admin',
				'person'      => true,
				'input'       => array(
					'names' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
				'required'    => array( 'names' ),
				'can'         => $admin,
				'run'         => static function ( array $input ): array {
					Settings::update( array( 'ai_abilities' => array_values( array_intersect( $input['names'], array_column( Foreign::all(), 'name' ) ) ) ) );
					return array( 'capabilities' => Foreign::all() );
				},
			)
		);
	}
}
