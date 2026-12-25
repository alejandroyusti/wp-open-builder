<?php
/**
 * Plugins and themes from WordPress.org.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Operations;

/**
 * Uses the same installers as the dashboard, so the same rules of the server apply.
 */
final class Extensions {

	/** An AI cannot turn off what watches over it. */
	private const OURS = array( 'mcp-adapter' );

	/**
	 * Installs, activates, deactivates or updates.
	 *
	 * @param string  $kind    plugin or theme.
	 * @param string  $action  install, activate, deactivate or update.
	 * @param string  $slug    Name.
	 * @param Context $context Context.
	 * @return array|\WP_Error
	 */
	public static function change( string $kind, string $action, string $slug, Context $context ): array|\WP_Error {
		if ( $context->connection && 'deactivate' === $action && in_array( $slug, array( ...self::OURS, dirname( plugin_basename( \WPOpenBuilder\FILE ) ) ), true ) ) {
			return new \WP_Error( 'person_only', __( 'Only a person can turn this plugin off, from the WordPress dashboard.', 'wp-open-builder' ), array( 'status' => 403 ) );
		}
		foreach ( array( 'plugin', 'file', 'misc', 'theme', 'plugin-install', 'class-wp-upgrader' ) as $file ) {
			require_once ABSPATH . "wp-admin/includes/$file.php";
		}
		$installed = 'theme' === $kind ? ( wp_get_theme( $slug )->exists() ? $slug : '' ) : self::file( $slug );
		if ( 'install' !== $action && '' === $installed ) {
			return new \WP_Error( 'not_installed', __( 'It is not installed.', 'wp-open-builder' ), array( 'status' => 404 ) );
		}
		if ( $context->dry_run ) {
			return array( 'slug' => $slug );
		}
		switch ( $action ) {
			case 'install':
				$done = '' === $installed ? self::install( $kind, $slug ) : true;
				break;
			case 'update':
				'theme' === $kind ? wp_update_themes() : wp_update_plugins();
				$skin     = new \Automatic_Upgrader_Skin();
				$upgrader = 'theme' === $kind ? new \Theme_Upgrader( $skin ) : new \Plugin_Upgrader( $skin );
				$active   = 'plugin' === $kind && is_plugin_active( $installed );
				$done     = true === $upgrader->upgrade( $installed ) ? true : ( is_wp_error( $skin->result ) ? $skin->result : false );
				if ( $active && ! is_plugin_active( $installed ) ) { // @phpstan-ignore booleanAnd.alwaysFalse, booleanNot.alwaysFalse (WordPress turns it off while it updates)
					activate_plugin( $installed, '', false, true );
				}
				break;
			case 'activate':
				if ( 'theme' === $kind ) {
					$context->undo = array(
						'kind'       => 'theme',
						'stylesheet' => get_stylesheet(),
					);
					$ready         = validate_theme_requirements( $slug );
					$done          = is_wp_error( $ready ) ? $ready : true;
					if ( true === $done ) {
						switch_theme( $slug );
					}
				} else {
					$context->undo = array(
						'kind'   => 'plugin',
						'file'   => $installed,
						'active' => is_plugin_active( $installed ),
					);
					// WordPress checks that it does not break the site before leaving it active.
					$done = activate_plugin( $installed );
				}
				break;
			default:
				$context->undo = array(
					'kind'   => 'plugin',
					'file'   => $installed,
					'active' => is_plugin_active( $installed ),
				);
				deactivate_plugins( $installed );
				$done = true;
		}
		if ( is_wp_error( $done ) ) {
			$context->undo = array();
			return $done;
		}
		if ( false === $done ) {
			return new \WP_Error( 'not_changed', __( 'WordPress could not do it. There may be no update, or the server may not let WordPress write files.', 'wp-open-builder' ), array( 'status' => 500 ) );
		}
		return array( 'slug' => $slug );
	}

	/**
	 * Installs from WordPress.org.
	 *
	 * @param string $kind plugin or theme.
	 * @param string $slug Name.
	 */
	public static function install( string $kind, string $slug ): bool|\WP_Error {
		foreach ( array( 'plugin', 'file', 'misc', 'theme', 'plugin-install', 'class-wp-upgrader' ) as $file ) {
			require_once ABSPATH . "wp-admin/includes/$file.php";
		}
		$about = 'theme' === $kind ? themes_api( 'theme_information', array( 'slug' => $slug ) ) : plugins_api( 'plugin_information', array( 'slug' => $slug ) );
		if ( is_wp_error( $about ) ) {
			return $about;
		}
		$skin     = new \Automatic_Upgrader_Skin();
		$upgrader = 'theme' === $kind ? new \Theme_Upgrader( $skin ) : new \Plugin_Upgrader( $skin );
		$done     = $upgrader->install( ( (object) $about )->download_link ?? '' );
		if ( ! $done || is_wp_error( $done ) ) {
			return is_wp_error( $done ) ? $done : ( is_wp_error( $skin->result ) ? $skin->result : new \WP_Error( 'not_installed', implode( ' ', $skin->get_upgrade_messages() ), array( 'status' => 500 ) ) );
		}
		return true;
	}

	/**
	 * Main file of a plugin, or an empty string.
	 *
	 * @param string $slug Folder, or name of the file if it has no folder.
	 */
	public static function file( string $slug ): string {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( dirname( $file ) === $slug || "$slug.php" === $file ) {
				return $file;
			}
		}
		return '';
	}
}
