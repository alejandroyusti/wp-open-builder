<?php
/**
 * Fonts stored on this site.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Design;

/**
 * Uses the font collection that WordPress already offers and copies the files here.
 */
final class Fonts {

	/** Weights that are downloaded: the ones a page normally needs. */
	private const WEIGHTS = array( '400', '700' );

	/**
	 * Families of the collection.
	 *
	 * @return array[]
	 */
	private static function families(): array {
		$collection = \WP_Font_Library::get_instance()->get_font_collection( 'google-fonts' );
		$data       = $collection ? $collection->get_data() : null;
		return is_array( $data ) ? array_column( $data['font_families'] ?? array(), 'font_family_settings' ) : array();
	}

	/**
	 * Finds fonts by name.
	 *
	 * @param string $search Text.
	 */
	public static function search( string $search ): array {
		$found = array();
		foreach ( self::families() as $family ) {
			if ( '' === $search || false !== stripos( $family['name'], $search ) ) {
				$found[] = array(
					'slug'    => $family['slug'],
					'name'    => $family['name'],
					'preview' => $family['preview'] ?? '',
				);
				if ( count( $found ) >= 60 ) {
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Downloads a font.
	 *
	 * @param string $slug Font.
	 * @return array|\WP_Error Value of the variable: value, family and files.
	 */
	public static function install( string $slug ): array|\WP_Error {
		$family = array_column( self::families(), null, 'slug' )[ $slug ] ?? null;
		if ( ! $family ) {
			return new \WP_Error( 'font_not_found', __( 'That font is not in the collection.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$folder = wp_get_font_dir();
		if ( ! wp_mkdir_p( $folder['path'] ) ) {
			return new \WP_Error( 'cannot_write', __( 'The font folder cannot be written.', 'wp-open-builder' ), array( 'status' => 500 ) );
		}
		$files = array();
		foreach ( $family['fontFace'] ?? array() as $face ) {
			$weight   = (string) ( $face['fontWeight'] ?? '400' );
			$variable = str_contains( $weight, ' ' );
			if ( 'normal' !== ( $face['fontStyle'] ?? 'normal' ) || ( ! $variable && ! in_array( $weight, self::WEIGHTS, true ) ) ) {
				continue;
			}
			$source = is_array( $face['src'] ) ? $face['src'][0] : $face['src'];
			$name   = sanitize_file_name( "$slug-" . str_replace( ' ', '-', $weight ) . '.woff2' );
			if ( ! is_file( $folder['path'] . '/' . $name ) ) {
				$temp = download_url( $source, 30 );
				if ( is_wp_error( $temp ) ) {
					return $temp;
				}
				// A font file starts with its own signature. Anything else is not stored.
				$start = (string) file_get_contents( $temp, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( 'wOF2' !== $start || ! copy( $temp, $folder['path'] . '/' . $name ) ) {
					wp_delete_file( $temp );
					return new \WP_Error( 'not_a_font', __( 'The downloaded file is not a font.', 'wp-open-builder' ), array( 'status' => 502 ) );
				}
				wp_delete_file( $temp );
			}
			$files[] = array(
				'url'    => $folder['url'] . '/' . $name,
				'weight' => $weight,
				'style'  => 'normal',
			);
		}
		$family_name = trim( explode( ',', $family['name'] )[0], ' "\'' );
		return $files ? array(
			'value'  => '"' . $family_name . '", ' . ( str_contains( (string) $family['fontFamily'], 'serif' ) && ! str_contains( (string) $family['fontFamily'], 'sans-serif' ) ? 'serif' : 'sans-serif' ),
			'family' => $family_name,
			'files'  => $files,
		) : new \WP_Error( 'font_without_files', __( 'That font has no usable files.', 'wp-open-builder' ), array( 'status' => 404 ) );
	}
}
