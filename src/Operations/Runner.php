<?php
/**
 * The single layer that every change goes through.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Ai\Approvals;
use WPOpenBuilder\Ai\Connection;
use WPOpenBuilder\Ai\Shields;

/**
 * Registers operations as WordPress abilities. The editor calls them by REST, the AI by MCP
 * and the console by WP-CLI, and all of them find the same checks here.
 */
final class Runner {

	/**
	 * Definitions by name.
	 *
	 * @var array<string, array>
	 */
	private static array $operations = array();

	/**
	 * Adds an operation. This is the only way to do it, so none can skip a step.
	 *
	 * @param string $name       Name, for example document-save.
	 * @param array  $definition Has: label, description, input (properties), required, level, can and run.
	 *                           "level" is the lowest connection level that can use it: read, draft, publish or admin,
	 *                           or a function that receives the input and answers one of them.
	 *                           "can" checks the WordPress user. "run" does the work.
	 *                           Optional: sensitive (needs approval, true or a function), person (never for an AI),
	 *                           untrusted (returns text of strangers), destinations (function that lists where data
	 *                           would be sent), writes (false if it only reads), tool (true to show it to the AI
	 *                           directly), summary (function that explains it in plain words).
	 */
	public static function add( string $name, array $definition ): void {
		foreach ( array( 'label', 'description', 'level', 'can', 'run' ) as $required ) {
			if ( empty( $definition[ $required ] ) ) {
				// Without its classification an operation does not exist.
				_doing_it_wrong( __METHOD__, esc_html( "The operation $name does not declare \"$required\"." ), '1.0.0' );
				return;
			}
		}
		self::$operations[ $name ] = $definition + array(
			'input'     => array(),
			'required'  => array(),
			'writes'    => 'read' !== $definition['level'],
			'sensitive' => false,
			'person'    => false,
			'untrusted' => false,
			'tool'      => false,
		);
	}

	/**
	 * Every definition.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		if ( ! self::$operations ) {
			Documents::register();
			Design::register();
			Library::register();
			Tools::register();
			Code::register();
			Content::register();
			Site::register();
			Assistants::register();
			/**
			 * Lets other plugins add operations with WPOpenBuilder\Operations\Runner::add().
			 */
			do_action( 'wob_register_operations' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		return self::$operations;
	}

	/**
	 * One operation, ours or an ability of another plugin that an administrator turned on.
	 *
	 * @param string $name Name.
	 */
	public static function get( string $name ): ?array {
		return self::all()[ $name ] ?? Foreign::operation( $name );
	}

	/**
	 * Publishes the operations as abilities.
	 */
	public static function boot(): void {
		add_action(
			'wp_abilities_api_categories_init',
			static function (): void {
				wp_register_ability_category(
					'wob',
					array(
						'label'       => 'WP Open Builder',
						'description' => __( 'Pages, design and content of the site.', 'wp-open-builder' ),
					)
				);
			}
		);
		add_action(
			'wp_abilities_api_init',
			static function (): void {
				foreach ( self::all() as $name => $definition ) {
					wp_register_ability(
						'wob/' . $name,
						array(
							'label'               => $definition['label'],
							'description'         => $definition['description'],
							'category'            => 'wob',
							'input_schema'        => self::schema( $definition ),
							'output_schema'       => array( 'type' => 'object' ),
							'permission_callback' => static function ( $input = array() ) use ( $name ): bool|\WP_Error {
								$allowed = self::check( $name, (array) $input );
								return is_wp_error( $allowed ) ? self::explain( $allowed ) : $allowed;
							},
							'execute_callback'    => static fn( $input = array() ): array|\WP_Error => self::run( $name, (array) $input ),
							'meta'                => array(
								'show_in_rest' => true,
								'annotations'  => array(
									// WordPress asks for a GET request when this is true, and some inputs do not fit in an address.
									'readonly'    => $definition['writes'] || ! empty( $definition['post'] ) ? null : true,
									'destructive' => true === $definition['sensitive'] ? true : null,
								),
							),
						)
					);
				}
			}
		);
	}

	/**
	 * Level that a past operation needed, which is also the one needed to undo it.
	 *
	 * @param int $id Row of the activity.
	 */
	public static function level_of_row( int $id ): string {
		$row = Activity::row( $id );
		if ( ! $row || ! isset( self::all()[ $row['operation'] ] ) ) {
			return 'read';
		}
		$level = self::all()[ $row['operation'] ]['level'];
		if ( is_string( $level ) ) {
			return $level;
		}
		// An entry that was a draft may be published by now.
		$undo   = (array) json_decode( $row['undo_data'], true );
		$public = array( 'publish', 'future', 'private' );
		return array_intersect( array( get_post_status( (int) ( $undo['id'] ?? 0 ) ), $undo['fields']['post_status'] ?? '', $undo['status'] ?? '' ), $public ) ? 'publish' : 'draft';
	}

	/**
	 * JSON schema of the input.
	 *
	 * @param array $definition Definition.
	 */
	public static function schema( array $definition ): array {
		$properties = $definition['input'];
		if ( $definition['writes'] ) {
			$properties['dry_run'] = array(
				'type'        => 'boolean',
				'description' => 'Checks everything and answers what would happen, without saving.',
			);
		}
		// An object with no properties would become a list in JSON, so it is left out.
		return array( 'type' => 'object' ) + ( $properties ? array( 'properties' => $properties ) : array() ) + array(
			'required'             => $definition['required'],
			'additionalProperties' => false,
			'default'              => array(),
		);
	}

	/**
	 * Operations that WordPress answers to a GET request, for our own screens.
	 *
	 * @return string[]
	 */
	public static function reads(): array {
		return array_keys( array_filter( self::all(), static fn( array $definition ): bool => ! $definition['writes'] && empty( $definition['post'] ) ) );
	}

	/**
	 * Step 1: identity and permission.
	 *
	 * @param string $name  Operation.
	 * @param array  $input Input.
	 * @return true|\WP_Error
	 */
	public static function check( string $name, array $input ): true|\WP_Error {
		$definition = self::get( $name );
		if ( ! $definition ) {
			return new \WP_Error( 'unknown_operation', __( 'That operation does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		$allowed = Shields::check( $definition, $input );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( ! $definition['can']( $input ) ) {
			return new \WP_Error( 'not_allowed', __( 'Your WordPress user does not have permission for this.', 'wp-open-builder' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Runs an operation with every step.
	 *
	 * @param string $name  Operation.
	 * @param array  $input Input.
	 * @return array|\WP_Error
	 */
	public static function run( string $name, array $input ): array|\WP_Error {
		$allowed = self::check( $name, $input );
		if ( is_wp_error( $allowed ) ) {
			return self::explain( $allowed );
		}
		$definition = (array) self::get( $name );
		$input      = self::valid( $definition, $input );
		if ( is_wp_error( $input ) ) {
			return self::explain( $input );
		}
		$connection = Connection::current();
		$dry_run    = $definition['writes'] && ! empty( $input['dry_run'] );
		unset( $input['dry_run'] );

		if ( $connection && $definition['writes'] ) {
			$limit = Shields::limit( $connection );
			if ( is_wp_error( $limit ) ) {
				return self::explain( $limit );
			}
			$reason = Shields::needs_approval( $definition, $input, $connection );
			if ( '' !== $reason ) {
				// A person is only bothered with something that can be done.
				$trial = empty( $definition['foreign'] ) ? self::execute( $name, $input, new Context( $connection, true ) ) : array();
				if ( is_wp_error( $trial ) ) {
					return self::explain( $trial );
				}
				if ( $dry_run ) {
					return array(
						'dry_run'           => true,
						'approval_required' => $reason,
					);
				}
				return Approvals::request( $name, $input, $connection, $reason );
			}
		}
		$result = self::execute( $name, $input, new Context( $connection, $dry_run ) );
		return is_wp_error( $result ) ? self::explain( $result ) : $result;
	}

	/**
	 * Last steps: does the work and writes it down.
	 *
	 * Only this class and the approvals call it.
	 *
	 * @param string  $name    Operation.
	 * @param array   $input   Input.
	 * @param Context $context Who asks and how.
	 * @return array|\WP_Error
	 */
	public static function execute( string $name, array $input, Context $context ): array|\WP_Error {
		$definition = (array) self::get( $name );
		if ( $context->dry_run && ! empty( $definition['foreign'] ) ) {
			return new \WP_Error( 'no_dry_run', __( 'This ability belongs to another plugin and cannot be tried without doing it.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		$input = self::valid( $definition, $input );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		foreach ( $definition['input'] as $key => $property ) {
			if ( isset( $property['default'] ) ) {
				$input[ $key ] ??= $property['default'];
			}
		}
		$result = $definition['run']( $input, $context );
		if ( ! is_wp_error( $result ) && $context->issues ) {
			$result['warnings'] = $context->issues;
		}
		if ( $context->dry_run ) {
			return is_wp_error( $result ) ? $result : array( 'dry_run' => true ) + $result;
		}
		if ( $definition['untrusted'] && $context->connection && ! is_wp_error( $result ) ) {
			$context->connection->become_cautious();
		}
		if ( ( $definition['writes'] && empty( $definition['quiet'] ) ) || ( $definition['untrusted'] && $context->connection ) ) {
			$activity = Activity::write( $name, $input, $context, $result, self::summary( $definition, $input ) );
			if ( ! is_wp_error( $result ) ) {
				$result['activity_id'] = $activity;
			}
		}
		return $result;
	}

	/**
	 * Checks the input against its schema.
	 *
	 * @param array $definition Operation.
	 * @param array $input      Input.
	 * @return array|\WP_Error The input with the right types.
	 */
	private static function valid( array $definition, array $input ): array|\WP_Error {
		$schema = array( 'default' => null ) + self::schema( $definition );
		$valid  = rest_validate_value_from_schema( $input, $schema, 'input' );
		// WordPress checks the types but does not convert them: "1" is a valid number for it.
		return is_wp_error( $valid ) ? $valid : (array) rest_sanitize_value_from_schema( $input, $schema );
	}

	/**
	 * What an operation does, in plain words.
	 *
	 * @param array $definition Definition.
	 * @param array $input      Input.
	 */
	public static function summary( array $definition, array $input ): string {
		return isset( $definition['summary'] ) ? (string) $definition['summary']( $input ) : $definition['label'];
	}

	/**
	 * Adds the code to the message, because MCP only delivers the message to the AI.
	 *
	 * @param \WP_Error $error Error.
	 */
	private static function explain( \WP_Error $error ): \WP_Error {
		if ( ! Connection::current() ) {
			return $error;
		}
		$data = $error->get_error_data();
		$rev  = is_array( $data ) && isset( $data['rev'] ) ? ' Current rev: ' . $data['rev'] : '';
		return new \WP_Error( $error->get_error_code(), '[' . $error->get_error_code() . '] ' . $error->get_error_message() . $rev, $data );
	}
}
