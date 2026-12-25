<?php
/**
 * Styles shared by several elements.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Design;

use WPOpenBuilder\Document\Usage;
use WPOpenBuilder\Styles\Css;
use WPOpenBuilder\Styles\Sheet;

/**
 * One record per class.
 */
final class Classes {

	private const TYPE = 'wob_class';

	/** Classes already read in this request. */
	private static ?array $all = null;

	/**
	 * Every class.
	 *
	 * @return array[]
	 */
	public static function all(): array {
		self::$all ??= Records::all( self::TYPE );
		return self::$all;
	}

	/**
	 * Creates or changes a class and refreshes the pages that use it.
	 *
	 * @param string      $id     Identifier. Empty to create.
	 * @param string      $label  Name for people.
	 * @param array       $data   Has styles, parts and css.
	 * @param string|null $rev    Token.
	 * @param array       $issues Receives what was dropped.
	 * @return array|\WP_Error
	 */
	public static function save( string $id, string $label, array $data, ?string $rev = null, array &$issues = array() ): array|\WP_Error {
		$parts = array();
		foreach ( is_array( $data['parts'] ?? null ) ? $data['parts'] : array() as $part => $styles ) {
			$parts[ sanitize_key( (string) $part ) ] = Css::styles( $styles, $issues );
		}
		$saved     = Records::save(
			self::TYPE,
			$id,
			$label,
			array_filter(
				array(
					'styles' => Css::styles( $data['styles'] ?? array(), $issues ),
					'parts'  => array_filter( $parts ),
					'css'    => Css::custom( (string) ( $data['css'] ?? '' ) ),
				)
			),
			$rev
		);
		self::$all = null;
		if ( ! is_wp_error( $saved ) ) {
			self::refresh( $saved['id'] );
		}
		return $saved;
	}

	/**
	 * Refreshes the pages that use a class.
	 *
	 * @param string $id Class.
	 * @return int[] The pages.
	 */
	public static function refresh( string $id ): array {
		self::$all = null;
		$documents = Usage::documents( 'class', $id );
		array_map( array( Sheet::class, 'reset' ), $documents );
		return $documents;
	}

	/**
	 * Sends a class to the trash.
	 *
	 * @param string $id Class.
	 */
	public static function trash( string $id ): int {
		$post_id = Records::trash( self::TYPE, $id );
		self::refresh( $id );
		return $post_id;
	}
}
