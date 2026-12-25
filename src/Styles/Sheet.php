<?php
/**
 * The style sheet files of each document and of the global design.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Styles;

use WPOpenBuilder\Design\Variables;
use WPOpenBuilder\Document\Store;

/**
 * The name of each file carries a fingerprint of its content, so browsers can keep it forever
 * and a page saved by a cache plugin still finds the version it was made with.
 */
final class Sheet {

	private const META = '_wob_css';

	/**
	 * Folder of the files: path and address.
	 *
	 * @return array{path: string, url: string}
	 */
	private static function folder(): array {
		$uploads = wp_upload_dir( null, false );
		return array(
			'path' => $uploads['basedir'] . '/wob',
			'url'  => set_url_scheme( $uploads['baseurl'] ) . '/wob',
		);
	}

	/**
	 * Loads the styles of a document.
	 *
	 * @param int        $id    Document id.
	 * @param array|null $nodes Nodes, when they are not the stored ones, as in a preview.
	 */
	public static function enqueue( int $id, ?array $nodes = null ): void {
		$handle = 'wob-' . $id;
		if ( wp_style_is( $handle, 'enqueued' ) ) {
			return;
		}
		if ( is_preview() ) {
			// What is not published yet, content or settings, never reaches the file that everyone receives.
			self::inline( $handle, self::compile( $id, $nodes ) );
			return;
		}
		$name = (string) get_post_meta( $id, self::META, true );
		if ( '' === $name || ! is_file( self::folder()['path'] . '/' . $name ) ) {
			$css  = self::compile( $id );
			$name = self::write( (string) $id, $css );
			if ( '' === $name ) {
				self::inline( $handle, $css );
				return;
			}
			update_post_meta( $id, self::META, $name );
		}
		wp_enqueue_style( $handle, self::folder()['url'] . '/' . $name, array( 'wob-design' ), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
	}

	/**
	 * Loads colors, fonts and sizes.
	 */
	public static function enqueue_design(): void {
		if ( wp_style_is( 'wob-design', 'enqueued' ) ) {
			return;
		}
		$name = (string) get_option( 'wob_design_css' );
		if ( '' === $name || ! is_file( self::folder()['path'] . '/' . $name ) ) {
			$css  = Variables::css();
			$name = self::write( 'design', $css );
			if ( '' === $name ) {
				self::inline( 'wob-design', $css );
				return;
			}
			update_option( 'wob_design_css', $name, true );
		}
		wp_enqueue_style( 'wob-design', self::folder()['url'] . '/' . $name, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
	}

	/**
	 * CSS of a document, including that of its settings.
	 *
	 * @param int        $id    Document id.
	 * @param array|null $nodes Nodes, when they are not the stored ones.
	 */
	public static function compile( int $id, ?array $nodes = null ): string {
		$document = Store::load( $id );
		$settings = $document['settings'];
		$css      = Compiler::document( $nodes ?? $document['nodes'] );
		if ( ! empty( $settings['background'] ) ) {
			$css .= 'body{background:' . $settings['background'] . '}';
		}
		return $css . ( $settings['css'] ?? '' );
	}

	/**
	 * Writes a file and returns its name, or an empty string if the folder is not writable.
	 *
	 * @param string $prefix Start of the name.
	 * @param string $css    CSS.
	 */
	private static function write( string $prefix, string $css ): string {
		$folder = self::folder()['path'];
		$name   = $prefix . '-' . substr( md5( $css ), 0, 10 ) . '.css';
		if ( ! wp_mkdir_p( $folder ) ) {
			return '';
		}
		if ( ! is_file( "$folder/$name" ) ) {
			// Written aside and renamed, so nobody can read half a file.
			$part = "$folder/$name." . wp_rand() . '.tmp';
			// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
			if ( false === @file_put_contents( $part, $css ) || ! @rename( $part, "$folder/$name" ) ) {
				@unlink( $part );
				return '';
			}
			// phpcs:enable
		}
		return $name;
	}

	/**
	 * Prints the styles inside the page, for servers that do not allow writing files.
	 *
	 * @param string $handle Name.
	 * @param string $css    CSS.
	 */
	private static function inline( string $handle, string $css ): void {
		wp_register_style( $handle, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );
	}

	/**
	 * Marks the styles of a document as old. They are made again on the next visit.
	 *
	 * @param int $id Document id.
	 */
	public static function reset( int $id ): void {
		delete_post_meta( $id, self::META );
		// Cache plugins listen to this to forget the page.
		clean_post_cache( $id );
	}

	/**
	 * Marks the global design as old.
	 */
	public static function reset_design(): void {
		delete_option( 'wob_design_css' );
	}

	/**
	 * Deletes files that no page has used for a month.
	 */
	public static function clean(): void {
		global $wpdb;
		$used   = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = %s", self::META ) ); // phpcs:ignore WordPress.DB
		$used[] = (string) get_option( 'wob_design_css' );
		foreach ( (array) glob( self::folder()['path'] . '/*.css' ) as $file ) {
			if ( ! in_array( basename( (string) $file ), $used, true ) && filemtime( (string) $file ) < time() - MONTH_IN_SECONDS ) {
				wp_delete_file( (string) $file );
			}
		}
	}
}
