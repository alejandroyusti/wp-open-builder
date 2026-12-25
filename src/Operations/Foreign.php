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
	 * One that is on, or null.
	 *
	 * @param string $name Name.
	 */
	public static function enabled( string $name ): ?\WP_Ability {
		$ability = in_array( $name, (array) Settings::get( 'ai_abilities' ), true ) ? wp_get_ability( $name ) : null;
		return $ability instanceof \WP_Ability ? $ability : null;
	}
}
