<?php
/**
 * Pieces of the global design stored one by one, with history.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Design;

use WPOpenBuilder\Document\Revision;
use WPOpenBuilder\Document\Store;

/**
 * Each record is an entry whose content is JSON and whose name is an identifier that survives an export.
 */
final class Records {

	/**
	 * Every record of a type.
	 *
	 * @param string $type Post type.
	 * @return array[] Data of each one, plus id, label and rev.
	 */
	public static function all( string $type ): array {
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'suppress_filters' => false,
			)
		);
		return array_map( array( self::class, 'read' ), $posts );
	}

	/**
	 * Data of a record.
	 *
	 * @param \WP_Post $post Entry.
	 */
	private static function read( \WP_Post $post ): array {
		$data = json_decode( $post->post_content, true );
		return array(
			'id'    => $post->post_name,
			'label' => $post->post_title,
			'rev'   => Revision::token( $post->ID ),
		) + ( is_array( $data ) ? $data : array() );
	}

	/**
	 * One record.
	 *
	 * @param string $type Post type.
	 * @param string $id   Identifier.
	 */
	public static function get( string $type, string $id ): ?array {
		$post = get_post( Store::by_ref( $type, $id ) );
		return $post && $post->post_type === $type ? self::read( $post ) : null;
	}

	/**
	 * Creates or changes a record.
	 *
	 * @param string      $type  Post type.
	 * @param string      $id    Identifier. Empty to create one from the label.
	 * @param string      $label Name for people.
	 * @param array       $data  Data.
	 * @param string|null $rev   Token the caller had read.
	 * @return array|\WP_Error The record.
	 */
	public static function save( string $type, string $id, string $label, array $data, ?string $rev = null ): array|\WP_Error {
		$post_id = Store::by_ref( $type, $id );
		if ( $post_id ) {
			$turn = Revision::claim( $post_id, $rev );
			if ( is_wp_error( $turn ) ) {
				return $turn;
			}
		}
		$saved = Store::without_kses(
			static fn() => wp_insert_post(
				wp_slash(
					array(
						'ID'           => $post_id,
						'post_type'    => $type,
						'post_status'  => 'publish',
						'post_name'    => '' === $id ? sanitize_title( $label ) : $id,
						'post_title'   => $label,
						'post_content' => (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					)
				),
				true
			)
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$post = get_post( $saved );
		return $post ? self::read( $post ) : new \WP_Error( 'not_saved', __( 'It could not be saved.', 'wp-open-builder' ) );
	}

	/**
	 * Sends a record to the trash.
	 *
	 * @param string $type Post type.
	 * @param string $id   Identifier.
	 * @return int Entry id, or 0 if it was not there.
	 */
	public static function trash( string $type, string $id ): int {
		$post_id = Store::by_ref( $type, $id );
		return $post_id && wp_trash_post( $post_id ) ? $post_id : 0;
	}

	/**
	 * Registers the types.
	 */
	public static function boot(): void {
		add_action(
			'init',
			static function (): void {
				foreach ( array( 'wob_class', 'wob_variables' ) as $type ) {
					register_post_type(
						$type,
						array(
							'public'          => false,
							'supports'        => array( 'title', 'editor', 'revisions' ),
							'capability_type' => 'page',
							'can_export'      => true,
						)
					);
				}
			},
			5
		);
	}
}
