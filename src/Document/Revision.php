<?php
/**
 * Stops two people, or a person and an AI, from overwriting each other.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Document;

/**
 * The token joins a counter and a fingerprint, so a change made by another plugin is noticed too.
 */
final class Revision {

	private const COUNTER = '_wob_rev';

	/**
	 * Current token of an entry.
	 *
	 * @param int $id Entry id.
	 */
	public static function token( int $id ): string {
		$content = (string) get_post_field( 'post_content', $id, 'raw' );
		return (int) get_post_meta( $id, self::COUNTER, true ) . '-' . substr( md5( $content . wp_json_encode( get_post_meta( $id, '_wob_settings', true ) ) ), 0, 8 );
	}

	/**
	 * Takes the turn to write. Only one of several simultaneous attempts gets it.
	 *
	 * @param int         $id    Entry id.
	 * @param string|null $given Token the caller had read. Null skips the comparison but still counts.
	 * @return true|\WP_Error
	 */
	public static function claim( int $id, ?string $given ): true|\WP_Error {
		global $wpdb;
		$current = self::token( $id );
		$counter = (int) $current;
		$won     = null === $given || $given === $current;
		if ( $won ) {
			if ( '' === get_post_meta( $id, self::COUNTER, true ) ) {
				add_post_meta( $id, self::COUNTER, '0', true );
			}
			// The condition and the write are one statement, so there is no gap between them.
			$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE $wpdb->postmeta SET meta_value = %s WHERE post_id = %d AND meta_key = %s AND meta_value = %s",
					(string) ( $counter + 1 ),
					$id,
					self::COUNTER,
					(string) $counter
				)
			);
			wp_cache_delete( $id, 'post_meta' );
			$won = $changed || null === $given;
		}
		return $won ? true : self::conflict( $id );
	}

	/**
	 * The answer for whoever arrived late.
	 *
	 * @param int $id Entry id.
	 */
	public static function conflict( int $id ): \WP_Error {
		$last = get_userdata( (int) get_post_meta( $id, '_edit_last', true ) );
		return new \WP_Error(
			'conflict',
			__( 'This was changed somewhere else after you opened it. Nothing was saved. Load the current version and apply your change again.', 'wp-open-builder' ),
			array(
				'status' => 409,
				'rev'    => self::token( $id ),
				'by'     => $last ? $last->display_name : '',
			)
		);
	}
}
