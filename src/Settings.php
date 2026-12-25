<?php
/**
 * Plugin settings.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder;

/**
 * One option with everything the settings screen shows.
 */
final class Settings {

	public const OPTION = 'wob_settings';

	/**
	 * Default values.
	 */
	public static function defaults(): array {
		return array(
			'post_types'    => array( 'page', 'post' ),
			'breakpoints'   => array(
				'tablet' => 1024,
				'mobile' => 767,
			),
			'content_width' => '1200px',
			// What each role can do in the editor: full, content or none. Administrators are always full.
			'roles'         => array(
				'editor'      => 'full',
				'author'      => 'content',
				'contributor' => 'content',
			),
			// Days that the submissions of the forms are kept. Zero keeps them until someone deletes them.
			'submissions_days' => 0,
			'code_enabled'  => false,
			'ai_enabled'    => false,
			'ai_abilities'  => array(),
			'delete_data'   => false,
		);
	}

	/**
	 * Reads one setting, or all of them.
	 *
	 * @param string $key Name. Empty for all.
	 * @return mixed
	 */
	public static function get( string $key = '' ): mixed {
		$saved = get_option( self::OPTION );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		return '' === $key ? $all : ( $all[ $key ] ?? null );
	}

	/**
	 * Saves some settings, already checked against the schema of the operation.
	 *
	 * @param array $values Values to change.
	 */
	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::get(), array_intersect_key( $values, self::defaults() ) ) );
	}
}
