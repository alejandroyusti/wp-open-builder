<?php
/**
 * Abilities that other plugins register in WordPress.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

use WPOpenBuilder\Settings;

/**
 * They are off until an administrator turns them on, one by one, and then they pass through the same shields.
 */
final class Foreign {

	/**
	 * Every ability that is not ours.
	 *
	 * @return array[]
	 */
	public static function all(): array {
		$enabled = (array) Settings::get( 'ai_abilities' );
		$out     = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( str_starts_with( $ability->get_name(), 'wob/' ) || str_starts_with( $ability->get_name(), 'mcp-adapter/' ) ) {
				continue;
			}
			$out[] = array(
				'name'        => $ability->get_name(),
				'label'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'readonly'    => ! empty( $ability->get_meta()['annotations']['readonly'] ),
				'enabled'     => in_array( $ability->get_name(), $enabled, true ),
			);
		}
		return $out;
	}

	/**
	 * One that is on, as an operation, or null.
	 *
	 * Nobody checked what it does, so whatever it writes waits for a person and what it answers is not trusted.
	 *
	 * @param string $name Name.
	 */
	public static function operation( string $name ): ?array {
		$ability = in_array( $name, (array) Settings::get( 'ai_abilities' ), true ) ? wp_get_ability( $name ) : null;
		if ( ! $ability instanceof \WP_Ability ) {
			return null;
		}
		$reads = ! empty( $ability->get_meta()['annotations']['readonly'] );
		return array(
			'label'       => $ability->get_label(),
			'description' => $ability->get_description(),
			'level'       => $reads ? 'read' : 'admin',
			'writes'      => ! $reads,
			'sensitive'   => ! $reads,
			'person'      => false,
			'untrusted'   => true,
			'tool'        => false,
			'foreign'     => true,
			'input'       => array( 'input' => array( 'description' => 'Input of the ability. Its schema: ' . wp_json_encode( $ability->get_input_schema() ) ) ),
			'required'    => array(),
			'can'         => static fn( array $input ): bool => true === $ability->check_permissions( $input['input'] ?? null ),
			'run'         => static function ( array $input ) use ( $ability ): array|\WP_Error {
				$result = $ability->execute( $input['input'] ?? null );
				return is_wp_error( $result ) ? $result : \WPOpenBuilder\Ai\Untrusted::wrap( $ability->get_name(), array( $result ) );
			},
		);
	}
}
