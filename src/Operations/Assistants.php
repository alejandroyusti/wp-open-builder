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
	 * Operations that are not a tool of their own.
	 *
	 * @param string $query Words.
	 * @param string $name  Exact name.
	 */
	private static function find( string $query, string $name ): array|\WP_Error {
		$name = (string) preg_replace( '#^wob/#', '', $name );
		if ( '' !== $name ) {
			$definition = Runner::get( $name );
			if ( ! $definition || ( $definition['person'] && Connection::current() ) ) {
				return new \WP_Error( 'unknown_operation', __( 'That operation does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
			}
			return array(
				'name'        => $name,
				'description' => $definition['description'],
				'input'       => Runner::schema( $definition ),
			);
		}
		$found = array();
		$names = array_merge( array_keys( Runner::all() ), array_values( (array) Settings::get( 'ai_abilities' ) ) );
		$words = preg_split( '/\W+/', strtolower( $query ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( $names as $each ) {
			$definition = Runner::get( $each );
			if ( ! $definition || $definition['tool'] || $definition['person'] ) {
				continue;
			}
			$text = strtolower( $each . ' ' . $definition['description'] );
			if ( ! $words || array_filter( $words, static fn( string $word ): bool => str_contains( $text, rtrim( $word, 's' ) ) ) ) {
				$found[] = array(
					'name'        => $each,
					'description' => $definition['description'],
					'level'       => is_string( $definition['level'] ) ? $definition['level'] : 'depends on the input',
					'approval'    => true === $definition['sensitive'],
				);
			}
		}
		return array( 'operations' => $found );
	}

	/**
	 * Adds the operations.
	 */
	public static function register(): void {
		$admin = static fn(): bool => current_user_can( 'manage_options' );
		$id    = array( 'type' => 'integer' );
		// Whoever connected an AI can see and stop that connection.
		$anyone = static fn(): bool => current_user_can( 'edit_posts' );
		$theirs = static fn(): array => Connection::all( current_user_can( 'manage_options' ) ? 0 : get_current_user_id() );

		Runner::add(
			'operation-find',
			array(
				'label'       => __( 'Find operations', 'wp-open-builder' ),
				'description' => 'Finds what else can be done and that is not a tool of its own: users, settings, plugins, comments, forms, library, classes, imports and more, plus abilities of other plugins that the administrator allowed. Without a query it lists them all. With a name it answers its input.',
				'level'       => 'read',
				'tool'        => true,
				'input'       => array(
					'query' => array(
						'type'        => 'string',
						'description' => 'Words in English, for example "comment" or "plugin".',
					),
					'name'  => array(
						'type'        => 'string',
						'description' => 'Exact name, to get its input.',
					),
				),
				'can'         => static fn(): bool => is_user_logged_in(),
				'run'         => static fn( array $input ): array|\WP_Error => self::find( (string) ( $input['query'] ?? '' ), (string) ( $input['name'] ?? '' ) ),
			)
		);
		Runner::add(
			'operation-run',
			array(
				'label'       => __( 'Run an operation', 'wp-open-builder' ),
				'description' => 'Runs an operation found with operation-find. It has the same permissions, approvals and history as the rest.',
				'level'       => 'read',
				'writes'      => false,
				'post'        => true,
				'tool'        => true,
				'input'       => array(
					'name'  => array( 'type' => 'string' ),
					'input' => array(
						'type'        => 'object',
						'description' => 'Input of the operation. It accepts dry_run if the operation writes.',
					),
				),
				'required'    => array( 'name' ),
				'can'         => static fn(): bool => is_user_logged_in(),
				'run'         => static function ( array $input ): array|\WP_Error {
					$name = (string) preg_replace( '#^wob/#', '', $input['name'] );
					return 'operation-run' === $name ? new \WP_Error( 'unknown_operation', __( 'That operation does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) ) : Runner::run( $name, (array) ( $input['input'] ?? array() ) );
				},
			)
		);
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
				'run'         => static function ( array $input, Context $context ): array {
					// A password that nobody registered has no activity, and zero would mean everything.
					$of = $context->connection ? $context->connection->id : (int) ( $input['connection'] ?? 0 );
					return array( 'activity' => $context->connection && ! $of ? array() : Activity::latest( $of, (int) ( $input['page'] ?? 1 ) ) );
				},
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
				// What a person approved is not taken back alone: undoing can turn on some code, a plugin or a setting.
				'sensitive'   => static fn( array $input ): bool => ! empty( $input['force'] ) || in_array( Activity::row( (int) $input['id'] )['operation'] ?? '', array( 'snippet-save', 'snippet-delete', 'file-write', 'settings-save', 'extension-change' ), true ),
				'destinations' => static fn( array $input ): array => Undo::destinations( (array) json_decode( Activity::row( (int) $input['id'] )['undo_data'] ?? '', true ) ),
				'can'         => static function ( array $input ): bool {
					$row   = Activity::row( (int) $input['id'] );
					$owner = $row && ( Connection::current() ? Connection::current()->id === (int) $row['connection_id'] : current_user_can( 'manage_options' ) || get_current_user_id() === (int) $row['user_id'] );
					// Who lost a permission cannot use it to go back either.
					$definition = Runner::get( $row['operation'] ?? '' );
					return $owner && ( $definition ? $definition['can']( (array) json_decode( $row['input'], true ) ) : current_user_can( 'manage_options' ) );
				},
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					return $context->dry_run ? array() : Activity::undo( (int) $input['id'], ! empty( $input['force'] ) );
				},
				/* translators: 1: number of the change, 2: what it did. */
				'summary'     => static fn( array $input ): string => sprintf( __( 'Undo change %1$d: %2$s', 'wp-open-builder' ), $input['id'], Activity::row( (int) $input['id'] )['summary'] ?? '' ),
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
				'can'         => $anyone,
				'run'         => static fn(): array => array( 'connections' => $theirs() ) + ( current_user_can( 'manage_options' ) ? array(
					'paused'       => \WPOpenBuilder\Ai\Shields::is_paused(),
					'destinations' => Destinations::known(),
				) : array() ),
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
				'can'         => $anyone,
				'run'         => static function ( array $input ) use ( $theirs ): array|\WP_Error {
					$connection = Connection::find( (int) $input['id'] );
					if ( ! $connection || 'revoked' === $connection->status || ( get_current_user_id() !== $connection->user_id && ! current_user_can( 'manage_options' ) ) ) {
						return new \WP_Error( 'connection_revoked', __( 'A revoked connection cannot come back. Connect again.', 'wp-open-builder' ), array( 'status' => 400 ) );
					}
					if ( 'revoked' === $input['status'] ) {
						$connection->revoke();
					} else {
						Connection::update( $connection->id, array( 'status' => $input['status'] ) );
					}
					return array( 'connections' => $theirs() );
				},
			)
		);
		Runner::add(
			'password-create',
			array(
				'label'       => __( 'Password for a local tool', 'wp-open-builder' ),
				'description' => 'Creates an application password that only opens the AI address, for tools that cannot connect with a button.',
				'level'       => 'admin',
				'person'      => true,
				'quiet'       => true,
				'input'       => array(
					'name'  => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 80,
					),
					'level' => array(
						'type' => 'string',
						'enum' => array_keys( Connection::LEVELS ),
					),
					'days'  => array(
						'type'    => 'integer',
						'minimum' => 0,
						'maximum' => 365,
						'default' => 90,
					),
				),
				'required'    => array( 'name', 'level' ),
				'can'         => static fn( array $input ): bool => current_user_can( 'edit_posts' ) && in_array( $input['level'] ?? 'read', \WPOpenBuilder\Ai\OAuth::levels(), true ),
				'run'         => static function ( array $input, Context $context ) use ( $theirs ): array|\WP_Error {
					if ( ! wp_is_application_passwords_available_for_user( get_current_user_id() ) ) {
						return new \WP_Error( 'no_passwords', __( 'WordPress only allows these passwords on sites with HTTPS, and a security plugin can also turn them off.', 'wp-open-builder' ), array( 'status' => 409 ) );
					}
					if ( $context->dry_run ) {
						return array();
					}
					$made = \WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'WP Open Builder: ' . sanitize_text_field( $input['name'] ) . ' ' . gmdate( 'Y-m-d H:i:s' ) ) );
					if ( is_wp_error( $made ) ) {
						return $made;
					}
					Connection::create( get_current_user_id(), $made[1]['uuid'], sanitize_text_field( $input['name'] ), 'password', $input['level'], (int) $input['days'] );
					return array(
						'user'        => wp_get_current_user()->user_login,
						'password'    => \WP_Application_Passwords::chunk_password( $made[0] ),
						'url'         => \WPOpenBuilder\Ai\Server::url(),
						'connections' => $theirs(),
					);
				},
			)
		);
		Runner::add(
			'ai-setup',
			array(
				'label'       => __( 'Turn on the AI control', 'wp-open-builder' ),
				'description' => 'Installs the official MCP Adapter of WordPress if it is missing and opens the address for the AI.',
				'level'       => 'admin',
				'person'      => true,
				'input'       => array( 'on' => array( 'type' => 'boolean' ) ),
				'required'    => array( 'on' ),
				'can'         => static fn( array $input ): bool => current_user_can( 'manage_options' ) && ( empty( $input['on'] ) || \WPOpenBuilder\Ai\Server::is_ready() || ( current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ) ) ),
				'run'         => static function ( array $input, Context $context ): array|\WP_Error {
					if ( $context->dry_run ) {
						return array();
					}
					if ( $input['on'] && ! \WPOpenBuilder\Ai\Server::is_ready() ) {
						foreach ( array( 'install', 'activate' ) as $action ) {
							$done = Extensions::change( 'plugin', $action, 'mcp-adapter', $context );
							if ( is_wp_error( $done ) ) {
								return $done;
							}
						}
						$context->undo = array();
					}
					Settings::update( array( 'ai_enabled' => $input['on'] ) );
					return array( 'on' => $input['on'] );
				},
			)
		);
		Runner::add(
			'ai-check',
			array(
				'label'       => __( 'Check the AI connection', 'wp-open-builder' ),
				'description' => 'Checks what a hosting usually breaks: addresses, HTTPS and the header with the credential.',
				'level'       => 'admin',
				'person'      => true,
				'writes'      => false,
				'can'         => $admin,
				'run'         => static fn(): array => \WPOpenBuilder\Ai\Health::check(),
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
