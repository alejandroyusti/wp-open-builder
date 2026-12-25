<?php
/**
 * Reads and changes files of themes and plugins.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Code;

/**
 * WordPress already has an editor of files that visits the site after a change and goes back if it broke. This uses it.
 */
final class Files {

	private const MAX_SIZE = 512 * KB_IN_BYTES;

	/**
	 * Finds a file from its path inside wp-content, or explains why it is not allowed.
	 *
	 * @param string $file For example "themes/my-theme/functions.php".
	 * @param bool   $make Whether it can be new.
	 * @return array{path: string, kind: string, owner: string, inside: string}|\WP_Error
	 */
	private static function find( string $file, bool $make = false ): array|\WP_Error {
		$no    = static fn( string $why ): \WP_Error => new \WP_Error( 'file_not_allowed', $why, array( 'status' => 403 ) );
		$parts = explode( '/', wp_normalize_path( $file ) );
		$kind  = array_shift( $parts );
		$owner = (string) array_shift( $parts );
		$base  = 'themes' === $kind ? get_theme_root( $owner ) : WP_PLUGIN_DIR;
		if ( ! in_array( $kind, array( 'themes', 'plugins' ), true ) || ! $parts || 0 !== validate_file( $file ) || '' === $owner ) {
			return $no( __( 'Only files of themes and plugins can be opened, with a path like "themes/my-theme/style.css".', 'wp-open-builder' ) );
		}
		if ( 'plugins' === $kind && dirname( plugin_basename( \WPOpenBuilder\FILE ) ) === $owner ) {
			return $no( __( 'Open Builder does not change its own files.', 'wp-open-builder' ) );
		}
		foreach ( array( $owner, ...$parts ) as $part ) {
			if ( '' === $part || '.' === $part[0] || preg_match( '/config\.php$|\.(pem|key|log|sql)$/i', $part ) ) {
				return $no( __( 'Hidden files and files with keys cannot be opened.', 'wp-open-builder' ) );
			}
		}
		$inside     = implode( '/', $parts );
		$path       = "$base/$owner/$inside";
		$root       = realpath( "$base/$owner" );
		$real       = realpath( file_exists( $path ) ? $path : dirname( $path ) );
		$extensions = 'themes' === $kind ? wp_get_theme_file_editable_extensions( wp_get_theme( $owner ) ) : wp_get_plugin_file_editable_extensions( $owner );
		if ( ! $root || ! $real || ! str_starts_with( wp_normalize_path( $real ) . '/', wp_normalize_path( $root ) . '/' ) || ( ! $make && ! is_file( $path ) ) ) {
			return new \WP_Error( 'file_missing', __( 'That file does not exist.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), $extensions, true ) ) {
			return $no( __( 'WordPress does not allow to edit that type of file.', 'wp-open-builder' ) );
		}
		return compact( 'path', 'kind', 'owner', 'inside' );
	}

	/**
	 * Whether the current user can change files of a kind.
	 *
	 * @param string $file Path.
	 */
	public static function can( string $file ): bool {
		return current_user_can( 'manage_options' ) && current_user_can( str_starts_with( $file, 'themes/' ) ? 'edit_themes' : 'edit_plugins' );
	}

	/**
	 * Files of a theme or a plugin, or the themes and plugins if none is given.
	 *
	 * @param string $folder For example "themes/my-theme".
	 * @return array|\WP_Error
	 */
	public static function all( string $folder ): array|\WP_Error {
		if ( '' === $folder ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$own = dirname( plugin_basename( \WPOpenBuilder\FILE ) );
			return array(
				'active'  => 'themes/' . get_stylesheet(),
				'folders' => array_values(
					array_filter(
						array_merge(
							array_map( static fn( string $one ): string => "themes/$one", array_map( 'strval', array_keys( wp_get_themes() ) ) ),
							array_unique( array_map( static fn( string $one ): string => 'plugins/' . dirname( $one ), array_keys( get_plugins() ) ) )
						),
						static fn( string $one ): bool => ! in_array( $one, array( 'plugins/.', "plugins/$own" ), true )
					)
				),
			);
		}
		$found = self::find( untrailingslashit( $folder ) . '/style.css', true );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$root  = dirname( $found['path'] );
		$files = array();
		foreach ( list_files( $root, 6, array( 'node_modules', 'vendor' ) ) ?: array() as $path ) {
			$file = untrailingslashit( $folder ) . substr( wp_normalize_path( $path ), strlen( wp_normalize_path( $root ) ) );
			if ( count( $files ) < 1000 && is_file( $path ) && ! is_wp_error( self::find( $file ) ) ) {
				$files[] = $file;
			}
		}
		return array( 'files' => $files );
	}

	/**
	 * Content of a file.
	 *
	 * @param string $file Path.
	 * @return array|\WP_Error
	 */
	public static function read( string $file ): array|\WP_Error {
		$found = self::find( $file );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( filesize( $found['path'] ) > self::MAX_SIZE ) {
			return new \WP_Error( 'file_too_big', __( 'That file is too big to edit here.', 'wp-open-builder' ), array( 'status' => 400 ) );
		}
		return array(
			'file' => $file,
			'code' => (string) file_get_contents( $found['path'] ), // phpcs:ignore WordPress.WP.AlternativeFunctions
		);
	}

	/**
	 * Changes a file, or creates it.
	 *
	 * @param string $file Path.
	 * @param string $code New content.
	 * @param bool   $dry  Whether to only check it.
	 * @return array|\WP_Error Its previous content, or null if it is new.
	 */
	public static function write( string $file, string $code, bool $dry ): array|\WP_Error {
		$found = self::find( $file, true );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$bad = strlen( $code ) > self::MAX_SIZE ? new \WP_Error( 'file_too_big', __( 'That file is too big to edit here.', 'wp-open-builder' ), array( 'status' => 400 ) ) : ( str_ends_with( $file, '.php' ) ? Snippets::check_php( $code ) : null );
		if ( $bad ) {
			return $bad;
		}
		$path   = $found['path'];
		$before = is_file( $path ) ? (string) file_get_contents( $path ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! wp_is_writable( null === $before ? dirname( $path ) : $path ) ) {
			return new \WP_Error( 'cannot_write', __( 'The hosting does not allow to change that file.', 'wp-open-builder' ), array( 'status' => 500 ) );
		}
		if ( ! $dry ) {
			if ( null === $before ) {
				file_put_contents( $path, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$plugin = 'plugins' === $found['kind'] ? (string) ( array_values( preg_grep( '#^' . preg_quote( $found['owner'], '#' ) . '/#', array_keys( get_plugins() ) ) ?: array() )[0] ?? '' ) : '';
			$target = 'themes' === $found['kind'] ? array(
				'theme' => $found['owner'],
				'file'  => $found['inside'],
				'nonce' => wp_create_nonce( 'edit-theme_' . $found['owner'] . '_' . $found['inside'] ),
			) : array(
				'plugin' => $plugin,
				'file'   => $found['owner'] . '/' . $found['inside'],
				'nonce'  => wp_create_nonce( 'edit-plugin_' . $found['owner'] . '/' . $found['inside'] ),
			);
			$done   = wp_edit_theme_plugin_file( $target + array( 'newcontent' => $code ) );
			if ( is_wp_error( $done ) ) {
				if ( null === $before ) {
					wp_delete_file( $path );
				}
				return $done;
			}
		}
		return array(
			'file'   => $file,
			'before' => $before,
		);
	}

	/**
	 * Puts a file back as it was.
	 *
	 * @param string      $file   Path.
	 * @param string|null $before Content, or null if it did not exist.
	 * @return true|\WP_Error
	 */
	public static function restore( string $file, ?string $before ): true|\WP_Error {
		if ( null !== $before ) {
			$done = self::write( $file, $before, false );
			return is_wp_error( $done ) ? $done : true;
		}
		$found = self::find( $file );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		wp_delete_file( $found['path'] );
		return true;
	}
}
